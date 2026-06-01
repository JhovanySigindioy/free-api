<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;    // Para acceder al usuario autenticado
use Illuminate\Support\Facades\DB;      // Para transacciones y consultas raw
use Illuminate\Support\Facades\Log;     // Para el registro de errores
use Carbon\Carbon;                      // Para manejar fechas
use Exception;                          // Para capturar cualquier tipo de excepción

// Modelos necesarios
use App\Models\MonthlyAffiliation;
use App\Models\Client;
use App\Models\Company;
use App\Models\ClientPhone;
use App\Models\Eps;
use App\Models\Arl;
use App\Models\Ccf;
use App\Models\PensionFund;
use App\Models\ClientsUnsubscription;
use App\Models\PaymentMethod;
use App\Models\Factura; // Modelo Factura para eager loading
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;


class MonthlyAffiliationController extends Controller
{
    /**
     * Listar las afiliaciones mensuales con sus relaciones,
     * incluyendo filtros por mes, año, oficina y usuario.
     * También incluye la factura asociada si existe.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de listar afiliaciones sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            // Validar los parámetros de la URL
            $request->validate([
                'month'    => 'required|integer|between:1,12',
                'year'     => 'required|integer|min:2000|max:' . (Carbon::now()->year + 5), // Límite razonable
                'officeId' => 'required|integer|exists:offices,id',
                'userId'   => 'required|integer|exists:users,id', // Validar que el userId también exista
            ]);

            $month = (int) $request->query('month');
            $year = (int) $request->query('year');
            $officeId = (int) $request->query('officeId');
            $requestedUserId = (int) $request->query('userId'); // Obtener el userId del query

            // Verificar que el userId del query sea el mismo que el del usuario autenticado
            if ($requestedUserId !== $user->id) {
                Log::warning('Intento de listar afiliaciones para un userId diferente al autenticado.', ['user_id_auth' => $user->id, 'user_id_requested' => $requestedUserId]);
                return response()->json(['message' => 'Acceso no autorizado a los datos de otro usuario.'], 403);
            }

            // Verificar si el usuario autenticado tiene acceso a la officeId proporcionada.
            if (!$user->offices()->where('office_id', $officeId)->exists()) {
                Log::warning('Acceso no autorizado a la oficina para listar afiliaciones.', ['user_id' => $user->id, 'office_id' => $officeId]);
                return response()->json(['message' => 'Acceso no autorizado a esta oficina.'], 403);
            }

            // Cargar relaciones, incluyendo la factura (si existe) y sus detalles
            $affiliations = MonthlyAffiliation::with([
                'client.company', // Cargamos cliente y la compañía del cliente
                'client.phones',  // Cargamos los teléfonos del cliente
                'office',         // La oficina asociada
                'user',           // El usuario que registró la afiliación
                'eps', 'arl', 'ccf', 'pensionFund', // Entidades de seguridad social
                'factura' => function ($query) { // CLAVE: Cargar la factura asociada
                    $query->select('id', 'numero_factura', 'invoice_status', 'pdf_path'); // Seleccionar solo campos necesarios
                },
                'paymentMethod' // El método de pago
            ])
            ->where('month', $month)
            ->where('year', $year)
            ->where('office_id', $officeId)
            ->where('user_id', $user->id) // Asegurarse de filtrar por el usuario autenticado
            ->where('is_active', true) // Solo mostrar afiliaciones activas
            ->orderBy('created_at', 'desc') // Ordenar para que las más recientes aparezcan primero
            ->get();

            // Transformar la colección para incluir los detalles de la factura a nivel superior
            $transformedAffiliations = $affiliations->map(function ($affiliation) {
                return [
                    'affiliationId'          => $affiliation->id, // Usar affiliationId para el frontend
                    'clientId'               => $affiliation->client_id, // Usar clientId para el frontend
                    'paid'                   => $affiliation->paid_status,
                    'paymentMethodName'      => $affiliation->paymentMethod->name ?? 'N/A',
                    'talonNumber'            => $affiliation->talon_number,
                    'observation'            => $affiliation->observation,
                    'fullName'               => $affiliation->client->full_name,
                    'identification'         => $affiliation->client->identification,
                    'companyName'            => $affiliation->client->company->name ?? 'N/A',
                    'phones'                 => $affiliation->client->phones->pluck('phone_number')->toArray(),
                    'datePaidReceived'       => $affiliation->date_paid_received,
                    'govRegistryCompletedAt' => $affiliation->gov_record_completed_at,
                    'value'                  => (float) $affiliation->value, // Asegurarse de que sea float
                    'eps'                    => $affiliation->eps->name ?? 'N/A',
                    'arl'                    => $affiliation->arl->name ?? 'N/A',
                    'risk'                   => $affiliation->risk,
                    'ccf'                    => $affiliation->ccf->name ?? 'N/A',
                    'pensionFund'            => $affiliation->pensionFund->name ?? 'N/A',
                    'facturaId'              => $affiliation->factura->id ?? null,
                    'facturaNumero'          => $affiliation->factura->numero_factura ?? null,
                    'facturaInvoiceStatus'   => $affiliation->factura->invoice_status ?? null,
                    'facturaPdfPath'         => $affiliation->factura->pdf_path ?? null,
                    'isAutoRenewed'          => (bool) $affiliation->is_auto_renewed, // <-- ADICIÓN: Incluir el nuevo campo
                ];
            });

            if ($transformedAffiliations->isEmpty()) {
                Log::info('No se encontraron afiliaciones activas para los criterios del reporte.', [
                    'month' => $month, 'year' => $year, 'office_id' => $officeId, 'user_id' => $user->id
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'No hay afiliaciones activas para los criterios seleccionados.'
                ], 404);
            }

            Log::info('Reporte de afiliaciones mensuales obtenido exitosamente.', [
                'count' => $transformedAffiliations->count(),
                'month' => $month,
                'year' => $year,
                'office_id' => $officeId,
                'user_id' => $user->id
            ]);
            return response()->json([
                'success' => true,
                'data' => $transformedAffiliations
            ], 200);

        } catch (ValidationException $e) {
            Log::warning('Error de validación al listar afiliaciones: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_query' => $request->query()]);
            return response()->json(['message' => 'Parámetros de búsqueda inválidos.', 'errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al listar afiliaciones mensuales: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_query' => $request->query(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['message' => 'Error interno del servidor al obtener las afiliaciones.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Marca una afiliación mensual como inactiva (eliminación lógica)
     * y registra una desuscripción.
     *
     * @param Request $request La solicitud HTTP. Espera 'affiliationId', 'reason', 'cost', 'observation' en el cuerpo.
     * @return JsonResponse
     */
public function destroy(Request $request): JsonResponse
{
    try {
        // --- 1. Autenticación y Recuperación del Usuario ---
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$user) {
            Log::warning('Intento de eliminación de afiliación sin usuario autenticado.');
            return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
        }
        $currentUserId = $user->id;

        // --- 2. Validación de la Solicitud ---
        $request->validate([
            'affiliationId' => 'required|integer|exists:monthly_affiliations,id',
            'reason'        => 'nullable|string|max:500',
            'cost'          => 'nullable|numeric|min:0',
            'observation'   => 'nullable|string|max:500',
        ]);

        $affiliationId = $request->input('affiliationId');

        // --- 3. Buscar la Afiliación y realizar la Transacción ---
        DB::transaction(function () use ($affiliationId, $request, $currentUserId) {
            $affiliation = MonthlyAffiliation::find($affiliationId);

            if (!$affiliation) {
                throw new ModelNotFoundException("Afiliación con ID {$affiliationId} no encontrada.");
            }

            if (!$affiliation->is_active) {
                Log::warning('Intento de eliminar afiliación que ya está inactiva.', ['affiliation_id' => $affiliationId, 'user_id' => $currentUserId]);
                throw new Exception('Esta afiliación ya está inactiva o ha sido desafiliada previamente.');
            }

            // Marcar la afiliación como inactiva
            $affiliation->is_active = false;
            $affiliation->deleted_at = Carbon::now();
            $affiliation->deleted_by_user_id = $currentUserId;
            $affiliation->save();

            Log::info('Afiliación eliminada lógicamente.', [
                'affiliation_id' => $affiliationId,
                'deleted_by' => $currentUserId
            ]);

            // Registrar la Desuscripción
            ClientsUnsubscription::create([
                'affiliation_id' => $affiliationId,
                'paid_date' => Carbon::now(), // ✅ Columna actualizada
                'reason' => $request->input('reason', 'Desafiliación por eliminación de registro en el sistema (frontend)'),
                'cost' => $request->input('cost', 0.00),
                'user_id' => $currentUserId,
                'observation' => $request->input('observation', "Eliminación de afiliación de cliente (ID: {$affiliation->client_id}) por el usuario {$currentUserId}"),
            ]);

            Log::info('Desuscripción registrada.', [
                'affiliation_id' => $affiliationId,
                'user_id' => $currentUserId
            ]);
        });

        return response()->json(['message' => 'Afiliación eliminada y desafiliación registrada correctamente'], 200);

    } catch (ValidationException $e) {
        Log::warning('Error de validación al eliminar afiliación: ' . $e->getMessage(), [
            'errors' => $e->errors(),
            'request_data' => $request->all()
        ]);
        return response()->json(['message' => 'Error de validación', 'errors' => $e->errors()], 422);

    } catch (ModelNotFoundException $e) {
        Log::warning('Afiliación no encontrada para eliminación: ' . $e->getMessage(), [
            'affiliation_id' => $request->input('affiliationId'),
            'user_id' => Auth::id()
        ]);
        return response()->json(['message' => 'Afiliación no encontrada.'], 404);

    } catch (Exception $e) {
        Log::error('Error general al eliminar afiliación o registrar desuscripción: ' . $e->getMessage(), [
            'exception_trace' => $e->getTraceAsString(),
            'request_data' => $request->all(),
            'user_id' => Auth::id()
        ]);
        $statusCode = str_contains($e->getMessage(), 'ya está inactiva') ? 400 : 500;
        return response()->json([
            'message' => 'Error interno del servidor al procesar la eliminación de la afiliación.',
            'error_details' => env('APP_DEBUG') ? $e->getMessage() : null
        ], $statusCode);
    }
}


    /**
     * Actualiza el estado de pago de una afiliación mensual.
     *
     * @param Request $request La solicitud HTTP. Espera 'affiliationId' y 'paid' en el cuerpo.
     * @return JsonResponse
     */
    public function updatePaidStatus(Request $request): JsonResponse
    {
        try {
            // --- 1. Autenticación ---
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de actualización de estado de pago sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            // --- 2. Validación de la Solicitud ---
            $request->validate([
                'affiliationId' => 'required|integer|exists:monthly_affiliations,id',
                'paid'          => 'required|string|in:Pendiente,En Proceso,Pagado', // Validar contra los estados de pago permitidos
            ]);

            $affiliationId = $request->input('affiliationId');
            $newPaidStatus = $request->input('paid');

            // --- 3. Buscar la Afiliación ---
            $affiliation = MonthlyAffiliation::find($affiliationId);

            if (!$affiliation) {
                Log::warning('Afiliación no encontrada al actualizar estado de pago.', ['affiliation_id' => $affiliationId, 'user_id' => $user->id]);
                return response()->json(['message' => 'Afiliación no encontrada'], 404);
            }

            // Opcional: Verificar que el usuario tenga permiso para actualizar esta afiliación
            // (ej. si la afiliación pertenece a una oficina a la que el usuario tiene acceso)
            // if (!$user->offices->contains($affiliation->office_id)) {
            //      return response()->json(['message' => 'Acceso no autorizado para actualizar esta afiliación'], 403);
            // }

            // --- 4. Actualizar el Estado de Pago y Fechas ---
            $affiliation->paid_status = $newPaidStatus;

            switch ($newPaidStatus) {
                case 'En Proceso':
                    $affiliation->date_paid_received = Carbon::now();
                    $affiliation->gov_record_completed_at = null; // Resetear si no está pagado
                    break;
                case 'Pagado':
                    $affiliation->gov_record_completed_at = Carbon::now();
                    // Asegurarse de que date_paid_received también tenga un valor si no lo tiene.
                    if (is_null($affiliation->date_paid_received)) {
                        $affiliation->date_paid_received = Carbon::now();
                    }
                    break;
                case 'Pendiente':
                    $affiliation->date_paid_received = null;
                    $affiliation->gov_record_completed_at = null;
                    break;
                default:
                    // En caso de un estado inesperado (la validación 'in' ya lo previene), no hacer nada o loguear.
                    break;
            }

            $affiliation->save(); // Guardar los cambios

            Log::info(
                'Estado de pago de afiliación actualizado.',
                ['affiliation_id' => $affiliationId, 'new_status' => $newPaidStatus, 'updated_by' => $user->id]
            );

            return response()->json(['message' => 'Estado de pago actualizado exitosamente', 'affiliation' => $affiliation], 200);

        } catch (ValidationException $e) {
            Log::warning('Error de validación al actualizar estado de pago de afiliación: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['message' => 'Error de validación', 'errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al actualizar estado de pago de afiliación: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar estado de pago.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualiza los datos de un cliente y su afiliación mensual asociada.
     * Esta operación se realiza dentro de una transacción de base de datos.
     *
     * @param Request $request La solicitud HTTP. Espera múltiples campos en el cuerpo JSON.
     * @return JsonResponse
     */
    public function updateAffiliationAndClient(Request $request): JsonResponse
      {
        try {
            // --- 1. Autenticación y Recuperación del Usuario ---
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de actualización de afiliación/cliente sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            // --- 2. Validación de la Solicitud ---
            $request->validate([
                'affiliationId' => 'required|integer|exists:monthly_affiliations,id',
                'clientId'      => 'required|integer|exists:clients,id',

                // Datos del cliente
                'full_name'    => 'required|string|max:255',
                'identification' => [
                    'required',
                    'string',
                    'max:50',
                    // Regla de unicidad, ignorando el ID del cliente actual
                    //Rule::unique('clients', 'identification')->ignore($request->input('clientId')),
                ],
                'company_id'   => 'required|integer|exists:companies,id',
                'phones'       => 'nullable|array',
                'phones.*'     => 'string|max:20',
                'email'        => 'nullable|email|max:255',
                'address'      => 'nullable|string|max:255',

                // Datos de la afiliación
                'value'                 => 'nullable|numeric|min:0',
                'eps_id'                => 'nullable|integer|exists:eps_list,id',
                'arl_id'                => 'nullable|integer|exists:arl_list,id',
                'ccf_id'                => 'nullable|integer|exists:ccf_list,id',
                'pension_fund_id'       => 'nullable|integer|exists:pension_fund_list,id',
                'risk'                  => 'nullable|string|max:50',
                'observation'           => 'nullable|string|max:500',
                'paid_status'           => 'required|string|in:Pendiente,En Proceso,Pagado',
                'date_paid_received'    => 'nullable|date',
                'gov_record_completed_at' => 'nullable|date',
                // 'talon_number' ha sido ELIMINADO de la validación, ya que no existe en la DB
                'payment_method_id'     => 'nullable|integer|exists:payment_methods,id',
            ]);

            // Extraer los datos del request.
            $affiliationId = $request->input('affiliationId');
            $clientId = $request->input('clientId');
            $fullName = $request->input('full_name');
            $identification = $request->input('identification');
            $companyId = $request->input('company_id');
            $phones = $request->input('phones', []);
            $email = $request->input('email');
            $address = $request->input('address');

            // --- 3. Iniciar la Transacción ---
            DB::transaction(function () use (
                $request,
                $affiliationId,
                $clientId,
                $fullName,
                $identification,
                $companyId, // Asegúrate de que companyId esté disponible en el 'use' de la clausura
                $phones,
                $email,
                $address
            ) {
                // a) Actualizar monthly_affiliations
                $affiliation = MonthlyAffiliation::findOrFail($affiliationId);

                $affiliation->value = $request->input('value');
                $affiliation->eps_id = $request->input('eps_id');
                $affiliation->arl_id = $request->input('arl_id');
                $affiliation->risk = $request->input('risk');
                $affiliation->ccf_id = $request->input('ccf_id');
                $affiliation->pension_fund_id = $request->input('pension_fund_id');
                $affiliation->paid_status = $request->input('paid_status');
                $affiliation->observation = $request->input('observation');
                $affiliation->payment_method_id = $request->input('payment_method_id');
                // IMPORTANTE: Sincronizar company_id con el del cliente para mantener coherencia
                $affiliation->company_id = $companyId; // ¡Línea Añadida!

                $affiliation->date_paid_received = $request->has('date_paid_received') && !empty($request->input('date_paid_received'))
                                                                 ? Carbon::parse($request->input('date_paid_received'))
                                                                 : null;
                $affiliation->gov_record_completed_at = $request->has('gov_record_completed_at') && !empty($request->input('gov_record_completed_at'))
                                                                 ? Carbon::parse($request->input('gov_record_completed_at'))
                                                                 : null;

                // 'talon_number' ya no se asigna aquí, ya que la columna fue eliminada de la base de datos.
                // 'is_auto_renewed' no se modifica aquí por diseño.

                $affiliation->save();
                Log::info('Afiliación mensual actualizada.', ['id' => $affiliationId]);

                // b) Actualizar clients
                $client = Client::findOrFail($clientId);

                $client->full_name = $fullName;
                $client->identification = $identification;
                $client->company_id = $companyId;
                $client->email = $email;
                $client->address = $address;
                $client->save();
                Log::info('Cliente actualizado.', ['id' => $clientId]);

                // c) Sincronizar client_phones
                ClientPhone::where('client_id', $clientId)->delete();
                Log::info('Teléfonos antiguos del cliente eliminados.', ['client_id' => $clientId]);

                if (!empty($phones)) {
                    $phoneData = [];
                    foreach ($phones as $phone) {
                        if (trim($phone) !== '') {
                            $phoneData[] = ['client_id' => $clientId, 'phone_number' => trim($phone)];
                        }
                    }
                    if (!empty($phoneData)) {
                        ClientPhone::insert($phoneData);
                        Log::info('Nuevos teléfonos del cliente insertados.', ['client_id' => $clientId, 'phones_count' => count($phoneData)]);
                    }
                }
            });

            return response()->json(['message' => 'Datos del cliente y afiliación actualizados exitosamente.'], 200);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al actualizar afiliación/cliente: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['message' => 'Error de validación', 'errors' => $e->errors()], 422);
        } catch (ModelNotFoundException $e) {
            Log::warning('Afiliación o Cliente no encontrado para actualizar: ' . $e->getMessage(), ['affiliation_id' => $request->input('affiliationId'), 'client_id' => $request->input('clientId')]);
            return response()->json(['message' => 'Afiliación o cliente no encontrado.'], 404);
        } catch (Exception $e) {
            Log::error('Error general al actualizar afiliación y cliente: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar los datos.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    } 
 

    /**
     * Crea una nueva afiliación mensual.
     * Este método maneja la lógica para:
     * 1. Verificar/Crear/Actualizar el cliente.
     * 2. Gestionar los teléfonos del cliente.
     * 3. Prevenir afiliaciones activas duplicadas para el mismo cliente/mes/año/oficina/usuario.
     * 4. Crear la nueva entrada en monthly_affiliations.
     * Todas estas operaciones se realizan dentro de una transacción.
     *
     * @param Request $request La solicitud HTTP. Espera múltiples campos en el cuerpo JSON.
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            // --- 1. Autenticación y Recuperación del Usuario ---
            /** @var \App\Models\User $user */ // Anotación para ayudar a Intelephense
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de creación de afiliación sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }
            $userId = $user->id; // El ID del usuario que realiza la acción

            // --- 2. Validación de la Solicitud ---
            // Validamos todos los campos que esperamos del frontend, AHORA EN SNAKE_CASE.
            $request->validate([
                'full_name'                 => 'required|string|max:255',
                'identification'            => 'required|string|max:50',
                'company_id'                => 'required|integer|exists:companies,id',
                'office_id'                 => 'required|integer|exists:offices,id',
                'phones'                    => 'nullable|array',
                'phones.*'                  => 'string|max:20',
                'email'                     => 'nullable|email|max:255', // Si se envía para creación de cliente
                'address'                   => 'nullable|string|max:255', // Si se envía para creación de cliente
                'affiliation.value'         => 'nullable|numeric|min:0',
                'affiliation.eps_id'        => 'nullable|integer|exists:eps_list,id',
                'affiliation.arl_id'        => 'nullable|integer|exists:arl_list,id',
                'affiliation.ccf_id'        => 'nullable|integer|exists:ccf_list,id',
                'affiliation.pension_fund_id' => 'nullable|integer|exists:pension_fund_list,id',
                'affiliation.risk'          => 'nullable|string|max:50',
                'affiliation.observation'   => 'nullable|string|max:500',
                'affiliation.paid_status'   => 'required|string|in:Pendiente,En Proceso,Pagado',
                'affiliation.date_paid_received' => 'nullable|date',
                'affiliation.gov_record_completed_at' => 'nullable|date',
                'affiliation.talon_number'  => 'nullable|string|max:20',
                'affiliation.payment_method_id' => 'nullable|integer|exists:payment_methods,id',
            ]);

            // Extraemos los datos del request.
            $officeId = $request->input('office_id');
            $identification = $request->input('identification');
            $fullName = $request->input('full_name');
            $companyId = $request->input('company_id');
            $phones = $request->input('phones', []);
            $email = $request->input('email');
            $address = $request->input('address');
            $affiliationData = $request->input('affiliation');

            // --- 3. Verificar Acceso del Usuario a la Oficina ---
            /** @var \App\Models\User $user */ // Re-declarar para asegurar tipo en Intelephense si es necesario en esta parte del código
            if (!$user->offices()->where('office_id', $officeId)->exists()) {
                Log::warning('Acceso no autorizado a la oficina para crear afiliación.', ['user_id' => $userId, 'office_id' => $officeId]);
                return response()->json(['message' => 'Acceso no autorizado a esta oficina'], 403);
            }

            $now = Carbon::now();
            $currentMonth = $now->month;
            $currentYear = $now->year;

            $clientId = null; // Se actualizará dentro de la transacción

            // --- 4. Iniciar la Transacción ---
            DB::transaction(function () use (
                $request, // Mantener si necesitas acceder a otros inputs directamente dentro del closure
                $userId,
                $officeId,
                $identification,
                $fullName,
                $companyId,
                $phones,
                $email,
                $address,
                $affiliationData,
                $currentMonth,
                $currentYear,
                &$clientId // Pasamos por referencia para que el ID se actualice fuera del closure
            ) {
                // a) Verificar/Crear/Actualizar el cliente
                $client = Client::where('identification', $identification)->first();

                if ($client) {
                    $clientId = $client->id;
                    // Actualizar nombre, compañía, email, dirección si han cambiado
                    $client->full_name = $fullName;
                    if ($client->company_id !== $companyId) {
                        $client->company_id = $companyId;
                    }
                    $client->email = $email;
                    $client->address = $address;
                    $client->save();
                    Log::info('Cliente existente actualizado.', ['client_id' => $clientId, 'identification' => $identification]);
                } else {
                    // Si el cliente no existe, lo creamos
                    $client = Client::create([
                        'full_name' => $fullName,
                        'identification' => $identification,
                        'company_id' => $companyId,
                        'email' => $email,
                        'address' => $address,
                        'is_active' => true, // Cliente nuevo, por defecto activo
                    ]);
                    $clientId = $client->id;
                    Log::info('Nuevo cliente creado.', ['client_id' => $clientId, 'identification' => $identification]);
                }

                // b) Sincronizar teléfonos del cliente
                ClientPhone::where('client_id', $clientId)->delete();
                Log::info('Teléfonos antiguos del cliente eliminados.', ['client_id' => $clientId]);

                if (!empty($phones)) {
                    $phoneInserts = [];
                    foreach ($phones as $phone) {
                        if (trim($phone) !== '') {
                            $phoneInserts[] = ['client_id' => $clientId, 'phone_number' => trim($phone)];
                        }
                    }
                    if (!empty($phoneInserts)) {
                        ClientPhone::insert($phoneInserts);
                        Log::info('Nuevos teléfonos del cliente insertados.', ['client_id' => $clientId, 'phones_count' => count($phoneInserts)]);
                    }
                }

                // c) **VERIFICAR DUPLICADOS ACTIVOS DE AFILIACIÓN**
                $existingActiveAffiliation = MonthlyAffiliation::where('client_id', $clientId)
                    ->where('month', $currentMonth)
                    ->where('year', $currentYear)
                    ->where('office_id', $officeId)
                    ->where('is_active', true) // Solo verificar afiliaciones activas
                    ->first();

                if ($existingActiveAffiliation) {
                    Log::warning(
                        'Intento de crear afiliación duplicada activa.',
                        ['client_id' => $clientId, 'month' => $currentMonth, 'year' => $currentYear, 'office_id' => $officeId, 'user_id' => $userId]
                    );
                    throw new Exception('Ya existe una afiliación activa para este cliente en el mes y año actual en esta oficina. Por favor, desactive la afiliación existente antes de crear una nueva.');
                }

                // d) Crear la nueva afiliación mensual
                MonthlyAffiliation::create([
                    'client_id'               => $clientId,
                    'month'                   => $currentMonth,
                    'is_active'               => true, // Las nuevas afiliaciones son activas por defecto
                    'year'                    => $currentYear,
                    'value'                   => $affiliationData['value'] ?? null,
                    'eps_id'                  => $affiliationData['eps_id'] ?? null,
                    'arl_id'                  => $affiliationData['arl_id'] ?? null,
                    'ccf_id'                  => $affiliationData['ccf_id'] ?? null,
                    'pension_fund_id'         => $affiliationData['pension_fund_id'] ?? null,
                    'risk'                    => $affiliationData['risk'] ?? null,
                    'observation'             => $affiliationData['observation'] ?? null,
                    'paid_status'             => $affiliationData['paid_status'],
                    'date_paid_received'      => $affiliationData['date_paid_received'] ?? null,
                    'gov_record_completed_at' => $affiliationData['gov_record_completed_at'] ?? null,
                    'office_id'               => $officeId,
                    'user_id'                 => $userId,
                    'company_id'              => $companyId,
                    'talon_number'            => $affiliationData['talon_number'] ?? null,
                    'payment_method_id'       => $affiliationData['payment_method_id'] ?? null,
                    'is_auto_renewed'         => false, // <-- ADICIÓN CLAVE: Por defecto FALSE para creaciones manuales
                ]);

                Log::info('Nueva afiliación mensual creada.', ['client_id' => $clientId, 'office_id' => $officeId, 'month' => $currentMonth, 'year' => $currentYear, 'user_id' => $userId]);
            }); // La transacción se confirma automáticamente si no hay excepciones

            return response()->json([
                'success' => true,
                'message' => 'Afiliación creada exitosamente.',
                'clientId' => $clientId, // El clientId real, ya sea nuevo o existente
            ], 201); // 201 Created

        } catch (ValidationException $e) {
            Log::warning('Error de validación al crear afiliación: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['success' => false, 'message' => 'Error de validación', 'errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al registrar afiliación (general): ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);

            $statusCode = 500;
            if (str_contains($e->getMessage(), 'Ya existe una afiliación activa')) {
                $statusCode = 409; // Conflict (Recurso ya existe y no puede ser creado)
            }

            return response()->json(
                ['success' => false, 'message' => $e->getMessage(), 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                $statusCode
            );
        }
    }
}
