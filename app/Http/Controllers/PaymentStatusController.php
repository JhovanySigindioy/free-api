<?php

namespace App\Http\Controllers;

use App\Models\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción
use App\Models\MonthlyAffiliation; // <-- ADICIÓN: Para verificar relaciones antes de eliminar

class PaymentStatusController extends Controller
{
    /**
     * Obtener todos los estados de pago.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $statuses = PaymentStatus::all();
            Log::info('Listado de estados de pago obtenido exitosamente.');
            return response()->json($statuses, 200);
        } catch (Exception $e) {
            Log::error('Error al listar estados de pago: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar estados de pago.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear un nuevo estado de pago.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'status_name' => 'required|string|max:20|unique:payment_statuses,status_name',
            ]);

            $status = PaymentStatus::create([
                'status_name' => $request->status_name
            ]);

            Log::info('Estado de pago creado exitosamente.', ['status_name' => $status->status_name]);
            return response()->json($status, 201);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al crear estado de pago: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear estado de pago: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear estado de pago.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un estado de pago específico.
     *
     * @param string $status_name
     * @return JsonResponse
     */
    public function show(string $status_name): JsonResponse // <-- MEJORA: Tipado de $status_name
    {
        try {
            $status = PaymentStatus::find($status_name);

            if (!$status) {
                Log::info('Estado de pago no encontrado para mostrar.', ['status_name' => $status_name]);
                return response()->json(['message' => 'Estado no encontrado'], 404);
            }

            Log::info('Estado de pago mostrado exitosamente.', ['status_name' => $status->status_name]);
            return response()->json($status, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar estado de pago (Nombre: ' . $status_name . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar estado de pago.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar un estado de pago.
     *
     * @param Request $request
     * @param string $status_name
     * @return JsonResponse
     */
    public function update(Request $request, string $status_name): JsonResponse // <-- MEJORA: Tipado de $status_name
    {
        try {
            $status = PaymentStatus::find($status_name);

            if (!$status) {
                Log::info('Estado de pago no encontrado para actualizar.', ['status_name' => $status_name]);
                return response()->json(['message' => 'Estado no encontrado'], 404);
            }

            $request->validate([
                'status_name' => 'required|string|max:20|unique:payment_statuses,status_name,' . $status_name . ',status_name',
            ]);

            $status->update(['status_name' => $request->status_name]);

            Log::info('Estado de pago actualizado exitosamente.', ['old_status_name' => $status_name, 'new_status_name' => $request->status_name]);
            return response()->json($status, 200);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al actualizar estado de pago: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar estado de pago (Nombre: ' . $status_name . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar estado de pago.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar un estado de pago.
     * Importante: Este método verifica si el estado está en uso antes de eliminarlo.
     *
     * @param string $status_name
     * @return JsonResponse
     */
    public function destroy(string $status_name): JsonResponse // <-- MEJORA: Tipado de $status_name
    {
        try {
            $status = PaymentStatus::find($status_name);

            if (!$status) {
                Log::info('Estado de pago no encontrado para eliminar.', ['status_name' => $status_name]);
                return response()->json(['message' => 'Estado no encontrado'], 404);
            }

            // --- Lógica de Negocio: Evitar eliminar si hay afiliaciones vinculadas ---
            // Verifica si existen afiliaciones mensuales que utilizan este status_name
            if (MonthlyAffiliation::where('paid_status', $status_name)->exists()) {
                Log::warning('Intento de eliminar estado de pago en uso.', ['status_name' => $status_name]);
                return response()->json(['message' => 'No se puede eliminar el estado de pago porque tiene afiliaciones mensuales asociadas.'], 409); // 409 Conflict
            }
            // -------------------------------------------------------------------------

            $status->delete(); // Eliminación física del registro

            Log::info('Estado de pago eliminado exitosamente.', ['status_name' => $status_name]);
            return response()->json(['message' => 'Estado de pago eliminado'], 200);
        } catch (Exception $e) {
            Log::error('Error al eliminar estado de pago (Nombre: ' . $status_name . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar estado de pago.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
