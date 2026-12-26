<?php

namespace App\Models;

use App\Support\Duration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Service extends Model
{
    public const ADVANCE_FULL = 'full';

    public const ADVANCE_PERCENT = 'percent';

    public const ADVANCE_FIXED = 'fixed';

    public const DISCOUNT_NONE = 'none';

    public const DISCOUNT_PERCENT = 'percent';

    public const DISCOUNT_FIXED = 'fixed';

    protected $fillable = [
        'service_category_id', 'name', 'slug', 'short_description', 'description',
        'price', 'duration_minutes', 'slot_capacity', 'payment_hold_minutes',
        'advance_type', 'advance_value', 'discount_type', 'discount_value',
        'image', 'is_featured', 'featured_order',
        'is_active', 'display_order', 'meta_title', 'meta_description',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'slot_capacity' => 'integer',
            'payment_hold_minutes' => 'integer',
            'advance_value' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(ServiceAddon::class, 'service_service_addon')
            ->orderBy('display_order')
            ->orderBy('name');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true)->orderBy('featured_order');
    }

    /** Amount taken off the service price by its own discount rule. */
    public function discountAmount(): float
    {
        $price = (float) $this->price;
        $value = (float) ($this->discount_value ?? 0);

        $amount = match ($this->discount_type) {
            self::DISCOUNT_PERCENT => round($price * min(100, max(0, $value)) / 100, 2),
            self::DISCOUNT_FIXED => round(max(0, $value), 2),
            default => 0.0,
        };

        return min($price, $amount);
    }

    public function hasDiscount(): bool
    {
        return $this->discountAmount() > 0;
    }

    /** Service price after its own discount (before add-ons and coupons). */
    public function discountedPrice(): float
    {
        return max(0, round((float) $this->price - $this->discountAmount(), 2));
    }

    /**
     * Advance that must be paid online to confirm a booking of $total
     * (total is after service discount, add-ons and coupon).
     */
    public function advanceAmountFor(float $total): float
    {
        $total = max(0, round($total, 2));
        $value = (float) ($this->advance_value ?? 0);

        $advance = match ($this->advance_type) {
            self::ADVANCE_PERCENT => round($total * min(100, max(0, $value)) / 100, 2),
            self::ADVANCE_FIXED => round(max(0, $value), 2),
            default => $total,
        };

        return min($total, $advance);
    }

    /** Bookings of this service allowed to overlap in one time batch. */
    public function effectiveSlotCapacity(): int
    {
        return max(1, min(50, (int) ($this->slot_capacity ?? 1)));
    }

    /** Slot hold for this service: its override, else the global setting. */
    public function effectivePaymentHoldMinutes(): int
    {
        return Booking::paymentHoldMinutes($this);
    }

    /** Price the customer actually pays for the service (after discount). */
    public function formattedPrice(): string
    {
        return '₹'.number_format($this->discountedPrice(), 0);
    }

    public function formattedOriginalPrice(): string
    {
        return '₹'.number_format((float) $this->price, 0);
    }

    public function formattedDuration(): string
    {
        return Duration::format((int) $this->duration_minutes);
    }

    public function hasCustomImage(): bool
    {
        return filled($this->image);
    }

    public function imageUrl(): string
    {
        if ($this->image) {
            if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
                return $this->image;
            }

            if (str_starts_with($this->image, 'services/') || str_starts_with($this->image, 'media/')) {
                return Storage::disk(\App\Services\MediaDisk::name())->url($this->image);
            }

            return asset($this->image);
        }

        $defaults = [
            'basic-wash' => 'images/car-wash.webp',
            'premium-steam-wash' => 'images/steam-wash.webp',
            'interior-deep-clean' => 'images/interior-detailing.webp',
            'full-detailing' => 'images/full-detailing.webp',
            'engine-bay-steam-clean' => 'images/steam-wash.webp',
            'ceramic-coating' => 'images/ceramic-coating.webp',
            'paint-protection-film' => 'images/ppf.webp',
            'paint-correction' => 'images/detailing.webp',
            'headlight-restoration' => 'images/exterior-detailing.webp',
            'alloy-wheel-care' => 'images/car-wash.webp',
            'leather-conditioning' => 'images/leather-conditioning.webp',
            'monsoon-protection-package' => 'images/premium-wash.webp',
        ];

        return asset($defaults[$this->slug] ?? 'images/car-wash.webp');
    }
}
