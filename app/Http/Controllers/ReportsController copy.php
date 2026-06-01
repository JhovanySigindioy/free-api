<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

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
                    'f.pdf_path as invoiceUrl'
                )
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'newUsersList' => $newUsersList,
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
}
