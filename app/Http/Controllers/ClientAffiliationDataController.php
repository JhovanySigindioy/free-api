<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;    // Para acceder al usuario autenticado
use Illuminate\Support\Facades\DB;      // Para transacciones y consultas raw
use Illuminate\Support\Facades\Log;     // Para el registro de errores
use Exception;                          // Para capturar cualquier tipo de excepción
use App\Models\MonthlyAffiliation;      // Ya importado, solo para claridad
use Illuminate\Validation\ValidationException; // Importar para manejar errores de validación

class ClientAffiliationDataController extends Controller
{
    /**
     * Obtiene la lista detallada de clientes y sus afiliaciones mensuales
     * para un mes, año y oficina específicos.
     *
     * @param Request $request La solicitud HTTP. Espera 'month', 'year', 'office_id' en el cuerpo JSON.
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // --- 1. Autenticación y Recuperación del Usuario ---
            /** @var \App\Models\User $user */ // Anotación para ayudar a Intelephense
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de acceso a ClientAffiliationDataController sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado'], 401);
            }

            // --- 2. Validación de la Solicitud ---
            $request->validate([
                'month' => 'required|integer|between:1,12',
                'year' => 'required|integer|min:2000',
                'office_id' => 'required|integer|exists:offices,id',
            ]);

            $month = $request->input('month');
            $year = $request->input('year');
            $officeId = $request->input('office_id');

            Log::info("Parámetros recibidos para ClientAffiliationDataController: Mes {$month}, Año {$year}, Oficina {$officeId}, Usuario {$user->id}");

            // --- 3. Validar si el usuario tiene acceso a esa oficina ---
            $hasAccess = $user->offices()->where('office_id', $officeId)->exists();

            if (!$hasAccess) {
                Log::warning('Acceso no autorizado a la oficina para obtener datos de afiliación.', ['user_id' => $user->id, 'office_id' => $officeId]);
                return response()->json(['message' => 'Acceso no autorizado a esta oficina'], 403);
            }

            // --- 4. Consulta los clientes afiliados en ese mes y año EN ESA OFICINA ---
            // Se han añadido LEFT JOINs a 'facturas' y 'invoice_statuses' para obtener información de la factura vinculada.
            $data = DB::table('monthly_affiliations AS ma')
                ->select(
                    'c.id AS client_id',
                    'c.full_name',
                    'c.identification',
                    'comp.name AS company_name',
                    'ma.id AS affiliation_id',
                    'ma.value',
                    'ma.risk',
                    'ma.observation',
                    'ps.status_name AS paid', // Estado de pago de la afiliación
                    DB::raw("DATE_FORMAT(ma.date_paid_received, '%Y-%m-%d') AS datePaidReceived"),
                    DB::raw("DATE_FORMAT(ma.gov_record_completed_at, '%Y-%m-%d') AS govRegistryCompletedAt"),
                    'eps.name AS eps',
                    'arl.name AS arl',
                    'ccf.name AS ccf',
                    'pf.name AS pensionFund',
                    'pm.name AS payment_method_name',
                    DB::raw("GROUP_CONCAT(DISTINCT cp.phone_number SEPARATOR ',') AS phones_concat"),
                    'ma.factura_id',
                    'f.numero_factura AS factura_numero',
                    'fis.status_name AS factura_invoice_status',
                    'f.pdf_path AS factura_pdf_path' // <-- ADICIÓN CLAVE: Seleccionar la ruta del PDF
                )
                ->join('clients AS c', 'c.id', '=', 'ma.client_id')
                ->join('companies AS comp', 'c.company_id', '=', 'comp.id')
                ->join('payment_statuses AS ps', 'ma.paid_status', '=', 'ps.status_name')
                ->leftJoin('eps_list AS eps', 'ma.eps_id', '=', 'eps.id')
                ->leftJoin('arl_list AS arl', 'ma.arl_id', '=', 'arl.id')
                ->leftJoin('ccf_list AS ccf', 'ma.ccf_id', '=', 'ccf.id')
                ->leftJoin('pension_fund_list AS pf', 'ma.pension_fund_id', '=', 'pf.id')
                ->leftJoin('client_phones AS cp', 'c.id', '=', 'cp.client_id')
                ->leftJoin('payment_methods AS pm', 'ma.payment_method_id', '=', 'pm.id')
                ->leftJoin('facturas AS f', 'ma.factura_id', '=', 'f.id')
                ->leftJoin('invoice_statuses AS fis', 'f.invoice_status', '=', 'fis.status_name')
                ->where('ma.office_id', $officeId)
                ->where('ma.month', $month)
                ->where('ma.year', $year)
                ->where('ma.is_active', true)
                ->whereNull('ma.deleted_at')
                ->groupBy( // Asegúrate de incluir todos los campos no agregados en el GROUP BY
                    'c.id', 'c.full_name', 'c.identification', 'comp.name',
                    'ma.id', 'ma.value', 'ma.risk', 'ma.observation', 'ma.paid_status',
                    'ma.date_paid_received', 'ma.gov_record_completed_at',
                    'eps.name', 'arl.name', 'ccf.name', 'pf.name', 'ps.status_name',
                    'pm.name', 'ma.factura_id',
                    'f.numero_factura',
                    'fis.status_name',
                    'f.pdf_path' // <-- ADICIÓN CLAVE: Añadir al GROUP BY
                )
                ->orderBy('c.full_name')
                ->get();

            if ($data->isEmpty()) {
                return response()->json(
                    ['message' => 'No hay afiliaciones registradas para ese mes, año y oficina.'],
                    404
                );
            }

            // --- 5. Formatear los datos de la respuesta para el frontend ---
            // Se han añadido los nuevos campos 'factura_numero' y 'factura_invoice_status'.
            $response = $data->map(function ($row) {
                return [
                    'clientId' => $row->client_id,
                    'affiliationId' => $row->affiliation_id,
                    'fullName' => $row->full_name,
                    'identification' => $row->identification,
                    'companyName' => $row->company_name,
                    'value' => (float)$row->value,
                    'risk' => $row->risk,
                    'observation' => $row->observation,
                    'paid' => $row->paid, // Estado de pago de la afiliación
                    'datePaidReceived' => $row->datePaidReceived,
                    'govRegistryCompletedAt' => $row->govRegistryCompletedAt,
                    'eps' => $row->eps,
                    'arl' => $row->arl,
                    'ccf' => $row->ccf,
                    'pensionFund' => $row->pensionFund,
                    'paymentMethodName' => $row->payment_method_name,
                    'phones' => $row->phones_concat ? explode(',', $row->phones_concat) : [],
                    'facturaId' => $row->factura_id,
                    'facturaNumero' => $row->factura_numero,
                    'facturaInvoiceStatus' => $row->factura_invoice_status,
                    'facturaPdfPath' => $row->factura_pdf_path // <-- ADICIÓN CLAVE: Mapear la ruta del PDF
                ];
            });

            return response()->json($response, 200);

        } catch (ValidationException $e) { // Capturar ValidationException específicamente
            Log::error('Error de validación al obtener datos de afiliación de clientes: ' . $e->getMessage(), ['errors' => $e->errors(), 'request' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error general al obtener datos de afiliación de clientes: ' . $e->getMessage(), [
                'exception_trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
                'user_id' => Auth::id()
            ]);

            return response()->json(
                [
                    'message' => 'Error interno del servidor al obtener datos de afiliación.',
                    'error_details' => env('APP_DEBUG') ? $e->getMessage() : null
                ],
                500
            );
        }
    }
}
