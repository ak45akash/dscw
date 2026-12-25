<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NO_SHOW = 'no_show';

    public const PAYMENT_ONLINE = 'online';

    public const PAYMENT_AT_LOCATION = 'at_location';

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PENDING = 'pending';

    public const PAYMENT_PAID = 'paid';

    public const PAYMENT_FAILED = 'failed';

    public const PAYMENT_REFUNDED = 'refunded';

    public const REFUND_PENDING = 'pending';

    public const REFUND_PROCESSED = 'processed';

    public const REFUND_FAILED = 'failed';

    protected $fillable = [
        'reference', 'location_id', 'service_id', 'coupon_id', 'customer_name', 'customer_email',
        'customer_phone', 'vehicle_make_model', 'vehicle_plate', 'notes',
        'booking_date', 'start_time', 'end_time', 'duration_minutes', 'price',
        'discount_amount', 'coupon_code',
        'status', 'payment_method', 'payment_status', 'razorpay_order_id',
        'razorpay_payment_id', 'payment_expires_at', 'paid_at',
        'razorpay_refund_id', 'refund_status', 'refund_amount', 'refunded_at',
        'confirmed_at', 'cancelled_at',
        'sms_reminder_sent_at', 'sms_confirmation_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'payment_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'refund_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'sms_reminder_sent_at' => 'datetime',
            'sms_confirmation_sent_at' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(BookingServiceAddon::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNotIn('status', [self::STATUS_CANCELLED]);
    }

    /** Minutes an unpaid online booking holds its slot (clamped to 15–30). */
    public static function paymentHoldMinutes(): int
    {
        return max(15, min(30, (int) config('dscw.booking.payment_hold_minutes', 20)));
    }

    /**
     * Bookings that currently occupy slot capacity: not cancelled, and not an
     * online booking whose payment hold has lapsed (legacy rows without an
     * explicit expiry fall back to created_at + hold window).
     */
    public function scopeOccupyingSlot($query)
    {
        return $query->active()->whereNot(fn ($q) => $q->expiredUnpaidOnline());
    }

    /** Online bookings still awaiting payment past their hold window. */
    public function scopeExpiredUnpaidOnline($query)
    {
        $legacyCutoff = now()->subMinutes(self::paymentHoldMinutes());

        return $query
            ->where('payment_method', self::PAYMENT_ONLINE)
            ->whereIn('payment_status', [self::PAYMENT_PENDING, self::PAYMENT_UNPAID, self::PAYMENT_FAILED])
            ->where(function ($q) use ($legacyCutoff) {
                $q->where(fn ($inner) => $inner
                    ->whereNotNull('payment_expires_at')
                    ->where('payment_expires_at', '<=', now()))
                    ->orWhere(fn ($inner) => $inner
                        ->whereNull('payment_expires_at')
                        ->where('created_at', '<=', $legacyCutoff));
            });
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    public function scopeToday($query)
    {
        return $query->whereDate('booking_date', today());
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_CONFIRMED], true);
    }

    public function formattedPrice(): string
    {
        return '₹'.number_format((float) $this->price, 0);
    }

    public function statusLabel(): string
    {
        return str_replace('_', ' ', ucfirst($this->status));
    }
}
