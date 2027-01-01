<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function index(Request $request): View
    {
        return $this->listing($request, $request->string('tab')->toString() ?: 'all');
    }

    public function today(Request $request): View
    {
        return $this->listing($request, 'today');
    }

    private function listing(Request $request, string $tab): View
    {
        $query = Booking::query()->with(['location', 'service'])->latest('booking_date')->latest('start_time');

        if ($tab === 'today') {
            $query->today();
        } elseif ($tab === 'upcoming') {
            $query->whereDate('booking_date', '>=', today())
                ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED])
                ->reorder('booking_date')->orderBy('start_time');
        }

        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->toString().'%';
            $query->where(fn ($q) => $q->where('customer_name', 'like', $term)
                ->orWhere('customer_phone', 'like', $term)
                ->orWhere('customer_email', 'like', $term)
                ->orWhere('reference', 'like', $term)
                ->orWhere('vehicle_plate', 'like', $term));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('location_id')) {
            $query->where('location_id', $request->integer('location_id'));
        }
        if ($request->filled('service_id')) {
            $query->where('service_id', $request->integer('service_id'));
        }
        if ($request->filled('date')) {
            $query->whereDate('booking_date', $request->string('date'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('booking_date', '>=', $request->string('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('booking_date', '<=', $request->string('date_to'));
        }

        return view('admin.bookings.index', [
            'bookings' => $query->paginate(20)->withQueryString(),
            'locations' => Location::query()->orderBy('display_order')->get(),
            'services' => Service::query()->orderBy('display_order')->get(),
            'filters' => $request->only(['q', 'status', 'location_id', 'service_id', 'date', 'date_from', 'date_to']),
            'tab' => $tab,
            'title' => $tab === 'today' ? "Today's Bookings" : ($tab === 'upcoming' ? 'Upcoming Bookings' : 'All Bookings'),
        ]);
    }

    public function create(): View
    {
        return view('admin.bookings.create', [
            'locations' => Location::query()->active()->orderBy('display_order')->get(),
            'services' => Service::query()->active()->orderBy('display_order')->get(),
        ]);
    }

    /** Phone/walk-in booking taken by admin; pay at location, auto-confirmed. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'exists:locations,id'],
            'service_id' => ['required', 'exists:services,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'vehicle_make_model' => ['required', 'string', 'max:255'],
            'vehicle_plate' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'booking_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $result = $this->bookings->create([...$data, 'payment_method' => Booking::PAYMENT_AT_LOCATION], manual: true);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withInput()->withErrors(['booking' => $e->getMessage()]);
        }

        return redirect()->route('admin.bookings.show', $result['booking'])
            ->with('success', 'Manual booking created and confirmed.');
    }

    public function show(Booking $booking): View
    {
        $booking->load(['location', 'service', 'addons', 'coupon']);
        $history = AuditLog::query()
            ->where('module', 'bookings')
            ->where(fn ($q) => $q->where('auditable_id', $booking->id)
                ->orWhere('new_values->reference', $booking->reference))
            ->latest()->limit(20)->get();

        return view('admin.bookings.show', compact('booking', 'history'));
    }

    public function updateStatus(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,confirmed,completed,cancelled,no_show'],
        ]);

        try {
            $this->bookings->updateStatus($booking, $data['status']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('success', 'Booking status updated.');
    }

    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'booking_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
        ]);

        try {
            $this->bookings->reschedule($booking, $data['booking_date'], $data['start_time']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reschedule' => $e->getMessage()]);
        }

        return back()->with('success', 'Booking rescheduled.');
    }

    public function refund(Booking $booking): RedirectResponse
    {
        abort_unless(auth()->user()?->hasPermission('bookings.manage'), 403);

        try {
            $refunded = $this->bookings->refund($booking);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return back()->withErrors(['refund' => $e->getMessage()]);
        }

        $message = $refunded->refund_status === Booking::REFUND_PROCESSED
            ? 'Refund processed via Razorpay.'
            : 'Refund initiated via Razorpay; it will complete once Razorpay processes it.';

        return back()->with('success', $message);
    }
}
