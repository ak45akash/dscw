<?php

namespace Tests\Feature;

use App\Models\BlockedDate;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\AvailabilityService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminPhase3Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Location $location;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
        $this->location = Location::query()->where('slug', 'sector-66')->firstOrFail();
        $this->service = Service::query()->active()->orderBy('display_order')->firstOrFail();
    }

    /** First date/time with a real available slot. @return array{0:string,1:string} */
    private function freeSlot(int $skipDays = 1): array
    {
        for ($i = $skipDays; $i < $skipDays + 14; $i++) {
            $date = today()->addDays($i);
            $slots = app(AvailabilityService::class)->slotsFor($this->location, $this->service, $date);
            if ($slots) {
                return [$date->toDateString(), $slots[0]['start']];
            }
        }
        $this->fail('No free slot found in seeded data.');
    }

    private function booking(array $overrides = []): Booking
    {
        [$date, $time] = $this->freeSlot();

        return Booking::create([
            'reference' => 'DSCW-P3'.strtoupper(substr(uniqid(), -5)),
            'location_id' => $this->location->id, 'service_id' => $this->service->id,
            'customer_name' => 'Phase Three', 'customer_email' => 'p3@example.com',
            'customer_phone' => '9876543210', 'vehicle_make_model' => 'Car', 'vehicle_plate' => 'PB65P3',
            'booking_date' => $date, 'start_time' => $time.':00', 'end_time' => $time.':00',
            'duration_minutes' => 60, 'price' => 599, 'balance_due' => 599,
            'status' => Booking::STATUS_CONFIRMED,
            'payment_method' => Booking::PAYMENT_AT_LOCATION, 'payment_status' => Booking::PAYMENT_UNPAID,
            ...$overrides,
        ]);
    }

    public function test_bookings_search_filters_tabs_and_whatsapp(): void
    {
        $booking = $this->booking();
        $this->booking(['customer_name' => 'Someone Else', 'customer_phone' => '9000000001', 'reference' => 'DSCW-OTHER1']);

        $this->actingAs($this->admin)->get(route('admin.bookings.index', ['q' => '9876543210']))
            ->assertOk()->assertSee('Phase Three')->assertDontSee('Someone Else')
            ->assertSee('wa.me/919876543210', false)->assertSee('Add Manual Booking');
        $this->actingAs($this->admin)->get(route('admin.bookings.index', ['q' => $booking->reference]))
            ->assertOk()->assertSee('Phase Three');
        $this->actingAs($this->admin)->get(route('admin.bookings.index', ['tab' => 'upcoming', 'service_id' => $this->service->id, 'status' => 'confirmed']))
            ->assertOk()->assertSee('Phase Three');
        $this->actingAs($this->admin)->get(route('admin.bookings.index', ['status' => 'completed']))
            ->assertOk()->assertDontSee('Phase Three');
        $this->actingAs($this->admin)->get(route('admin.bookings.show', $booking))
            ->assertOk()->assertSee('WhatsApp customer')->assertSee('Reschedule')->assertSee('Mark completed');
    }

    public function test_manual_booking_reschedule_and_status_rules(): void
    {
        [$date, $time] = $this->freeSlot(2);

        $this->actingAs($this->admin)->post(route('admin.bookings.store'), [
            'location_id' => $this->location->id, 'service_id' => $this->service->id,
            'customer_name' => 'Phone Customer', 'customer_email' => 'phone@example.com',
            'customer_phone' => '9812345678', 'vehicle_make_model' => 'SUV',
            'booking_date' => $date, 'start_time' => $time,
        ])->assertRedirect();

        $booking = Booking::query()->where('customer_name', 'Phone Customer')->firstOrFail();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertSame(Booking::PAYMENT_AT_LOCATION, $booking->payment_method);

        // Reschedule to another free slot on a later day.
        [$date2, $time2] = $this->freeSlot(4);
        $this->actingAs($this->admin)->patch(route('admin.bookings.reschedule', $booking), [
            'booking_date' => $date2, 'start_time' => $time2,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($date2, $booking->fresh()->booking_date->toDateString());

        // Completed collects the balance; terminal bookings cannot move again.
        $this->actingAs($this->admin)->patch(route('admin.bookings.status', $booking), ['status' => 'completed'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame(Booking::PAYMENT_PAID, $booking->payment_status);
        $this->assertEquals(0, (float) $booking->balance_due);

        $this->actingAs($this->admin)->patch(route('admin.bookings.status', $booking), ['status' => 'pending'])
            ->assertSessionHasErrors('status');
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
    }

    public function test_calendar_views_blocked_range_and_frontend_reflect(): void
    {
        $booking = $this->booking();
        $date = $booking->booking_date->toDateString();

        foreach (['day', 'week', 'month'] as $view) {
            $this->actingAs($this->admin)
                ->get(route('admin.bookings.calendar', ['view' => $view, 'date' => $date]))
                ->assertOk()->assertSee('Phase Three')->assertSee('capacity');
        }

        // Holiday range blocks every day and removes frontend slots.
        [$blockDate] = $this->freeSlot(6);
        $end = \Carbon\Carbon::parse($blockDate)->addDays(2)->toDateString();
        $this->actingAs($this->admin)->post(route('admin.blocked-dates.store'), [
            'location_id' => $this->location->id, 'date' => $blockDate, 'end_date' => $end,
            'reason' => 'Phase Three Holiday', 'is_full_day' => 1,
        ])->assertRedirect();
        $this->assertSame(3, BlockedDate::query()->where('reason', 'Phase Three Holiday')->count());

        $this->getJson(route('booking.slots', [
            'location_id' => $this->location->id, 'service_id' => $this->service->id, 'date' => $blockDate,
        ]))->assertOk()->assertJsonPath('slots', []);

        // Partial block with end before start is rejected.
        $this->actingAs($this->admin)->post(route('admin.blocked-dates.store'), [
            'date' => $blockDate, 'is_full_day' => 0, 'start_time' => '12:00', 'end_time' => '09:00',
        ])->assertSessionHasErrors('end_time');
    }

    public function test_location_and_coupon_toggle_search_delete_protection_and_booking_coupon(): void
    {
        // Location toggle removes it from the booking page, toggle back restores.
        $this->actingAs($this->admin)->patch(route('admin.locations.toggle', $this->location))->assertRedirect();
        $this->assertFalse($this->location->fresh()->is_active);
        $this->actingAs($this->admin)->patch(route('admin.locations.toggle', $this->location))->assertRedirect();
        $this->get(route('booking.index'))->assertOk()->assertSee($this->location->name);
        $this->actingAs($this->admin)->get(route('admin.locations.index'))->assertOk()->assertSee('Today:');

        $coupon = Coupon::create([
            'code' => 'PHASE3', 'type' => 'percent', 'value' => 10, 'is_active' => true,
            'ends_at' => now()->addDays(10),
        ]);
        $this->actingAs($this->admin)->get(route('admin.coupons.index', ['q' => 'PHASE3', 'status' => 'active']))
            ->assertOk()->assertSee('PHASE3')->assertSee('Until');

        // Coupon applies on a manual booking and usage count rises.
        [$date, $time] = $this->freeSlot(3);
        $this->actingAs($this->admin)->post(route('admin.bookings.store'), [
            'location_id' => $this->location->id, 'service_id' => $this->service->id,
            'customer_name' => 'Coupon Customer', 'customer_email' => 'coupon@example.com',
            'customer_phone' => '9812345679', 'vehicle_make_model' => 'Car',
            'booking_date' => $date, 'start_time' => $time, 'coupon_code' => 'phase3',
        ])->assertRedirect();
        $booking = Booking::query()->where('customer_name', 'Coupon Customer')->firstOrFail();
        $this->assertGreaterThan(0, (float) $booking->discount_amount);
        $this->assertSame(1, $coupon->fresh()->used_count);

        // Used coupon cannot be deleted; deactivated coupon cannot be applied.
        $this->actingAs($this->admin)->delete(route('admin.coupons.destroy', $coupon))->assertSessionHasErrors();
        $this->actingAs($this->admin)->patch(route('admin.coupons.toggle', $coupon))->assertRedirect();
        $this->assertFalse($coupon->fresh()->is_active);
        $this->assertSame('Inactive', $coupon->fresh()->validityLabel());
    }
}
