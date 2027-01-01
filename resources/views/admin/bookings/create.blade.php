<x-layouts.admin title="Add Manual Booking" breadcrumb="Bookings / New">
    <p class="mb-4 text-sm text-graphite-500">For phone or walk-in bookings. The customer pays at the location and the booking is confirmed immediately. Slot, capacity and blocked-date rules still apply.</p>
    @error('booking')<p class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('admin.bookings.store') }}" class="max-w-2xl space-y-6">
        @csrf
        <x-card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-label for="location_id" required>Location</x-label>
                    <select name="location_id" id="location_id" class="form-input" required>
                        @foreach($locations as $location)<option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>{{ $location->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <x-label for="service_id" required>Service</x-label>
                    <select name="service_id" id="service_id" class="form-input" required>
                        @foreach($services as $service)<option value="{{ $service->id }}" @selected(old('service_id') == $service->id)>{{ $service->name }} — ₹{{ number_format($service->discountedPrice(), 0) }}</option>@endforeach
                    </select>
                </div>
                <div><x-label for="booking_date" required>Date</x-label><x-input type="date" name="booking_date" id="booking_date" :value="old('booking_date', today()->addDay()->toDateString())" required /></div>
                <div><x-label for="start_time" required>Start time</x-label><x-input type="time" name="start_time" id="start_time" :value="old('start_time', '10:00')" required /></div>
            </div>
        </x-card>
        <x-card class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <div><x-label for="customer_name" required>Customer name</x-label><x-input name="customer_name" id="customer_name" :value="old('customer_name')" required /></div>
                <div><x-label for="customer_phone" required>Phone (WhatsApp)</x-label><x-input name="customer_phone" id="customer_phone" :value="old('customer_phone')" required /></div>
                <div><x-label for="customer_email" required>Email</x-label><x-input type="email" name="customer_email" id="customer_email" :value="old('customer_email')" required /></div>
                <div><x-label for="vehicle_make_model" required>Vehicle</x-label><x-input name="vehicle_make_model" id="vehicle_make_model" :value="old('vehicle_make_model')" required /></div>
                <div><x-label for="vehicle_plate">Vehicle plate</x-label><x-input name="vehicle_plate" id="vehicle_plate" :value="old('vehicle_plate')" /></div>
                <div><x-label for="coupon_code">Coupon code</x-label><x-input name="coupon_code" id="coupon_code" :value="old('coupon_code')" class="uppercase" /></div>
            </div>
            <div><x-label for="notes">Notes</x-label><x-input name="notes" id="notes" :value="old('notes')" /></div>
        </x-card>
        <div class="flex justify-between">
            <a href="{{ route('admin.bookings.index') }}" class="btn-secondary">Cancel</a>
            <x-button type="submit">Create &amp; Confirm Booking</x-button>
        </div>
    </form>
</x-layouts.admin>
