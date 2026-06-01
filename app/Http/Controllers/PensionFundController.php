<?php

namespace App\Http\Controllers;

use App\Models\PensionFund; // Importar el modelo PensionFund
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Exception; // Importar para capturar excepciones
use Illuminate\Support\Facades\Log; // Importar para el registro de errores
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use App\Models\MonthlyAffiliation; // <-- ADICIÓN: Para verificar relaciones antes de eliminar

class PensionFundController extends Controller
{
    /**
     * Listar todos los fondos de pensiones.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $funds = PensionFund::all(); // Recupera todos los registros de fondos de pensiones
            Log::info('Listado de fondos de pensiones obtenido exitosamente.');
            return response()->json($funds, 200);
        } catch (Exception $e) {
            Log::error('Error al listar fondos de pensiones: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar fondos de pensiones.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear un nuevo fondo de pensiones.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:100|unique:pension_fund_list,name' // Validar contra la tabla pension_fund_list
            ]);

            $fund = PensionFund::create($request->all());

            Log::info('Fondo de pensiones creado exitosamente.', ['fund_id' => $fund->id, 'fund_name' => $fund->name]);
            return response()->json($fund, 201);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            Log::warning('Error de validación al crear fondo de pensiones: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear fondo de pensiones: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear fondo de pensiones.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un fondo de pensiones específico.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $fund = PensionFund::find($id);

            if (!$fund) {
                Log::info('Fondo de pensiones no encontrado para mostrar.', ['fund_id' => $id]);
                return response()->json(['message' => 'Fondo de pensiones no encontrado'], 404);
            }

            Log::info('Fondo de pensiones mostrado exitosamente.', ['fund_id' => $fund->id]);
            return response()->json($fund, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar fondo de pensiones (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar fondo de pensiones.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar fondo de pensiones.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $fund = PensionFund::find($id);

            if (!$fund) {
                Log::info('Fondo de pensiones no encontrado para actualizar.', ['fund_id' => $id]);
                return response()->json(['message' => 'Fondo de pensiones no encontrado'], 404);
            }

            $request->validate([
                'name' => 'required|string|max:100|unique:pension_fund_list,name,' . $id // Validar contra la tabla pension_fund_list
            ]);

            $fund->update($request->all());

            Log::info('Fondo de pensiones actualizado exitosamente.', ['fund_id' => $fund->id, 'fund_name' => $fund->name]);
            return response()->json($fund, 200);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            Log::warning('Error de validación al actualizar fondo de pensiones (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar fondo de pensiones (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar fondo de pensiones.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar un fondo de pensiones.
     * Importante: Este método verifica si el fondo está en uso antes de eliminarlo.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $fund = PensionFund::find($id);

            if (!$fund) {
                Log::info('Fondo de pensiones no encontrado para eliminar.', ['fund_id' => $id]);
                return response()->json(['message' => 'Fondo de pensiones no encontrado'], 404);
            }

            // --- Lógica de Negocio: Evitar eliminar si hay afiliaciones vinculadas ---
            // Verifica si existen afiliaciones mensuales que utilizan este fondo de pensiones
            if (MonthlyAffiliation::where('pension_fund_id', $id)->exists()) {
                Log::warning('Intento de eliminar fondo de pensiones en uso.', ['fund_id' => $id]);
                return response()->json(['message' => 'No se puede eliminar el fondo de pensiones porque tiene afiliaciones mensuales asociadas.'], 409); // 409 Conflict
            }
            // -------------------------------------------------------------------------

            $fund->delete(); // Eliminación física del registro

            Log::info('Fondo de pensiones eliminado exitosamente.', ['fund_id' => $id]);
            return response()->json(['message' => 'Fondo de pensiones eliminado'], 200);
        } catch (Exception $e) {
            Log::error('Error al eliminar fondo de pensiones (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar fondo de pensiones.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
