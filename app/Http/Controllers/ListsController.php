<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse; // Para tipar la respuesta como JSON
use Exception; // Para capturar excepciones
use Illuminate\Support\Facades\Log; // Para el registro de errores

use App\Models\{ // Importa todos los modelos que usarás para las listas
    Eps,
    Arl,
    Ccf,
    PensionFund,
    Company,
    PaymentMethod // Importamos el modelo PaymentMethod, ya revisado en tus modelos
};

class ListsController extends Controller // Tu controlador para las listas
{
    /**
     * Obtiene y retorna todas las listas de catálogo (EPS, ARL, CCF, Fondos de Pensión, Empresas, Métodos de Pago).
     *
     * @param Request $request La solicitud HTTP entrante (no usada directamente en este GET, pero buena práctica).
     * @return JsonResponse Retorna una respuesta JSON con las listas o un mensaje de error.
     */
    public function getCatalogLists(Request $request): JsonResponse
    {
        try {
            // Obtenemos los datos de cada tabla usando los modelos de Eloquent.
            // Asegúrate de que tus modelos (Eps, Arl, Ccf, PensionFund) tienen
            // 'protected $table = "nombre_de_la_tabla_real";' definido correctamente
            // para que Eloquent sepa dónde buscar 'eps_list', 'arl_list', etc.
            // El modelo Company funciona por convención.
            $eps = Eps::orderBy('name')->get(['id', 'name']);
            $arl = Arl::orderBy('name')->get(['id', 'name']);
            $ccf = Ccf::orderBy('name')->get(['id', 'name']);
            $pensionFunds = PensionFund::orderBy('name')->get(['id', 'name']);
            $companies = Company::orderBy('name')->get(['id', 'name']);

            // Obtenemos los métodos de pago desde el modelo PaymentMethod.
            // Se filtra por 'is_active = true' para obtener solo los métodos de pago activos.
            $paymentMethods = PaymentMethod::orderBy('name')->where('is_active', true)->get(['id', 'name']);

            // Construimos el array de respuesta con las claves esperadas por tu frontend.
            $response = [
                'eps' => $eps,
                'arl' => $arl,
                'ccf' => $ccf,
                'pensionFunds' => $pensionFunds,
                'companies' => $companies,
                'paymentMethods' => $paymentMethods, // Incluimos los métodos de pago
            ];

            Log::info('Listas de catálogo obtenidas exitosamente.');
            // Retornamos la respuesta como JSON.
            return response()->json($response, 200);

        } catch (Exception $e) {
            // En caso de cualquier error (ej. problema de conexión a la BD, tabla no encontrada, etc.),
            // lo registramos en los logs de Laravel (storage/logs/laravel.log).
            Log::error('Error al obtener las listas de catálogo: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString() // Incluye el stack trace para depuración
            ]);

            // Devolvemos una respuesta de error 500 (Internal Server Error) al cliente.
            // El mensaje de error detallado se muestra solo si APP_DEBUG está activado en .env.
            return response()->json(
                [
                    'message' => 'Error interno del servidor al obtener las listas.',
                    'error_details' => env('APP_DEBUG') ? $e->getMessage() : null
                ],
                500
            );
        }
    }
}
