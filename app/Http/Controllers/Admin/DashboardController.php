<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ContactEnquiry;
use App\Models\Location;
use App\Models\Service;
use App\Support\AdminNavigation;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'navigation' => AdminNavigation::visibleForUser(auth()->user()),
            'stats' => [
                'today_bookings' => Booking::query()->today()->active()->count(),
                'pending_bookings' => Booking::query()->where('status', Booking::STATUS_PENDING)->count(),
                'confirmed_bookings' => Booking::query()->where('status', Booking::STATUS_CONFIRMED)->count(),
                'completed_bookings' => Booking::query()->where('status', Booking::STATUS_COMPLETED)->count(),
                'pending_payments' => Booking::query()
                    ->where('payment_method', Booking::PAYMENT_ONLINE)
                    ->whereIn('payment_status', [Booking::PAYMENT_PENDING, Booking::PAYMENT_UNPAID])
                    ->where('status', Booking::STATUS_PENDING)
                    ->count(),
                'revenue_this_month' => (float) Booking::query()
                    ->where('payment_status', Booking::PAYMENT_PAID)
                    ->whereNotNull('paid_at')
                    ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
                    ->sum('amount_paid'),
                'new_enquiries' => ContactEnquiry::query()->where('status', 'new')->count(),
            ],
            'counts' => [
                'services' => Service::query()->count(),
                'locations' => Location::query()->count(),
            ],
            'todayBookings' => Booking::query()->with(['service', 'location'])->today()->active()->orderBy('start_time')->limit(10)->get(),
            'recentBookings' => Booking::query()->with(['service', 'location'])->latest()->limit(5)->get(),
        ]);
    }
}
