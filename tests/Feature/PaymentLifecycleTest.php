<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

class PaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'test-webhook-secret';

    private const KEY_SECRET = 'test-key-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        config([
            'services.razorpay.key' => 'rzp_test_example',
            'services.razorpay.secret' => self::KEY_SECRET,
            'services.razorpay.webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    private function makeBooking(array $overrides = []): Booking
    {
        $location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $service = Service::query()->active()->orderBy('duration_minutes')->firstOrFail();
        $date = now()->next('Tuesday')->startOfDay();

        return Booking::query()->create(array_merge([
            'reference' => 'DSCW-TEST'.fake()->unique()->numerify('####'),
            'location_id' => $location->id,
            'service_id' => $service->id,
            'customer_name' => 'Test Driver',
            'customer_email' => 'driver@example.com',
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => $date->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:45:00',
            'duration_minutes' => 45,
            'price' => 1000,
            'status' => Booking::STATUS_PENDING,
            'payment_method' => Booking::PAYMENT_ONLINE,
            'payment_status' => Booking::PAYMENT_PENDING,
            'razorpay_order_id' => 'order_test123',
            'payment_expires_at' => now()->addMinutes(20),
        ], $overrides));
    }

    private function postWebhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);
        $signature ??= hash_hmac('sha256', $body, self::WEBHOOK_SECRET);

        return $this->call('POST', route('razorpay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
        ], $body);
    }

    private function capturedPayload(string $paymentId = 'pay_test123', int $amount = 100000): array
    {
        return [
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => $paymentId,
                'order_id' => 'order_test123',
                'amount' => $amount,
                'status' => 'captured',
            ]]],
        ];
    }

    public function test_app_timezone_is_asia_kolkata(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        $this->assertSame('Asia/Kolkata', now()->timezoneName);
    }

    public function test_webhook_route_is_csrf_exempt(): void
    {
        $route = Route::getRoutes()->getByName('razorpay.webhook');

        $this->assertContains(ValidateCsrfToken::class, $route->excludedMiddleware());
    }

    public function test_webhook_with_invalid_signature_is_rejected(): void
    {
        $booking = $this->makeBooking();

        $this->postWebhook($this->capturedPayload(), 'not-a-valid-signature')
            ->assertStatus(400);

        $this->assertSame(Booking::PAYMENT_PENDING, $booking->fresh()->payment_status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_webhook_without_configured_secret_returns_503(): void
    {
        config(['services.razorpay.webhook_secret' => null]);
        $this->makeBooking();

        $this->postWebhook($this->capturedPayload())->assertStatus(503);
    }

    public function test_valid_webhook_marks_paid_and_is_idempotent_with_verify(): void
    {
        $booking = $this->makeBooking();

        $this->postWebhook($this->capturedPayload())->assertOk();

        $paid = $booking->fresh();
        $this->assertSame(Booking::PAYMENT_PAID, $paid->payment_status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $paid->status);
        $this->assertSame('pay_test123', $paid->razorpay_payment_id);
        $this->assertNotNull($paid->paid_at);
        $this->assertNull($paid->payment_expires_at);
        $confirmedAt = $paid->confirmed_at;

        // Repeat webhook delivery: no change.
        $this->travel(5)->minutes();
        $this->postWebhook($this->capturedPayload())->assertOk();
        $this->assertTrue($confirmedAt->equalTo($booking->fresh()->confirmed_at));

        // Checkout verify after the webhook: also a no-op success, twice.
        $signature = hash_hmac('sha256', 'order_test123|pay_test123', self::KEY_SECRET);
        foreach ([1, 2] as $attempt) {
            $this->postJson(route('booking.payment.verify'), [
                'reference' => $booking->reference,
                'razorpay_order_id' => 'order_test123',
                'razorpay_payment_id' => 'pay_test123',
                'razorpay_signature' => $signature,
            ])->assertOk();
        }

        $this->assertSame(Booking::PAYMENT_PAID, $booking->fresh()->payment_status);
        $this->assertTrue($confirmedAt->equalTo($booking->fresh()->confirmed_at));
    }

    public function test_verify_first_then_webhook_and_bad_signature_never_downgrades_paid(): void
    {
        $booking = $this->makeBooking();
        $signature = hash_hmac('sha256', 'order_test123|pay_test123', self::KEY_SECRET);

        $this->postJson(route('booking.payment.verify'), [
            'reference' => $booking->reference,
            'razorpay_order_id' => 'order_test123',
            'razorpay_payment_id' => 'pay_test123',
            'razorpay_signature' => $signature,
        ])->assertOk();

        $this->postWebhook($this->capturedPayload())->assertOk();
        $this->assertSame(Booking::PAYMENT_PAID, $booking->fresh()->payment_status);

        // A later payment.failed webhook must not downgrade a paid booking.
        $this->postWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_test123',
                'order_id' => 'order_test123',
                'amount' => 100000,
                'status' => 'failed',
            ]]],
        ])->assertOk();
        $this->assertSame(Booking::PAYMENT_PAID, $booking->fresh()->payment_status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_webhook_amount_mismatch_does_not_mark_paid(): void
    {
        $booking = $this->makeBooking();

        $this->postWebhook($this->capturedPayload(amount: 50000))->assertOk();

        $this->assertSame(Booking::PAYMENT_PENDING, $booking->fresh()->payment_status);
    }

    public function test_unpaid_online_booking_expires_and_releases_slot(): void
    {
        app(SettingsService::class)->set('booking', 'max_bookings_per_slot', 1, 'integer');

        $location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $service = Service::query()->active()->orderBy('duration_minutes')->firstOrFail();
        $date = now()->next('Tuesday')->startOfDay();
        $availability = app(AvailabilityService::class);

        $slots = $availability->slotsFor($location, $service, $date);
        $this->assertNotEmpty($slots);
        $slot = $slots[0];

        $booking = $this->makeBooking([
            'booking_date' => $date->toDateString(),
            'start_time' => $slot['start'].':00',
            'end_time' => $slot['end'].':00',
            'duration_minutes' => $service->duration_minutes,
        ]);

        // Fresh payment hold occupies the only seat.
        $starts = collect($availability->slotsFor($location, $service, $date))->pluck('start');
        $this->assertNotContains($slot['start'], $starts);

        // Hold lapses: slot is free again even before the command runs...
        $booking->update(['payment_expires_at' => now()->subMinute()]);
        $starts = collect($availability->slotsFor($location, $service, $date))->pluck('start');
        $this->assertContains($slot['start'], $starts);

        // ...and the scheduled command cancels the stale booking.
        $this->artisan('bookings:expire-unpaid-payments')
            ->expectsOutputToContain('Expired unpaid online bookings: 1')
            ->assertExitCode(0);

        $expired = $booking->fresh();
        $this->assertSame(Booking::STATUS_CANCELLED, $expired->status);
        $this->assertSame(Booking::PAYMENT_FAILED, $expired->payment_status);
        $this->assertNotNull($expired->cancelled_at);
    }

    public function test_expiry_ignores_paid_and_pay_at_location_bookings(): void
    {
        $paid = $this->makeBooking([
            'reference' => 'DSCW-PAID0001',
            'payment_status' => Booking::PAYMENT_PAID,
            'status' => Booking::STATUS_CONFIRMED,
            'payment_expires_at' => now()->subHour(),
        ]);
        $atLocation = $this->makeBooking([
            'reference' => 'DSCW-ATLOC001',
            'payment_method' => Booking::PAYMENT_AT_LOCATION,
            'payment_status' => Booking::PAYMENT_UNPAID,
            'razorpay_order_id' => null,
            'payment_expires_at' => null,
        ]);

        $this->assertSame(0, app(BookingService::class)->expireUnpaidBookings());
        $this->assertSame(Booking::STATUS_CONFIRMED, $paid->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $atLocation->fresh()->status);
    }

    public function test_last_seat_cannot_be_booked_twice(): void
    {
        app(SettingsService::class)->set('booking', 'max_bookings_per_slot', 1, 'integer');

        $location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $service = Service::query()->active()->orderBy('duration_minutes')->firstOrFail();
        $date = now()->next('Wednesday')->startOfDay();
        $slots = app(AvailabilityService::class)->slotsFor($location, $service, $date);
        $this->assertNotEmpty($slots);

        $data = [
            'location_id' => $location->id,
            'service_id' => $service->id,
            'customer_name' => 'Test Driver',
            'customer_email' => 'driver@example.com',
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => $date->toDateString(),
            'start_time' => $slots[0]['start'],
            'payment_method' => 'at_location',
        ];

        // Sequential equivalent of the concurrent race: create() re-checks
        // capacity inside a transaction after locking the location row, so
        // the second request for the last seat is rejected.
        app(BookingService::class)->create($data);

        $this->expectException(InvalidArgumentException::class);
        app(BookingService::class)->create($data);
    }

    public function test_admin_refund_success_is_recorded_and_idempotent(): void
    {
        Http::fake([
            'api.razorpay.com/*' => Http::response([
                'id' => 'rfnd_test123',
                'status' => 'processed',
                'amount' => 100000,
            ], 200),
        ]);

        $booking = $this->makeBooking([
            'payment_status' => Booking::PAYMENT_PAID,
            'status' => Booking::STATUS_CONFIRMED,
            'razorpay_payment_id' => 'pay_test123',
            'paid_at' => now(),
            'payment_expires_at' => null,
        ]);
        $admin = User::query()->where('email', config('dscw.admin.email'))->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.bookings.refund', $booking))
            ->assertRedirect()
            ->assertSessionHas('success');

        $refunded = $booking->fresh();
        $this->assertSame('rfnd_test123', $refunded->razorpay_refund_id);
        $this->assertSame(Booking::REFUND_PROCESSED, $refunded->refund_status);
        $this->assertSame('1000.00', (string) $refunded->refund_amount);
        $this->assertSame(Booking::PAYMENT_REFUNDED, $refunded->payment_status);
        $this->assertNotNull($refunded->refunded_at);

        // Second click must not call Razorpay again.
        $this->actingAs($admin)
            ->post(route('admin.bookings.refund', $booking))
            ->assertRedirect();
        Http::assertSentCount(1);
    }

    public function test_admin_refund_failure_is_recorded_and_can_be_retried(): void
    {
        Http::fakeSequence('api.razorpay.com/*')
            ->push(['error' => ['description' => 'The payment has already been refunded fully']], 400)
            ->push(['id' => 'rfnd_retry1', 'status' => 'pending', 'amount' => 100000], 200);

        $booking = $this->makeBooking([
            'payment_status' => Booking::PAYMENT_PAID,
            'status' => Booking::STATUS_CONFIRMED,
            'razorpay_payment_id' => 'pay_test123',
            'paid_at' => now(),
            'payment_expires_at' => null,
        ]);
        $admin = User::query()->where('email', config('dscw.admin.email'))->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.bookings.refund', $booking))
            ->assertRedirect()
            ->assertSessionHasErrors('refund');

        $failed = $booking->fresh();
        $this->assertSame(Booking::REFUND_FAILED, $failed->refund_status);
        $this->assertSame(Booking::PAYMENT_PAID, $failed->payment_status);
        $this->assertNull($failed->razorpay_refund_id);

        $this->actingAs($admin)
            ->post(route('admin.bookings.refund', $booking))
            ->assertRedirect()
            ->assertSessionHas('success');

        $retried = $booking->fresh();
        $this->assertSame('rfnd_retry1', $retried->razorpay_refund_id);
        $this->assertSame(Booking::REFUND_PENDING, $retried->refund_status);
        // Still "paid" until Razorpay processes the refund (webhook flips it).
        $this->assertSame(Booking::PAYMENT_PAID, $retried->payment_status);

        // Refund-processed webhook completes the lifecycle, idempotently.
        $payload = [
            'event' => 'refund.processed',
            'payload' => ['refund' => ['entity' => [
                'id' => 'rfnd_retry1',
                'payment_id' => 'pay_test123',
                'amount' => 100000,
                'status' => 'processed',
            ]]],
        ];
        $this->postWebhook($payload)->assertOk();
        $this->postWebhook($payload)->assertOk();

        $done = $booking->fresh();
        $this->assertSame(Booking::REFUND_PROCESSED, $done->refund_status);
        $this->assertSame(Booking::PAYMENT_REFUNDED, $done->payment_status);
        $this->assertNotNull($done->refunded_at);
    }

    public function test_admin_refund_without_razorpay_keys_shows_clear_error(): void
    {
        Http::fake();
        config(['services.razorpay.key' => null, 'services.razorpay.secret' => null]);
        app(SettingsService::class)->set('payment', 'razorpay_key_id', '', 'string', true);

        $booking = $this->makeBooking([
            'payment_status' => Booking::PAYMENT_PAID,
            'status' => Booking::STATUS_CONFIRMED,
            'razorpay_payment_id' => 'pay_test123',
            'paid_at' => now(),
            'payment_expires_at' => null,
        ]);
        $admin = User::query()->where('email', config('dscw.admin.email'))->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.bookings.refund', $booking))
            ->assertRedirect()
            ->assertSessionHasErrors('refund');

        Http::assertNothingSent();
        $this->assertSame(Booking::PAYMENT_PAID, $booking->fresh()->payment_status);
    }

    public function test_refund_rejected_for_unpaid_or_pay_at_location_booking(): void
    {
        Http::fake();
        $admin = User::query()->where('email', config('dscw.admin.email'))->firstOrFail();

        $atLocation = $this->makeBooking([
            'payment_method' => Booking::PAYMENT_AT_LOCATION,
            'payment_status' => Booking::PAYMENT_UNPAID,
            'razorpay_order_id' => null,
            'payment_expires_at' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.bookings.refund', $atLocation))
            ->assertRedirect()
            ->assertSessionHasErrors('refund');

        Http::assertNothingSent();
    }

    public function test_admin_seeder_requires_env_and_never_resets_password(): void
    {
        User::query()->delete();

        config(['dscw.admin.email' => null, 'dscw.admin.password' => null]);
        $this->seed(AdminUserSeeder::class);
        $this->assertSame(0, User::query()->count());

        config(['dscw.admin.email' => 'owner@example.com', 'dscw.admin.password' => 'a-strong-test-password']);
        $this->seed(AdminUserSeeder::class);

        $admin = User::query()->where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('a-strong-test-password', $admin->password));
        $this->assertTrue($admin->hasRole('super_admin'));

        // Re-seeding with a different env password must not reset it.
        config(['dscw.admin.password' => 'some-other-password']);
        $this->seed(AdminUserSeeder::class);
        $this->assertTrue(Hash::check('a-strong-test-password', $admin->fresh()->password));
    }
}
