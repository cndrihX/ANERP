<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Company extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_sandbox' => 'boolean',
            'sandbox_expires_at' => 'immutable_datetime',
            'promoted_at' => 'immutable_datetime',
        ];
    }

    public function scopeSandboxes(Builder $query): Builder
    {
        return $query->where('is_sandbox', true);
    }

    public function isSandbox(): bool
    {
        return (bool) $this->is_sandbox && $this->promoted_at === null;
    }

    public function branches(): HasMany { return $this->hasMany(Branch::class); }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['branch_id', 'role_code', 'is_active', 'resigned_from_role_code'])
            ->withTimestamps();
    }
}
