<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LicenseInvoice extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tax_snapshot' => 'array',
            'due_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function items(): HasMany { return $this->hasMany(LicenseInvoiceItem::class, 'invoice_id'); }
    public function proposal(): BelongsTo { return $this->belongsTo(OrgArchitectureProposal::class, 'proposal_id'); }
    public function license(): BelongsTo { return $this->belongsTo(CompanyLicense::class, 'license_id'); }
}
