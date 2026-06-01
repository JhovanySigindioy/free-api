<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// No necesitamos HasMany en Factura, ya que monthly_affiliation_id significa 1 factura por 1 afiliación (en ese registro de factura)

class Factura extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero_factura',
        'fecha_emision',
        'valor_total',
        'descripcion_general',
        'invoice_status',          // <-- CAMBIO: Nueva columna para el estado de la factura
        'pdf_path',
        'office_id',
        'user_id',
        'client_id',
        'monthly_affiliation_id',  // <-- CAMBIO: Nueva columna para la afiliación a la que pertenece esta factura
        'replaces_factura_id',     // <-- CAMBIO: Nueva columna para la trazabilidad de reemplazo
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'valor_total' => 'decimal:2',
        // No necesitamos cast para invoice_status si es un string (VARCHAR)
    ];

    // Por defecto, Laravel asume 'created_at' y 'updated_at' si existen en la tabla
    public $timestamps = true;

    /**
     * Define la relación: Una factura pertenece a una oficina.
     *
     * @return BelongsTo
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * Define la relación: Una factura fue generada por un usuario.
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Define la relación: Una factura pertenece a un cliente.
     *
     * @return BelongsTo
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Define la relación: Una factura tiene un estado específico (emitida, anulada, reemplazada).
     * <-- CAMBIO: Nueva relación para el nuevo campo invoice_status
     * @return BelongsTo
     */
    public function invoiceStatus(): BelongsTo
    {
        return $this->belongsTo(InvoiceStatus::class, 'invoice_status', 'status_name');
    }

    /**
     * Define la relación: Esta factura fue emitida para una afiliación mensual específica.
     * Esto significa que 'facturas.monthly_affiliation_id' apunta a 'monthly_affiliations.id'.
     * <-- CAMBIO: Nueva relación para monthly_affiliation_id
     * @return BelongsTo
     */
    public function issuedForAffiliation(): BelongsTo
    {
        return $this->belongsTo(MonthlyAffiliation::class, 'monthly_affiliation_id');
    }

    /**
     * Define la relación: Esta factura reemplaza a una factura anterior.
     * <-- CAMBIO: Nueva relación para replaces_factura_id
     * @return BelongsTo
     */
    public function replacesInvoice(): BelongsTo
    {
        return $this->belongsTo(Factura::class, 'replaces_factura_id');
    }

    // Nota: La relación `monthlyAffiliations()` que tenías aquí era para el caso
    // donde una factura podía tener muchas afiliaciones (hasMany).
    // Con el nuevo esquema `facturas.monthly_affiliation_id` (BelongsTo),
    // esta factura se relaciona con UNA afiliación mensual.
    // La relación inversa (una afiliación tiene muchas facturas históricas)
    // se definirá en el modelo MonthlyAffiliation.
    // public function monthlyAffiliations() { return $this->hasMany(MonthlyAffiliation::class); } // <-- ELIMINADO
}