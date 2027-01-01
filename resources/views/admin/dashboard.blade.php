<x-layouts.admin title="Dashboard">
    <div class="mb-8">
        <h2 class="text-2xl font-bold text-graphite-900 dark:text-white">Welcome back, {{ auth()->user()->name }}</h2>
        <p class="mt-1 text-sm text-graphite-500">Overview of today's operations and quick actions.</p>
    </div>

    <div class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card title="Today's Bookings" :value="$stats['today_bookings']" hint="Active bookings for today" :href="route('admin.bookings.today')" />
        <x-stat-card title="Pending Bookings" :value="$stats['pending_bookings']" hint="Waiting for payment or approval" :href="route('admin.bookings.index', ['status' => 'pending'])" />
        <x-stat-card title="Pending Payments" :value="$stats['pending_payments']" hint="Online payment not completed" :href="route('admin.bookings.index', ['status' => 'pending'])" />
        <x-stat-card title="Revenue This Month" :value="'₹'.number_format($stats['revenue_this_month'], 2)" hint="Online amount collected" :href="route('admin.reports.revenue')" />
        <x-stat-card title="Confirmed" :value="$stats['confirmed_bookings']" :href="route('admin.bookings.index', ['status' => 'confirmed'])" />
        <x-stat-card title="Completed" :value="$stats['completed_bookings']" :href="route('admin.bookings.index', ['status' => 'completed'])" />
        <x-stat-card title="New Enquiries" :value="$stats['new_enquiries']" hint="Not opened yet" :href="route('admin.enquiries.index')" />
        <x-stat-card title="Services" :value="$counts['services']" :hint="$counts['locations'].' locations'" :href="route('admin.services.index')" />
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card>
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold">Today's Bookings</h3>
                <a href="{{ route('admin.bookings.today') }}" class="text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">View all</a>
            </div>
            @if($todayBookings->isEmpty())
                <p class="mt-4 text-sm text-graphite-500">No bookings for today yet.</p>
            @else
                <ul class="mt-4 divide-y divide-graphite-100 dark:divide-graphite-800">
                    @foreach($todayBookings as $booking)
                        <li class="py-3 text-sm">
                            <a href="{{ route('admin.bookings.show', $booking) }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $booking->reference }}</a>
                            <span class="text-graphite-600 dark:text-graphite-300">· {{ $booking->customer_name }} · {{ $booking->service?->name }} · {{ \Illuminate\Support\Carbon::parse($booking->start_time)->format('g:i A') }} · {{ $booking->location?->name }}</span>
                            <x-badge color="blue">{{ $booking->statusLabel() }}</x-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card>
            <h3 class="text-lg font-semibold">Quick Actions</h3>
            <div class="mt-4 flex flex-wrap gap-3">
                <x-button href="{{ route('admin.bookings.today') }}">Today's Bookings</x-button>
                <x-button variant="secondary" href="{{ route('admin.bookings.calendar') }}">Booking Calendar</x-button>
                <x-button variant="secondary" href="{{ route('admin.services.create') }}">Add Service</x-button>
                <x-button variant="secondary" href="{{ route('admin.locations.index') }}">Locations</x-button>
                <x-button variant="secondary" href="{{ route('admin.settings.booking') }}">Booking Rules</x-button>
                <x-button variant="secondary" href="{{ route('admin.settings.business') }}">Business Settings</x-button>
            </div>
            <h3 class="mt-8 text-lg font-semibold">Recent Bookings</h3>
            @if($recentBookings->isEmpty())
                <p class="mt-4 text-sm text-graphite-500">No bookings yet.</p>
            @else
                <ul class="mt-4 divide-y divide-graphite-100 dark:divide-graphite-800">
                    @foreach($recentBookings as $booking)
                        <li class="py-3 text-sm">
                            <a href="{{ route('admin.bookings.show', $booking) }}" class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $booking->reference }}</a>
                            <span class="text-graphite-600 dark:text-graphite-300">· {{ $booking->customer_name }} · {{ $booking->booking_date->format('d M Y') }}</span>
                            <x-badge color="blue">{{ $booking->statusLabel() }}</x-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</x-layouts.admin>
