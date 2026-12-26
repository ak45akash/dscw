<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmationMail;
use App\Mail\BookingExpiredMail;
use App\Mail\NewBookingAdminMail;
use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Booking emails: confirmation goes to customer AND owner only once the
 * booking is confirmed; unpaid expiry emails the customer only.
 */
class BookingEmailTest extends TestCase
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
        app(SettingsService::class)->set('payment', 'razorpay_enabled', true, 'boolean');
        app(SettingsService::class)->set('booking', 'notification_email', 'owner@example.com', 'string');
    }

    private function book(string $paymentMethod): Booking
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_email123', 'amount' => 100000, 'currency' => 'INR',
            ], 200),
        ]);

        $location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $service = Service::query()->active()->orderBy('duration_minutes')->firstOrFail();
        $date = now()->next('Tuesday')->startOfDay();
        $slots = app(AvailabilityService::class)->slotsFor($location, $service, $date);
        $this->assertNotEmpty($slots);

        return app(BookingService::class)->create([
            'location_id' => $location->id,
            'service_id' => $service->id,
            'customer_name' => 'Test Driver',
            'customer_email' => 'driver@example.com',
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => $date->toDateString(),
            'start_time' => $slots[0]['start'],
            'payment_method' => $paymentMethod,
        ])['booking'];
    }

    public function test_pay_at_location_confirmation_emails_customer_and_owner(): void
    {
        $booking = $this->book(Booking::PAYMENT_AT_LOCATION);

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        Mail::assertSent(BookingConfirmationMail::class, fn ($mail) => $mail->hasTo('driver@example.com'));
        Mail::assertSent(NewBookingAdminMail::class, fn ($mail) => $mail->hasTo('owner@example.com'));
        Mail::assertNotSent(BookingExpiredMail::class);
    }

    public function test_pending_online_booking_emails_nobody_until_paid(): void
    {
        $booking = $this->book(Booking::PAYMENT_ONLINE);

        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        Mail::assertNothingSent();

        $signature = hash_hmac('sha256', 'order_email123|pay_email', 'test-secret');
        app(BookingService::class)->verifyOnlinePayment($booking, 'pay_email', $signature);

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        Mail::assertSent(BookingConfirmationMail::class, 1);
        Mail::assertSent(NewBookingAdminMail::class, fn ($mail) => $mail->hasTo('owner@example.com'));

        // Idempotent re-verify must not resend.
        app(BookingService::class)->verifyOnlinePayment($booking->fresh(), 'pay_email', $signature);
        Mail::assertSent(BookingConfirmationMail::class, 1);
        Mail::assertSent(NewBookingAdminMail::class, 1);
    }

    public function test_expired_unpaid_booking_emails_customer_only(): void
    {
        $booking = $this->book(Booking::PAYMENT_ONLINE);
        Mail::assertNothingSent();

        $booking->update(['payment_expires_at' => now()->subMinute()]);
        $this->assertSame(1, app(BookingService::class)->expireUnpaidBookings());

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        Mail::assertSent(BookingExpiredMail::class, fn ($mail) => $mail->hasTo('driver@example.com'));
        Mail::assertNotSent(NewBookingAdminMail::class);
        Mail::assertNotSent(BookingConfirmationMail::class);
    }

    public function test_owner_email_falls_back_to_business_email(): void
    {
        app(SettingsService::class)->set('booking', 'notification_email', '', 'string');
        $businessEmail = app(SettingsService::class)->get('business', 'email');
        $this->assertNotEmpty($businessEmail);

        $this->book(Booking::PAYMENT_AT_LOCATION);

        Mail::assertSent(NewBookingAdminMail::class, fn ($mail) => $mail->hasTo($businessEmail));
    }
}
