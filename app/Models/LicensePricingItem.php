<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LicensePricingItem extends Model
{
    protected $table = 'license_pricing_catalogue';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'gst_rate' => 'decimal:4',
            'gst_applicable' => 'boolean',
            'is_active' => 'boolean',
            'effective_from' => 'immutable_date',
            'effective_until' => 'immutable_date',
            'metadata' => 'array',
        ];
    }
}
