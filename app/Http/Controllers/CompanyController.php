<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción

class CompanyController extends Controller
{
    /**
     * Listar todas las empresas.
     * Se cargan clientes y afiliaciones para evitar problemas N+1 si son accedidos.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            // Cargar relaciones para evitar problemas N+1 queries si se accede a clientes o afiliaciones.
            $companies = Company::with('clients', 'affiliations')->get(); // <-- MEJORA: Eager loading

            Log::info('Listado de empresas obtenido exitosamente.');
            return response()->json($companies, 200);
        } catch (Exception $e) {
            Log::error('Error al listar empresas: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar empresas.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear nueva empresa.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name' => 'required|string|max:255|unique:companies,name',
                'nit' => 'nullable|string|max:20|unique:companies,nit',
                'address' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email|unique:companies,email',
                'is_active' => 'boolean'
            ]);

            $company = Company::create($request->all());

            Log::info('Empresa creada exitosamente.', ['company_id' => $company->id, 'company_name' => $company->name]);
            return response()->json($company, 201);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al crear empresa: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear empresa: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear empresa.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar una empresa específica.
     * Se cargan clientes y afiliaciones relacionados.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            // Cargar todas las relaciones relevantes para una vista detallada de la empresa
            $company = Company::with(['clients', 'affiliations'])->find($id); // <-- MEJORA: Eager loading

            if (!$company) {
                Log::info('Empresa no encontrada para mostrar.', ['company_id' => $id]);
                return response()->json(['message' => 'Empresa no encontrada'], 404);
            }

            Log::info('Empresa mostrada exitosamente.', ['company_id' => $company->id]);
            return response()->json($company, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar empresa (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar empresa.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar una empresa.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $company = Company::find($id);

            if (!$company) {
                Log::info('Empresa no encontrada para actualizar.', ['company_id' => $id]);
                return response()->json(['message' => 'Empresa no encontrada'], 404);
            }

            $request->validate([
                'name' => 'sometimes|required|string|max:255|unique:companies,name,' . $id,
                'nit' => 'nullable|string|max:20|unique:companies,nit,' . $id,
                'address' => 'nullable|string|max:255',
                'phone' => 'nullable|string|max:20',
                'email' => 'nullable|email|unique:companies,email,' . $id,
                'is_active' => 'boolean'
            ]);

            $company->update($request->all());

            Log::info('Empresa actualizada exitosamente.', ['company_id' => $company->id, 'company_name' => $company->name]);
            return response()->json($company, 200);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al actualizar empresa (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar empresa (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar empresa.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * "Eliminar" (desactivar) una empresa.
     * Se actualiza 'is_active' a false en lugar de una eliminación física.
     * Se verifica que no tenga clientes o afiliaciones activas.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $company = Company::find($id);

            if (!$company) {
                Log::info('Empresa no encontrada para desactivar.', ['company_id' => $id]);
                return response()->json(['message' => 'Empresa no encontrada'], 404);
            }

            // --- Lógica de Negocio: Evitar desactivar si hay clientes o afiliaciones activas ---
            if ($company->clients()->where('is_active', true)->exists()) {
                Log::warning('Intento de desactivar empresa con clientes activos.', ['company_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar la empresa porque tiene clientes activos asociados.'], 409); // 409 Conflict
            }

            if ($company->affiliations()->where('is_active', true)->exists()) {
                Log::warning('Intento de desactivar empresa con afiliaciones mensuales activas.', ['company_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar la empresa porque tiene afiliaciones mensuales activas asociadas.'], 409); // 409 Conflict
            }
            // -----------------------------------------------------------------------------------

            // Marcar la empresa como inactiva (eliminación lógica)
            $company->update(['is_active' => false]); // <-- CAMBIO/MEJORA: Desactivar en lugar de eliminar físicamente

            Log::info('Empresa desactivada exitosamente.', ['company_id' => $company->id]);
            return response()->json(['message' => 'Empresa desactivada'], 200);
        } catch (Exception $e) {
            Log::error('Error al desactivar empresa (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al desactivar empresa.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
