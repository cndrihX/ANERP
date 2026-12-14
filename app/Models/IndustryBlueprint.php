<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class IndustryBlueprint extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'blueprint_json' => 'array',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }
}
