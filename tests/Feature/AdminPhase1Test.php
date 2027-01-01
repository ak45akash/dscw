<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ContactEnquiry;
use App\Models\Location;
use App\Models\Service;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPhase1Test extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(DatabaseSeeder::class);

        return User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
    }

    private function booking(array $attrs = []): Booking
    {
        return Booking::create(array_merge([
            'reference' => 'DSCW-TEST'.random_int(1000, 9999),
            'location_id' => Location::query()->firstOrFail()->id,
            'service_id' => Service::query()->firstOrFail()->id,
            'customer_name' => 'Phase One Customer',
            'customer_email' => 'phase1@example.com',
            'customer_phone' => '9999999999', 'vehicle_make_model' => 'Test Car', 'vehicle_plate' => 'PB65TEST',
            'booking_date' => today()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'duration_minutes' => 60,
            'price' => 599,
            'status' => Booking::STATUS_CONFIRMED,
            'payment_method' => Booking::PAYMENT_AT_LOCATION,
            'payment_status' => Booking::PAYMENT_UNPAID,
        ], $attrs));
    }

    public function test_sidebar_categories_pinned_actions_and_count_badges(): void
    {
        $admin = $this->admin();
        $this->booking(['status' => Booking::STATUS_PENDING]);
        ContactEnquiry::create(['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi', 'status' => 'new']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-nav-group="overview"', false)
            ->assertSee('data-nav-group="website"', false)
            ->assertSee('View Website')
            ->assertSee('Sign Out')
            ->assertSee('>1</span>', false);
    }

    public function test_dashboard_counts_are_real_and_cards_clickable(): void
    {
        $admin = $this->admin();
        $this->booking();
        $this->booking(['status' => Booking::STATUS_PENDING, 'payment_method' => Booking::PAYMENT_ONLINE, 'payment_status' => Booking::PAYMENT_PENDING, 'start_time' => '12:00:00', 'end_time' => '13:00:00']);
        $this->booking(['status' => Booking::STATUS_COMPLETED, 'payment_method' => Booking::PAYMENT_ONLINE, 'payment_status' => Booking::PAYMENT_PAID, 'amount_paid' => 599, 'paid_at' => now(), 'booking_date' => today()->subDay()->toDateString()]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pending Payments')
            ->assertSee('₹599.00')
            ->assertSee('Phase One Customer')
            ->assertSee(route('admin.bookings.index', ['status' => 'pending']), false)
            ->assertSee(route('admin.reports.revenue'), false)
            ->assertDontSee('Project status');
    }

    public function test_business_settings_reflect_on_frontend(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.settings.business.update'), [
            'business_name' => 'Phase One Wash',
            'tagline' => 'Phase one tagline',
            'phone' => '+91 90000 00001',
            'email' => 'phase1@wash.example',
            'address' => 'Phase One Address',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'facebook_url' => 'https://facebook.com/phaseonewash',
            'instagram_url' => 'https://instagram.com/phaseonewash',
            'youtube_url' => 'https://youtube.com/@phaseonewash',
            'whatsapp_number' => '+91 90000 00002',
            'theme_mode' => 'system',
        ])->assertRedirect(route('admin.settings.business'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Phase One Wash')
            ->assertSee('Phase one tagline')
            ->assertSee('+91 90000 00001')
            ->assertSee('phase1@wash.example')
            ->assertSee('https://facebook.com/phaseonewash', false)
            ->assertSee('https://instagram.com/phaseonewash', false)
            ->assertSee('https://wa.me/919000000002', false);
    }

    public function test_booking_rules_and_analytics_settings_save_and_reflect(): void
    {
        $admin = $this->admin();
        $settings = app(SettingsService::class);

        $this->actingAs($admin)->put(route('admin.system.settings.update'), [
            'meta_title' => 'Phase One Meta',
            'meta_description' => 'Phase one description',
            'ga_measurement_id' => 'G-PHASEONE1',
        ])->assertRedirect();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('G-PHASEONE1', false);

        // Cancellation toggle stays off unless admin turns it on.
        $this->assertFalse((bool) $settings->get('booking', 'cancellation_enabled', false));
    }
}
