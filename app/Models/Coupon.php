<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'code', 'type', 'value', 'min_order_amount', 'max_uses', 'used_count',
        'starts_at', 'ends_at', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isCurrentlyValid(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->ends_at && $this->ends_at->isPast()) {
            return false;
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return false;
        }

        return true;
    }

    public function validityLabel(): string
    {
        if (! $this->is_active) {
            return 'Inactive';
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'Scheduled';
        }
        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'Expired';
        }
        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return 'Fully used';
        }

        return 'Active';
    }

    public function discountFor(float $amount): float
    {
        if ($this->min_order_amount !== null && $amount < (float) $this->min_order_amount) {
            return 0;
        }

        $discount = $this->type === self::TYPE_PERCENT
            ? round($amount * ((float) $this->value / 100), 2)
            : (float) $this->value;

        return max(0, min($discount, $amount));
    }
}
