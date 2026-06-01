<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción

class ClientController extends Controller
{
    /**
     * Listar todos los clientes.
     * Opcionalmente, se podrían añadir filtros y paginación aquí.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            // Se cargan las relaciones para evitar problemas N+1 si se accede a ellas en la respuesta.
            // Para grandes cantidades de clientes, considera la paginación y permitir la carga ansiosa opcional (via query params)
            $clients = Client::with('company', 'phones')->get(); // <-- MEJORA: Eager loading de relaciones

            Log::info('Listado de clientes obtenido exitosamente.');
            return response()->json($clients, 200);
        } catch (Exception $e) {
            Log::error('Error al listar clientes: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar clientes.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear un nuevo cliente.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'full_name'      => 'required|string|max:100',
                'identification' => 'required|string|max:50|unique:clients',
                'company_id'     => 'required|integer|exists:companies,id', // <-- Mejorado: integer para IDs
                'email'          => 'nullable|email|max:255',
                'address'        => 'nullable|string|max:255',
                'is_active'      => 'boolean'
            ]);

            $client = Client::create($request->all());

            Log::info('Cliente creado exitosamente.', ['client_id' => $client->id, 'full_name' => $client->full_name]);
            return response()->json($client, 201);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al crear cliente: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear cliente: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un cliente específico.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            // Cargar todas las relaciones relevantes para una vista detallada del cliente
            $client = Client::with(['company', 'phones', 'affiliations', 'facturas'])->find($id); // <-- MEJORA: Eager loading

            if (!$client) {
                Log::info('Cliente no encontrado para mostrar.', ['client_id' => $id]);
                return response()->json(['message' => 'Cliente no encontrado'], 404);
            }

            Log::info('Cliente mostrado exitosamente.', ['client_id' => $client->id]);
            return response()->json($client, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar cliente (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar un cliente.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $client = Client::find($id);

            if (!$client) {
                Log::info('Cliente no encontrado para actualizar.', ['client_id' => $id]);
                return response()->json(['message' => 'Cliente no encontrado'], 404);
            }

            $request->validate([
                'full_name'      => 'sometimes|required|string|max:100',
                'identification' => 'sometimes|required|string|max:50|unique:clients,identification,' . $id,
                'company_id'     => 'sometimes|required|integer|exists:companies,id', // <-- Mejorado: integer para IDs
                'email'          => 'nullable|email|max:255',
                'address'        => 'nullable|string|max:255',
                'is_active'      => 'boolean'
            ]);

            $client->update($request->all());

            Log::info('Cliente actualizado exitosamente.', ['client_id' => $client->id, 'full_name' => $client->full_name]);
            return response()->json($client, 200);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al actualizar cliente (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar cliente (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar (desactivar) un cliente.
     * En tu esquema, 'is_active' se usa para la eliminación lógica.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $client = Client::find($id);

            if (!$client) {
                Log::info('Cliente no encontrado para desactivar.', ['client_id' => $id]);
                return response()->json(['message' => 'Cliente no encontrado'], 404);
            }

            // Comprobar si hay afiliaciones activas o facturas vinculadas que impidan la desactivación
            // NOTA: La lógica de negocio para la eliminación/desactivación debe ser clara.
            // Si una afiliación activa impide desactivar al cliente:
            if ($client->affiliations()->where('is_active', true)->exists()) {
                Log::warning('Intento de desactivar cliente con afiliaciones activas.', ['client_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar el cliente porque tiene afiliaciones mensuales activas.'], 409); // 409 Conflict
            }
            // También podrías considerar si la existencia de cualquier factura vinculada (no anulada/reemplazada) impide la desactivación:
            // if ($client->facturas()->where('invoice_status', 'emitida')->exists()) {
            //     Log::warning('Intento de desactivar cliente con facturas emitidas activas.', ['client_id' => $id]);
            //     return response()->json(['message' => 'No se puede desactivar el cliente porque tiene facturas emitidas activas.'], 409);
            // }

            // Marcar el cliente como inactivo
            $client->update(['is_active' => false]); // <-- CAMBIO/MEJORA: Desactivar en lugar de eliminar físicamente

            Log::info('Cliente desactivado exitosamente.', ['client_id' => $client->id]);
            return response()->json(['message' => 'Cliente desactivado'], 200);
        } catch (Exception $e) {
            Log::error('Error al desactivar cliente (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al desactivar cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
