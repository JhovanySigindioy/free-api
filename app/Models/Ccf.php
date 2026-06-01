<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ccf extends Model
{
    use HasFactory;
    protected $table = 'ccf_list';
    protected $fillable = ['name'];
    public $timestamps = true;
    /**
     * Define la relación: Una CCF puede tener muchas afiliaciones mensuales.
     *
     * @return HasMany
     */
    public function affiliations(): HasMany
    {
        return $this->hasMany(MonthlyAffiliation::class, 'ccf_id');
    }
}