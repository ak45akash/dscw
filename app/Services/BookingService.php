<?php

namespace App\Services;

use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmationMail;
use App\Mail\BookingExpiredMail;
use App\Mail\NewBookingAdminMail;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Location;
use App\Models\Service;
use App\Models\ServiceAddon;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class BookingService
{
    public function __construct(
        private SettingsService $settings,
        private AvailabilityService $availability,
        private RazorpayService $razorpay,
        private AuditLogService $auditLog,
        private CouponService $coupons,
        private SmsService $sms,
        private CancellationPolicy $cancellation,
    ) {}

    /**
     * @param  array{
     *     location_id: int,
     *     service_id: int,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string,
     *     vehicle_make_model: string,
     *     vehicle_plate?: ?string,
     *     notes?: ?string,
     *     booking_date: string,
     *     start_time: string,
     *     payment_method: string,
     *     coupon_code?: ?string,
     *     addon_ids?: list<int>|null,
     * }  $data
     * @return array{booking: Booking, razorpay_order?: array{id: string, amount: int, currency: string, key: string}}
     */
    public function create(array $data, bool $manual = false): array
    {
        if (! $manual && ! $this->settings->get('booking', 'online_bookings_enabled', true)) {
            throw new RuntimeException('Online bookings are currently disabled.');
        }

        $location = Location::query()->active()->findOrFail($data['location_id']);
        $service = Service::query()->active()->findOrFail($data['service_id']);
        $addons = $this->resolveAddons($service, $data['addon_ids'] ?? []);
        $date = Carbon::parse($data['booking_date'])->startOfDay();
        $startTime = Carbon::parse($data['booking_date'].' '.$data['start_time']);
        $extraDuration = (int) $addons->sum('duration_minutes');
        $paymentMethod = $data['payment_method'];

        if ($paymentMethod === Booking::PAYMENT_ONLINE && ! $this->razorpay->isEnabled()) {
            throw new InvalidArgumentException('Online payment is not available. Please choose pay at location.');
        }

        $requireApproval = (bool) $this->settings->get('booking', 'require_admin_approval', false);
        $autoConfirm = (bool) $this->settings->get('booking', 'auto_confirm_bookings', true);

        $status = Booking::STATUS_PENDING;
        $paymentStatus = Booking::PAYMENT_UNPAID;

        if ($paymentMethod === Booking::PAYMENT_AT_LOCATION) {
            if ($manual || (! $requireApproval && $autoConfirm)) {
                $status = Booking::STATUS_CONFIRMED;
            }
        } else {
            $paymentStatus = Booking::PAYMENT_PENDING;
        }

        // Pricing order: service discount first (on the service price only),
        // then add-ons, then coupon on the discounted subtotal. The advance
        // rule is applied last, on the final total.
        $serviceDiscount = $service->discountAmount();
        $basePrice = $service->discountedPrice() + (float) $addons->sum('price');
        $totalDuration = (int) $service->duration_minutes + $extraDuration;

        // Capacity check and insert happen in one transaction. Locking the
        // location row first serialises concurrent bookings for that location
        // (MySQL row lock; a no-op grammar-wise on SQLite, where the write
        // transaction itself serialises), so two requests racing for the last
        // seat cannot both pass the availability check. The availability
        // re-check must be the first plain read after the lock so it sees
        // bookings committed by whoever held the lock before us.
        $booking = DB::transaction(function () use ($data, $location, $service, $addons, $date, $startTime, $extraDuration, $status, $paymentMethod, $paymentStatus, $basePrice, $serviceDiscount, $totalDuration, $manual) {
            Location::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();

            $slots = $this->availability->slotsFor($location, $service, $date, $extraDuration, admin: $manual);
            $match = collect($slots)->firstWhere('start', $startTime->format('H:i'));

            if (! $match) {
                throw new InvalidArgumentException('The selected time slot is no longer available.');
            }

            $endTime = $startTime->copy()->addMinutes($totalDuration);
            $discount = 0.0;
            $couponId = null;
            $couponCode = null;

            if (! empty($data['coupon_code'])) {
                // Lock the coupon row so max_uses cannot be over-redeemed
                // by concurrent bookings either.
                Coupon::query()
                    ->whereRaw('UPPER(code) = ?', [strtoupper(trim((string) $data['coupon_code']))])
                    ->lockForUpdate()
                    ->first();

                $applied = $this->coupons->apply((string) $data['coupon_code'], $basePrice);
                $discount = $applied['discount'];
                $couponId = $applied['coupon']->id;
                $couponCode = $applied['coupon']->code;
            }

            $total = max(0, round($basePrice - $discount, 2));
            $advance = $paymentMethod === Booking::PAYMENT_ONLINE
                ? $service->advanceAmountFor($total)
                : 0.0;

            $booking = Booking::query()->create([
                'reference' => $this->generateReference(),
                'location_id' => $location->id,
                'service_id' => $service->id,
                'coupon_id' => $couponId,
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'customer_phone' => $data['customer_phone'],
                'vehicle_make_model' => $data['vehicle_make_model'],
                'vehicle_plate' => $data['vehicle_plate'] ?? null,
                'notes' => $data['notes'] ?? null,
                'booking_date' => $date->toDateString(),
                'start_time' => $startTime->format('H:i:s'),
                'end_time' => $endTime->format('H:i:s'),
                'ends_at' => $endTime->toDateTimeString(),
                'duration_minutes' => $totalDuration,
                'price' => $total,
                'discount_amount' => $discount,
                'service_discount_amount' => $serviceDiscount,
                'advance_amount' => $advance,
                'amount_paid' => 0,
                'balance_due' => max(0, round($total - $advance, 2)),
                'coupon_code' => $couponCode,
                'status' => $status,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'payment_expires_at' => $paymentMethod === Booking::PAYMENT_ONLINE
                    ? now()->addMinutes($service->effectivePaymentHoldMinutes())
                    : null,
                'confirmed_at' => $status === Booking::STATUS_CONFIRMED ? now() : null,
            ]);

            foreach ($addons as $addon) {
                $booking->addons()->create([
                    'service_addon_id' => $addon->id,
                    'name' => $addon->name,
                    'unit_price' => $addon->price,
                    'duration_minutes' => $addon->duration_minutes,
                    'quantity' => 1,
                ]);
            }

            if ($couponId) {
                Coupon::query()->whereKey($couponId)->increment('used_count');
            }

            return $booking;
        }, 3);

        $result = ['booking' => $booking->load(['location', 'service', 'coupon', 'addons'])];

        if ($paymentMethod === Booking::PAYMENT_ONLINE) {
            try {
                $order = $this->razorpay->createOrder($booking);
            } catch (Throwable $e) {
                // No order means the customer can never pay for this hold;
                // release the slot instead of blocking it until expiry.
                $booking->update([
                    'status' => Booking::STATUS_CANCELLED,
                    'payment_status' => Booking::PAYMENT_FAILED,
                    'cancelled_at' => now(),
                    'payment_expires_at' => null,
                ]);

                throw $e instanceof RuntimeException
                    ? $e
                    : new RuntimeException('Online payment could not be started. Please try again or choose pay at location.');
            }

            $booking->update(['razorpay_order_id' => $order['id']]);
            $result['razorpay_order'] = [
                'id' => $order['id'],
                'amount' => $order['amount'],
                'currency' => $order['currency'],
                'key' => $this->razorpay->keyId(),
            ];
        }

        if ($status === Booking::STATUS_CONFIRMED) {
            $this->sendConfirmationEmails($result['booking']);
            $this->sms->sendConfirmation($result['booking']);
        }

        return $result;
    }

    /**
     * Verify the checkout callback signature and mark the booking paid.
     * Safe to call repeatedly (double submit / webhook racing the callback):
     * an already-paid booking with the same payment id is returned as-is.
     */
    public function verifyOnlinePayment(Booking $booking, string $paymentId, string $signature): Booking
    {
        if (! $booking->razorpay_order_id) {
            throw new InvalidArgumentException('This booking has no payment order.');
        }

        $fresh = $booking->fresh();

        if ($fresh->isPaid() || $fresh->payment_status === Booking::PAYMENT_REFUNDED) {
            if ($fresh->razorpay_payment_id === $paymentId) {
                return $fresh->load(['location', 'service', 'coupon', 'addons']);
            }

            throw new InvalidArgumentException('This booking has already been paid.');
        }

        if (! $this->razorpay->verifyPaymentSignature($booking->razorpay_order_id, $paymentId, $signature)) {
            // Never downgrade a paid booking on a bad signature; the guard
            // above already returned for those.
            Booking::query()
                ->whereKey($booking->id)
                ->whereNotIn('payment_status', [Booking::PAYMENT_PAID, Booking::PAYMENT_REFUNDED])
                ->update(['payment_status' => Booking::PAYMENT_FAILED]);

            throw new InvalidArgumentException('Payment verification failed.');
        }

        return $this->markPaid($booking, $paymentId);
    }

    /**
     * Idempotently record a successful online payment. The row lock plus
     * payment-id/status guards mean verify + webhook (in any order, any
     * number of times) confirm the booking and send the SMS exactly once.
     */
    public function markPaid(Booking $booking, string $paymentId): Booking
    {
        $newlyConfirmed = false;

        $paid = DB::transaction(function () use ($booking, $paymentId, &$newlyConfirmed) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status === Booking::PAYMENT_REFUNDED) {
                return $locked;
            }

            if ($locked->isPaid()) {
                if ($locked->razorpay_payment_id !== $paymentId) {
                    Log::warning('Razorpay payment for already-paid booking ignored', [
                        'reference' => $locked->reference,
                    ]);
                }

                return $locked;
            }

            $requireApproval = (bool) $this->settings->get('booking', 'require_admin_approval', false);

            // A payment that lands after the hold expired (booking already
            // cancelled, slot possibly re-sold) is recorded as paid but does
            // not resurrect the booking; admin refunds it from the panel.
            $status = $locked->status;
            if (in_array($status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
                $status = $requireApproval ? Booking::STATUS_PENDING : Booking::STATUS_CONFIRMED;
            }

            $newlyConfirmed = $status === Booking::STATUS_CONFIRMED
                && $locked->status !== Booking::STATUS_CONFIRMED;

            $collected = $locked->onlinePayableAmount();

            $locked->update([
                'razorpay_payment_id' => $paymentId,
                'amount_paid' => $collected,
                'balance_due' => max(0, round((float) $locked->price - $collected, 2)),
                'payment_status' => Booking::PAYMENT_PAID,
                'paid_at' => $locked->paid_at ?? now(),
                'payment_expires_at' => null,
                'status' => $status,
                'confirmed_at' => $status === Booking::STATUS_CONFIRMED
                    ? ($locked->confirmed_at ?? now())
                    : $locked->confirmed_at,
            ]);

            return $locked;
        }, 3);

        $paid = $paid->fresh(['location', 'service', 'coupon', 'addons']);

        if ($newlyConfirmed) {
            $this->sendConfirmationEmails($paid);
        }

        if ($newlyConfirmed && ! $paid->sms_confirmation_sent_at) {
            $this->sms->sendConfirmation($paid);
        }

        return $paid;
    }

    /**
     * Handle a signature-verified Razorpay webhook payload.
     * Returns the affected booking, or null for events we ignore / unknown
     * orders (acknowledged with 200 so Razorpay stops retrying).
     */
    public function handleRazorpayWebhook(array $payload): ?Booking
    {
        $event = (string) ($payload['event'] ?? '');
        // Refund events carry both payment and refund entities; the refund
        // entity is the one with the refund id/status we record.
        $entity = str_starts_with($event, 'refund.') || $event === 'payment.refunded'
            ? (data_get($payload, 'payload.refund.entity') ?? data_get($payload, 'payload.payment.entity'))
            : (data_get($payload, 'payload.payment.entity')
                ?? data_get($payload, 'payload.refund.entity')
                ?? data_get($payload, 'payload.order.entity'));

        if (! is_array($entity)) {
            return null;
        }

        return match (true) {
            in_array($event, ['payment.captured', 'order.paid'], true) => $this->webhookPaymentCaptured($entity),
            $event === 'payment.failed' => $this->webhookPaymentFailed($entity),
            in_array($event, ['refund.created', 'refund.processed', 'refund.failed', 'payment.refunded'], true) => $this->webhookRefund($event, $entity),
            default => null,
        };
    }

    private function webhookPaymentCaptured(array $entity): ?Booking
    {
        $paymentId = $entity['id'] ?? null;
        $orderId = $entity['order_id'] ?? null;

        // order.paid carries the order entity (id = order id) alongside the
        // payment entity; payment.captured carries the payment entity.
        if (! $orderId && isset($entity['amount_paid'])) {
            $orderId = $entity['id'] ?? null;
            $paymentId = null;
        }

        $booking = $this->findByRazorpayIds($orderId, $paymentId);

        if (! $booking || ! $paymentId) {
            return $booking;
        }

        $amount = $entity['amount'] ?? null;
        if ($amount !== null && (int) $amount !== (int) round($booking->onlinePayableAmount() * 100)) {
            Log::warning('Razorpay webhook amount mismatch; booking not marked paid', [
                'reference' => $booking->reference,
            ]);

            return $booking;
        }

        return $this->markPaid($booking, (string) $paymentId);
    }

    private function webhookPaymentFailed(array $entity): ?Booking
    {
        $booking = $this->findByRazorpayIds($entity['order_id'] ?? null, $entity['id'] ?? null);

        if (! $booking) {
            return null;
        }

        // A failed attempt can still be retried in checkout, so only record
        // the failure; the slot is released by payment-hold expiry, and a
        // later capture still confirms via markPaid().
        Booking::query()
            ->whereKey($booking->id)
            ->whereNotIn('payment_status', [Booking::PAYMENT_PAID, Booking::PAYMENT_REFUNDED])
            ->update([
                'payment_status' => Booking::PAYMENT_FAILED,
                'razorpay_payment_id' => $booking->razorpay_payment_id ?: ($entity['id'] ?? null),
            ]);

        return $booking->fresh();
    }

    private function webhookRefund(string $event, array $entity): ?Booking
    {
        // refund.* entities are refunds; payment.refunded carries the payment.
        $isRefundEntity = isset($entity['payment_id']);
        $refundId = $isRefundEntity ? ($entity['id'] ?? null) : null;
        $paymentId = $isRefundEntity ? $entity['payment_id'] : ($entity['id'] ?? null);

        // Match by refund id, falling back to payment id for refunds started
        // directly in the Razorpay dashboard.
        $booking = Booking::query()
            ->where(function ($q) use ($refundId, $paymentId) {
                if ($refundId) {
                    $q->where('razorpay_refund_id', $refundId);
                }
                if ($paymentId) {
                    $q->orWhere('razorpay_payment_id', $paymentId);
                }
            })
            ->first();

        if (! $booking) {
            return null;
        }

        $refundStatus = match ($entity['status'] ?? null) {
            Booking::REFUND_PROCESSED, 'refunded' => Booking::REFUND_PROCESSED,
            Booking::REFUND_FAILED => Booking::REFUND_FAILED,
            Booking::REFUND_PENDING => Booking::REFUND_PENDING,
            default => match ($event) {
                'refund.processed', 'payment.refunded' => Booking::REFUND_PROCESSED,
                'refund.failed' => Booking::REFUND_FAILED,
                default => Booking::REFUND_PENDING,
            },
        };

        return DB::transaction(function () use ($booking, $refundId, $refundStatus, $entity) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            // Never let a stale "pending" event undo a processed refund.
            if ($locked->refund_status === Booking::REFUND_PROCESSED
                && $refundStatus !== Booking::REFUND_PROCESSED) {
                return $locked;
            }

            $processed = $refundStatus === Booking::REFUND_PROCESSED;

            $locked->update([
                'razorpay_refund_id' => $refundId ?: $locked->razorpay_refund_id,
                'refund_status' => $refundStatus,
                'refund_amount' => isset($entity['amount'])
                    ? round(((int) $entity['amount']) / 100, 2)
                    : $locked->refund_amount,
                'refunded_at' => $processed ? ($locked->refunded_at ?? now()) : $locked->refunded_at,
                'payment_status' => $processed
                    ? Booking::PAYMENT_REFUNDED
                    : ($locked->payment_status === Booking::PAYMENT_REFUNDED
                        ? Booking::PAYMENT_REFUNDED
                        : Booking::PAYMENT_PAID),
            ]);

            return $locked;
        }, 3);
    }

    private function findByRazorpayIds(?string $orderId, ?string $paymentId): ?Booking
    {
        if (! $orderId && ! $paymentId) {
            return null;
        }

        return Booking::query()
            ->where(function ($q) use ($orderId, $paymentId) {
                if ($orderId) {
                    $q->where('razorpay_order_id', $orderId);
                }
                if ($paymentId) {
                    $q->orWhere('razorpay_payment_id', $paymentId);
                }
            })
            ->first();
    }

    /**
     * Cancel online bookings whose payment hold lapsed, releasing their
     * slots. Returns how many were expired.
     */
    public function expireUnpaidBookings(): int
    {
        $ids = Booking::query()
            ->expiredUnpaidOnline()
            ->where('status', Booking::STATUS_PENDING)
            ->pluck('id');

        $expired = 0;

        foreach ($ids as $id) {
            $didExpire = DB::transaction(function () use ($id) {
                $locked = Booking::query()->whereKey($id)->lockForUpdate()->first();

                // Re-check under the lock: a payment may have landed since
                // the candidate list was built.
                if (! $locked
                    || $locked->status !== Booking::STATUS_PENDING
                    || $locked->isPaid()
                    || $locked->payment_status === Booking::PAYMENT_REFUNDED
                    || ! Booking::query()->whereKey($id)->expiredUnpaidOnline()->exists()) {
                    return false;
                }

                $locked->update([
                    'status' => Booking::STATUS_CANCELLED,
                    'payment_status' => Booking::PAYMENT_FAILED,
                    'cancelled_at' => now(),
                    'payment_expires_at' => null,
                ]);

                return true;
            }, 3);

            if ($didExpire) {
                $expired++;
                $booking = Booking::query()->with(['location', 'service'])->find($id);
                if ($booking) {
                    $this->sendExpiryEmail($booking);
                }
            }
        }

        return $expired;
    }

    /**
     * Admin-initiated full refund. Idempotent: a booking with a pending or
     * processed refund returns as-is without calling Razorpay again. The row
     * lock is held across the API call so concurrent clicks cannot refund
     * twice; a failed attempt is recorded and may be retried.
     */
    public function refund(Booking $booking): Booking
    {
        $failure = null;

        $result = DB::transaction(function () use ($booking, &$failure) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_method !== Booking::PAYMENT_ONLINE || ! $locked->razorpay_payment_id) {
                throw new InvalidArgumentException('Only online-paid bookings can be refunded via Razorpay.');
            }

            if (in_array($locked->refund_status, [Booking::REFUND_PENDING, Booking::REFUND_PROCESSED], true)
                || $locked->payment_status === Booking::PAYMENT_REFUNDED) {
                return $locked;
            }

            if (! $locked->isPaid()) {
                throw new InvalidArgumentException('This booking is not paid, so there is nothing to refund.');
            }

            try {
                $refund = $this->razorpay->refund($locked);
            } catch (Throwable $e) {
                $locked->update(['refund_status' => Booking::REFUND_FAILED]);
                $failure = $e;

                return $locked;
            }

            $processed = $refund['status'] === Booking::REFUND_PROCESSED;

            $locked->update([
                'razorpay_refund_id' => $refund['id'],
                'refund_status' => $refund['status'],
                'refund_amount' => round($refund['amount'] / 100, 2),
                'refunded_at' => $processed ? now() : null,
                'payment_status' => $processed ? Booking::PAYMENT_REFUNDED : Booking::PAYMENT_PAID,
            ]);

            $this->auditLog->log(
                module: 'bookings',
                action: 'refund_initiated',
                auditable: $locked,
                newValues: [
                    'reference' => $locked->reference,
                    'refund_id' => $refund['id'],
                    'refund_status' => $refund['status'],
                    'refund_amount' => round($refund['amount'] / 100, 2),
                ],
            );

            return $locked;
        }, 3);

        if ($failure) {
            throw $failure instanceof RuntimeException
                ? $failure
                : new RuntimeException('Razorpay refund failed. Please try again or refund from the Razorpay dashboard.');
        }

        return $result->fresh(['location', 'service', 'coupon', 'addons']);
    }

    /**
     * Customer self-cancellation via the signed link. Only when the admin
     * cancellation policy toggle is ON. Idempotent: cancelling an already
     * cancelled booking returns it as-is (no second refund/email). The
     * refundable part of the online advance is refunded via Razorpay;
     * if the refund API fails the booking still cancels and the refund is
     * marked failed so admin can retry from the panel.
     */
    public function cancelByCustomer(Booking $booking): Booking
    {
        if (! $this->cancellation->enabled()) {
            throw new InvalidArgumentException('Online cancellation is not enabled. Please call or WhatsApp us to cancel.');
        }

        $alreadyCancelled = false;
        $refundAmount = 0.0;

        $result = DB::transaction(function () use ($booking, &$alreadyCancelled, &$refundAmount) {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Booking::STATUS_CANCELLED) {
                $alreadyCancelled = true;
                $refundAmount = (float) ($locked->refund_amount ?? 0);

                return $locked;
            }

            if (! $locked->isCancellable()) {
                throw new InvalidArgumentException('This booking can no longer be cancelled online. Please call or WhatsApp us.');
            }

            $refundAmount = $this->cancellation->refundableAmount($locked);
            $updates = [
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ];

            if ($refundAmount > 0 && $locked->razorpay_payment_id
                && ! in_array($locked->refund_status, [Booking::REFUND_PENDING, Booking::REFUND_PROCESSED], true)) {
                try {
                    $refund = $this->razorpay->refund($locked, $refundAmount);
                    $processed = $refund['status'] === Booking::REFUND_PROCESSED;
                    $updates += [
                        'razorpay_refund_id' => $refund['id'],
                        'refund_status' => $refund['status'],
                        'refund_amount' => round($refund['amount'] / 100, 2),
                        'refunded_at' => $processed ? now() : null,
                        'payment_status' => $processed && $refundAmount >= $locked->collectedAmount()
                            ? Booking::PAYMENT_REFUNDED
                            : $locked->payment_status,
                    ];
                    $refundAmount = round($refund['amount'] / 100, 2);
                } catch (Throwable) {
                    $updates += [
                        'refund_status' => Booking::REFUND_FAILED,
                        'refund_amount' => $refundAmount,
                    ];
                }
            }

            $locked->update($updates);

            $this->auditLog->log(
                module: 'bookings',
                action: 'cancelled_by_customer',
                auditable: $locked,
                newValues: [
                    'reference' => $locked->reference,
                    'refund_amount' => $refundAmount,
                    'refund_status' => $locked->refund_status,
                ],
            );

            return $locked;
        }, 3);

        $result = $result->fresh(['location', 'service', 'coupon', 'addons']);

        if (! $alreadyCancelled) {
            $this->sendCancellationEmails($result, $refundAmount);
        }

        return $result;
    }

    public function updateStatus(Booking $booking, string $status): Booking
    {
        $allowed = [
            Booking::STATUS_PENDING,
            Booking::STATUS_CONFIRMED,
            Booking::STATUS_COMPLETED,
            Booking::STATUS_CANCELLED,
            Booking::STATUS_NO_SHOW,
        ];

        if (! in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid booking status.');
        }

        $old = $booking->status;

        if ($status !== $old && ! in_array($status, $booking->allowedNextStatuses(), true)) {
            throw new InvalidArgumentException(
                'A '.str_replace('_', ' ', $old).' booking cannot be moved to '.str_replace('_', ' ', $status).'.'
            );
        }

        $updates = [
            'status' => $status,
            'confirmed_at' => $status === Booking::STATUS_CONFIRMED ? ($booking->confirmed_at ?? now()) : $booking->confirmed_at,
            'cancelled_at' => $status === Booking::STATUS_CANCELLED ? now() : $booking->cancelled_at,
        ];

        // Completing a pay-at-location booking means the balance was
        // collected at the counter.
        if ($status === Booking::STATUS_COMPLETED && $booking->payment_method === Booking::PAYMENT_AT_LOCATION) {
            $updates['amount_paid'] = (float) $booking->price;
            $updates['balance_due'] = 0;
            $updates['payment_status'] = Booking::PAYMENT_PAID;
            $updates['paid_at'] = $booking->paid_at ?? now();
        }

        $booking->update($updates);

        $this->auditLog->log(
            module: 'bookings',
            action: 'status_updated',
            oldValues: ['status' => $old],
            newValues: ['status' => $status, 'reference' => $booking->reference],
        );

        $booking = $booking->fresh(['location', 'service', 'coupon', 'addons']);

        if ($status === Booking::STATUS_CONFIRMED && $old !== Booking::STATUS_CONFIRMED) {
            $this->sendConfirmationEmails($booking);

            if (! $booking->sms_confirmation_sent_at) {
                $this->sms->sendConfirmation($booking);
            }
        }

        if ($status === Booking::STATUS_CANCELLED && $old !== Booking::STATUS_CANCELLED) {
            $this->sendCancellationEmails($booking, 0.0);
        }

        return $booking;
    }

    /** Admin reschedule: slot/capacity/blocked-date rules re-checked, self excluded. */
    public function reschedule(Booking $booking, string $date, string $startTime): Booking
    {
        if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
            throw new InvalidArgumentException('Only pending or confirmed bookings can be rescheduled.');
        }

        $booking->loadMissing(['location', 'service', 'addons']);
        $newDate = Carbon::parse($date)->startOfDay();
        $newStart = Carbon::parse($date.' '.$startTime);
        $extra = max(0, (int) $booking->duration_minutes - (int) $booking->service->duration_minutes);

        return DB::transaction(function () use ($booking, $newDate, $newStart, $extra, $startTime) {
            Location::query()->whereKey($booking->location_id)->lockForUpdate()->firstOrFail();

            $slots = $this->availability->slotsFor(
                $booking->location, $booking->service, $newDate, $extra,
                excludeBookingId: $booking->id, admin: true,
            );

            if (! collect($slots)->firstWhere('start', $newStart->format('H:i'))) {
                throw new InvalidArgumentException('The selected time slot is not available for rescheduling.');
            }

            $old = $booking->booking_date->toDateString().' '.$booking->start_time;
            $end = $newStart->copy()->addMinutes((int) $booking->duration_minutes);

            $booking->update([
                'booking_date' => $newDate->toDateString(),
                'start_time' => $newStart->format('H:i:s'),
                'end_time' => $end->format('H:i:s'),
                'ends_at' => $end->toDateTimeString(),
            ]);

            $this->auditLog->log('bookings', 'rescheduled', $booking,
                ['slot' => $old], ['slot' => $newDate->toDateString().' '.$startTime, 'reference' => $booking->reference]);

            return $booking->fresh(['location', 'service', 'coupon', 'addons']);
        }, 3);
    }

    /**
     * @param  list<int|string>|null  $addonIds
     * @return Collection<int, ServiceAddon>
     */
    public function resolveAddons(Service $service, ?array $addonIds): Collection
    {
        $ids = collect($addonIds ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $addons = $service->addons()
            ->where('service_addons.is_active', true)
            ->whereIn('service_addons.id', $ids)
            ->get();

        if ($addons->count() !== $ids->count()) {
            throw new InvalidArgumentException('One or more selected add-ons are not available for this service.');
        }

        return $addons;
    }

    /**
     * Confirmation emails go to BOTH the customer and the owner, and only
     * once the booking is confirmed (online payment success, pay-at-location
     * auto-confirm, or admin approval). Pending/unpaid bookings get neither.
     */
    private function sendConfirmationEmails(Booking $booking): void
    {
        $booking->loadMissing(['location', 'service']);

        try {
            Mail::to($booking->customer_email)->send(new BookingConfirmationMail($booking));
        } catch (Throwable) {
            // Mail failures must not block booking/payment (shared hosting / misconfigured SMTP).
        }

        $ownerEmail = $this->settings->get('booking', 'notification_email')
            ?: $this->settings->get('business', 'email');
        if (filled($ownerEmail)) {
            try {
                Mail::to($ownerEmail)->send(new NewBookingAdminMail($booking));
            } catch (Throwable) {
                // Same as above.
            }
        }
    }

    /** Cancellation: email BOTH the customer and the owner. */
    private function sendCancellationEmails(Booking $booking, float $refundAmount): void
    {
        $booking->loadMissing(['location', 'service']);

        try {
            Mail::to($booking->customer_email)->send(new BookingCancelledMail($booking, $refundAmount));
        } catch (Throwable) {
            // Mail failures must not block cancellation.
        }

        $ownerEmail = $this->settings->get('booking', 'notification_email')
            ?: $this->settings->get('business', 'email');
        if (filled($ownerEmail)) {
            try {
                Mail::to($ownerEmail)->send(new BookingCancelledMail($booking, $refundAmount, forOwner: true));
            } catch (Throwable) {
                // Same as above.
            }
        }
    }

    /** Unpaid hold lapsed: tell the customer only, slot is released. */
    private function sendExpiryEmail(Booking $booking): void
    {
        try {
            Mail::to($booking->customer_email)->send(new BookingExpiredMail($booking));
        } catch (Throwable) {
            // Same as above.
        }
    }

    private function generateReference(): string
    {
        do {
            $reference = 'DSCW-'.strtoupper(Str::random(8));
        } while (Booking::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
