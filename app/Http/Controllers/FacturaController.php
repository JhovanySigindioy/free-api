<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use App\Models\Factura;
use App\Models\MonthlyAffiliation;
use Barryvdh\DomPDF\Facade\Pdf;
use Exception; // Importar para capturar excepciones

class FacturaController extends Controller
{
    /**
     * Lista todas las facturas, con opciones de filtrado y paginación.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Factura::with([
                'client',
                'office',
                'user',
                'invoiceStatus',
                'issuedForAffiliation',
                'replacesInvoice'
            ]);

            // Filtrado por client_id
            if ($request->has('client_id')) {
                $query->where('client_id', $request->input('client_id'));
            }

            // Filtrado por office_id
            if ($request->has('office_id')) {
                $query->where('office_id', $request->input('office_id'));
            }

            // Filtrado por invoice_status
            if ($request->has('invoice_status')) {
                $query->where('invoice_status', $request->input('invoice_status'));
            }

            // Filtrado por rango de fechas de emisión
            if ($request->has('start_date') && $request->has('end_date')) {
                $request->validate([
                    'start_date' => 'date',
                    'end_date' => 'date|after_or_equal:start_date',
                ]);
                $query->whereBetween('fecha_emision', [$request->input('start_date'), $request->input('end_date')]);
            }

            // Ordenación
            $sortBy = $request->input('sort_by', 'fecha_emision');
            $sortOrder = $request->input('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Paginación
            $perPage = $request->input('per_page', 15); // 15 elementos por página por defecto
            $facturas = $query->paginate($perPage);

            Log::info('Listado de facturas obtenido exitosamente.', ['user_id' => Auth::id(), 'filters' => $request->all()]);
            return response()->json($facturas, 200);

        } catch (ValidationException $e) {
            Log::warning('Error de validación al listar facturas: ' . $e->getMessage(), ['errors' => $e->errors(), 'request' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error('Error al listar facturas: ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'user_id' => Auth::id()]);
            return response()->json(['message' => 'Ocurrió un error inesperado al listar las facturas.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null], 500);
        }
    }

    /**
     * Genera una factura para una afiliación mensual existente.
     * Este endpoint maneja la lógica de reemplazo de facturas si ya existe una para la afiliación.
     * Asume que la afiliación mensual ya está en estado 'En Proceso' o 'Pagado'.
     *
     * @param Request $request La solicitud HTTP. Espera 'monthly_affiliation_id' y 'descripcion_general_factura'.
     * @return JsonResponse
     */
    public function generateFromMonthlyAffiliation(Request $request): JsonResponse
    {
        try {
            // 1. Autenticación y obtención del usuario logueado
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if (!$user) {
                Log::warning('Intento de generación de factura sin usuario autenticado.');
                return response()->json(['message' => 'Usuario no autenticado o token inválido'], 401);
            }

            // 2. Validación de los datos de entrada
            $validatedData = $request->validate([
                'monthly_affiliation_id' => 'required|integer|exists:monthly_affiliations,id',
                'descripcion_general_factura' => 'nullable|string|max:500',
            ]);

            $monthlyAffiliationId = $validatedData['monthly_affiliation_id'];
            $descripcionGeneralFactura = $validatedData['descripcion_general_factura'] ?? null;

            // 3. Obtener la afiliación mensual con sus relaciones necesarias para la factura
            $monthlyAffiliation = MonthlyAffiliation::with([
                'client',
                'client.company',
                'office',
                'user', // Usuario que registró la afiliación
                'eps', 'arl', 'ccf', 'pensionFund'
            ])->find($monthlyAffiliationId);

            if (!$monthlyAffiliation) {
                Log::warning('Intento de generar factura para afiliación no encontrada.', ['monthly_affiliation_id' => $monthlyAffiliationId, 'user_id' => $user->id]);
                return response()->json(['message' => 'Afiliación mensual no encontrada.'], 404);
            }

            // 4. Verificar que la afiliación NO esté en estado 'Pendiente' antes de generar la factura
            if ($monthlyAffiliation->paid_status === 'Pendiente') {
                Log::warning('Intento de generar factura para afiliación pendiente de pago.', ['monthly_affiliation_id' => $monthlyAffiliationId, 'current_status' => $monthlyAffiliation->paid_status, 'user_id' => $user->id]);
                return response()->json(['message' => 'La afiliación no debe estar en estado "Pendiente" para generar una factura. Debe estar "En Proceso" o "Pagado".'], 400);
            }

            $replacesFacturaId = null;

            // 5. Lógica para reemplazar factura existente (Estrategia 1)
            // Si la afiliación ya tiene una factura asociada, la marcaremos como 'reemplazada'.
            if ($monthlyAffiliation->factura_id) {
                $facturaExistente = Factura::find($monthlyAffiliation->factura_id);
                
                if ($facturaExistente) {
                    // Marcar la factura antigua como 'reemplazada'
                    $facturaExistente->invoice_status = 'reemplazada';
                    $facturaExistente->save();

                    // Almacenar el ID de la factura antigua para la nueva factura
                    $replacesFacturaId = $facturaExistente->id;

                    Log::info('Factura existente marcada como reemplazada.', [
                        'old_factura_id' => $facturaExistente->id,
                        'monthly_affiliation_id' => $monthlyAffiliationId,
                        'user_id' => $user->id
                    ]);
                }
            }

            // 6. Obtener la próxima numeración de factura (lógica de consecutivo)
            $anoActual = Carbon::now()->year;
            $ultimaFactura = Factura::whereYear('created_at', $anoActual)
                                     ->orderBy('numero_factura', 'desc')
                                     ->first();

            $consecutivo = 1;
            if ($ultimaFactura) {
                $partes = explode('-', $ultimaFactura->numero_factura);
                if (count($partes) === 2 && is_numeric($partes[1])) {
                    $ultimoConsecutivo = (int) $partes[1];
                    $consecutivo = $ultimoConsecutivo + 1;
                }
            }
            $numeroFactura = $anoActual . '-' . str_pad($consecutivo, 4, '0', STR_PAD_LEFT);

            // 7. Crear el nuevo registro de la factura en la base de datos
            $factura = Factura::create([
                'numero_factura' => $numeroFactura,
                'fecha_emision' => Carbon::now()->toDateString(),
                'valor_total' => $monthlyAffiliation->value,
                'descripcion_general' => $descripcionGeneralFactura ?? 'Afiliación mensual de seguridad social.',
                'invoice_status' => 'emitida',
                'office_id' => $monthlyAffiliation->office_id,
                'user_id' => $user->id,
                'client_id' => $monthlyAffiliation->client_id,
                'monthly_affiliation_id' => $monthlyAffiliation->id,
                'replaces_factura_id' => $replacesFacturaId,
            ]);

            // 8. Vincular la afiliación mensual a esta NUEVA factura (actualizar el puntero principal)
            $monthlyAffiliation->factura_id = $factura->id;
            $monthlyAffiliation->save();

            // Recargar la factura con las relaciones que necesitamos para la plantilla PDF
            $factura->load('client', 'office', 'user', 'invoiceStatus', 'issuedForAffiliation', 'replacesInvoice');
            
            Carbon::setLocale('es');
            
            // 9. Generar el PDF de la factura
            $pdf = Pdf::loadView('facturas.plantilla', compact('factura', 'monthlyAffiliation'));

            // 10. Guardar el PDF en el storage
            $nombreArchivo = 'factura-' . $numeroFactura . '.pdf';
            // La ruta de directorio relativa al disco 'public' (storage/app/public)
            $rutaDirectorioEnDiscoPublico = 'facturas/' . $anoActual; 
            // La ruta completa relativa al disco 'public'
            $rutaAlmacenamientoRelativa = $rutaDirectorioEnDiscoPublico . '/' . $nombreArchivo; 

            // Asegúrate de que el directorio exista en el disco 'public'
            Storage::disk('public')->makeDirectory($rutaDirectorioEnDiscoPublico);
            // Guarda el contenido del PDF en el disco 'public'
            Storage::disk('public')->put($rutaAlmacenamientoRelativa, $pdf->output());

            // 11. Actualizar la ruta del PDF en el registro de la factura
            // *** IMPORTANTE: Guardar la RUTA RELATIVA, NO la URL completa aquí ***
            $factura->pdf_path = $rutaAlmacenamientoRelativa; // Guarda 'facturas/2025/factura-2025-0015.pdf'
            $factura->save();

            Log::info('Factura generada exitosamente.', [
                'factura_id' => $factura->id,
                'numero_factura' => $factura->numero_factura,
                'monthly_affiliation_id' => $monthlyAffiliation->id,
                'pdf_path_saved_in_db' => $factura->pdf_path, // Log de la ruta guardada
                'user_id' => $user->id
            ]);

            // 12. Devolver la respuesta al frontend
            // *** IMPORTANTE: Generar la URL COMPLETA para el frontend en este momento ***
            // Usaremos el helper 'url()' para generar una URL absoluta a nuestro endpoint de descarga.
            // Esto es más robusto que depender de Storage::url() para la previsualización directa,
            // ya que el endpoint de descarga ya maneja los encabezados correctamente.
            $pdfUrlParaFrontend = url('/api/facturas/' . $factura->id . '/download'); 
            // Asegúrate de que 'url()' te dé la base correcta (http://localhost:8000 o https://api.asesoriapro.com)

            return response()->json([
                'message' => 'Factura generada exitosamente.',
                'factura' => $factura,
                'pdf_url' => $pdfUrlParaFrontend, // <--- ¡Esta es la URL que el frontend abrirá!
            ], 201);

        } catch (ValidationException $e) {
            Log::error("Error de validación al generar factura: " . $e->getMessage(), ['errors' => $e->errors(), 'request' => $request->all()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error("Error inesperado al generar factura: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(['message' => 'Ocurrió un error inesperado al generar la factura.', 'error' => env('APP_DEBUG') ? $e->getMessage() : null], 500);
        }
    }

    /**
     * Muestra una factura específica por su ID, cargando todas sus relaciones.
     *
     * @param int $id El ID de la factura.
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            $factura = Factura::with([
                'client',
                'office',
                'user',
                'invoiceStatus',
                'issuedForAffiliation',
                'replacesInvoice'
            ])->find($id);

            if (!$factura) {
                Log::info('Factura no encontrada para mostrar.', ['factura_id' => $id]);
                return response()->json(['message' => 'Factura no encontrada'], 404);
            }

            Log::info('Factura mostrada exitosamente.', ['factura_id' => $id]);
            return response()->json($factura, 200);
        } catch (Exception $e) {
            Log::error('Error al mostrar factura (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'user_id' => Auth::id()]);
            return response()->json(['message' => 'Ocurrió un error inesperado al mostrar la factura.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null], 500);
        }
    }

    /**
     * Actualiza el estado o la descripción de una factura.
     * Principalmente usado para cambiar el invoice_status a 'anulada'.
     *
     * @param Request $request
     * @param int $id El ID de la factura a actualizar.
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $factura = Factura::find($id);

            if (!$factura) {
                Log::info('Factura no encontrada para actualizar.', ['factura_id' => $id]);
                return response()->json(['message' => 'Factura no encontrada.'], 404);
            }

            // Validar la entrada para la actualización
            $validatedData = $request->validate([
                'invoice_status' => 'sometimes|required|string|in:anulada', // Solo permite cambiar a 'anulada'
                'descripcion_general' => 'sometimes|nullable|string|max:500',
            ]);

            // Lógica para anular la factura
            if (isset($validatedData['invoice_status']) && $validatedData['invoice_status'] === 'anulada') {
                if ($factura->invoice_status === 'anulada') {
                    Log::warning('Intento de anular factura que ya está anulada.', ['factura_id' => $id, 'user_id' => Auth::id()]);
                    return response()->json(['message' => 'La factura ya se encuentra anulada.'], 400);
                }
                if ($factura->invoice_status === 'reemplazada') {
                    Log::warning('Intento de anular factura que ya fue reemplazada.', ['factura_id' => $id, 'user_id' => Auth::id()]);
                    return response()->json(['message' => 'La factura ya fue reemplazada por otra y no puede ser anulada directamente.'], 400);
                }

                $factura->invoice_status = 'anulada';
                $factura->save();

                Log::info('Factura anulada exitosamente.', ['factura_id' => $id, 'user_id' => Auth::id()]);
                return response()->json(['message' => 'Factura anulada exitosamente.', 'factura' => $factura], 200);

            } elseif ($request->has('descripcion_general')) {
                // Si solo se actualiza la descripción general
                $factura->descripcion_general = $validatedData['descripcion_general'];
                $factura->save();
                Log::info('Descripción general de factura actualizada exitosamente.', ['factura_id' => $id, 'user_id' => Auth::id()]);
                return response()->json(['message' => 'Descripción general de factura actualizada exitosamente.', 'factura' => $factura], 200);
            } else {
                return response()->json(['message' => 'No se proporcionaron campos válidos para actualizar.'], 400);
            }

        } catch (ValidationException $e) {
            Log::error("Error de validación al actualizar factura: " . $e->getMessage(), ['errors' => $e->errors(), 'request' => $request->all(), 'user_id' => Auth::id()]);
            return response()->json(['errors' => $e->errors()], 422);
        } catch (Exception $e) {
            Log::error("Error inesperado al actualizar factura: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
                'user_id' => Auth::id()
            ]);
            return response()->json(['message' => 'Ocurrió un error inesperado al actualizar la factura.', 'error' => env('APP_DEBUG') ? $e->getMessage() : null], 500);
        }
    }


    /**
     * "Elimina" (anula) una factura.
     * Esto marca la factura como 'anulada' en lugar de borrarla físicamente.
     *
     * @param int $id El ID de la factura a anular.
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $factura = Factura::find($id);

            if (!$factura) {
                Log::info('Factura no encontrada para anular.', ['factura_id' => $id]);
                return response()->json(['message' => 'Factura no encontrada.'], 404);
            }

            if ($factura->invoice_status === 'anulada') {
                Log::warning('Intento de anular factura que ya está anulada.', ['factura_id' => $id, 'user_id' => Auth::id()]);
                return response()->json(['message' => 'La factura ya se encuentra anulada.'], 400);
            }

            if ($factura->invoice_status === 'reemplazada') {
                Log::warning('Intento de anular factura que ya fue reemplazada.', ['factura_id' => $id, 'user_id' => Auth::id()]);
                return response()->json(['message' => 'La factura ya fue reemplazada por otra y no puede ser anulada directamente.'], 400);
            }

            $factura->invoice_status = 'anulada';
            $factura->save();

            Log::info('Factura anulada exitosamente.', ['factura_id' => $id, 'user_id' => Auth::id()]);
            return response()->json(['message' => 'Factura anulada exitosamente.'], 200);

        } catch (Exception $e) {
            Log::error('Error al anular factura (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'user_id' => Auth::id()]);
            return response()->json(
                ['message' => 'Ocurrió un error inesperado al anular la factura.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }

    /**
     * Permite descargar un PDF de factura existente directamente.
     *
     * @param int $id El ID de la factura.
     * @return \Symfony\Component\HttpFoundation\StreamedResponse|\Illuminate\Http\JsonResponse
     */
    public function downloadPdf(int $id)
    {
        try {
            $factura = Factura::findOrFail($id);

            // La ruta en la base de datos debe ser relativa al disco 'public' (ej. 'facturas/2025/factura-2025-0017.pdf')
            // Por lo tanto, no necesitamos str_replace si la ruta se guarda correctamente en generateFromMonthlyAffiliation
            $pathInStorage = $factura->pdf_path; 

            // Usar Storage::disk('public') para buscar en storage/app/public
            if (Storage::disk('public')->exists($pathInStorage)) {
                Log::info('Descargando PDF de factura.', ['factura_id' => $id, 'path' => $pathInStorage, 'user_id' => Auth::id()]);
                
                // Para previsualizar en el navegador, usamos response()->file() con Content-Disposition: inline
                return response()->file(Storage::disk('public')->path($pathInStorage), [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . basename($pathInStorage) . '"'
                ]);
                // Si quisieras forzar la descarga, usarías:
                // return Storage::disk('public')->download($pathInStorage, basename($pathInStorage));
            }

            Log::warning('Intento de descargar PDF no encontrado.', ['factura_id' => $id, 'path_attempted' => $pathInStorage, 'user_id' => Auth::id()]);
            return response()->json(['message' => 'Archivo PDF no encontrado.'], 404);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::warning('Factura no encontrada al intentar descargar PDF: ' . $e->getMessage(), ['factura_id' => $id, 'user_id' => Auth::id()]);
            return response()->json(['message' => 'Factura no encontrada para descargar.'], 404);
        } catch (Exception $e) {
            Log::error('Error al descargar PDF de factura (ID: ' . $id . '): ' . $e->getMessage(), ['exception_trace' => $e->getTraceAsString(), 'user_id' => Auth::id()]);
            return response()->json(
                ['message' => 'Ocurrió un error inesperado al descargar la factura.', 'error_details' => env('APP_DEBUG') ? $e->getMessage() : null],
                500
            );
        }
    }
}
