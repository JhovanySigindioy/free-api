<?php

namespace App\Http\Controllers;

use App\Models\Ccf; // Importar el modelo Ccf
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // Importar para tipado de retorno
use Exception; // Importar para capturar excepciones
use Illuminate\Support\Facades\Log; // Importar para el registro de errores
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Importar ValidationException

class CcfController extends Controller
{
    /**
     * Listar todas las CCF.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $ccfs = Ccf::all(); // Recupera todos los registros de CCF
            return response()->json($ccfs, 200);
        } catch (Exception $e) {
            Log::error('Error al listar CCFs: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar CCFs.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear una nueva CCF.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:100|unique:ccf_list,name' // Validar contra la tabla ccf_list
            ]);

            $ccf = Ccf::create($request->all());

            return response()->json($ccf, 201);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear CCF: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear CCF.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar una CCF específica.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            $ccf = Ccf::find($id);

            if (!$ccf) {
                return response()->json(['message' => 'CCF no encontrada'], 404);
            }

            return response()->json($ccf, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar CCF (ID: ' . $id . '): ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar CCF.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar una CCF.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $ccf = Ccf::find($id);

            if (!$ccf) {
                return response()->json(['message' => 'CCF no encontrada'], 404);
            }

            $request->validate([
                'name' => 'required|string|max:100|unique:ccf_list,name,' . $id // Validar contra la tabla ccf_list
            ]);

            $ccf->update($request->all());

            return response()->json($ccf, 200);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar CCF (ID: ' . $id . '): ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar CCF.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar una CCF.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $ccf = Ccf::find($id);

            if (!$ccf) {
                return response()->json(['message' => 'CCF no encontrada'], 404);
            }

            // Opcional: Considerar si hay afiliaciones vinculadas y si se debe permitir eliminar
            // Si hay afiliaciones vinculadas (monthly_affiliations.ccf_id), MySQL/FK lo restringirá por defecto
            // a menos que onDelete sea SET NULL o CASCADE.
            // Si la regla de negocio es no eliminar CCFs con afiliaciones, puedes añadir una verificación aquí:
            // if ($ccf->affiliations()->exists()) {
            //     return response()->json(['message' => 'No se puede eliminar la CCF porque tiene afiliaciones asociadas.'], 409); // 409 Conflict
            // }

            $ccf->delete();

            return response()->json(['message' => 'CCF eliminada'], 200);
        } catch (Exception $e) {
            // Capturará ConstraintViolationException si hay FKs referenciando esta CCF y la FK no tiene onDelete CASCADE/SET NULL
            Log::error('Error al eliminar CCF (ID: ' . $id . '): ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar CCF.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
