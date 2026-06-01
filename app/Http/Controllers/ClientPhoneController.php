<?php

namespace App\Http\Controllers;

use App\Models\ClientPhone;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción

class ClientPhoneController extends Controller
{
    /**
     * Listar todos los números de teléfono de clientes.
     * Podría incluir filtros por client_id o paginación.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            // Se puede cargar la relación con el cliente si se necesita en la respuesta
            $clientPhones = ClientPhone::with('client')->get(); // <-- MEJORA: Eager loading

            Log::info('Listado de teléfonos de clientes obtenido exitosamente.');
            return response()->json($clientPhones, 200);
        } catch (Exception $e) {
            Log::error('Error al listar teléfonos de clientes: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar teléfonos de clientes.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear un nuevo número de teléfono para un cliente.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'client_id'    => 'required|integer|exists:clients,id', // <-- MEJORA: Añadir integer
                'phone_number' => 'required|string|max:20|unique:client_phones,phone_number,NULL,id,client_id,' . $request->client_id
            ]);

            $phone = ClientPhone::create($request->all());

            Log::info('Teléfono de cliente creado exitosamente.', ['phone_id' => $phone->id, 'client_id' => $phone->client_id, 'phone_number' => $phone->phone_number]);
            return response()->json($phone, 201);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al crear teléfono de cliente: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear teléfono de cliente: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear teléfono de cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un número de teléfono específico.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $phone = ClientPhone::with('client')->find($id); // <-- MEJORA: Eager loading

            if (!$phone) {
                Log::info('Teléfono de cliente no encontrado para mostrar.', ['phone_id' => $id]);
                return response()->json(['message' => 'Teléfono no encontrado'], 404);
            }

            Log::info('Teléfono de cliente mostrado exitosamente.', ['phone_id' => $phone->id]);
            return response()->json($phone, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar teléfono de cliente (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar teléfono de cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar un número de teléfono.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $phone = ClientPhone::find($id);

            if (!$phone) {
                Log::info('Teléfono de cliente no encontrado para actualizar.', ['phone_id' => $id]);
                return response()->json(['message' => 'Teléfono no encontrado'], 404);
            }

            $request->validate([
                'client_id'    => 'sometimes|required|integer|exists:clients,id', // <-- MEJORA: Añadir integer
                'phone_number' => 'required|string|max:20|unique:client_phones,phone_number,' . $id . ',id,client_id,' . ($request->client_id ?? $phone->client_id)
            ]);

            $phone->update($request->all());

            Log::info('Teléfono de cliente actualizado exitosamente.', ['phone_id' => $phone->id, 'client_id' => $phone->client_id, 'phone_number' => $phone->phone_number]);
            return response()->json($phone, 200);
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al actualizar teléfono de cliente (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar teléfono de cliente (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar teléfono de cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar un número de teléfono.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $phone = ClientPhone::find($id);

            if (!$phone) {
                Log::info('Teléfono de cliente no encontrado para eliminar.', ['phone_id' => $id]);
                return response()->json(['message' => 'Teléfono no encontrado'], 404);
            }

            $phone->delete();

            Log::info('Teléfono de cliente eliminado exitosamente.', ['phone_id' => $id]);
            return response()->json(['message' => 'Teléfono eliminado'], 200);
        } catch (Exception $e) {
            Log::error('Error al eliminar teléfono de cliente (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar teléfono de cliente.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
