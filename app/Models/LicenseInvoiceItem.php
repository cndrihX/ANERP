<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LicenseInvoiceItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(LicenseInvoice::class, 'invoice_id'); }
}
