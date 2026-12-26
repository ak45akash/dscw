<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\BookingService;
use App\Services\CancellationPolicy;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use InvalidArgumentException;

class BookingCancellationController extends Controller
{
    public function __construct(
        private BookingService $bookings,
        private CancellationPolicy $policy,
        private SettingsService $settings,
    ) {}

    /** Signed link from confirmation email/page (policy ON only). */
    public function show(string $reference): View
    {
        $booking = $this->find($reference);

        return view('public.booking.cancel', [
            'booking' => $booking,
            'policyEnabled' => $this->policy->enabled(),
            'policySummary' => $this->policy->summary(),
            'refundAmount' => $this->policy->refundableAmount($booking),
            'businessPhone' => $this->settings->get('business', 'phone'),
            'seoTitle' => 'Cancel booking | Diamond Steam Car Wash',
            'seoDescription' => 'Cancel your booking.',
        ]);
    }

    public function cancel(string $reference): RedirectResponse
    {
        $booking = $this->find($reference);

        try {
            $cancelled = $this->bookings->cancelByCustomer($booking);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['cancel' => $e->getMessage()]);
        }

        return redirect()
            ->route('booking.confirmation', $cancelled->reference)
            ->with('success', 'Your booking has been cancelled.');
    }

    private function find(string $reference): Booking
    {
        return Booking::query()
            ->with(['location', 'service', 'addons'])
            ->where('reference', $reference)
            ->firstOrFail();
    }
}
