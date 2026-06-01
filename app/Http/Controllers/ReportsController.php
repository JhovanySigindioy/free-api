<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Factura; // Asegúrate de importar el modelo Factura
use App\Models\MonthlyAffiliation; // Asegúrate de importar el modelo MonthlyAffiliation
use App\Models\Client; // Asegúrate de importar el modelo Client
use App\Models\Office; // Asegúrate de importar el modelo Office
use App\Models\User; // Asegúrate de importar el modelo User
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class ReportsController extends Controller
{
    /**
     * Obtiene el reporte diario de nuevas afiliaciones manuales activas.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getNewDailyAffiliationsReport(Request $request)
    {
        // Validar los parámetros de entrada
        $request->validate([
            'day' => 'required|integer|min:1|max:31',
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000|max:' . (date('Y') + 1),
            'office_id' => 'required|integer|exists:offices,id',
        ]);

        try {
            $day = $request->input('day');
            $month = $request->input('month');
            $year = $request->input('year');
            $officeId = $request->input('office_id');

            $selectedDate = sprintf('%04d-%02d-%02d', $year, $month, $day);

            $newUsersList = DB::table('monthly_affiliations as ma')
                ->join('clients as c', 'ma.client_id', '=', 'c.id')
                ->leftJoin('companies as comp', 'ma.company_id', '=', 'comp.id')
                ->leftJoin('payment_methods as pm', 'ma.payment_method_id', '=', 'pm.id')
                ->leftJoin('eps_list as el', 'ma.eps_id', '=', 'el.id')
                ->leftJoin('arl_list as al', 'ma.arl_id', '=', 'al.id')
                ->leftJoin('ccf_list as cl', 'ma.ccf_id', '=', 'cl.id')
                ->leftJoin('pension_fund_list as pfl', 'ma.pension_fund_id', '=', 'pfl.id')
                ->leftJoin('facturas as f', 'ma.factura_id', '=', 'f.id')

                ->whereDate('ma.created_at', $selectedDate)
                ->where('ma.office_id', $officeId)
                ->where('ma.is_active', true)
                ->where('ma.is_auto_renewed', false) // ⬅️ Solo afiliaciones manuales

                ->select(
                    'ma.id as affiliationId',
                    'c.id as clientId',
                    'c.full_name as fullName',
                    'c.identification',
                    DB::raw('(SELECT JSON_ARRAYAGG(cp.phone_number) FROM client_phones cp WHERE cp.client_id = c.id) as phones'),
                    'ma.value',
                    'comp.name as companyName',
                    'comp.id as companyId',
                    'el.name as eps',
                    'al.name as arl',
                    'ma.risk',
                    'cl.name as ccf',
                    'pfl.name as pensionFund',
                    'ma.observation',
                    'ma.paid_status as paid',
                    'ma.date_paid_received as datePaidReceived',
                    'ma.gov_record_completed_at as govRegistryCompletedAt',
                    'pm.name as paymentMethodName',
                    'f.id as facturaId', // Asegúrate de seleccionar el ID de la factura
                    'f.numero_factura as facturaNumero', // Número de factura
                    'f.invoice_status as facturaInvoiceStatus' // Estado de la factura
                    // No seleccionamos f.pdf_path directamente aquí
                )
                ->get();

            // Procesar la lista para añadir la URL de la factura
            $processedNewUsersList = $newUsersList->map(function ($item) {
                // Si la afiliación tiene un facturaId, construimos la URL de descarga
                if ($item->facturaId) {
                    $item->invoiceUrl = url('/api/facturas/' . $item->facturaId . '/download');
                } else {
                    $item->invoiceUrl = null; // O un valor por defecto si no hay factura
                }
                return $item;
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'newUsersList' => $processedNewUsersList, // Devolvemos la lista procesada
                ],
            ]);
        } catch (\Exception $e) {
            Log::error("Error al obtener el reporte diario de nuevas afiliaciones: " . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el reporte diario de nuevas afiliaciones: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getDailyOldAffiliationsPaidReport(Request $request)
    {
        // Validar los parámetros
        $request->validate([
            'day' => 'required|integer|min:1|max:31',
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2000|max:' . (date('Y') + 1),
            'office_id' => 'required|integer|exists:offices,id',
        ]);

        try {
            $day = $request->input('day');
            $month = $request->input('month');
            $year = $request->input('year');
            $officeId = $request->input('office_id');

            $selectedDate = sprintf('%04d-%02d-%02d', $year, $month, $day);

            $oldUsersList = DB::table('monthly_affiliations as ma')
                ->join('clients as c', 'ma.client_id', '=', 'c.id')
                ->leftJoin('companies as comp', 'ma.company_id', '=', 'comp.id')
                ->leftJoin('payment_methods as pm', 'ma.payment_method_id', '=', 'pm.id')
                ->leftJoin('eps_list as el', 'ma.eps_id', '=', 'el.id')
                ->leftJoin('arl_list as al', 'ma.arl_id', '=', 'al.id')
                ->leftJoin('ccf_list as cl', 'ma.ccf_id', '=', 'cl.id')
                ->leftJoin('pension_fund_list as pfl', 'ma.pension_fund_id', '=', 'pfl.id')
                ->leftJoin('facturas as f', 'ma.factura_id', '=', 'f.id')

                ->whereDate('ma.date_paid_received', $selectedDate)
                ->where('ma.office_id', $officeId)
                ->where('ma.is_auto_renewed', true) // ⬅️ Automáticas = usuarios antiguos
                ->whereIn('ma.paid_status', ['En Proceso', 'Pagado'])

                ->select(
                    'ma.id as affiliationId',
                    'c.id as clientId',
                    'c.full_name as fullName',
                    'c.identification',
                    DB::raw('(SELECT JSON_ARRAYAGG(cp.phone_number) FROM client_phones cp WHERE cp.client_id = c.id) as phones'),
                    'ma.value',
                    'comp.name as companyName',
                    'comp.id as companyId',
                    'el.name as eps',
                    'al.name as arl',
                    'ma.risk',
                    'cl.name as ccf',
                    'pfl.name as pensionFund',
                    'ma.observation',
                    'ma.paid_status as paid',
                    'ma.date_paid_received as datePaidReceived',
                    'ma.gov_record_completed_at as govRegistryCompletedAt',
                    'pm.name as paymentMethodName',
                    'f.id as facturaId',
                    'f.numero_factura as facturaNumero',
                    'f.invoice_status as facturaInvoiceStatus'
                )
                ->get();

            // Añadir URLs de factura
            $processedOldUsersList = $oldUsersList->map(function ($item) {
                $item->invoiceUrl = $item->facturaId
                    ? url('/api/facturas/' . $item->facturaId . '/download')
                    : null;
                return $item;
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'oldUsersList' => $processedOldUsersList,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error("Error al obtener el reporte diario de afiliaciones antiguas pagadas: " . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el reporte diario de afiliaciones antiguas pagadas: ' . $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Obtiene el reporte mensual de ingresos por afiliaciones para un año y oficina.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMonthlyAffiliationsReport(Request $request)
{
    $request->validate([
        'year' => 'required|integer|min:2000|max:' . (date('Y') + 1),
        'office_id' => 'required|integer|exists:offices,id',
    ]);

    try {
        $year = $request->input('year');
        $officeId = $request->input('office_id');

        // Nombres de meses
        $monthNames = [
            1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic'
        ];

        // 🔹 Nuevas afiliaciones (manuales)
        $newAffiliations = DB::table('monthly_affiliations as ma')
            ->where('ma.office_id', $officeId)
            ->whereYear('ma.date_paid_received', $year)
            ->where('ma.is_auto_renewed', false)
            ->whereIn('ma.paid_status', ['Pagado', 'En Proceso'])
            ->select(
                DB::raw('MONTH(ma.date_paid_received) as month'),
                DB::raw('SUM(ma.value) as total_value')
            )
            ->groupBy(DB::raw('MONTH(ma.date_paid_received)'))
            ->get()
            ->keyBy('month');

        // 🔹 Afiliaciones antiguas (auto-renovadas)
        $oldAffiliations = DB::table('monthly_affiliations as ma')
            ->where('ma.office_id', $officeId)
            ->whereYear('ma.date_paid_received', $year)
            ->where('ma.is_auto_renewed', true)
            ->whereIn('ma.paid_status', ['Pagado', 'En Proceso'])
            ->select(
                DB::raw('MONTH(ma.date_paid_received) as month'),
                DB::raw('SUM(ma.value) as total_value')
            )
            ->groupBy(DB::raw('MONTH(ma.date_paid_received)'))
            ->get()
            ->keyBy('month');

        // 🔹 Generar estructura con 12 meses
        $processedData = [];
        for ($m = 1; $m <= 12; $m++) {
            $processedData[] = [
                'month' => $m,
                'month_name' => $monthNames[$m],
                'new_affiliations' => isset($newAffiliations[$m]) ? (int) $newAffiliations[$m]->total_value : 0,
                'old_affiliations' => isset($oldAffiliations[$m]) ? (int) $oldAffiliations[$m]->total_value : 0,
                'total' => 
                    (isset($newAffiliations[$m]) ? (int) $newAffiliations[$m]->total_value : 0) +
                    (isset($oldAffiliations[$m]) ? (int) $oldAffiliations[$m]->total_value : 0),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $processedData,
        ]);
    } catch (\Exception $e) {
        Log::error("Error al obtener el reporte mensual de afiliaciones: " . $e->getMessage(), ['exception' => $e]);

        return response()->json([
            'success' => false,
            'message' => 'Error al obtener el reporte mensual de afiliaciones: ' . $e->getMessage(),
        ], 500);
    }
}

}
