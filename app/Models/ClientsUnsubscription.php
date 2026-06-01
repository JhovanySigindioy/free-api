<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory; // <-- Añadido
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientsUnsubscription extends Model
{
    use HasFactory; // <-- Añadido: Permite usar ClientsUnsubscription::factory()->create();

    // No es estrictamente necesario definir protected $table = 'clients_unsubscriptions';
    // ya que Laravel lo deduce correctamente del nombre del modelo ('ClientsUnsubscription').
    // protected $table = 'clients_unsubscriptions';

    protected $fillable = [
        'affiliation_id',
        'paid_date',
        'reason',
        'cost',
        'user_id',
        'observation',
        'paid_status'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'paid_date' => 'datetime', // Asegura que se convierta a objeto Carbon
        'cost' => 'decimal:2',               // Asegura que se convierta a decimal con 2 decimales
    ];

    // Indica que el modelo utiliza las columnas `created_at` y `updated_at`.
    public $timestamps = true; // <-- Añadido explícitamente

    /**
     * Define la relación: Una desuscripción pertenece a una afiliación mensual.
     *
     * @return BelongsTo
     */
    public function affiliation(): BelongsTo
    {
        return $this->belongsTo(MonthlyAffiliation::class, 'affiliation_id');
    }

    /**
     * Define la relación: Una desuscripción fue creada por un usuario.
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        // Laravel asume 'user_id' como la clave foránea por convención.
        return $this->belongsTo(User::class);
    }

    public function paymentStatus(): BelongsTo{
      return $this->belongsTo(PaymentStatus::class, 'paid_status', 'status_name');   
    }
}
