<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción

// Modelos necesarios para verificar relaciones antes de la "eliminación"
use App\Models\MonthlyAffiliation;
use App\Models\Factura;
use App\Models\ClientsUnsubscription;


class UserController extends Controller
{
    /**
     * Listar todos los usuarios.
     * Carga ansiosamente las oficinas asociadas a cada usuario.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            // Cargar la relación 'offices' para evitar problemas N+1 queries
            $users = User::with('offices')->get(); // <-- MEJORA: Eager loading

            Log::info('Listado de usuarios obtenido exitosamente.');
            return response()->json($users, 200);
        } catch (Exception $e) {
            Log::error('Error al listar usuarios: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar usuarios.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear un nuevo usuario.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'name'      => 'required|string|max:255',
                'email'     => 'required|email|unique:users,email',
                'password'  => 'required|string|min:8',
                'role'      => 'required|exists:user_roles,role_name', // Asegúrate de que 'user_roles' sea la tabla correcta
                'is_active' => 'boolean',
                'office_ids' => 'nullable|array', // Array de IDs de oficinas
                'office_ids.*' => 'integer|exists:offices,id', // Cada ID en el array debe existir en la tabla 'offices'
            ]);

            $user = User::create([
                'name'      => $request->name,
                'email'     => $request->email,
                'password'  => Hash::make($request->password),
                'role'      => $request->role,
                'is_active' => $request->is_active ?? true,
            ]);

            // Sincronizar las oficinas (asociar el usuario a las oficinas)
            if ($request->has('office_ids') && is_array($request->input('office_ids'))) {
                $user->offices()->sync($request->input('office_ids'));
                Log::info('Oficinas asociadas al nuevo usuario.', ['user_id' => $user->id, 'office_ids' => $request->input('office_ids')]);
            }

            Log::info('Usuario creado exitosamente.', ['user_id' => $user->id, 'email' => $user->email]);
            return response()->json($user->load('offices'), 201); // Cargar oficinas en la respuesta
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al crear usuario: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear usuario: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un usuario específico.
     * Carga ansiosamente las oficinas asociadas.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            // Cargar la relación 'offices' para una vista detallada
            $user = User::with('offices')->find($id); // <-- MEJORA: Eager loading

            if (!$user) {
                Log::info('Usuario no encontrado para mostrar.', ['user_id' => $id]);
                return response()->json(['message' => 'Usuario no encontrado'], 404);
            }

            Log::info('Usuario mostrado exitosamente.', ['user_id' => $user->id]);
            return response()->json($user, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar usuario (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar un usuario.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $user = User::find($id);

            if (!$user) {
                Log::info('Usuario no encontrado para actualizar.', ['user_id' => $id]);
                return response()->json(['message' => 'Usuario no encontrado'], 404);
            }

            $request->validate([
                'name'      => 'sometimes|required|string|max:255',
                'email'     => 'sometimes|required|email|unique:users,email,' . $id,
                'password'  => 'nullable|string|min:8',
                'role'      => 'sometimes|required|exists:user_roles,role_name',
                'is_active' => 'boolean',
                'office_ids' => 'nullable|array', // Array de IDs de oficinas
                'office_ids.*' => 'integer|exists:offices,id',
            ]);

            $updateData = [
                'name'      => $request->name ?? $user->name,
                'email'     => $request->email ?? $user->email,
                'role'      => $request->role ?? $user->role,
                'is_active' => $request->is_active ?? $user->is_active,
            ];

            if ($request->has('password') && !empty($request->password)) { // Solo actualizar si se proporciona y no está vacío
                $updateData['password'] = Hash::make($request->password);
            } else {
                $updateData['password'] = $user->password; // Mantener la contraseña existente si no se proporciona una nueva
            }

            $user->update($updateData);

            // Sincronizar las oficinas (asociar el usuario a las oficinas)
            if ($request->has('office_ids')) { // Si el campo está presente (incluso si es un array vacío para desvincular todo)
                $user->offices()->sync($request->input('office_ids'));
                Log::info('Oficinas sincronizadas para el usuario.', ['user_id' => $user->id, 'office_ids' => $request->input('office_ids')]);
            }

            Log::info('Usuario actualizado exitosamente.', ['user_id' => $user->id, 'email' => $user->email]);
            return response()->json($user->load('offices'), 200); // Cargar oficinas en la respuesta
        } catch (ValidationException $e) { // <-- MEJORA: Captura específica de ValidationException
            Log::warning('Error de validación al actualizar usuario (ID: ' . $id . '): ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar usuario (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * "Eliminar" (desactivar) un usuario.
     * Esto marca el usuario como inactivo (is_active = false) en lugar de una eliminación física.
     * Se verifica que no tenga afiliaciones mensuales activas o facturas generadas por él.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse // <-- MEJORA: Tipado de $id
    {
        try {
            $user = User::find($id);

            if (!$user) {
                Log::info('Usuario no encontrado para desactivar.', ['user_id' => $id]);
                return response()->json(['message' => 'Usuario no encontrado'], 404);
            }

            // --- Lógica de Negocio: Evitar desactivar si hay registros activos vinculados ---
            // Verifica si el usuario tiene afiliaciones mensuales activas a su nombre
            if (MonthlyAffiliation::where('user_id', $id)->where('is_active', true)->exists()) {
                Log::warning('Intento de desactivar usuario con afiliaciones mensuales activas.', ['user_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar el usuario porque tiene afiliaciones mensuales activas asociadas.'], 409); // 409 Conflict
            }

            // Verifica si el usuario ha generado facturas (que no estén anuladas o reemplazadas)
            if (Factura::where('user_id', $id)->whereIn('invoice_status', ['emitida'])->exists()) { // Solo facturas "activas"
                Log::warning('Intento de desactivar usuario con facturas emitidas asociadas.', ['user_id' => $id]);
                return response()->json(['message' => 'No se puede desactivar el usuario porque ha generado facturas emitidas asociadas.'], 409); // 409 Conflict
            }

            // Podrías añadir más comprobaciones si el usuario tiene otros registros críticos asociados
            // por ejemplo, si ha realizado desafiliaciones
            // if (ClientsUnsubscription::where('user_id', $id)->exists()) { ... }

            // Marcar el usuario como inactivo (eliminación lógica)
            $user->update(['is_active' => false]); // <-- CAMBIO/MEJORA: Desactivar en lugar de eliminar físicamente
            // También se podría desvincular de todas las oficinas si la lógica de negocio lo permite:
            // $user->offices()->detach();

            Log::info('Usuario desactivado exitosamente.', ['user_id' => $user->id]);
            return response()->json(['message' => 'Usuario desactivado'], 200);
        } catch (Exception $e) {
            Log::error('Error al desactivar usuario (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al desactivar usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
