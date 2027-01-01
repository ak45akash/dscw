<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedDate;
use App\Models\Location;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlockedDateController extends Controller
{
    public function index(Request $request): View
    {
        $query = BlockedDate::query()->with('location');

        if ($request->filled('location_id')) {
            $query->where(fn ($q) => $q->whereNull('location_id')
                ->orWhere('location_id', $request->integer('location_id')));
        }
        match ($request->input('when', 'upcoming')) {
            'past' => $query->whereDate('date', '<', today())->orderByDesc('date'),
            'all' => $query->orderByDesc('date'),
            default => $query->whereDate('date', '>=', today())->orderBy('date'),
        };

        return view('admin.blocked-dates.index', [
            'blockedDates' => $query->paginate(20)->withQueryString(),
            'locations' => Location::query()->orderBy('display_order')->get(),
            'filters' => $request->only(['location_id', 'when']),
        ]);
    }

    public function create(): View
    {
        return view('admin.blocked-dates.form', [
            'blockedDate' => new BlockedDate(['is_full_day' => true, 'date' => now()->addDay()->toDateString()]),
            'locations' => Location::query()->orderBy('display_order')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $endDate = $request->input('end_date') ?: $data['date'];

        if (\Carbon\Carbon::parse($endDate)->diffInDays(\Carbon\Carbon::parse($data['date'])) > 60) {
            return back()->withInput()->withErrors(['end_date' => 'A blocked range can be at most 61 days.']);
        }

        $created = 0;
        for ($day = \Carbon\Carbon::parse($data['date']); $day->lte(\Carbon\Carbon::parse($endDate)); $day->addDay()) {
            $exists = BlockedDate::query()
                ->whereDate('date', $day->toDateString())
                ->where(fn ($q) => $data['location_id']
                    ? $q->where('location_id', $data['location_id'])->orWhereNull('location_id')
                    : $q->whereNull('location_id'))
                ->where('is_full_day', $data['is_full_day'])
                ->when(! $data['is_full_day'], fn ($q) => $q->where('start_time', $data['start_time']))
                ->exists();
            if (! $exists) {
                BlockedDate::query()->create([...$data, 'date' => $day->toDateString()]);
                $created++;
            }
        }

        return redirect()->route('admin.blocked-dates.index')
            ->with('success', $created > 1 ? $created.' blocked dates added.' : 'Blocked date added.');
    }

    public function edit(BlockedDate $blockedDate): View
    {
        return view('admin.blocked-dates.form', [
            'blockedDate' => $blockedDate,
            'locations' => Location::query()->orderBy('display_order')->get(),
        ]);
    }

    public function update(Request $request, BlockedDate $blockedDate): RedirectResponse
    {
        $blockedDate->update($this->validated($request));

        return redirect()->route('admin.blocked-dates.index')->with('success', 'Blocked date updated.');
    }

    public function destroy(BlockedDate $blockedDate): RedirectResponse
    {
        $blockedDate->delete();

        return redirect()->route('admin.blocked-dates.index')->with('success', 'Blocked date removed.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'location_id' => ['nullable', 'exists:locations,id'],
            'date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'is_full_day' => ['sometimes', 'boolean'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
        ]);

        $fullDay = $request->boolean('is_full_day', true);

        if (! $fullDay && (empty($data['start_time']) || empty($data['end_time']) || $data['end_time'] <= $data['start_time'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'end_time' => 'For a partial block, end time must be after start time.',
            ]);
        }

        unset($data['end_date']);

        return [
            ...$data,
            'location_id' => $data['location_id'] ?: null,
            'is_full_day' => $fullDay,
            'start_time' => $fullDay ? null : ($data['start_time'] ?? null),
            'end_time' => $fullDay ? null : ($data['end_time'] ?? null),
        ];
    }
}
