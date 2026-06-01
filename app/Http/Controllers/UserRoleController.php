<?php

namespace App\Http\Controllers;

use App\Models\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // <-- ADICIÓN: Para tipado de retorno
use Illuminate\Validation\ValidationException; // <-- ADICIÓN: Para manejar errores de validación
use Illuminate\Support\Facades\Log; // <-- ADICIÓN: Para el registro de errores
use Exception; // <-- ADICIÓN: Para capturar cualquier tipo de excepción
use App\Models\User; // <-- ADICIÓN: Para verificar relaciones con usuarios antes de eliminar

class UserRoleController extends Controller
{
    /**
     * Obtener todos los roles de usuario.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        try {
            $roles = UserRole::all();
            Log::info('Listado de roles de usuario obtenido exitosamente.');
            return response()->json($roles, 200);
        } catch (Exception $e) {
            Log::error('Error al listar roles de usuario: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al listar roles de usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Crear un nuevo rol de usuario.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'role_name' => 'required|string|max:20|unique:user_roles,role_name',
            ]);

            $role = UserRole::create([
                'role_name' => $request->role_name
            ]);

            Log::info('Rol de usuario creado exitosamente.', ['role_name' => $role->role_name]);
            return response()->json($role, 201);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al crear rol de usuario: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al crear rol de usuario: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al crear rol de usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Mostrar un rol de usuario específico.
     *
     * @param string $role_name
     * @return JsonResponse
     */
    public function show(string $role_name): JsonResponse // <-- MEJORA: Tipado de $role_name
    {
        try {
            $role = UserRole::find($role_name);

            if (!$role) {
                Log::info('Rol de usuario no encontrado para mostrar.', ['role_name' => $role_name]);
                return response()->json(['message' => 'Rol no encontrado'], 404);
            }

            Log::info('Rol de usuario mostrado exitosamente.', ['role_name' => $role->role_name]);
            return response()->json($role, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar rol de usuario (Nombre: ' . $role_name . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al mostrar rol de usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Actualizar un rol de usuario (opcional, no siempre se necesita).
     *
     * @param Request $request
     * @param string $role_name
     * @return JsonResponse
     */
    public function update(Request $request, string $role_name): JsonResponse // <-- MEJORA: Tipado de $role_name
    {
        try {
            $role = UserRole::find($role_name);

            if (!$role) {
                Log::info('Rol de usuario no encontrado para actualizar.', ['role_name' => $role_name]);
                return response()->json(['message' => 'Rol no encontrado'], 404);
            }

            $request->validate([
                'role_name' => 'required|string|max:20|unique:user_roles,role_name,' . $role_name . ',role_name',
            ]);

            $role->update(['role_name' => $request->role_name]);

            Log::info('Rol de usuario actualizado exitosamente.', ['old_role_name' => $role_name, 'new_role_name' => $request->role_name]);
            return response()->json($role, 200);
        } catch (ValidationException $e) {
            Log::warning('Error de validación al actualizar rol de usuario: ' . $e->getMessage(), ['errors' => $e->errors(), 'request_data' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al actualizar rol de usuario (Nombre: ' . $role_name . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'request_data' => $request->all()]);
            return response()->json(
                ['message' => 'Error interno del servidor al actualizar rol de usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Eliminar un rol de usuario.
     * Importante: Este método verifica si el rol está en uso por algún usuario antes de eliminarlo.
     *
     * @param string $role_name
     * @return JsonResponse
     */
    public function destroy(string $role_name): JsonResponse // <-- MEJORA: Tipado de $role_name
    {
        try {
            $role = UserRole::find($role_name);

            if (!$role) {
                Log::info('Rol de usuario no encontrado para eliminar.', ['role_name' => $role_name]);
                return response()->json(['message' => 'Rol no encontrado'], 404);
            }

            // --- Lógica de Negocio: Evitar eliminar si hay usuarios con este rol ---
            // Asumiendo que el modelo User tiene una columna 'role' que guarda el 'role_name'
            if (User::where('role', $role_name)->exists()) {
                Log::warning('Intento de eliminar rol de usuario en uso.', ['role_name' => $role_name]);
                return response()->json(['message' => 'No se puede eliminar el rol porque hay usuarios asociados a este rol.'], 409); // 409 Conflict
            }
            // -------------------------------------------------------------------------

            $role->delete(); // Eliminación física del registro

            Log::info('Rol de usuario eliminado exitosamente.', ['role_name' => $role_name]);
            return response()->json(['message' => 'Rol eliminado'], 200);
        } catch (Exception $e) {
            Log::error('Error al eliminar rol de usuario (Nombre: ' . $role_name . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString()]);
            return response()->json(
                ['message' => 'Error interno del servidor al eliminar rol de usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
