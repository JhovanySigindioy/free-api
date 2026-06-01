<?php

namespace App\Http\Controllers;

use App\Models\Eps; // Importar el modelo Eps
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // Importar para tipado de retorno
use Exception; // Importar para capturar excepciones
use Illuminate\Support\Facades\Log; // Importar para el registro de errores
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Importar ValidationException

class EpsController extends Controller
{
    /**
     * Listar todas las EPS.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $epsList = Eps::all(); // Recupera todos los registros de EPS
            Log::info('Listado de EPS obtenido exitosamente.');
            return response()->json($epsList, 200);
        } catch (Exception $e) {
            Log::error('Error al listar EPSs: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar EPSs.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear una nueva EPS.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:100|unique:eps_list,name' // Validar contra la tabla eps_list
            ]);

            $eps = Eps::create($request->all());

            Log::info('EPS creada exitosamente.', ['eps_id' => $eps->id, 'eps_name' => $eps->name]);
            return response()->json($eps, 201);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            Log::warning('Error de validación al crear EPS: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear EPS: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear EPS.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar una EPS específica.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            $eps = Eps::find($id);

            if (!$eps) {
                Log::info('EPS no encontrada para mostrar.', ['eps_id' => $id]);
                return response()->json(['message' => 'EPS no encontrada'], 404);
            }

            Log::info('EPS mostrada exitosamente.', ['eps_id' => $eps->id]);
            return response()->json($eps, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar EPS (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar EPS.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar una EPS.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $eps = Eps::find($id);

            if (!$eps) {
                Log::info('EPS no encontrada para actualizar.', ['eps_id' => $id]);
                return response()->json(['message' => 'EPS no encontrada'], 404);
            }

            $request->validate([
                'name' => 'required|string|max:100|unique:eps_list,name,' . $id // Validar contra la tabla eps_list
            ]);

            $eps->update($request->all());

            Log::info('EPS actualizada exitosamente.', ['eps_id' => $eps->id, 'eps_name' => $eps->name]);
            return response()->json($eps, 200);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            Log::warning('Error de validación al actualizar EPS (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar EPS (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar EPS.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar una EPS.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $eps = Eps::find($id);

            if (!$eps) {
                Log::info('EPS no encontrada para eliminar.', ['eps_id' => $id]);
                return response()->json(['message' => 'EPS no encontrada'], 404);
            }

            // Opcional: Considerar si hay afiliaciones vinculadas y si se debe permitir eliminar
            // Si hay afiliaciones vinculadas (monthly_affiliations.eps_id), MySQL/FK lo restringirá por defecto
            // a menos que onDelete sea SET NULL o CASCADE.
            // Si la regla de negocio es no eliminar EPSs con afiliaciones, puedes añadir una verificación aquí:
            // if ($eps->affiliations()->exists()) {
            //     Log::warning('Intento de eliminar EPS con afiliaciones asociadas.', ['eps_id' => $id]);
            //     return response()->json(['message' => 'No se puede eliminar la EPS porque tiene afiliaciones asociadas.'], 409); // 409 Conflict
            // }

            $eps->delete();

            Log::info('EPS eliminada exitosamente.', ['eps_id' => $id]);
            return response()->json(['message' => 'EPS eliminada'], 200);
        } catch (Exception $e) {
            // Capturará ConstraintViolationException si hay FKs referenciando esta EPS y la FK no tiene onDelete CASCADE/SET NULL
            Log::error('Error al eliminar EPS (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar EPS.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
