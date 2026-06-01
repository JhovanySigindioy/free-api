<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserRole extends Model
{
    use HasFactory;

    protected $table = 'user_roles'; // Especifica el nombre de la tabla
    protected $primaryKey = 'role_name'; // Especifica la clave primaria
    public $incrementing = false; // Indica que la clave primaria no es auto-incremental
    protected $keyType = 'string'; // Indica que la clave primaria es un string

    protected $fillable = [
        'role_name',
    ];

    // Un rol puede tener muchos usuarios
    public function users()
    {
        return $this->hasMany(User::class, 'role', 'role_name');
    }
}