<?php

namespace App\Http\Controllers;

use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción

class OfficeController extends Controller
{
    /**
     * Listar todas las oficinas.
     * Carga ansiosamente las relaciones de usuarios y afiliaciones para evitar N+1 queries.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            // Cargar relaciones para evitar problemas N+1 si se acceden a ellas en la respuesta
            $offices = Office::with(['users', 'monthlyAffiliations'])->get(); // <-- MEJORA: Eager loading

            Log::info('Listado de oficinas obtenido exitosamente.');
            return response()->json($offices, 200);
        } catch (Exception $e) {
            Log::error('Error al listar oficinas: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar oficinas.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear nueva oficina.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:100|unique:offices,name', // <-- MEJORA: Añadida regla unique
                'representative_name' => 'required|string|max:100',
                'logo_url' => 'nullable|string|max:255', // <-- MEJORA: Añadido max length
                'is_active' => 'boolean'
            ]);

            $office = Office::create($request->all());

            Log::info('Oficina creada exitosamente.', ['office_id' => $office->id, 'office_name' => $office->name]);
            return response()->json($office, 201);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al crear oficina: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear oficina: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear oficina.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar una oficina específica.
     * Carga ansiosamente las relaciones de usuarios y afiliaciones.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            // Cargar relaciones para una vista detallada de la oficina
            $office = Office::with(['users', 'monthlyAffiliations'])->find($id); // <-- MEJORA: Eager loading

            if (!$office) {
                Log::info('Oficina no encontrada para mostrar.', ['office_id' => $id]);
                return response()->json(['message' => 'Oficina no encontrada'], 404);
            }

            Log::info('Oficina mostrada exitosamente.', ['office_id' => $office->id]);
            return response()->json($office, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar oficina (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar oficina.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar una oficina.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $office = Office::find($id);

            if (!$office) {
                Log::info('Oficina no encontrada para actualizar.', ['office_id' => $id]);
                return response()->json(['message' => 'Oficina no encontrada'], 404);
            }

            $request->validate([
                'name' => 'required|string|max:100|unique:offices,name,' . $id, // <-- MEJORA: Rule unique para update
                'representative_name' => 'required|string|max:100',
                'logo_url' => 'nullable|string|max:255', // <-- MEJORA: Añadido max length
                'is_active' => 'boolean'
            ]);

            $office->update($request->all());

            Log::info('Oficina actualizada exitosamente.', ['office_id' => $office->id, 'office_name' => $office->name]);
            return response()->json($office, 200);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al actualizar oficina (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar oficina (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar oficina.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * "Eliminar" (desactivar) una oficina.
     * Esto marca la oficina como inactiva (is_active = false) en lugar de una eliminación física.
     * Se añaden validaciones para evitar la desactivación si hay usuarios o afiliaciones activas vinculadas.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $office = Office::find($id);

            if (!$office) {
                Log::info('Oficina no encontrada para desactivar.', ['office_id' => $id]);
                return response()->json(['message' => 'Oficina no encontrada'], 404);
            }

            // --- Lógica de Negocio: Evitar desactivar si hay usuarios o afiliaciones activas ---
            if ($office->users()->where('is_active', true)->exists()) { // Asumiendo relación 'users' y campo 'is_active' en User
                Log::warning('Intento de desactivar oficina con usuarios activos vinculados.', ['office_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar la oficina porque tiene usuarios activos asociados.'], 409); // 409 Conflict
            }

            if ($office->monthlyAffiliations()->where('is_active', true)->exists()) { // Asumiendo relación 'monthlyAffiliations' y campo 'is_active' en MonthlyAffiliation
                Log::warning('Intento de desactivar oficina con afiliaciones mensuales activas vinculadas.', ['office_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar la oficina porque tiene afiliaciones mensuales activas asociadas.'], 409); // 409 Conflict
            }
            // -----------------------------------------------------------------------------------

            // Marcar la oficina como inactiva (eliminación lógica)
            $office->update(['is_active' => false]); // <-- CAMBIO/MEJORA: Desactivar en lugar de eliminar físicamente

            Log::info('Oficina desactivada exitosamente.', ['office_id' => $office->id]);
            return response()->json(['message' => 'Oficina desactivada'], 200);
        } catch (Exception $e) {
            Log::error('Error al desactivar oficina (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al desactivar oficina.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
