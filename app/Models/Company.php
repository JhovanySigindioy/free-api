<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    // No es estrictamente necesario definir protected $table = 'companies';
    // ya que Laravel lo deduce correctamente del nombre del modelo 'Company'.
    // Sin embargo, puedes añadirlo explícitamente si lo prefieres para mayor claridad.
    // protected $table = 'companies';

    protected $fillable = [
        'name', 'nit', 'address', 'phone', 'email', 'is_active'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean', // <-- CAMBIO/ADICIÓN: Casting para el campo booleano
    ];

    // Indica que el modelo utiliza las columnas `created_at` y `updated_at`
    public $timestamps = true;

    /**
     * Define la relación: Una empresa puede tener muchos clientes.
     * Laravel asume 'company_id' como la clave foránea en la tabla 'clients'.
     *
     * @return HasMany
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * Define la relación: Una empresa puede tener muchas afiliaciones mensuales.
     * Laravel asume 'company_id' como la clave foránea en la tabla 'monthly_affiliations'.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class);
    }
}