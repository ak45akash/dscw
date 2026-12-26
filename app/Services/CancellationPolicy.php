<?php

namespace App\Services;

use App\Models\Booking;
use Carbon\Carbon;

/**
 * Admin-controlled cancellation policy (Admin > Booking Rules).
 *
 * Default OFF: customers cannot cancel online and are asked to call/WhatsApp.
 * When ON, customers get a signed cancel link; the refundable part of the
 * amount collected online depends on how long before the slot they cancel:
 *  - at least `full_refund_hours` before  -> 100% refund
 *  - later, before the slot               -> late rule (percent refund OR
 *                                            flat cancellation charge)
 *  - at/after slot start (no-show)        -> no_show_refund_percent
 *
 * Note for the business: Razorpay does not return its payment fee on
 * refunds, so even a "full" refund costs the fee on the original payment.
 */
class CancellationPolicy
{
    public const LATE_PERCENT = 'percent';

    public const LATE_FLAT_CHARGE = 'flat_charge';

    public function __construct(private SettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('booking', 'cancellation_enabled', false);
    }

    public function fullRefundHours(): int
    {
        return max(0, (int) $this->settings->get('booking', 'cancellation_full_refund_hours', 24));
    }

    public function lateType(): string
    {
        $type = (string) $this->settings->get('booking', 'cancellation_late_type', self::LATE_PERCENT);

        return in_array($type, [self::LATE_PERCENT, self::LATE_FLAT_CHARGE], true)
            ? $type
            : self::LATE_PERCENT;
    }

    public function lateValue(): float
    {
        return max(0.0, (float) $this->settings->get('booking', 'cancellation_late_value', 50));
    }

    public function noShowRefundPercent(): float
    {
        return max(0.0, min(100.0, (float) $this->settings->get('booking', 'cancellation_no_show_refund_percent', 0)));
    }

    public function slotStart(Booking $booking): Carbon
    {
        return Carbon::parse(
            $booking->booking_date->format('Y-m-d').' '.substr((string) $booking->start_time, 0, 5)
        );
    }

    /**
     * Refundable amount (₹) from what was collected online, if cancelled now.
     * Pay-at-location / unpaid bookings refund 0 (nothing was collected).
     */
    public function refundableAmount(Booking $booking, ?Carbon $now = null): float
    {
        if ($booking->payment_method !== Booking::PAYMENT_ONLINE || ! $booking->isPaid()) {
            return 0.0;
        }

        $collected = round($booking->collectedAmount(), 2);
        $now ??= now();
        $start = $this->slotStart($booking);

        if ($now->greaterThanOrEqualTo($start)) {
            $amount = $collected * $this->noShowRefundPercent() / 100;
        } elseif ($now->diffInMinutes($start) >= $this->fullRefundHours() * 60) {
            $amount = $collected;
        } elseif ($this->lateType() === self::LATE_FLAT_CHARGE) {
            $amount = $collected - $this->lateValue();
        } else {
            $amount = $collected * min(100.0, $this->lateValue()) / 100;
        }

        return round(max(0.0, min($collected, $amount)), 2);
    }

    /** Human-readable summary for confirmation page / cancel page / email. */
    public function summary(): string
    {
        $late = $this->lateType() === self::LATE_FLAT_CHARGE
            ? 'a flat ₹'.number_format($this->lateValue(), 0).' cancellation charge applies'
            : number_format($this->lateValue(), 0).'% of the amount paid online is refunded';

        return 'Free cancellation with full refund up to '.$this->fullRefundHours()
            .' hours before your slot. After that, '.$late
            .'. No-show refund: '.number_format($this->noShowRefundPercent(), 0).'%.';
    }
}
