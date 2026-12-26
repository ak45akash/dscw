<x-layouts.admin title="Booking {{ $booking->reference }}" breadcrumb="Bookings / Detail">
    <div class="mb-6">
        <a href="{{ route('admin.bookings.index') }}" class="text-sm text-blue-600 hover:underline">← All bookings</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-2 space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-xl font-bold">{{ $booking->reference }}</h2>
                <x-badge color="blue">{{ $booking->statusLabel() }}</x-badge>
                <x-badge>{{ str_replace('_', ' ', $booking->payment_status) }}</x-badge>
            </div>
            <dl class="grid gap-4 sm:grid-cols-2 text-sm">
                <div><dt class="text-graphite-500">Customer</dt><dd class="font-medium">{{ $booking->customer_name }}</dd></div>
                <div><dt class="text-graphite-500">Phone</dt><dd>{{ $booking->customer_phone }}</dd></div>
                <div><dt class="text-graphite-500">Email</dt><dd>{{ $booking->customer_email }}</dd></div>
                <div><dt class="text-graphite-500">Vehicle</dt><dd>{{ $booking->vehicle_make_model }} @if($booking->vehicle_plate)({{ $booking->vehicle_plate }})@endif</dd></div>
                <div><dt class="text-graphite-500">Service</dt><dd>{{ $booking->service?->name }} — {{ $booking->formattedPrice() }}</dd></div>
                @if($booking->addons->isNotEmpty())
                    <div class="sm:col-span-2">
                        <dt class="text-graphite-500">Add-ons</dt>
                        <dd>
                            <ul class="list-inside list-disc">
                                @foreach($booking->addons as $line)
                                    <li>{{ $line->name }} — ₹{{ number_format((float) $line->unit_price, 0) }}@if($line->duration_minutes) (+{{ $line->duration_minutes }} min)@endif</li>
                                @endforeach
                            </ul>
                        </dd>
                    </div>
                @endif
                @if((float) $booking->service_discount_amount > 0)
                    <div><dt class="text-graphite-500">Service discount</dt><dd>−₹{{ number_format((float) $booking->service_discount_amount, 0) }}</dd></div>
                @endif
                @if((float) $booking->discount_amount > 0)
                    <div><dt class="text-graphite-500">Coupon discount</dt><dd>−₹{{ number_format((float) $booking->discount_amount, 0) }} @if($booking->coupon_code)({{ $booking->coupon_code }})@endif</dd></div>
                @endif
                @if((float) $booking->advance_amount > 0)
                    <div><dt class="text-graphite-500">Advance (online)</dt><dd>₹{{ number_format((float) $booking->advance_amount, 0) }}</dd></div>
                @endif
                @if((float) $booking->amount_paid > 0)
                    <div><dt class="text-graphite-500">Paid online</dt><dd>₹{{ number_format((float) $booking->amount_paid, 0) }}</dd></div>
                @endif
                @if((float) $booking->balance_due > 0)
                    <div><dt class="text-graphite-500">Balance due at location</dt><dd>₹{{ number_format((float) $booking->balance_due, 0) }}</dd></div>
                @endif
                <div><dt class="text-graphite-500">Location</dt><dd>{{ $booking->location?->name }}</dd></div>
                <div><dt class="text-graphite-500">Date</dt><dd>{{ $booking->booking_date->format('l, d M Y') }}</dd></div>
                <div><dt class="text-graphite-500">Time</dt><dd>{{ \Carbon\Carbon::parse($booking->start_time)->format('g:i A') }} – {{ $booking->endsAt()->isSameDay($booking->startsAt()) ? $booking->endsAt()->format('g:i A') : $booking->endsAt()->format('D, M j g:i A') }}</dd></div>
                <div><dt class="text-graphite-500">Payment</dt><dd>{{ $booking->payment_method === 'online' ? 'Online (Razorpay)' : 'Pay at location' }}</dd></div>
                @if($booking->notes)
                    <div class="sm:col-span-2"><dt class="text-graphite-500">Notes</dt><dd>{{ $booking->notes }}</dd></div>
                @endif
            </dl>
        </x-card>

        <x-card>
            <h3 class="mb-4 font-semibold">Update status</h3>
            <form method="POST" action="{{ route('admin.bookings.status', $booking) }}" class="space-y-4">
                @csrf
                @method('PATCH')
                <select name="status" class="form-input">
                    @foreach(['pending','confirmed','completed','cancelled','no_show'] as $status)
                        <option value="{{ $status }}" @selected($booking->status === $status)>{{ ucfirst(str_replace('_',' ', $status)) }}</option>
                    @endforeach
                </select>
                <x-button type="submit" class="w-full">Save status</x-button>
            </form>

            @if($booking->payment_method === 'online' && $booking->razorpay_payment_id)
                <div class="mt-6 border-t border-graphite-200 pt-4 dark:border-graphite-700">
                    <h3 class="mb-2 font-semibold">Razorpay refund</h3>
                    @if($booking->refund_status)
                        <p class="mb-3 text-sm text-graphite-500">
                            Refund {{ $booking->refund_status }}
                            @if($booking->refund_amount) — ₹{{ number_format((float) $booking->refund_amount, 0) }} @endif
                            @if($booking->razorpay_refund_id) ({{ $booking->razorpay_refund_id }}) @endif
                        </p>
                    @endif
                    @if($booking->payment_status === 'paid' && ! in_array($booking->refund_status, ['pending', 'processed'], true))
                        <form method="POST" action="{{ route('admin.bookings.refund', $booking) }}"
                              onsubmit="return confirm('Refund the amount paid online via Razorpay?')">
                            @csrf
                            <x-button type="submit" class="w-full">Refund ₹{{ number_format($booking->collectedAmount(), 0) }}</x-button>
                        </form>
                    @endif
                </div>
            @endif
        </x-card>
    </div>
</x-layouts.admin>
