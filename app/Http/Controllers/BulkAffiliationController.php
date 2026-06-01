<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon; // Para manejo de fechas
use League\Csv\Reader;
use League\Csv\Exception as CsvException;

class BulkAffiliationController extends Controller
{
    /**
     * Handle the bulk upload of affiliations from a CSV file.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        // 1. Validar la subida del archivo
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimes:csv,txt|max:10240', // CSV o TXT, max 10MB
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación del archivo.',
                'errors' => $validator->errors()
            ], 400);
        }

        $file = $request->file('file');
        $filePath = $file->getPathname(); // Obtener la ruta temporal del archivo subido

        $processedResults = [
            'totalRows' => 0,
            'importedRows' => 0,
            'errors' => [],
        ];

        // Hardcoded IDs as per Next.js example.
        // En una aplicación real, estos deberían venir del usuario autenticado (auth()->id())
        // o ser configurables.
        $FIXED_USER_ID = 2;
        $FIXED_OFFICE_ID = 2; // La oficina para la que se importan estas afiliaciones

        try {
            // 2. Configurar y leer el CSV
            $csv = Reader::createFromPath($filePath, 'r');
            $csv->setHeaderOffset(0); // Asume que la primera fila es el encabezado
            $csv->setDelimiter(';'); // Delimitador de punto y coma, crucial!

            $records = $csv->getRecords(); // Obtiene un iterador de los registros

            // 3. Obtener mapas de catálogo (ID por nombre)
            Log::info('Precargando catálogos...');
            $companyMap = $this->getCatalogMap('companies', 'name');
            $epsMap = $this->getCatalogMap('eps_list', 'name');
            $arlMap = $this->getCatalogMap('arl_list', 'name');
            $ccfMap = $this->getCatalogMap('ccf_list', 'name');
            $pensionMap = $this->getCatalogMap('pension_fund_list', 'name');
            $paymentMethodMap = $this->getCatalogMap('payment_methods', 'name');

            // Determinar ID del método de pago por defecto (Nequi en este caso, o el primero disponible)
            $defaultPaymentMethodId = $paymentMethodMap['nequi'] ?? array_values($paymentMethodMap)[0] ?? null;
            if (!$defaultPaymentMethodId) {
                throw new \Exception('No se pudo encontrar un método de pago por defecto. Asegúrate de que la tabla "payment_methods" tenga entradas (ej. "Nequi").');
            }

            Log::info('Catálogos precargados.');

            $now = Carbon::now();
            $currentMonth = $now->month;
            $currentYear = $now->year;

            // Iniciar la transacción de base de datos
            DB::beginTransaction();

            $rowNumber = 1; // Para seguimiento de errores, empieza después del encabezado (fila de datos #1)
            foreach ($records as $row) {
                $rowNumber++; // Incrementa para cada fila de datos

                // Normalizar claves de la fila para acceso consistente (mayúsculas)
                $normalizedRow = array_change_key_case($row, CASE_UPPER);

                $processedResults['totalRows']++;

                try {
                    // Mapear los datos de la fila CSV a variables
                    $nombre = $normalizedRow['NOMBRE'] ?? null;
                    $cedula = $normalizedRow['CEDULA'] ?? null;
                    $empresa = $normalizedRow['EMPRESA'] ?? null;
                    $telefono = $normalizedRow['TELEFONO'] ?? null;
                    $valorCsv = $normalizedRow['VALOR'] ?? null;
                    $eps = $normalizedRow['EPS'] ?? null;
                    $arl = $normalizedRow['ARL'] ?? null;
                    $riesgo = $normalizedRow['RIESGO'] ?? null;
                    $ccf = $normalizedRow['CCF'] ?? null;
                    $pension = $normalizedRow['F. PENSION'] ?? null; // Cuidado con el espacio y el punto
                    $novedad = $normalizedRow['NOVEDAD'] ?? null;
                    $pagoRecibidoCsv = $normalizedRow['PAGO RECIBIDO'] ?? null;
                    $fechaAfiliacionGobCsv = $normalizedRow['FECHA AFILIACION (PLATAFORMAS GOB)'] ?? null; // Cuidado con el nombre

                    // Validar campos obligatorios
                    if (empty($nombre) || empty($cedula) || empty($empresa) || empty($valorCsv) || !is_numeric(str_replace(['.', ','], '', $valorCsv))) {
                        throw new \Exception('Campos obligatorios (NOMBRE, CEDULA, EMPRESA, VALOR) faltantes o inválidos.');
                    }

                    $identification = trim($cedula);
                    $companyNameLower = strtolower(trim($empresa));
                    $companyId = $companyMap[$companyNameLower] ?? null;

                    if (!$companyId) {
                        throw new \Exception("Empresa '{$empresa}' no encontrada en el catálogo.");
                    }

                    // Parsear VALOR: elimina puntos, reemplaza coma por punto, luego a float
                    $value = floatval(str_replace(',', '.', str_replace('.', '', $valorCsv)));
                    if (is_nan($value)) { // En caso de que la conversión anterior falle
                        throw new \Exception("Valor de afiliación '{$valorCsv}' no es un número válido.");
                    }

                    // --- MANEJO Y CONVERSIÓN DE FECHAS ---
                    $datePaidReceived = null;
                    if (!empty($pagoRecibidoCsv)) {
                        try {
                            $datePaidReceived = Carbon::createFromFormat('d/m/Y', trim($pagoRecibidoCsv));
                            if (!$datePaidReceived) {
                                throw new \Exception('Formato de fecha inválido');
                            }
                        } catch (\Exception $e) {
                            Log::warning("Advertencia en fila {$rowNumber}: Formato de fecha inesperado para 'PAGO RECIBIDO': {$pagoRecibidoCsv}. Se insertará como NULL. Detalle: " . $e->getMessage());
                            $datePaidReceived = null;
                        }
                    }

                    $govRecordCompletedAt = null;
                    if (!empty($fechaAfiliacionGobCsv)) {
                        try {
                            $govRecordCompletedAt = Carbon::createFromFormat('d/m/Y', trim($fechaAfiliacionGobCsv));
                            if (!$govRecordCompletedAt) {
                                throw new \Exception('Formato de fecha inválido');
                            }
                        } catch (\Exception $e) {
                            Log::warning("Advertencia en fila {$rowNumber}: Formato de fecha inesperado para 'Fecha Afiliacion (Plataformas Gob)': {$fechaAfiliacionGobCsv}. Se insertará como NULL. Detalle: " . $e->getMessage());
                            $govRecordCompletedAt = null;
                        }
                    }
                    // --- FIN MANEJO Y CONVERSIÓN DE FECHAS ---

                    // --- Lógica de paidStatus (igual que Next.js) ---
                    $paidStatus = 'Pendiente';
                    if ($datePaidReceived) {
                        $paidStatus = 'Pagado';
                        // Si no se proporcionó fecha de registro de gobierno, usa la de pago
                        if (!$govRecordCompletedAt) {
                            $govRecordCompletedAt = $datePaidReceived;
                        }
                    }

                    // Buscar o crear cliente
                    $client = DB::table('clients')->where('identification', $identification)->first();
                    $clientId = null;

                    if ($client) {
                        $clientId = $client->id;
                        // Actualizar full_name o company_id si difieren
                        if ($client->full_name !== $nombre || $client->company_id !== $companyId) {
                            DB::table('clients')
                                ->where('id', $clientId)
                                ->update([
                                    'full_name' => $nombre,
                                    'company_id' => $companyId,
                                    'updated_at' => $now,
                                ]);
                        }
                    } else {
                        $clientId = DB::table('clients')->insertGetId([
                            'full_name' => $nombre,
                            'identification' => $identification,
                            'company_id' => $companyId,
                            'email' => null, // No viene en el CSV
                            'address' => null, // No viene en el CSV
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    // Insertar teléfono si existe y no está vacío (INSERT IGNORE)
                    if (!empty($telefono) && trim($telefono) !== '') {
                        DB::table('client_phones')->insertOrIgnore([
                            'client_id' => $clientId,
                            'phone_number' => trim($telefono),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    // --- Lógica de INSERCIÓN/ACTUALIZACIÓN DE AFILIACIÓN MENSUAL (Sin ON DUPLICATE KEY UPDATE) ---
                    // Se buscará el registro. Si existe, se actualiza; si no, se inserta.
                    $uniqueCriteria = [
                        'client_id' => $clientId,
                        'month' => $currentMonth,
                        'year' => $currentYear,
                        'office_id' => $FIXED_OFFICE_ID,
                        'user_id' => $FIXED_USER_ID,
                    ];

                    $affiliationData = [
                        'value' => $value,
                        'eps_id' => $eps ? ($epsMap[strtolower(trim($eps))] ?? null) : null,
                        'arl_id' => $arl ? ($arlMap[strtolower(trim($arl))] ?? null) : null,
                        'ccf_id' => $ccf ? ($ccfMap[strtolower(trim($ccf))] ?? null) : null,
                        'pension_fund_id' => $pension ? ($pensionMap[strtolower(trim($pension))] ?? null) : null,
                        'risk' => $riesgo ?? null,
                        'observation' => $novedad ?? null,
                        'company_id' => $companyId,
                        'payment_method_id' => $defaultPaymentMethodId,
                        'date_paid_received' => $datePaidReceived?->toDateString(),
                        'gov_record_completed_at' => $govRecordCompletedAt?->toDateString(),
                        'paid_status' => $paidStatus,
                        'updated_at' => $now, // Siempre actualiza updated_at
                    ];

                    // Buscar afiliación existente
                    $existingAffiliation = DB::table('monthly_affiliations')
                        ->where($uniqueCriteria)
                        ->first();

                    if ($existingAffiliation) {
                        // Si existe, actualizarla
                        DB::table('monthly_affiliations')
                            ->where('id', $existingAffiliation->id)
                            ->update($affiliationData);
                    } else {
                        // Si no existe, insertar una nueva
                        // Combinar criterios únicos con datos de afiliación para la inserción
                        $newAffiliationData = array_merge($uniqueCriteria, $affiliationData, [
                            'created_at' => $now, // Solo se establece created_at en la inserción inicial
                        ]);
                        DB::table('monthly_affiliations')->insert($newAffiliationData);
                    }

                    $processedResults['importedRows']++;

                } catch (\Exception $e) {
                    $processedResults['errors'][] = [
                        'row' => $rowNumber,
                        'data' => $normalizedRow, // La fila original (normalizada) del CSV
                        'error' => $e->getMessage()
                    ];
                    Log::error("Error procesando fila CSV #{$rowNumber}: " . $e->getMessage(), ['row_data' => $normalizedRow]);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Proceso de importación completado. {$processedResults['importedRows']} de {$processedResults['totalRows']} filas importadas.",
                'results' => $processedResults,
            ], 200);

        } catch (CsvException $e) {
            if (DB::transactionLevel() > 0) DB::rollBack();
            Log::error("Error al parsear el archivo CSV: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['success' => false, 'message' => 'Error al leer o parsear el archivo CSV: ' . $e->getMessage()],
                500
            );
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) DB::rollBack();
            Log::error("Error interno durante la importación masiva: " . $e->getMessage(), ['exception' => $e]);
            return response()->json(
                ['success' => false, 'message' => 'Error interno del servidor: ' . $e->getMessage()],
                500
            );
        }
    }

    /**
     * Helper method to get a map of catalog names (lowercase) to their IDs.
     *
     * @param string $table
     * @param string $nameCol
     * @return array<string, int>
     */
    private function getCatalogMap(string $table, string $nameCol): array
    {
        $rows = DB::table($table)->select('id', $nameCol)->get();
        $map = [];
        foreach ($rows as $row) {
            if (isset($row->{$nameCol})) {
                $map[strtolower(trim($row->{$nameCol}))] = $row->id;
            }
        }
        return $map;
    }
}