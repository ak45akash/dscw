<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedDate;
use App\Models\Booking;
use App\Models\Location;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingCalendarController extends Controller
{
    public function __invoke(Request $request): View
    {
        $view = in_array($request->input('view'), ['day', 'week', 'month'], true) ? $request->input('view') : 'month';
        $anchor = Carbon::parse($request->input('date', $request->input('month', now()->format('Y-m-d'))));
        $month = $anchor->copy()->startOfMonth();
        $locationId = $request->integer('location_id') ?: null;

        [$start, $end] = match ($view) {
            'day' => [$anchor->copy()->startOfDay(), $anchor->copy()->startOfDay()],
            'week' => [$anchor->copy()->startOfWeek(Carbon::MONDAY), $anchor->copy()->endOfWeek(Carbon::SUNDAY)],
            default => [$month->copy()->startOfWeek(Carbon::MONDAY), $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)],
        };

        $bookingRows = Booking::query()
            ->with(['service', 'location'])
            ->whereDate('booking_date', '>=', $start->toDateString())->whereDate('booking_date', '<=', $end->toDateString())
            ->when($locationId, fn ($q) => $q->where('location_id', $locationId))
            ->whereNotIn('status', [Booking::STATUS_CANCELLED])
            ->orderBy('booking_date')
            ->orderBy('start_time')
            ->get();

        $bookings = $bookingRows->groupBy(fn (Booking $b) => $b->booking_date->toDateString());

        $blocked = BlockedDate::query()
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())
            ->when($locationId, fn ($q) => $q->where(function ($query) use ($locationId) {
                $query->whereNull('location_id')->orWhere('location_id', $locationId);
            }))
            ->get()
            ->groupBy(fn (BlockedDate $b) => $b->date->toDateString());

        $days = collect();
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            $days->push([
                'date' => $day->copy(),
                'key' => $key,
                'inMonth' => $day->month === $month->month,
                'isToday' => $day->isToday(),
                'bookings' => $bookings->get($key, collect()),
                'blocked' => $blocked->get($key, collect()),
            ]);
        }

        return view('admin.bookings.calendar', [
            'viewMode' => $view,
            'anchor' => $anchor,
            'prevDate' => ($view === 'day' ? $anchor->copy()->subDay() : ($view === 'week' ? $anchor->copy()->subWeek() : $month->copy()->subMonth()))->format('Y-m-d'),
            'nextDate' => ($view === 'day' ? $anchor->copy()->addDay() : ($view === 'week' ? $anchor->copy()->addWeek() : $month->copy()->addMonth()))->format('Y-m-d'),
            'month' => $month,
            'days' => $days,
            'locations' => Location::query()->orderBy('name')->get(),
            'locationId' => $locationId,
            'prevMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'todayMonth' => now()->format('Y-m'),
            'monthBookingCount' => $bookingRows
                ->filter(fn (Booking $booking) => $booking->booking_date->isSameMonth($month))
                ->count(),
            'monthBlockedCount' => $days
                ->filter(fn (array $day) => $day['inMonth'] && $day['blocked']->isNotEmpty())
                ->count(),
        ]);
    }
}
