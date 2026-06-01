<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject; // Importar la interfaz JWTSubject
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable implements JWTSubject
{
    use Notifiable, HasFactory;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        // 'remember_token' // Generalmente no es necesario en $fillable
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed', // <-- CAMBIO IMPORTANTE: Para Laravel 10+ y hashing automático
    ];

    public $timestamps = true;

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        // <-- CAMBIO IMPORTANTE: Incluir datos del usuario en los claims del token
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->is_active,
        ];
    }

    public function roleRelation(): BelongsTo
    {
        return $this->belongsTo(UserRole::class, 'role', 'role_name');
    }

    public function offices(): BelongsToMany
    {
        return $this->belongsToMany(Office::class, 'user_offices', 'user_id', 'office_id')
                     ->withTimestamps();
    }

    public function affiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class);
    }

    public function deletedAffiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class, 'deleted_by_user_id');
    }

    public function unsubscriptions(): HasMany
    {
        return $this->hasMany(ClientsUnsubscription::class);
    }

    /**
     * Define la relación: Un usuario puede generar muchas facturas.
     * <-- CAMBIO IMPORTANTE: Nueva relación 'facturas'
     * @return HasMany
     */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }
}