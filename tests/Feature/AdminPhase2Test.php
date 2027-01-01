<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPhase2Test extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(DatabaseSeeder::class);

        return User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
    }

    public function test_service_list_search_filter_toggle_duplicate_and_bulk(): void
    {
        $admin = $this->admin();
        $service = Service::query()->firstOrFail();

        $this->actingAs($admin)->get(route('admin.services.index', ['q' => $service->name]))
            ->assertOk()->assertSee($service->name)->assertSee('View')->assertSee('Duplicate')
            ->assertSee('slot(s) per batch');
        $this->actingAs($admin)->get(route('admin.services.index', ['q' => 'no-such-service-xyz']))
            ->assertOk()->assertSee('No services found.');

        $this->actingAs($admin)->patch(route('admin.services.toggle', $service), ['field' => 'is_active'])->assertRedirect();
        $this->assertFalse($service->fresh()->is_active);
        $this->get(route('services.index'))->assertDontSee(route('services.show', $service->slug), false);
        $this->get(route('services.show', $service->slug))->assertNotFound();

        $this->actingAs($admin)->post(route('admin.services.bulk'), [
            'service_ids' => [$service->id], 'action' => 'activate',
        ])->assertRedirect();
        $this->assertTrue($service->fresh()->is_active);

        $this->actingAs($admin)->post(route('admin.services.duplicate', $service))->assertRedirect();
        $copy = Service::query()->where('name', $service->name.' (Copy)')->firstOrFail();
        $this->assertFalse($copy->is_active);
        $this->assertNotSame($service->slug, $copy->slug);
    }

    public function test_service_edit_reflects_on_frontend_and_booking(): void
    {
        $admin = $this->admin();
        $service = Service::query()->firstOrFail();
        $category = ServiceCategory::create(['name' => 'Phase Two Category', 'slug' => 'phase-two-category', 'is_active' => true, 'display_order' => 1]);

        $this->actingAs($admin)->put(route('admin.services.update', $service), [
            'name' => 'Phase Two Wash',
            'service_category_id' => $category->id,
            'price' => 777,
            'display_order' => 1,
            'duration_days' => 0, 'duration_hours' => 1, 'duration_part_minutes' => 30,
            'slot_capacity' => 4,
            'discount_type' => 'percent', 'discount_value' => 10,
            'advance_type' => 'percent', 'advance_value' => 20,
            'short_description' => 'Phase two short description',
            'description' => '<p>Phase two full description</p>',
            'is_active' => 1, 'is_featured' => 1, 'featured_order' => 1,
            'meta_title' => 'Phase Two Wash SEO',
            'meta_description' => 'Phase two SEO description',
        ])->assertRedirect(route('admin.services.index'));

        $this->get(route('services.index'))->assertOk()
            ->assertSee('Phase Two Wash')->assertSee('Phase Two Category')->assertSee('₹699');
        $this->get(route('services.show', $service->slug))->assertOk()
            ->assertSee('Phase Two Wash SEO')->assertSee('Phase two full description', false);
        $this->get(route('booking.index'))->assertOk()->assertSee('Phase Two Wash');
        $this->get(route('home'))->assertOk()->assertSee('Phase Two Wash');
    }

    public function test_featured_services_come_first_on_home(): void
    {
        $this->admin();
        Service::query()->update(['is_featured' => false]);
        $featured = Service::query()->orderByDesc('price')->firstOrFail();
        $featured->update(['is_featured' => true, 'featured_order' => 1, 'is_active' => true]);
        $cheap = Service::query()->whereKeyNot($featured->id)->orderBy('price')->firstOrFail();

        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, $cheap->name) ?: PHP_INT_MAX, strpos($html, $featured->name));
    }

    public function test_category_and_addon_toggle_delete_protection_and_reflect(): void
    {
        $admin = $this->admin();
        $service = Service::query()->firstOrFail();
        $category = $service->category ?? ServiceCategory::create(['name' => 'Cat', 'slug' => 'cat', 'is_active' => true]);
        $service->update(['service_category_id' => $category->id]);

        $this->actingAs($admin)->get(route('admin.service-categories.index', ['q' => $category->name]))
            ->assertOk()->assertSee($category->name)->assertSee('View');
        $this->actingAs($admin)->put(route('admin.service-categories.update', $category), [
            'name' => 'Renamed Phase Two Category', 'display_order' => 2, 'is_active' => 1,
        ])->assertRedirect();
        $this->get(route('services.index'))->assertSee('Renamed Phase Two Category');
        // Category with services cannot be deleted.
        $this->actingAs($admin)->delete(route('admin.service-categories.destroy', $category))->assertSessionHasErrors();
        $this->assertDatabaseHas('service_categories', ['id' => $category->id]);

        $addon = ServiceAddon::create([
            'name' => 'Phase Two Add-on', 'slug' => 'phase-two-add-on', 'price' => 199,
            'duration_minutes' => 15, 'is_active' => true, 'display_order' => 1,
        ]);
        $addon->services()->sync([$service->id]);
        $this->get(route('booking.index'))->assertOk()->assertSee('Phase Two Add-on');

        $this->actingAs($admin)->patch(route('admin.service-addons.toggle', $addon))->assertRedirect();
        $this->get(route('booking.index'))->assertDontSee('Phase Two Add-on');
        $this->actingAs($admin)->patch(route('admin.service-addons.toggle', $addon))->assertRedirect();

        $booking = Booking::create([
            'reference' => 'DSCW-PHASE2', 'location_id' => Location::query()->firstOrFail()->id,
            'service_id' => $service->id, 'customer_name' => 'Phase Two', 'customer_email' => 'p2@example.com',
            'customer_phone' => '9999999999', 'vehicle_make_model' => 'Car', 'vehicle_plate' => 'PB65P2',
            'booking_date' => today()->addDay()->toDateString(), 'start_time' => '10:00:00', 'end_time' => '11:00:00',
            'duration_minutes' => 60, 'price' => 599, 'status' => Booking::STATUS_CONFIRMED,
            'payment_method' => Booking::PAYMENT_AT_LOCATION, 'payment_status' => Booking::PAYMENT_UNPAID,
        ]);
        $booking->addons()->create([
            'service_addon_id' => $addon->id, 'name' => $addon->name,
            'unit_price' => 199, 'duration_minutes' => 15,
        ]);
        // Add-on with bookings cannot be deleted; service with bookings neither.
        $this->actingAs($admin)->delete(route('admin.service-addons.destroy', $addon))->assertSessionHasErrors();
        $this->actingAs($admin)->delete(route('admin.services.destroy', $service))->assertSessionHasErrors();
        $this->assertDatabaseHas('service_addons', ['id' => $addon->id]);
        $this->assertDatabaseHas('services', ['id' => $service->id]);
    }
}
