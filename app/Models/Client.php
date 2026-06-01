<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'identification',
        'company_id',
        'email',
        'address',
        'is_active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Indica que el modelo utiliza las columnas `created_at` y `updated_at`.
    public $timestamps = true;

    /**
     * Define la relación: Un cliente pertenece a una empresa.
     *
     * @return BelongsTo
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Define la relación: Un cliente puede tener muchos números de teléfono.
     *
     * @return HasMany
     */
    public function phones(): HasMany
    {
        return $this->hasMany(ClientPhone::class);
    }

    /**
     * Define la relación: Un cliente puede tener muchas afiliaciones mensuales.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class);
    }

    /**
     * Define la relación: Un cliente puede tener muchas facturas.
     *
     * @return HasMany
     */
    public function facturas(): HasMany // <-- NUEVA RELACIÓN
    {
        return $this->hasMany(Factura::class);
    }
}