<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientPhone extends Model
{
    use HasFactory;

    // Asume que la tabla se llama 'client_phones' (Laravel la infiere de 'ClientPhone')
    protected $table = 'client_phones';

    protected $fillable = [
        'client_id',
        'phone_number',
    ];

    public $timestamps = true; // Asume que tienes created_at y updated_at

    /**
     * Define la relación: Un teléfono pertenece a un cliente.
     *
     * @return BelongsTo
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
