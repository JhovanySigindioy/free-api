<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentStatus extends Model
{
    use HasFactory;    

    // Especifica el nombre de la tabla
    protected $table = 'payment_statuses';

    // Define la clave primaria si no es 'id'
    protected $primaryKey = 'status_name';

    // Indica que la clave primaria NO es auto-incremental.
    public $incrementing = false;

    // Indica que el modelo NO utiliza las columnas `created_at` y `updated_at`.
    public $timestamps = false;

    // Campos que se pueden asignar masivamente.
    protected $fillable = ['status_name'];

    /**
     * Define la relación: Un estado de pago puede tener muchas afiliaciones mensuales.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        // 'paid_status' es la clave foránea en MonthlyAffiliation.
        // 'status_name' es la clave local en PaymentStatus.
        return $this->hasMany(MonthlyAffiliation::class, 'paid_status', 'status_name');
    }

}