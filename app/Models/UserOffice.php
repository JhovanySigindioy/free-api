<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\Pivot; // Para tablas pivote personalizadas
use Illuminate\Database\Eloquent\Relations\BelongsTo; // Importado para tipado

class UserOffice extends Pivot
{
    use HasFactory;

    protected $table = 'user_offices'; // Nombre de la tabla pivote

    // Indica que el modelo SOLO tiene 'created_at' y NO 'updated_at'
    public $timestamps = false; // <-- CAMBIO/ADICIÓN: Muy importante para tablas pivote con solo 'created_at'

    // No es necesario fillable si solo son las claves foráneas y timestamps
    // protected $fillable = [
    //     'user_id',
    //     'office_id',
    // ];

    // Define relaciones inversas si las necesitas para acceder a los modelos relacionados
    public function user(): BelongsTo // <-- Tipado de retorno
    {
        return $this->belongsTo(User::class);
    }

    public function office(): BelongsTo // <-- Tipado de retorno
    {
        return $this->belongsTo(Office::class);
    }
}