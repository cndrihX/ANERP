<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchandisingCampaignItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['target_quantity' => 'decimal:3', 'promotional_price' => 'decimal:2'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MerchandisingCampaign::class, 'campaign_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
