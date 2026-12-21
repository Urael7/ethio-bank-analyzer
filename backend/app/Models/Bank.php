<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bank extends Model
{
    protected $fillable = ['code', 'name', 'ownership', 'website'];

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(FinancialMetric::class);
    }
}
