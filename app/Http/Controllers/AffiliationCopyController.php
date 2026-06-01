<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;    // Para acceder al usuario autenticado
use Illuminate\Support\Facades\DB;      // Para transacciones
use Illuminate\Support\Facades\Log;     // Para el registro de errores
use Carbon\Carbon;                      // Para manipular fechas fácilmente
use Exception;                          // Para capturar cualquier tipo de excepción
use App\Models\MonthlyAffiliation;      // Tu modelo para las afiliaciones
use Illuminate\Validation\ValidationException; // Para manejar errores de validación específicamente
use App\Models\User; // Importar el modelo User para la anotación de tipo
// REMOVIDO: use App\Models\OfficeCopyLog; // Ya no es necesario para la lógica de "nueva afiliación"

class AffiliationCopyController extends Controller
{
    /**
     * Copia afiliaciones mensuales activas de un mes anterior al mes actual para una oficina específica.
     *
     * Este endpoint:
     * 1. Verifica la autenticación del usuario a través de JWT (gestionado por middleware).
     * 2. Valida la entrada 'office_id'.
     * 3. Confirma que el usuario autenticado tiene acceso a la 'office_id' solicitada.
     * 4. Busca retrospectivamente (hasta 12 meses) una afiliación activa en la oficina.
     * 5. Si se encuentran afiliaciones, verifica que no existan ya para el mes actual.
     * 6. Copia las afiliaciones encontradas en una transacción, previniendo duplicados.
     * 7. Marca las afiliaciones copiadas con `is_auto_renewed = TRUE`.
     *
     * @param Request $request La solicitud HTTP. Espera 'office_id' en el cuerpo JSON.
     * @return JsonResponse
     */
    public function copyAffiliations(Request $request): JsonResponse
    {
        try {
            // --- 1. Autenticación y Recuperación del Usuario ---
            // Asume que este endpoint está protegido por el middleware 'auth:api'.
            /** @var User $user */ // Anotación para ayudar a Intelephense
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de acceso a copyAffiliations sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }
            $userId = $user->id;

            // --- 2. Validación de la Solicitud (office_id) ---
            $request->validate([
                'office_id' => 'required|integer|exists:offices,id',
            ]);
            $officeId = $request->input('office_id');

            // --- 3. Verificar Acceso del Usuario a la Oficina ---
            $hasAccess = $user->offices()->where('office_id', $officeId)->exists();

            if (!$hasAccess) {
                Log::warning('Acceso no autorizado a la oficina.', ['user_id' => $userId, 'office_id' => $officeId]);
                return response()->json(['message' => 'Acceso no autorizado a esta oficina'], 403);
            }

            $now = Carbon::now();
            $currentMonth = $now->month;
            $currentYear = $now->year;

            $foundAffiliation = false;
            $iterationCount = 0;
            $monthToCopy = $currentMonth;
            $yearToCopy = $currentYear;

            // --- 4. Búsqueda Retroactiva de Afiliaciones Activas (hasta 12 meses) ---
            while (!$foundAffiliation && $iterationCount < 12) {
                $checkMonth = $now->copy()->subMonths($iterationCount)->month;
                $checkYear = $now->copy()->subMonths($iterationCount)->year;

                $checkAffiliation = MonthlyAffiliation::where('office_id', $officeId)
                                                      ->where('month', $checkMonth)
                                                      ->where('year', $checkYear)
                                                      ->where('is_active', true)
                                                      ->exists();

                if ($checkAffiliation) {
                    $foundAffiliation = true;
                    $monthToCopy = $checkMonth;
                    $yearToCopy = $checkYear;
                    break;
                }
                $iterationCount++;
            }

            if (!$foundAffiliation) {
                return response()->json(
                    ['message' => 'No se encontraron afiliaciones activas válidas para copiar en los últimos 12 meses en esta oficina.'],
                    404
                );
            }

            // --- 5. Verificar si ya existen Afiliaciones para el Mes Actual ---
            $existingCurrentAffiliations = MonthlyAffiliation::where('month', $currentMonth)
                                                             ->where('year', $currentYear)
                                                             ->where('office_id', $officeId)
                                                             ->exists();

            if ($existingCurrentAffiliations) {
                return response()->json(
                    ['message' => 'Ya existen afiliaciones para el mes actual en esta oficina. No se copió nada.'],
                    200
                );
            }

            // --- 6. Obtener las Afiliaciones a Copiar ---
            $affiliationsToCopy = MonthlyAffiliation::where('month', $monthToCopy)
                                                     ->where('year', $yearToCopy)
                                                     ->where('office_id', $officeId)
                                                     ->where('is_active', true)
                                                     ->get();

            if ($affiliationsToCopy->isEmpty()) {
                return response()->json(
                    ['message' => 'No se encontraron afiliaciones activas para copiar en la oficina seleccionada. (Posible inconsistencia de datos).'],
                    404
                );
            }

            $copiedCount = 0; // Para llevar un conteo de las afiliaciones copiadas

            // --- 7. Copia Transaccional de Afiliaciones ---
            DB::transaction(function () use ($affiliationsToCopy, $currentMonth, $currentYear, $officeId, $userId, &$copiedCount) {
                foreach ($affiliationsToCopy as $affiliation) {
                    // Verificar si ya existe una afiliación para el cliente en el mes/año actual
                    $exists = MonthlyAffiliation::where('client_id', $affiliation->client_id)
                                                 ->where('month', $currentMonth)
                                                 ->where('year', $currentYear)
                                                 ->where('office_id', $officeId)
                                                 ->exists();

                    if ($exists) {
                        Log::warning(
                            '[COPY_AFFILIATIONS] La afiliación para cliente ' . $affiliation->client_id .
                            ' en ' . $currentMonth . '/' . $currentYear .
                            ' para oficina ' . $officeId . ' ya existe. Saltando copia.'
                        );
                        continue;
                    }

                    // Preparamos los datos para la nueva afiliación.
                    $newAffiliationData = $affiliation->toArray();
                    unset($newAffiliationData['id']);
                    unset($newAffiliationData['created_at']);
                    unset($newAffiliationData['updated_at']);
                    unset($newAffiliationData['deleted_at']);
                    unset($newAffiliationData['deleted_by_user_id']);
                    unset($newAffiliationData['factura_id']); // Asegurar que la nueva afiliación no tenga factura vinculada
                    // Asegúrate de que 'is_auto_renewed' no se copie del original si existe
                    unset($newAffiliationData['is_auto_renewed']); // <-- ADICIÓN: Asegurar que no se copie el valor anterior

                    // Actualizar los campos específicos para el nuevo período y el usuario actual.
                    $newAffiliationData['month'] = $currentMonth;
                    $newAffiliationData['year'] = $currentYear;
                    $newAffiliationData['paid_status'] = 'Pendiente';
                    $newAffiliationData['date_paid_received'] = null;
                    $newAffiliationData['gov_record_completed_at'] = null;
                    $newAffiliationData['user_id'] = $userId; // Asignar al usuario actual que realiza la copia
                    $newAffiliationData['is_active'] = true; // Asegurar que las nuevas copias estén activas
                    $newAffiliationData['is_auto_renewed'] = true; // <-- ADICIÓN CLAVE: Marcar como auto-renovada

                    MonthlyAffiliation::create($newAffiliationData);
                    $copiedCount++; // Incrementar el contador
                    Log::info(
                        'Afiliación copiada para cliente ' . $affiliation->client_id .
                        ' en la oficina ' . $officeId .
                        ' para ' . $currentMonth . '/' . $currentYear .
                        ' por usuario ' . $userId
                    );
                }

            });

            return response()->json(['message' => "Se copiaron $copiedCount afiliaciones exitosamente."], 200);

        } catch (ValidationException $e) {
            Log::error('Error de validación al copiar afiliaciones: ' . $e->getMessage(), ['errors' => $e->errors(), 'request' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al copiar afiliaciones: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);

            return response()->json(
                [
                    'message' => 'Error interno del servidor al intentar copiar afiliaciones.',
                    'error_details' => env('APP_DEBUG') ? $e->getMessage() : null
                ],
                500
            );
        }
    }
}
