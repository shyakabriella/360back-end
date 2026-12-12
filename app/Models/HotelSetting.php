<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotelSetting extends Model
{
    protected $fillable = ['currency', 'timezone', 'language', 'tax_rate', 'service_charge_rate', 'operations'];

    protected function casts(): array
    {
        return ['configuration' => 'array', 'operations' => 'array', 'tax_rate' => 'decimal:2', 'service_charge_rate' => 'decimal:2'];
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
