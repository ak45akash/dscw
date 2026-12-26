<?php

namespace Tests\Feature;

use App\Mail\BookingCancelledMail;
use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use App\Services\BookingService;
use App\Services\CancellationPolicy;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Cancellation policy toggle: OFF by default (no cancel link, route blocked
 * by policy), ON = signed cancel link, policy-based refund, both emails.
 */
class CancellationPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        config([
            'services.razorpay.key' => 'rzp_test_example',
            'services.razorpay.secret' => 'test-secret',
            'services.razorpay.webhook_secret' => 'test-webhook-secret',
        ]);
        app(SettingsService::class)->set('booking', 'notification_email', 'owner@example.com', 'string');
    }

    private function paidBooking(int $daysAhead, string $startTime = '10:00'): Booking
    {
        return Booking::query()->create([
            'reference' => 'DSCW-CANCEL'.random_int(1000, 9999),
            'location_id' => Location::query()->firstOrFail()->id,
            'service_id' => Service::query()->firstOrFail()->id,
            'customer_name' => 'Test Driver',
            'customer_email' => 'driver@example.com',
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => now()->addDays($daysAhead)->toDateString(),
            'start_time' => $startTime,
            'end_time' => '11:00',
            'duration_minutes' => 60,
            'price' => 1000,
            'advance_amount' => 1000,
            'amount_paid' => 1000,
            'balance_due' => 0,
            'status' => Booking::STATUS_CONFIRMED,
            'payment_method' => Booking::PAYMENT_ONLINE,
            'payment_status' => Booking::PAYMENT_PAID,
            'razorpay_order_id' => 'order_cancel123',
            'razorpay_payment_id' => 'pay_cancel123',
            'paid_at' => now(),
            'confirmed_at' => now(),
        ]);
    }

    private function enablePolicy(array $overrides = []): void
    {
        $settings = app(SettingsService::class);
        $settings->set('booking', 'cancellation_enabled', true, 'boolean');
        foreach ($overrides as $key => $value) {
            $settings->set('booking', $key, $value, is_int($value) ? 'integer' : 'string');
        }
    }

    private function fakeRefund(int $amountPaise): void
    {
        Http::fake([
            'api.razorpay.com/v1/payments/*/refund' => Http::response([
                'id' => 'rfnd_cancel123', 'status' => 'processed', 'amount' => $amountPaise,
            ], 200),
        ]);
    }

    public function test_toggle_off_by_default_no_cancel_link_and_cancel_blocked(): void
    {
        $this->assertFalse(app(CancellationPolicy::class)->enabled());

        $booking = $this->paidBooking(3);

        $this->get(route('booking.confirmation', $booking->reference))
            ->assertOk()
            ->assertDontSee('Cancel this booking')
            ->assertSee('call or WhatsApp');

        $mail = new BookingConfirmationMail($booking);
        $this->assertNull($mail->cancelUrl);

        $url = URL::signedRoute('booking.cancel', ['reference' => $booking->reference]);
        $this->get($url)->assertOk()->assertSee('Online cancellation is currently not available');
        $this->post($url)->assertSessionHasErrors('cancel');
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_unsigned_cancel_link_is_rejected(): void
    {
        $this->enablePolicy();
        $booking = $this->paidBooking(3);

        $this->get(route('booking.cancel', $booking->reference))->assertForbidden();
    }

    public function test_full_refund_window_cancels_refunds_and_emails_both(): void
    {
        $this->enablePolicy(['cancellation_full_refund_hours' => 24]);
        $this->fakeRefund(100000);
        $booking = $this->paidBooking(3);

        $this->get(route('booking.confirmation', $booking->reference))
            ->assertOk()->assertSee('Cancel this booking');

        $url = URL::signedRoute('booking.cancel', ['reference' => $booking->reference]);
        $this->get($url)->assertOk()->assertSee('₹1,000 will be refunded');
        $this->post($url)->assertRedirect(route('booking.confirmation', $booking->reference));

        $fresh = $booking->fresh();
        $this->assertSame(Booking::STATUS_CANCELLED, $fresh->status);
        $this->assertSame('1000.00', (string) $fresh->refund_amount);
        $this->assertSame(Booking::REFUND_PROCESSED, $fresh->refund_status);
        Mail::assertSent(BookingCancelledMail::class, fn ($m) => $m->hasTo('driver@example.com'));
        Mail::assertSent(BookingCancelledMail::class, fn ($m) => $m->hasTo('owner@example.com'));
    }

    public function test_late_cancellation_partial_percent_refund_and_idempotent(): void
    {
        // Slot tomorrow 10:00 but full-refund window is 48h -> late rule 50%.
        $this->enablePolicy([
            'cancellation_full_refund_hours' => 48,
            'cancellation_late_type' => 'percent',
            'cancellation_late_value' => 50,
        ]);
        $this->fakeRefund(50000);
        $booking = $this->paidBooking(1);

        $this->assertSame(500.0, app(CancellationPolicy::class)->refundableAmount($booking));

        $url = URL::signedRoute('booking.cancel', ['reference' => $booking->reference]);
        $this->post($url)->assertRedirect();
        $this->assertSame('500.00', (string) $booking->fresh()->refund_amount);

        // Second cancel: idempotent, no second refund call / email.
        Mail::fake();
        $again = app(BookingService::class)->cancelByCustomer($booking->fresh());
        $this->assertSame(Booking::STATUS_CANCELLED, $again->status);
        Mail::assertNothingSent();
        Http::assertSentCount(1);
    }

    public function test_late_flat_charge_and_no_show_rules(): void
    {
        $this->enablePolicy([
            'cancellation_full_refund_hours' => 48,
            'cancellation_late_type' => 'flat_charge',
            'cancellation_late_value' => 150,
            'cancellation_no_show_refund_percent' => 0,
        ]);
        $policy = app(CancellationPolicy::class);

        $late = $this->paidBooking(1);
        $this->assertSame(850.0, $policy->refundableAmount($late));

        $noShow = $this->paidBooking(0, now()->subHour()->format('H:i'));
        $this->assertSame(0.0, $policy->refundableAmount($noShow));
    }
}
