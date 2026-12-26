<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Per-service slot capacity (workers per time batch, no worker profiles)
 * and full duration control (30 minutes … 12 hours … 1 day+).
 */
class SlotCapacityDurationTest extends TestCase
{
    use RefreshDatabase;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->location = Location::query()->where('slug', 'sector-66')->firstOrFail();

        config([
            'services.razorpay.key' => 'rzp_test_example',
            'services.razorpay.secret' => 'test-secret',
            'services.razorpay.webhook_secret' => 'test-webhook-secret',
        ]);
        app(SettingsService::class)->set('payment', 'razorpay_enabled', true, 'boolean');
        app(SettingsService::class)->set('booking', 'buffer_minutes', 0, 'integer');
    }

    private function service(array $overrides = []): Service
    {
        $service = Service::query()->active()->orderBy('duration_minutes')->firstOrFail();
        $service->update(array_merge([
            'price' => 1000,
            'duration_minutes' => 30,
            'slot_capacity' => 1,
            'advance_type' => 'full',
            'advance_value' => null,
            'discount_type' => 'none',
            'discount_value' => null,
        ], $overrides));

        return $service->fresh();
    }

    private function book(Service $service, string $date, string $start, string $method = 'at_location', string $email = 'driver@example.com'): Booking
    {
        return app(BookingService::class)->create([
            'location_id' => $this->location->id,
            'service_id' => $service->id,
            'customer_name' => 'Test Driver',
            'customer_email' => $email,
            'customer_phone' => '+919999999999',
            'vehicle_make_model' => 'Honda City',
            'booking_date' => $date,
            'start_time' => $start,
            'payment_method' => $method,
        ])['booking'];
    }

    private function firstSlot(Service $service, $date): array
    {
        $slots = app(AvailabilityService::class)->slotsFor($this->location, $service, $date);
        $this->assertNotEmpty($slots, 'Expected at least one slot');

        return $slots[0];
    }

    public function test_capacity_four_allows_four_bookings_and_blocks_fifth(): void
    {
        $service = $this->service(['slot_capacity' => 4]);
        $date = now()->next('Tuesday')->startOfDay();
        $slot = $this->firstSlot($service, $date);
        $this->assertSame(4, $slot['remaining']);

        for ($i = 1; $i <= 4; $i++) {
            $booking = $this->book($service, $date->toDateString(), $slot['start'], email: "cap{$i}@example.com");
            $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        }

        $starts = collect(app(AvailabilityService::class)->slotsFor($this->location, $service, $date))
            ->pluck('start');
        $this->assertNotContains($slot['start'], $starts);

        $this->expectException(InvalidArgumentException::class);
        $this->book($service, $date->toDateString(), $slot['start'], email: 'cap5@example.com');
    }

    public function test_capacity_is_per_service(): void
    {
        $basic = $this->service(['slot_capacity' => 4]);
        $other = Service::query()->active()->whereKeyNot($basic->id)->orderBy('duration_minutes')->firstOrFail();
        $other->update(['duration_minutes' => 30, 'slot_capacity' => 1]);
        $other = $other->fresh();

        $date = now()->next('Tuesday')->startOfDay();
        $slot = $this->firstSlot($basic, $date);

        // Fill Basic Wash capacity; the other service still has its own seat.
        for ($i = 1; $i <= 4; $i++) {
            $this->book($basic, $date->toDateString(), $slot['start'], email: "basic{$i}@example.com");
        }
        $otherBooking = $this->book($other, $date->toDateString(), $slot['start'], email: 'other@example.com');
        $this->assertSame(Booking::STATUS_CONFIRMED, $otherBooking->status);

        // …but the other service allows only one at that time.
        $this->expectException(InvalidArgumentException::class);
        $this->book($other, $date->toDateString(), $slot['start'], email: 'other2@example.com');
    }

    public function test_cancelled_slot_is_available_again_immediately(): void
    {
        $service = $this->service(['slot_capacity' => 1]);
        $date = now()->next('Tuesday')->startOfDay();
        $slot = $this->firstSlot($service, $date);

        $booking = $this->book($service, $date->toDateString(), $slot['start']);

        $starts = collect(app(AvailabilityService::class)->slotsFor($this->location, $service, $date))->pluck('start');
        $this->assertNotContains($slot['start'], $starts);

        $booking->update(['status' => Booking::STATUS_CANCELLED, 'cancelled_at' => now()]);

        // No waiting period: the very next availability check frees it.
        $starts = collect(app(AvailabilityService::class)->slotsFor($this->location, $service, $date))->pluck('start');
        $this->assertContains($slot['start'], $starts);

        $rebooked = $this->book($service, $date->toDateString(), $slot['start'], email: 'again@example.com');
        $this->assertSame(Booking::STATUS_CONFIRMED, $rebooked->status);
    }

    public function test_admin_can_save_capacity_and_duration_presets(): void
    {
        $admin = User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
        $service = $this->service();

        $payload = [
            'name' => $service->name,
            'short_description' => $service->short_description,
            'description' => $service->description,
            'price' => 1000,
            'slot_capacity' => 4,
            'duration_days' => 0,
            'duration_hours' => 12,
            'duration_part_minutes' => 0,
            'duration_minutes' => 720,
            'is_active' => 1,
        ];

        $this->actingAs($admin)
            ->put(route('admin.services.update', $service), $payload)
            ->assertRedirect(route('admin.services.index'));

        $saved = $service->fresh();
        $this->assertSame(4, $saved->slot_capacity);
        $this->assertSame(720, (int) $saved->duration_minutes);
        $this->assertSame('12 hours', $saved->formattedDuration());

        // 1 day preset via parts, and capacity validation.
        $this->actingAs($admin)->put(route('admin.services.update', $service), array_merge($payload, [
            'duration_days' => 1, 'duration_hours' => 0, 'duration_minutes' => 1440,
        ]))->assertRedirect(route('admin.services.index'));
        $this->assertSame('1 day', $service->fresh()->formattedDuration());

        $this->actingAs($admin)->put(route('admin.services.update', $service), array_merge($payload, [
            'slot_capacity' => 51,
        ]))->assertSessionHasErrors('slot_capacity');

        $this->actingAs($admin)
            ->get(route('admin.services.edit', $service))
            ->assertOk()
            ->assertSee('Slots per time batch')
            ->assertSee('12 hours')
            ->assertSee('1 day');
    }

    public function test_twelve_hour_and_one_day_services_are_bookable_and_block_overlap(): void
    {
        foreach ([720 => '12 hours', 1440 => '1 day'] as $minutes => $label) {
            Booking::query()->delete();
            $service = $this->service(['duration_minutes' => $minutes, 'slot_capacity' => 1]);
            $this->assertSame($label, $service->formattedDuration());

            $date = now()->next('Tuesday')->startOfDay();
            $slot = $this->firstSlot($service, $date);
            $booking = $this->book($service, $date->toDateString(), $slot['start']);

            $this->assertSame($minutes, (int) $booking->startsAt()->diffInMinutes($booking->endsAt()));
            $this->assertTrue($booking->endsAt()->gt($date->copy()->endOfDay()) || $minutes === 720);

            // Same start next day is still inside a 1-day booking's window
            // only when it truly overlaps; a second same-time booking today
            // must always be rejected at capacity 1.
            try {
                $this->book($service, $date->toDateString(), $slot['start'], email: 'clash@example.com');
                $this->fail("Overlapping {$label} booking should be rejected");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_one_day_booking_blocks_next_day_until_it_ends(): void
    {
        $service = $this->service(['duration_minutes' => 1440, 'slot_capacity' => 1]);
        $date = now()->next('Tuesday')->startOfDay();
        $slot = $this->firstSlot($service, $date);
        $this->book($service, $date->toDateString(), $slot['start']);

        // Next morning, before the 24h job ends, no start is available
        // until the end time; starts at/after the end are fine.
        $nextDay = $date->copy()->addDay();
        $starts = collect(app(AvailabilityService::class)->slotsFor($this->location, $service, $nextDay))
            ->pluck('start');
        foreach ($starts as $start) {
            $this->assertGreaterThanOrEqual($slot['start'], $start);
        }
    }

    public function test_partial_advance_online_and_onsite_booking_still_work_with_capacity(): void
    {
        Http::fake([
            'api.razorpay.com/v1/orders' => fn ($request) => Http::response([
                'id' => 'order_cap123', 'amount' => $request['amount'], 'currency' => 'INR',
            ], 200),
            'api.razorpay.com/*' => Http::response(['id' => 'rfnd_cap', 'status' => 'processed'], 200),
        ]);

        $service = $this->service([
            'slot_capacity' => 4,
            'advance_type' => 'percent',
            'advance_value' => 20,
        ]);
        $date = now()->next('Tuesday')->startOfDay();
        $slot = $this->firstSlot($service, $date);

        $online = $this->book($service, $date->toDateString(), $slot['start'], method: 'online');
        $this->assertSame('200.00', (string) $online->advance_amount);
        $this->assertSame('800.00', (string) $online->balance_due);
        $this->assertSame(Booking::PAYMENT_PENDING, $online->payment_status);

        $onsite = $this->book($service, $date->toDateString(), $slot['start'], email: 'onsite@example.com');
        $this->assertSame(Booking::STATUS_CONFIRMED, $onsite->status);
        $this->assertSame(Booking::PAYMENT_AT_LOCATION, $onsite->payment_method);
    }
}
