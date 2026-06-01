<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Illuminate\Support\Facades\Log;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException; // Asegúrate de tenerlo importado
use Tymon\JWTAuth\JWTGuard; // <-- CAMBIO/ADICIÓN: Importar el tipo JWTGuard

class AuthController extends Controller
{
    /**
     * Maneja el proceso de inicio de sesión de un usuario.
     *
     * @param Request $request La solicitud HTTP que contiene email y password.
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        try {
            // Validar los datos de entrada
            $request->validate([
                'email' => 'required|email',
                'password' => 'required|string',
            ]);

            $credentials = $request->only('email', 'password');

            // Intentar autenticar al usuario y generar un token JWT
            if (!$token = JWTAuth::attempt($credentials)) {
                Log::warning('Intento de login fallido: Credenciales inválidas para email: ' . $request->input('email'));
                return response()->json(['message' => 'Credenciales inválidas'], 401);
            }

            // Obtener el usuario autenticado
            /** @var \App\Models\User $user */
            $user = JWTAuth::user();

            // Opcional: Verificar si el usuario está activo
            if (!$user->is_active) {
                // Invalidar el token si el usuario no está activo
                JWTAuth::invalidate($token);
                Log::warning('Intento de login de usuario inactivo: ' . $user->email);
                return response()->json(['message' => 'Tu cuenta está inactiva. Por favor, contacta al administrador.'], 403);
            }

            // Consultar oficinas asociadas al usuario utilizando la relación de Eloquent
            $offices = $user->offices()->select('offices.id as office_id', 'offices.name', 'offices.representative_name', 'offices.logo_url')->get();

            // Retornar los datos del usuario, sus oficinas y el token JWT
            return response()->json([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'offices' => $offices,
                'token' => $token,
                'token_type' => 'bearer',
                'expires_in' => Auth::factory()->getTTL() * 60
            ]);

        } catch (ValidationException $e) {
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Login error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'email_attempt' => $request->input('email'),
                'ip_address' => $request->ip()
            ]);

            return response()->json([
                'message' => 'Error interno del servidor durante el inicio de sesión.',
                'error_details' => env('APP_DEBUG') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * Invalida el token JWT del usuario autenticado (cierra sesión).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        try {
            Auth::guard('api')->logout();

            Log::info('Usuario ha cerrado sesión.', ['user_id' => Auth::id()]);

            return response()->json(['message' => 'Sesión cerrada exitosamente']);
        } catch (Exception $e) {
            Log::error('Error al cerrar sesión: ' . $e->getMessage(), ['user_id' => Auth::id()]);
            return response()->json(['message' => 'Error al cerrar sesión.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null], 500);
        }
    }

    /**
     * Refresca un token JWT expirado para obtener uno nuevo.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        try {
            /** @var JWTGuard $guard */ // <-- CAMBIO/ADICIÓN: Ayuda a Intelephense a entender el tipo de retorno
            $guard = Auth::guard('api');
            $newToken = $guard->refresh();
            
            /** @var \App\Models\User $user */
            $user = $guard->user();

            // Re-obtener las oficinas si las necesitas frescas
            $offices = $user->offices()->select('offices.id as office_id', 'offices.name', 'offices.representative_name', 'offices.logo_url')->get();

            Log::info('Token JWT refrescado exitosamente.', ['user_id' => $user->id]);

            return response()->json([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'offices' => $offices,
                'token' => $newToken,
                'token_type' => 'bearer',
                'expires_in' => Auth::factory()->getTTL() * 60
            ]);
        } catch (Exception $e) {
            Log::error('Error al refrescar token: ' . $e->getMessage(), ['user_id' => Auth::id()]);
            return response()->json(['message' => 'No se pudo refrescar el token. Por favor, inicie sesión de nuevo.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null], 401);
        }
    }

    /**
     * Obtiene los datos del usuario autenticado.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function user()
    {
        try {
            /** @var \App\Models\User $user */
            $user = Auth::guard('api')->user();

            if (!$user) {
                return response()->json(['message' => 'Usuario no autenticado.'], 401);
            }

            // Cargar oficinas utilizando la relación de Eloquent
            $offices = $user->offices()->select('offices.id as office_id', 'offices.name', 'offices.representative_name', 'offices.logo_url')->get();

            Log::info('Datos de usuario obtenidos.', ['user_id' => $user->id]);

            return response()->json([
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'offices' => $offices
            ]);
        } catch (Exception $e) {
            Log::error('Error al obtener datos de usuario: ' . $e->getMessage(), ['user_id' => Auth::id()]);
            return response()->json(['message' => 'Error al obtener datos de usuario.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null], 500);
        }
    }
}
