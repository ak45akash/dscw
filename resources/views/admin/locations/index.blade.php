<x-layouts.admin title="Locations" breadcrumb="Business / Locations">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-graphite-500">Each location has its own address and weekly working hours.</p>
        <x-button href="{{ route('admin.locations.create') }}">Add Location</x-button>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
        @forelse($locations as $location)
            <x-card>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold">{{ $location->name }}</h3>
                        <p class="mt-1 text-sm text-graphite-500">{{ $location->fullAddress() }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if($location->is_default)<x-badge color="blue">Default</x-badge>@endif
                            <x-badge :color="$location->is_active ? 'green' : 'gray'">{{ $location->is_active ? 'Active' : 'Inactive' }}</x-badge>
                            <x-badge>{{ $location->bookings_count }} bookings</x-badge>
                        </div>
                        @php $todayHours = $location->workingHours->firstWhere('day_of_week', now()->dayOfWeek); @endphp
                        <p class="mt-2 text-sm text-graphite-500">
                            Today: {{ ! $todayHours || $todayHours->is_closed ? 'Closed' : \Carbon\Carbon::parse($todayHours->opens_at)->format('g:i A').' – '.\Carbon\Carbon::parse($todayHours->closes_at)->format('g:i A') }}
                            @if($location->phone) · {{ $location->phone }} @endif
                        </p>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        <a href="{{ route('admin.locations.edit', $location) }}" class="btn-secondary">Edit</a>
                        <form method="POST" action="{{ route('admin.locations.toggle', $location) }}">
                            @csrf @method('PATCH')
                            <button type="submit" class="text-sm text-blue-600 hover:underline">{{ $location->is_active ? 'Deactivate' : 'Activate' }}</button>
                        </form>
                        @if($location->bookings_count === 0)
                            <form method="POST" action="{{ route('admin.locations.destroy', $location) }}" onsubmit="return confirm('Delete this location?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-sm text-red-600 hover:underline">Delete</button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-card>
        @empty
            <x-card class="md:col-span-2 text-center text-graphite-500">No locations yet.</x-card>
        @endforelse
    </div>
</x-layouts.admin>
