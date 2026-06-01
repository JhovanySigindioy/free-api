<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany; 

class Arl extends Model
{
    use HasFactory;
    protected $table = 'arl_list';
    protected $fillable = ['name'];
    public $timestamps = true;
    /**
     * Define la relación: Una ARL puede tener muchas afiliaciones mensuales.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class, 'arl_id');
    }
}