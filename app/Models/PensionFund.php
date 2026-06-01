<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory; // <-- Añadido para usar fábricas
use Illuminate\Database\Eloquent\Relations\HasMany; // <-- Mantener si ya está para tipado de relaciones

class PensionFund extends Model
{
    use HasFactory; // <-- Añadido: Permite usar PensionFund::factory()->create();

    // Especifica el nombre de la tabla si no sigue la convención de pluralización de Laravel
    // En este caso, 'pension_fund_list' no es el plural de 'PensionFund', por eso es necesario.
    protected $table = 'pension_fund_list';

    // Campos que se pueden asignar masivamente (mass assignable)
    protected $fillable = ['name'];

    // Indica que el modelo utiliza las columnas `created_at` y `updated_at`
    public $timestamps = true; // <-- Añadido explícitamente

    /**
     * Define la relación: Un fondo de pensiones puede tener muchas afiliaciones mensuales.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        // El segundo argumento 'pension_fund_id' es la clave foránea en la tabla 'monthly_affiliations'
        // que referencia el 'id' de esta tabla (pension_fund_list).
        return $this->hasMany(MonthlyAffiliation::class, 'pension_fund_id');
    }
}
