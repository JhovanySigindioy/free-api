<?php

namespace App\Http\Controllers;

use App\Models\ClientsUnsubscription;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Exception;
use Illuminate\Validation\ValidationException; // Asegúrate de tenerlo importado

// Modelos necesarios (ya importados o referenciados en los métodos)
use App\Models\MonthlyAffiliation;
use App\Models\User;
// No es necesario importar todos los modelos relacionados con los joins de DB::table
// ya que no los estamos usando como objetos Eloquent directamente en la consulta index.

class ClientsUnsubscriptionController extends Controller
{
    /**
     * Obtiene y retorna las afiliaciones que han sido desafiliadas (marcadas como inactivas)
     * y sus detalles de desafiliación, filtrado por mes, año, oficina y usuario.
     *
     * @param Request $request La solicitud HTTP. Espera 'month', 'year', 'officeId', 'userId' como query parameters.
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de acceso a ClientsUnsubscriptionController sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            $currentUserId = $user->id;

            $request->validate([
                'officeId' => 'required|integer|exists:offices,id',
                'userId' => 'required|integer|exists:users,id',
                'month' => 'nullable|integer|between:1,12',
                'year' => 'nullable|integer|min:2000',
            ]);

            $officeId = $request->query('officeId');
            $userIdToFilter = $request->query('userId');
            $month = $request->query('month');
            $year = $request->query('year');

            Log::info("Parámetros recibidos: Mes {$month}, Año {$year}, Oficina {$officeId}, Usuario {$currentUserId}");

            $hasAccess = $user->offices()->where('office_id', $officeId)->exists();
            if (!$hasAccess) {
                Log::warning('Acceso no autorizado a la oficina.', ['user_id' => $currentUserId, 'office_id' => $officeId]);
                return response()->json(['message' => 'Acceso no autorizado a esta oficina.'], 403);
            }

            $query = DB::table('monthly_affiliations AS ma')
                ->select(
                    'ma.id AS affiliationId',
                    'ma.client_id AS clientId',
                    'c.full_name AS fullName',
                    'c.identification',
                    'comp.name AS companyName',
                    'ma.company_id AS companyId',
                    DB::raw("GROUP_CONCAT(DISTINCT cp.phone_number SEPARATOR ',') AS phones"),
                    DB::raw("DATE_FORMAT(ma.date_paid_received, '%Y-%m-%d') AS datePaidReceived"),
                    DB::raw("DATE_FORMAT(ma.gov_record_completed_at, '%Y-%m-%d') AS govRegistryCompletedAt"),
                    'ma.value',
                    'eps.name AS eps',
                    'arl.name AS arl',
                    'ma.risk',
                    'ccf.name AS ccf',
                    'pf.name AS pensionFund',
                    'ma.observation',
                    'ma.paid_status AS paid',
                    DB::raw("DATE_FORMAT(ma.deleted_at, '%Y-%m-%d') AS deletedAt"),
                    'u.name AS deletedByUserName',
                    'cu.id AS unsubscriptionRecordId',
                    // CAMBIO CLAVE AQUÍ: Cambiamos el alias de 'unsubscriptionDate' a 'unsubscriptionPaidDate'
                    DB::raw("DATE_FORMAT(cu.paid_date, '%Y-%m-%d') AS unsubscriptionPaidDate"), 
                    'cu.reason AS unsubscriptionReason',
                    'cu.cost AS unsubscriptionCost',
                    'cu.observation AS unsubscriptionObservation',
                    'cu.paid_status AS unsubscriptionPaidStatus',
                    'f.id AS facturaId',
                    'f.numero_factura AS facturaNumero',
                    'f.pdf_path AS facturaPdfPath',
                    'fis.status_name AS facturaInvoiceStatus'
                )
                ->join('clients AS c', 'ma.client_id', '=', 'c.id')
                ->leftJoin('companies AS comp', 'ma.company_id', '=', 'comp.id')
                ->leftJoin('eps_list AS eps', 'ma.eps_id', '=', 'eps.id')
                ->leftJoin('arl_list AS arl', 'ma.arl_id', '=', 'arl.id')
                ->leftJoin('ccf_list AS ccf', 'ma.ccf_id', '=', 'ccf.id')
                ->leftJoin('pension_fund_list AS pf', 'ma.pension_fund_id', '=', 'pf.id')
                ->leftJoin('users AS u', 'ma.deleted_by_user_id', '=', 'u.id')
                ->leftJoin('clients_unsubscriptions AS cu', 'ma.id', '=', 'cu.affiliation_id')
                ->leftJoin('client_phones AS cp', 'c.id', '=', 'cp.client_id')
                ->leftJoin('facturas AS f', 'ma.factura_id', '=', 'f.id')
                ->leftJoin('invoice_statuses AS fis', 'f.invoice_status', '=', 'fis.status_name')
                ->where('ma.is_active', false)
                ->where('ma.office_id', $officeId)
                ->where('ma.user_id', $userIdToFilter)
                ->where('ma.paid_status', 'Pendiente'); // Considera si este filtro es siempre deseado para desafiliaciones

            if ($month) {
                $query->where('ma.month', $month);
            }
            if ($year) {
                $query->where('ma.year', $year);
            }

            $rows = $query->groupBy(
                'ma.id', 'ma.client_id', 'ma.company_id', 'ma.value', 'ma.risk', 'ma.observation', 'ma.paid_status',
                'ma.deleted_at', 'ma.month', 'ma.year', 'ma.date_paid_received', 'ma.gov_record_completed_at',
                'c.full_name', 'c.identification', 'comp.name', 'eps.name', 'arl.name', 'ccf.name', 'pf.name',
                'u.name', 'cu.id', 'cu.paid_date', 'cu.reason', 'cu.cost', 'cu.observation', 'cu.paid_status',
                'f.id', 'f.numero_factura', 'f.pdf_path', 'fis.status_name'
            )
            ->orderBy('ma.deleted_at', 'DESC')
            ->orderBy('ma.created_at', 'DESC')
            ->get();

            if ($rows->isEmpty()) {
                Log::info('No se encontraron afiliaciones inactivas.', [
                    'office_id' => $officeId, 'user_id' => $userIdToFilter, 'month' => $month, 'year' => $year
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'No hay afiliaciones inactivas para los criterios seleccionados.'
                ], 404);
            }

            $formattedRows = $rows->map(function ($row) {
                return [
                    'clientId' => (int) $row->clientId,
                    'affiliationId' => (int) $row->affiliationId,
                    'fullName' => $row->fullName,
                    'identification' => $row->identification,
                    'companyName' => $row->companyName,
                    'companyId' => (int) $row->companyId,
                    'phones' => $row->phones ? explode(',', $row->phones) : [],
                    'datePaidReceived' => $row->datePaidReceived,
                    'govRegistryCompletedAt' => $row->govRegistryCompletedAt,
                    'value' => (float) $row->value,
                    'eps' => $row->eps,
                    'arl' => $row->arl,
                    'risk' => $row->risk,
                    'ccf' => $row->ccf,
                    'pensionFund' => $row->pensionFund,
                    'observation' => $row->observation,
                    'paid' => $row->paid,
                    'deletedAt' => $row->deletedAt,
                    'deletedByUserName' => $row->deletedByUserName,
                    'unsubscriptionRecordId' => $row->unsubscriptionRecordId ? (int) $row->unsubscriptionRecordId : null,
                    // CAMBIO CLAVE AQUÍ: Mapeamos la propiedad del backend a la del frontend
                    'unsubscriptionPaidDate' => $row->unsubscriptionPaidDate, 
                    'unsubscriptionReason' => $row->unsubscriptionReason,
                    'unsubscriptionCost' => $row->unsubscriptionCost ? (float) $row->unsubscriptionCost : null,
                    'unsubscriptionObservation' => $row->unsubscriptionObservation,
                    'unsubscriptionPaidStatus' => $row->unsubscriptionPaidStatus,
                    'facturaId' => $row->facturaId ? (int) $row->facturaId : null,
                    'facturaNumero' => $row->facturaNumero,
                    'facturaPdfPath' => $row->facturaPdfPath,
                    'facturaInvoiceStatus' => $row->facturaInvoiceStatus
                ];
            });

            Log::info('Afiliaciones inactivas obtenidas exitosamente.', ['count' => $formattedRows->count(), 'office_id' => $officeId]);
            return response()->json([
                'success' => true,
                'data' => $formattedRows,
            ], 200);

        } catch (ValidationException $e) {
            Log::warning('Error de validación: ' . $e->getMessage(), ['errors' => $e->errors()]);
            return response()->json(['success' => false, 'error' => 'Parámetros inválidos.', 'details' => $e->errors()], 400);
        } catch (Exception $e) {
            Log::error('Error general: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['success' => false, 'error' => 'Error interno del servidor.', 'details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }


    /**
     * Crea un nuevo registro de desafiliación y marca la afiliación mensual como inactiva.
     *
     * @param Request $request La solicitud HTTP.
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de crear desafiliación sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            $request->validate([
                'affiliation_id'      => 'required|integer|exists:monthly_affiliations,id',
                'unsubscription_date' => 'nullable|date',
                'reason'              => 'nullable|string|max:500',
                'cost'                => 'nullable|numeric|min:0',
                'observation'         => 'nullable|string|max:500',
                // 'user_id' no es necesario en el request si siempre se usa Auth::id()
            ]);

            $affiliationId = $request->input('affiliation_id');

            // --- 1. Verificar la afiliación y su estado ---
            $monthlyAffiliation = MonthlyAffiliation::find($affiliationId);

            if (!$monthlyAffiliation) {
                Log::warning('Intento de desafiliar afiliación no encontrada.', ['affiliation_id' => $affiliationId, 'user_id' => $user->id]);
                return response()->json(['message' => 'Afiliación mensual no encontrada.'], 404);
            }

            if (!$monthlyAffiliation->is_active) {
                Log::warning('Intento de desafiliar afiliación que ya está inactiva.', ['affiliation_id' => $affiliationId, 'user_id' => $user->id]);
                return response()->json(['message' => 'Esta afiliación ya está inactiva o ha sido desafiliada previamente.'], 400);
            }

            // --- 2. Realizar la desafiliación dentro de una transacción ---
            // Esto asegura que tanto el registro de desafiliación como la actualización de la afiliación
            // sean atómicos (o ambos se hacen, o ninguno).
            DB::transaction(function () use ($request, $monthlyAffiliation, $user) {
                // Crear el registro de la desafiliación
                $unsubscriptionData = [
                    'affiliation_id'      => $monthlyAffiliation->id,
                    'unsubscription_date' => $request->input('unsubscription_date', Carbon::now()), // Usa la fecha de la solicitud o la actual
                    'reason'              => $request->input('reason'),
                    'cost'                => $request->input('cost', 0.00),
                    'user_id'             => $user->id, // El usuario autenticado es quien realiza la desafiliación
                    'observation'         => $request->input('observation'),
                ];
                $unsubscription = ClientsUnsubscription::create($unsubscriptionData);

                // Marcar la afiliación mensual como inactiva (soft delete)
                $monthlyAffiliation->is_active = false;
                $monthlyAffiliation->deleted_at = Carbon::now();
                $monthlyAffiliation->deleted_by_user_id = $user->id;
                $monthlyAffiliation->save();

                Log::info('Afiliación mensual marcada como inactiva tras desafiliación.', [
                    'affiliation_id' => $monthlyAffiliation->id,
                    'unsubscription_record_id' => $unsubscription->id,
                    'deleted_by_user_id' => $user->id
                ]);
            });

            Log::info('Desafiliación de cliente registrada exitosamente.', ['affiliation_id' => $affiliationId, 'user_id' => $user->id]);
            return response()->json(['message' => 'Desafiliación registrada exitosamente y afiliación marcada como inactiva.'], 201);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al registrar desafiliación: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['success' => false, 'error' => 'Parámetros de solicitud inválidos.', 'details' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al registrar desafiliación: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['success' => false, 'error' => 'Error interno del servidor al registrar desafiliación.', 'details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un registro de desafiliación específico.
     *
     * @param int $id El ID del registro de desafiliación.
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            // Cargar la desafiliación con sus relaciones para una vista detallada
            $unsubscription = ClientsUnsubscription::with('affiliation.client', 'user')->find($id);

            if (!$unsubscription) {
                Log::info('Registro de desafiliación no encontrado para mostrar.', ['unsubscription_id' => $id]);
                return response()->json(['message' => 'Registro de desafiliación no encontrado'], 404);
            }

            Log::info('Registro de desafiliación mostrado exitosamente.', ['unsubscription_id' => $unsubscription->id]);
            return response()->json($unsubscription, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar registro de desafiliación (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar registro de desafiliación.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualiza los detalles de un registro de desafiliación.
     *
     * @param Request $request La solicitud HTTP. Espera 'unsubscriptionId', 'reason', 'cost', 'observation' en el cuerpo.
     * @return JsonResponse
     */
    public function update(Request $request): JsonResponse
    {
        try {
            // --- 1. Autenticación ---
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de actualización de desafiliación sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            // --- 2. Validación de la Solicitud ---
            // 'unsubscriptionId' ahora es requerido en el cuerpo para este método POST/PUT.
            $request->validate([
                'unsubscriptionId' => 'required|integer|exists:clients_unsubscriptions,id',
                'reason' => 'nullable|string|max:500',
                'cost' => 'nullable|numeric|min:0',
                'observation' => 'nullable|string|max:500',
                // 'updatedByUserId' no es necesario en el request, se toma de Auth::id() si se va a registrar quien actualizó
            ]);

            // Obtener el unsubscriptionId del cuerpo de la solicitud
            $id = $request->input('unsubscriptionId');

            // --- 3. Buscar el registro de desafiliación ---
            $unsubscription = ClientsUnsubscription::find($id);

            if (!$unsubscription) {
                Log::warning('Intento de actualizar desafiliación no encontrada.', ['unsubscription_id' => $id, 'user_id' => $user->id]);
                return response()->json(['message' => 'Registro de desafiliación no encontrado.'], 404);
            }

            // --- 4. Actualizar los campos dinámicamente ---
            $updateData = [];

            if ($request->has('reason')) {
                $updateData['reason'] = $request->input('reason');
            }
            if ($request->has('cost')) {
                $updateData['cost'] = $request->input('cost');
            }
            if ($request->has('observation')) {
                $updateData['observation'] = $request->input('observation');
            }

            // Si no hay campos para actualizar, retornar un error.
            if (empty($updateData)) {
                return response()->json(['message' => 'No se proporcionaron campos para actualizar.'], 400);
            }

            $unsubscription->update($updateData);

            Log::info(
                'Detalles de desafiliación actualizados exitosamente.',
                ['unsubscription_id' => $id, 'updated_by_user_id' => $user->id, 'updated_fields' => $updateData]
            );

            return response()->json([
                'success' => true,
                'message' => 'Detalles de desafiliación actualizados exitosamente.',
                'unsubscriptionRecordId' => $unsubscription->id
            ], 200);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al actualizar desafiliación: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['success' => false, 'error' => 'Parámetros de solicitud inválidos.', 'details' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al actualizar detalles de desafiliación: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['success' => false, 'error' => 'Error interno del servidor al actualizar detalles de desafiliación.', 'details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Elimina un registro de desafiliación.
     * Nota: Esto elimina el REGISTRO de desafiliación, NO reactiva la afiliación mensual subyacente.
     * Si necesitas reactivar, esa lógica debería estar en MonthlyAffiliationController.
     *
     * @param int $id El ID del registro de desafiliación a eliminar.
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            // --- 1. Autenticación ---
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de eliminar desafiliación sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            $unsubscription = ClientsUnsubscription::find($id);

            if (!$unsubscription) {
                Log::info('Registro de desafiliación no encontrado para eliminar.', ['unsubscription_id' => $id, 'user_id' => $user->id]);
                return response()->json(['message' => 'Registro de desafiliación no encontrado'], 404);
            }

            $unsubscription->delete(); // Esto es una eliminación física de este registro de desafiliación

            Log::info('Registro de desafiliación eliminado exitosamente.', ['unsubscription_id' => $id, 'user_id' => $user->id]);
            return response()->json(['message' => 'Registro de desafiliación eliminado exitosamente'], 200);
        } catch (Exception $e) {
            Log::error('Error al eliminar registro de desafiliación (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'user_id' => Auth::id()]);
            return response()->json(
                ['success' => false, 'error' => 'Error interno del servidor al eliminar registro de desafiliación.', 'details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualiza el estado de pago y la fecha de pago de una desvinculación de cliente.
     * La fecha de pago se gestiona automáticamente por el controlador.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function updateUnsubscriptionPaidStatus(Request $request): JsonResponse
    {
        try {
            // --- 1. Autenticación ---
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de actualización de estado de pago de desvinculación sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            // --- 2. Validación de la Solicitud ---
            // CAMBIO: Eliminamos 'paid_date' de la validación, ya que el controlador la gestionará.
            $request->validate([
                'unsubscriptionId' => 'required|integer|exists:clients_unsubscriptions,id',
                'paid_status'      => 'required|string|in:Pendiente,En Proceso,Pagado', // Validar contra los estados de pago permitidos
            ]);

            $unsubscriptionId = $request->input('unsubscriptionId');
            $newPaidStatus    = $request->input('paid_status');
            // CAMBIO: Ya no necesitamos $newPaidDate del request

            // --- 3. Buscar la Desvinculación ---
            $unsubscription = ClientsUnsubscription::find($unsubscriptionId);

            if (!$unsubscription) {
                Log::warning('Desvinculación no encontrada al actualizar estado de pago.', ['unsubscription_id' => $unsubscriptionId, 'user_id' => $user->id]);
                return response()->json(['message' => 'Desvinculación no encontrada'], 404);
            }

            // --- 4. Actualizar el Estado de Pago y la Fecha ---
            $unsubscription->paid_status = $newPaidStatus;

            switch ($newPaidStatus) {
                case 'Pagado':
                    // CAMBIO: Siempre establece la fecha actual si está 'Pagado'
                    $unsubscription->paid_date = Carbon::now();
                    break;
                case 'En Proceso':
                    // CAMBIO: Siempre establece la fecha actual si está 'En Proceso'
                    $unsubscription->paid_date = Carbon::now();
                    break;
                case 'Pendiente':
                    // Si el estado es 'Pendiente', la fecha de pago debe ser nula.
                    $unsubscription->paid_date = null;
                    break;
                default:
                    // La validación ya debería atrapar estados inválidos, pero como fallback.
                    break;
            }

            $unsubscription->save(); // Guardar los cambios

            Log::info(
                'Estado de pago de desvinculación actualizado.',
                ['unsubscription_id' => $unsubscriptionId, 'new_status' => $newPaidStatus, 'new_paid_date' => $unsubscription->paid_date, 'updated_by' => $user->id]
            );

            return response()->json(['message' => 'Estado de pago de desvinculación actualizado exitosamente', 'unsubscription' => $unsubscription], 200);

        } catch (ValidationException $e) {
            Log::warning('Error de validación al actualizar estado de pago de desvinculación: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['message' => 'Error de validación', 'errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al actualizar estado de pago de desvinculación: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar estado de pago de desvinculación.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
