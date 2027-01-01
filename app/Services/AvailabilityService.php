<?php

namespace App\Services;

use App\Models\BlockedDate;
use App\Models\Booking;
use App\Models\Location;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AvailabilityService
{
    public function __construct(private SettingsService $settings) {}

    /**
     * @return array<int, array{start: string, end: string, label: string}>
     */
    public function slotsFor(Location $location, Service $service, Carbon $date, int $extraDurationMinutes = 0, ?int $excludeBookingId = null, bool $admin = false): array
    {
        if (! $admin && ! $this->settings->get('booking', 'online_bookings_enabled', true)) {
            return [];
        }

        $today = now()->startOfDay();
        $maxAdvance = (int) $this->settings->get('booking', 'max_advance_days', 30);
        $sameDay = (bool) $this->settings->get('booking', 'same_day_bookings', true);

        if ($date->lt($today)) {
            return [];
        }

        if (! $admin && ! $sameDay && $date->isToday()) {
            return [];
        }

        if (! $admin && $date->gt($today->copy()->addDays($maxAdvance))) {
            return [];
        }

        $dayOfWeek = (int) $date->dayOfWeek;
        $hours = $location->workingHours()->where('day_of_week', $dayOfWeek)->first();

        if (! $hours || $hours->is_closed || ! $hours->opens_at || ! $hours->closes_at) {
            return [];
        }

        if ($this->isFullyBlocked($location->id, $date)) {
            return [];
        }

        $interval = max(15, (int) $this->settings->get('booking', 'slot_interval_minutes', 60));
        $buffer = (int) $this->settings->get('booking', 'buffer_minutes', 15);
        // Capacity is per service (admin-controlled): how many bookings of
        // THIS service may overlap in one time batch. Other services have
        // their own workers/capacity and do not consume this service's seats.
        $capacity = $service->effectiveSlotCapacity();
        $maxPerDay = (int) $this->settings->get('booking', 'max_bookings_per_day', 20);
        $duration = max(15, (int) $service->duration_minutes + max(0, $extraDurationMinutes));

        $dayCount = Booking::query()
            ->where('location_id', $location->id)
            ->whereDate('booking_date', $date->toDateString())
            ->when($excludeBookingId, fn ($q) => $q->whereKeyNot($excludeBookingId))
            ->occupyingSlot()
            ->count();

        if ($dayCount >= $maxPerDay) {
            return [];
        }

        // Bookings that could overlap a slot starting on $date, including
        // long services (12 hours / 1 day+) started on earlier days.
        // Cancelled/expired bookings are excluded, so a cancelled slot is
        // available again immediately.
        $candidates = Booking::query()
            ->where('location_id', $location->id)
            ->where('service_id', $service->id)
            ->whereDate('booking_date', '>=', $date->copy()->subDays(15)->toDateString())
            ->whereDate('booking_date', '<=', $date->toDateString())
            ->when($excludeBookingId, fn ($q) => $q->whereKeyNot($excludeBookingId))
            ->occupyingSlot()
            ->get();

        $partialBlocks = $this->partialBlocks($location->id, $date);

        $open = Carbon::parse($date->toDateString().' '.$hours->opens_at);
        $close = Carbon::parse($date->toDateString().' '.$hours->closes_at);
        $now = now();
        $windowMinutes = max(0, (int) $open->diffInMinutes($close));

        $slots = [];
        $cursor = $open->copy();

        // Normal services must finish by closing time. Services longer
        // than the working day (e.g. 12 hours, 1 day) may start any time
        // during working hours and finish after close / next day.
        while ($duration <= $windowMinutes
            ? $cursor->copy()->addMinutes($duration)->lte($close)
            : $cursor->lt($close)) {
            $slotStart = $cursor->copy();
            $slotEnd = $cursor->copy()->addMinutes($duration);

            $cursor->addMinutes($interval);

            if ($date->isToday() && $slotStart->lte($now)) {
                continue;
            }

            if ($this->overlapsPartialBlock($slotStart, $slotEnd, $partialBlocks)) {
                continue;
            }

            $overlapping = $candidates->filter(function (Booking $booking) use ($slotStart, $slotEnd, $buffer) {
                $existingStart = $booking->startsAt();
                $existingEnd = $booking->endsAt()->addMinutes($buffer);
                $proposedEnd = $slotEnd->copy()->addMinutes($buffer);

                return $slotStart->lt($existingEnd) && $proposedEnd->gt($existingStart);
            });

            if ($overlapping->count() >= $capacity) {
                continue;
            }

            $slots[] = [
                'start' => $slotStart->format('H:i'),
                'end' => $slotEnd->format('H:i'),
                'end_date' => $slotEnd->toDateString(),
                'label' => $slotStart->format('g:i A').' – '
                    .($slotEnd->isSameDay($slotStart)
                        ? $slotEnd->format('g:i A')
                        : $slotEnd->format('D, M j g:i A')),
                'remaining' => $capacity - $overlapping->count(),
            ];
        }

        return $slots;
    }

    private function isFullyBlocked(int $locationId, Carbon $date): bool
    {
        return BlockedDate::query()
            ->whereDate('date', $date->toDateString())
            ->where('is_full_day', true)
            ->where(function ($q) use ($locationId) {
                $q->whereNull('location_id')->orWhere('location_id', $locationId);
            })
            ->exists();
    }

    private function partialBlocks(int $locationId, Carbon $date): Collection
    {
        return BlockedDate::query()
            ->whereDate('date', $date->toDateString())
            ->where('is_full_day', false)
            ->where(function ($q) use ($locationId) {
                $q->whereNull('location_id')->orWhere('location_id', $locationId);
            })
            ->get();
    }

    private function overlapsPartialBlock(Carbon $start, Carbon $end, Collection $blocks): bool
    {
        foreach ($blocks as $block) {
            if (! $block->start_time || ! $block->end_time) {
                continue;
            }

            $blockStart = Carbon::parse($start->toDateString().' '.$block->start_time);
            $blockEnd = Carbon::parse($start->toDateString().' '.$block->end_time);

            if ($start->lt($blockEnd) && $end->gt($blockStart)) {
                return true;
            }
        }

        return false;
    }
}
