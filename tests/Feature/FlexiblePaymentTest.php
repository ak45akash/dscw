<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin-flexible pricing: payment hold (global + per-service), partial
 * advance per service, and per-service discount (flat/percentage) applied
 * before coupons.
 */
class FlexiblePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        config([
            'services.razorpay.key' => 'rzp_test_example',
            'services.razorpay.secret' => 'test-secret',
            'services.razorpay.webhook_secret' => 'test-webhook-secret',
        ]);
        app(SettingsService::class)->set('payment', 'razorpay_enabled', true, 'boolean');
    }

    private function service(array $overrides = []): Service
    {
        $service = Service::query()->active()->orderBy('duration_minutes')->firstOrFail();
        $service->update(array_merge([
            'price' => 1000,
            'payment_hold_minutes' => null,
            'advance_type' => 'full',
            'advance_value' => null,
            'discount_type' => 'none',
            'discount_value' => null,
        ], $overrides));

        return $service->fresh();
    }

    private function bookOnline(Service $service, array $extra = []): array
    {
        $location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $date = now()->next('Tuesday')->startOfDay();
        $slots = app(AvailabilityService::class)->slotsFor($location, $service, $date);
        $this->assertNotEmpty($slots);

        return app(BookingService::class)->create(array_merge([
            'location_id' => $location->id,
            'service_id' => $service->id,
            'customer_name' => 'Test Driver',
            'customer_email' => 'driver@example.com',
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => $date->toDateString(),
            'start_time' => $slots[0]['start'],
            'payment_method' => 'online',
        ], $extra));
    }

    private function fakeRazorpayOrder(): void
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => function ($request) {
                return Http::response([
                    'id' => 'order_flex123',
                    'amount' => $request['amount'],
                    'currency' => 'INR',
                ], 200);
            },
            'api.razorpay.com/*' => Http::response(['id' => 'rfnd_flex', 'status' => 'processed', 'amount' => 20000], 200),
        ]);
    }

    public function test_default_hold_is_five_minutes_and_global_setting_controls_it(): void
    {
        $this->assertSame(5, Booking::paymentHoldMinutes());

        app(SettingsService::class)->set('booking', 'payment_hold_minutes', 3, 'integer');
        $this->assertSame(3, Booking::paymentHoldMinutes());
    }

    public function test_per_service_hold_override_wins_and_booking_expires_after_it(): void
    {
        $this->fakeRazorpayOrder();
        app(SettingsService::class)->set('booking', 'payment_hold_minutes', 5, 'integer');
        $service = $this->service(['payment_hold_minutes' => 3]);

        $result = $this->bookOnline($service);
        $booking = $result['booking'];

        $this->assertEqualsWithDelta(
            now()->addMinutes(3)->timestamp,
            $booking->payment_expires_at->timestamp,
            5,
        );

        // Still holding at 2 minutes, expired (slot released) after 3.
        $this->travel(2)->minutes();
        $this->assertSame(0, app(BookingService::class)->expireUnpaidBookings());
        $this->travel(2)->minutes();
        $this->assertSame(1, app(BookingService::class)->expireUnpaidBookings());
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_percent_advance_charges_only_advance_and_tracks_balance(): void
    {
        $this->fakeRazorpayOrder();
        $service = $this->service(['advance_type' => 'percent', 'advance_value' => 20]);

        $result = $this->bookOnline($service);
        $booking = $result['booking'];

        $this->assertSame('1000.00', (string) $booking->price);
        $this->assertSame('200.00', (string) $booking->advance_amount);
        $this->assertSame('800.00', (string) $booking->balance_due);
        $this->assertSame(20000, $result['razorpay_order']['amount']);

        // Paying the advance confirms; balance stays due at the location.
        $signature = hash_hmac('sha256', 'order_flex123|pay_flex', 'test-secret');
        app(BookingService::class)->verifyOnlinePayment($booking, 'pay_flex', $signature);

        $paid = $booking->fresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $paid->status);
        $this->assertSame('200.00', (string) $paid->amount_paid);
        $this->assertSame('800.00', (string) $paid->balance_due);
    }

    public function test_flat_advance_and_refund_only_refunds_collected_amount(): void
    {
        $this->fakeRazorpayOrder();
        $service = $this->service(['advance_type' => 'fixed', 'advance_value' => 200]);

        $result = $this->bookOnline($service);
        $booking = $result['booking'];
        $this->assertSame(20000, $result['razorpay_order']['amount']);

        $signature = hash_hmac('sha256', 'order_flex123|pay_flex', 'test-secret');
        app(BookingService::class)->verifyOnlinePayment($booking, 'pay_flex', $signature);

        app(BookingService::class)->refund($booking->fresh());

        Http::assertSent(fn ($request) => str_contains($request->url(), '/refund')
            && $request['amount'] === 20000);
        $this->assertSame('200.00', (string) $booking->fresh()->refund_amount);
    }

    public function test_advance_is_capped_at_total(): void
    {
        $service = $this->service(['advance_type' => 'fixed', 'advance_value' => 5000]);
        $this->assertSame(1000.0, $service->advanceAmountFor(1000));

        $service->update(['advance_type' => 'percent', 'advance_value' => 150]);
        $this->assertSame(1000.0, $service->fresh()->advanceAmountFor(1000));
    }

    public function test_service_discount_percent_and_flat(): void
    {
        $service = $this->service(['discount_type' => 'percent', 'discount_value' => 10]);
        $this->assertSame(100.0, $service->discountAmount());
        $this->assertSame(900.0, $service->discountedPrice());
        $this->assertTrue($service->hasDiscount());

        $service->update(['discount_type' => 'fixed', 'discount_value' => 150]);
        $service = $service->fresh();
        $this->assertSame(150.0, $service->discountAmount());
        $this->assertSame(850.0, $service->discountedPrice());
    }

    public function test_discount_applies_before_coupon_and_advance_on_final_total(): void
    {
        $this->fakeRazorpayOrder();
        Coupon::query()->create([
            'code' => 'FLEX10', 'type' => 'percent', 'value' => 10, 'is_active' => true,
        ]);
        // ₹1000 - 10% service discount = ₹900; coupon 10% of ₹900 = ₹90;
        // total ₹810; 50% advance = ₹405.
        $service = $this->service([
            'discount_type' => 'percent', 'discount_value' => 10,
            'advance_type' => 'percent', 'advance_value' => 50,
        ]);

        $result = $this->bookOnline($service, ['coupon_code' => 'FLEX10']);
        $booking = $result['booking'];

        $this->assertSame('810.00', (string) $booking->price);
        $this->assertSame('100.00', (string) $booking->service_discount_amount);
        $this->assertSame('90.00', (string) $booking->discount_amount);
        $this->assertSame('405.00', (string) $booking->advance_amount);
        $this->assertSame('405.00', (string) $booking->balance_due);
        $this->assertSame(40500, $result['razorpay_order']['amount']);
    }

    public function test_pay_at_location_unchanged_with_discount(): void
    {
        $service = $this->service([
            'discount_type' => 'fixed', 'discount_value' => 100,
            'advance_type' => 'percent', 'advance_value' => 20,
        ]);
        $location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $date = now()->next('Tuesday')->startOfDay();
        $slots = app(AvailabilityService::class)->slotsFor($location, $service, $date);

        $result = app(BookingService::class)->create([
            'location_id' => $location->id,
            'service_id' => $service->id,
            'customer_name' => 'Test Driver',
            'customer_email' => 'driver@example.com',
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => $date->toDateString(),
            'start_time' => $slots[0]['start'],
            'payment_method' => 'at_location',
        ]);

        $booking = $result['booking'];
        $this->assertSame('900.00', (string) $booking->price);
        $this->assertSame('0.00', (string) $booking->advance_amount);
        $this->assertSame('900.00', (string) $booking->balance_due);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
    }

    public function test_admin_can_save_service_pricing_rules_and_global_hold(): void
    {
        $admin = User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
        $service = $this->service();

        $this->actingAs($admin)->put(route('admin.services.update', $service), [
            'name' => $service->name,
            'short_description' => $service->short_description,
            'description' => $service->description,
            'price' => 1000,
            'duration_minutes' => $service->duration_minutes,
            'payment_hold_minutes' => 4,
            'advance_type' => 'percent',
            'advance_value' => 25,
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'is_active' => 1,
        ])->assertRedirect(route('admin.services.index'));

        $saved = $service->fresh();
        $this->assertSame(4, $saved->payment_hold_minutes);
        $this->assertSame('percent', $saved->advance_type);
        $this->assertSame('25.00', (string) $saved->advance_value);
        $this->assertSame('fixed', $saved->discount_type);
        $this->assertSame('100.00', (string) $saved->discount_value);

        $booking = app(SettingsService::class)->getGroup('booking');
        $this->actingAs($admin)->put(route('admin.settings.booking.update'), array_merge([
            'max_advance_days' => $booking['max_advance_days'] ?? 30,
            'slot_interval_minutes' => $booking['slot_interval_minutes'] ?? 60,
            'default_duration_minutes' => $booking['default_duration_minutes'] ?? 60,
            'buffer_minutes' => $booking['buffer_minutes'] ?? 15,
            'max_bookings_per_day' => $booking['max_bookings_per_day'] ?? 20,
            'max_bookings_per_slot' => $booking['max_bookings_per_slot'] ?? 2,
            'payment_hold_minutes' => 3,
            'online_bookings_enabled' => 1,
            'same_day_bookings' => 1,
            'auto_confirm_bookings' => 1,
        ]))->assertRedirect(route('admin.settings.booking'));

        $this->assertSame(3, Booking::paymentHoldMinutes());
    }

    public function test_admin_validation_rejects_bad_pricing_rules(): void
    {
        $admin = User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
        $service = $this->service();
        $payload = [
            'name' => $service->name,
            'short_description' => $service->short_description,
            'description' => $service->description,
            'price' => 1000,
            'duration_minutes' => $service->duration_minutes,
            'is_active' => 1,
        ];

        // Flat discount not less than price.
        $this->actingAs($admin)->put(route('admin.services.update', $service), array_merge($payload, [
            'advance_type' => 'full', 'discount_type' => 'fixed', 'discount_value' => 1000,
        ]))->assertSessionHasErrors('discount_value');

        // Advance percentage out of range.
        $this->actingAs($admin)->put(route('admin.services.update', $service), array_merge($payload, [
            'advance_type' => 'percent', 'advance_value' => 150, 'discount_type' => 'none',
        ]))->assertSessionHasErrors('advance_value');

        // Hold out of range.
        $this->actingAs($admin)->put(route('admin.services.update', $service), array_merge($payload, [
            'payment_hold_minutes' => 90, 'advance_type' => 'full', 'discount_type' => 'none',
        ]))->assertSessionHasErrors('payment_hold_minutes');
    }
}
