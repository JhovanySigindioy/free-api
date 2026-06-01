<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Office extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'representative_name',
        'logo_url',
        'is_active'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean', // <-- CAMBIO/ADICIÓN: Casting para el campo booleano
    ];

    public $timestamps = true;

    /**
     * Define la relación: Una oficina puede estar asociada a muchos usuarios.
     * Usa la tabla pivote 'user_offices'.
     *
     * @return BelongsToMany
     */
    public function users(): BelongsToMany
    {
        // 'user_id' es la clave foránea en 'user_offices' que referencia a 'users'
        // 'office_id' es la clave foránea en 'user_offices' que referencia a 'offices'
        return $this->belongsToMany(User::class, 'user_offices', 'office_id', 'user_id') // Correcta definición de FKs en la pivote
                     ->withTimestamps(); // Si la tabla pivote 'user_offices' tiene created_at/updated_at
    }

    /**
     * Define la relación: Una oficina puede tener muchas afiliaciones mensuales.
     * Laravel asume 'office_id' como la clave foránea en la tabla 'monthly_affiliations'.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class);
    }

    /**
     * Define la relación: Una oficina puede emitir muchas facturas.
     * <-- CAMBIO/ADICIÓN: Nueva relación 'facturas'
     * @return HasMany
     */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }
}