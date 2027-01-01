<?php

namespace Tests\Feature;

use App\Mail\ContactEnquiryMail;
use App\Models\Booking;
use App\Models\ContactEnquiry;
use App\Models\Location;
use App\Models\Role;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminPhase5Test extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->super = User::query()->where('email', 'admin@diamondsteamcarwash.com')->firstOrFail();
    }

    private function makeAdmin(): User
    {
        $user = User::create(['name' => 'Phase Five Admin', 'email' => 'phase5-admin@example.com', 'password' => 'password123', 'is_active' => true]);
        $user->roles()->sync([Role::where('name', 'admin')->value('id')]);

        return $user;
    }

    public function test_enquiry_search_status_reply_buttons_and_owner_email(): void
    {
        Mail::fake();
        Setting::updateOrCreate(['group' => 'booking', 'key' => 'notification_email'], ['value' => 'owner@example.com', 'type' => 'string']);
        app(\App\Services\SettingsService::class)->clearCache();

        $this->post(route('contact.store'), [
            'name' => 'Phase Five Customer', 'email' => 'customer@example.com', 'phone' => '9876543210',
            'subject' => 'PPF quote', 'message' => 'Please share PPF price.',
        ])->assertRedirect();
        Mail::assertSent(ContactEnquiryMail::class, fn ($mail) => $mail->hasTo('owner@example.com'));

        $enquiry = ContactEnquiry::firstOrFail();
        $this->actingAs($this->super)->get(route('admin.enquiries.index', ['q' => 'PPF']))
            ->assertOk()->assertSee('Phase Five Customer')->assertSee('WhatsApp');
        $this->actingAs($this->super)->patch(route('admin.enquiries.status', $enquiry), ['status' => 'replied'])->assertRedirect();
        $this->assertSame('replied', $enquiry->fresh()->status);
        $this->actingAs($this->super)->patch(route('admin.enquiries.status', $enquiry), ['status' => 'closed'])->assertRedirect();
        $this->assertSame('closed', $enquiry->fresh()->status);
    }

    public function test_revenue_report_counts_advance_paid_not_full_price_and_csv(): void
    {
        $service = Service::firstOrFail();
        $location = Location::firstOrFail();
        Booking::create([
            'reference' => 'DSCW-PHASE5', 'service_id' => $service->id, 'location_id' => $location->id,
            'customer_name' => 'Partial Payer', 'customer_email' => 'p@example.com', 'customer_phone' => '9876543210', 'vehicle_make_model' => 'Test Car',
            'booking_date' => now()->toDateString(), 'start_time' => '10:00', 'end_time' => '11:00', 'duration_minutes' => 60,
            'status' => Booking::STATUS_CONFIRMED, 'payment_method' => 'online', 'payment_status' => Booking::PAYMENT_PAID,
            'price' => 1000, 'advance_amount' => 200, 'amount_paid' => 200, 'balance_due' => 800,
        ]);

        $this->actingAs($this->super)->get(route('admin.reports.revenue'))
            ->assertOk()->assertSee('200');
        $csv = $this->actingAs($this->super)->get(route('admin.reports.bookings', ['export' => 1]));
        $csv->assertOk();
        $this->assertStringContainsString('Advance Paid', $csv->streamedContent());
        $this->assertStringContainsString('DSCW-PHASE5', $csv->streamedContent());
    }

    public function test_admin_role_cannot_see_super_admin_health_or_delete_users(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertDontSee($this->super->email);
        $this->actingAs($admin)->get(route('admin.system.health'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users.edit', $this->super))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.destroy', $this->super))->assertForbidden();
        // Admin can create normal staff but cannot grant Super Admin.
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Staff One', 'email' => 'staff1@example.com', 'password' => 'password123',
            'password_confirmation' => 'password123', 'is_active' => 1,
            'role_ids' => [Role::where('name', 'super_admin')->value('id'), Role::where('name', 'admin')->value('id')],
        ])->assertRedirect(route('admin.users.index'));
        $staff = User::where('email', 'staff1@example.com')->firstOrFail();
        $this->assertFalse($staff->isSuperAdmin());
        // Dashboard sidebar must not offer System Health to Admin.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('System Health');
        $this->actingAs($this->super)->get(route('admin.system.health'))->assertOk()->assertSee('System Health');
    }

    public function test_profile_password_change_and_audit_search(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->put(route('admin.profile.update'), [
            'name' => 'Phase Five Admin', 'current_password' => 'password123',
            'password' => 'newpassword456', 'password_confirmation' => 'newpassword456',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('newpassword456', $admin->fresh()->password));

        $this->actingAs($this->super)->get(route('admin.audit-logs.index', ['q' => 'created']))
            ->assertOk()->assertSee('Audit');
    }
}
