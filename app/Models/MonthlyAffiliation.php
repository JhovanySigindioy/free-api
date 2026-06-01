<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MonthlyAffiliation extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'client_id',
        'month',
        'year',
        'value',
        'eps_id',
        'arl_id',
        'ccf_id',
        'pension_fund_id',
        'risk',
        'observation',
        'paid_status',
        'date_paid_received',
        'gov_record_completed_at',
        'office_id',
        'user_id',
        'company_id',
        'is_active',
        'deleted_at',
        'deleted_by_user_id',
        'payment_method_id',
        'factura_id', // Clave foránea para la factura actual/más reciente
        'is_auto_renewed', // <-- ADICIÓN: Nuevo campo para indicar auto-renovación
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'date_paid_received' => 'datetime',
        'gov_record_completed_at' => 'datetime',
        'is_active' => 'boolean',
        'deleted_at' => 'datetime',
        'is_auto_renewed' => 'boolean', // <-- ADICIÓN: Castear como booleano
    ];

    public $timestamps = true;

    // --- Relaciones existentes (correctas) ---
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }

    public function eps(): BelongsTo
    {
        return $this->belongsTo(Eps::class);
    }

    public function arl(): BelongsTo
    {
        return $this->belongsTo(Arl::class);
    }

    public function ccf(): BelongsTo
    {
        return $this->belongsTo(Ccf::class);
    }

    public function pensionFund(): BelongsTo
    {
        return $this->belongsTo(PensionFund::class);
    }

    public function paymentStatus(): BelongsTo
    {
        return $this->belongsTo(PaymentStatus::class, 'paid_status', 'status_name');
    }

    public function unsubscriptions(): HasMany
    {
        return $this->hasMany(ClientsUnsubscription::class, 'affiliation_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /**
     * Define la relación: Una afiliación mensual pertenece a la factura actual/más reciente.
     * Esto usa la columna `factura_id` en `monthly_affiliations`.
     *
     * @return BelongsTo
     */
    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class, 'factura_id');
    }

    /**
     * Define la relación: Una afiliación mensual puede tener muchas facturas históricas asociadas.
     * Esto usa la columna `monthly_affiliation_id` en la tabla `facturas`.
     *
     * @return HasMany
     */
    public function historicalFacturas(): HasMany
    {
        return $this->hasMany(Factura::class, 'monthly_affiliation_id');
    }
}
