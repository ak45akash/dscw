<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingSettingsController extends Controller
{
    public function __construct(
        private SettingsService $settings,
        private AuditLogService $auditLog,
    ) {}

    public function edit(): View
    {
        return view('admin.settings.booking', [
            'booking' => $this->settings->getGroup('booking'),
            'payment' => $this->settings->getGroup('payment'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'online_bookings_enabled' => ['sometimes', 'boolean'],
            'same_day_bookings' => ['sometimes', 'boolean'],
            'max_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'slot_interval_minutes' => ['required', 'integer', 'min:15', 'max:240'],
            'default_duration_minutes' => ['required', 'integer', 'min:15', 'max:1440'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'max_bookings_per_day' => ['required', 'integer', 'min:1', 'max:500'],
            'max_bookings_per_slot' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
            'payment_hold_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'notification_email' => ['nullable', 'email', 'max:255'],
            'cancellation_enabled' => ['sometimes', 'boolean'],
            'cancellation_full_refund_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'cancellation_late_type' => ['nullable', 'in:percent,flat_charge'],
            'cancellation_late_value' => ['nullable', 'numeric', 'min:0'],
            'cancellation_no_show_refund_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'require_admin_approval' => ['sometimes', 'boolean'],
            'auto_confirm_bookings' => ['sometimes', 'boolean'],
            'razorpay_enabled' => ['sometimes', 'boolean'],
            'razorpay_key_id' => ['nullable', 'string', 'max:255'],
        ]);

        if (($validated['cancellation_late_type'] ?? 'percent') === 'percent'
            && (float) ($validated['cancellation_late_value'] ?? 50) > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'cancellation_late_value' => 'Late-cancellation refund percentage must be between 0 and 100.',
            ]);
        }

        $oldBooking = $this->settings->getGroup('booking');
        $oldPayment = $this->settings->getGroup('payment');

        $this->settings->setMany('booking', [
            'online_bookings_enabled' => ['value' => $request->boolean('online_bookings_enabled'), 'type' => 'boolean'],
            'same_day_bookings' => ['value' => $request->boolean('same_day_bookings'), 'type' => 'boolean'],
            'max_advance_days' => ['value' => $validated['max_advance_days'], 'type' => 'integer'],
            'slot_interval_minutes' => ['value' => $validated['slot_interval_minutes'], 'type' => 'integer'],
            'default_duration_minutes' => ['value' => $validated['default_duration_minutes'], 'type' => 'integer'],
            'buffer_minutes' => ['value' => $validated['buffer_minutes'], 'type' => 'integer'],
            'max_bookings_per_day' => ['value' => $validated['max_bookings_per_day'], 'type' => 'integer'],
            'max_bookings_per_slot' => ['value' => $validated['max_bookings_per_slot'] ?? (int) $this->settings->get('booking', 'max_bookings_per_slot', 2), 'type' => 'integer'],
            'payment_hold_minutes' => ['value' => $validated['payment_hold_minutes'], 'type' => 'integer'],
            'notification_email' => ['value' => $validated['notification_email'] ?? '', 'type' => 'string'],
            'cancellation_enabled' => ['value' => $request->boolean('cancellation_enabled'), 'type' => 'boolean'],
            'cancellation_full_refund_hours' => ['value' => $validated['cancellation_full_refund_hours'] ?? (int) $this->settings->get('booking', 'cancellation_full_refund_hours', 24), 'type' => 'integer'],
            'cancellation_late_type' => ['value' => $validated['cancellation_late_type'] ?? (string) $this->settings->get('booking', 'cancellation_late_type', 'percent'), 'type' => 'string'],
            'cancellation_late_value' => ['value' => $validated['cancellation_late_value'] ?? $this->settings->get('booking', 'cancellation_late_value', 50), 'type' => 'string'],
            'cancellation_no_show_refund_percent' => ['value' => $validated['cancellation_no_show_refund_percent'] ?? $this->settings->get('booking', 'cancellation_no_show_refund_percent', 0), 'type' => 'string'],
            'require_admin_approval' => ['value' => $request->boolean('require_admin_approval'), 'type' => 'boolean'],
            'auto_confirm_bookings' => ['value' => $request->boolean('auto_confirm_bookings'), 'type' => 'boolean'],
        ]);

        $this->settings->setMany('payment', [
            'razorpay_enabled' => ['value' => $request->boolean('razorpay_enabled'), 'type' => 'boolean'],
            'razorpay_key_id' => ['value' => $validated['razorpay_key_id'] ?? '', 'type' => 'string', 'is_public' => true],
        ], ['razorpay_key_id']);

        $this->auditLog->log(
            module: 'settings',
            action: 'booking_rules_updated',
            oldValues: array_merge($oldBooking, $oldPayment),
            newValues: array_merge($this->settings->getGroup('booking'), $this->settings->getGroup('payment')),
        );

        return redirect()->route('admin.settings.booking')->with('success', 'Booking rules updated.');
    }
}
