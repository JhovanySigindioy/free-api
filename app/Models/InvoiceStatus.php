<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvoiceStatus extends Model
{
    use HasFactory;

    // Especifica el nombre de la tabla si no sigue la convención de pluralización de Laravel
    protected $table = 'invoice_statuses';

    // Define la clave primaria si no es 'id'
    protected $primaryKey = 'status_name';

    // Indica que la clave primaria NO es auto-incremental.
    public $incrementing = false;

    // Indica que el modelo NO utiliza las columnas `created_at` y `updated_at`.
    public $timestamps = false;

    // Campos que se pueden asignar masivamente.
    protected $fillable = ['status_name'];

    /**
     * Define la relación: Un estado de factura puede tener muchas facturas asociadas.
     * Esto permite obtener todas las facturas que tienen un estado particular (ej. 'anuladas').
     *
     * @return HasMany
     */
    public function facturas(): HasMany
    {
        // 'invoice_status' es la clave foránea en Factura.
        // 'status_name' es la clave local en InvoiceStatus.
        return $this->hasMany(Factura::class, 'invoice_status', 'status_name');
    }
}