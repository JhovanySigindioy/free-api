<?php

namespace App\Http\Controllers;

use App\Models\Arl; // Importar el modelo Arl
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // Importar para tipado de retorno
use Exception; // Importar para capturar excepciones
use Illuminate\Support\Facades\Log; // Importar para el registro de errores
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Importar ValidationException

class ArlController extends Controller
{
    /**
     * Listar todas las ARL.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $arls = Arl::all(); // Recupera todos los registros de ARL
            return response()->json($arls, 200);
        } catch (Exception $e) {
            Log::error('Error al listar ARLs: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar ARLs.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear una nueva ARL.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:100|unique:arl_list,name' // Validar contra la tabla arl_list
            ]);

            $arl = Arl::create($request->all());

            return response()->json($arl, 201);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear ARL: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear ARL.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar una ARL específica.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            $arl = Arl::find($id);

            if (!$arl) {
                return response()->json(['message' => 'ARL no encontrada'], 404);
            }

            return response()->json($arl, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar ARL (ID: ' . $id . '): ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar ARL.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar una ARL.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $arl = Arl::find($id);

            if (!$arl) {
                return response()->json(['message' => 'ARL no encontrada'], 404);
            }

            $request->validate([
                'name' => 'required|string|max:100|unique:arl_list,name,' . $id // Validar contra la tabla arl_list
            ]);

            $arl->update($request->all());

            return response()->json($arl, 200);
        } catch (ValidationException $e) { // <-- CAMBIO: Capturar ValidationException
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar ARL (ID: ' . $id . '): ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar ARL.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar una ARL.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $arl = Arl::find($id);

            if (!$arl) {
                return response()->json(['message' => 'ARL no encontrada'], 404);
            }

            // Opcional: Considerar si hay afiliaciones vinculadas y si se debe permitir eliminar
            // Si hay afiliaciones vinculadas (monthly_affiliations.arl_id), MySQL/FK lo restringirá por defecto
            // a menos que onDelete sea SET NULL o CASCADE.
            // Si la regla de negocio es no eliminar ARLs con afiliaciones, puedes añadir una verificación aquí:
            // if ($arl->affiliations()->exists()) {
            //     return response()->json(['message' => 'No se puede eliminar la ARL porque tiene afiliaciones asociadas.'], 409); // 409 Conflict
            // }

            $arl->delete();

            return response()->json(['message' => 'ARL eliminada'], 200);
        } catch (Exception $e) {
            // Capturará ConstraintViolationException si hay FKs referenciando esta ARL y la FK no tiene onDelete CASCADE/SET NULL
            Log::error('Error al eliminar ARL (ID: ' . $id . '): ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar ARL.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
