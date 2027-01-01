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
                <div><dt class="text-graphite-500">Phone</dt><dd>{{ $booking->customer_phone }}
                    @if($booking->whatsappUrl()) · <a href="{{ $booking->whatsappUrl() }}" target="_blank" rel="noopener" class="font-medium text-green-600 hover:underline">WhatsApp customer</a>@endif
                </dd></div>
                <div><dt class="text-graphite-500">Email</dt><dd>{{ $booking->customer_email }}</dd></div>
                <div><dt class="text-graphite-500">Vehicle</dt><dd>{{ $booking->vehicle_make_model }} @if($booking->vehicle_plate)({{ $booking->vehicle_plate }})@endif</dd></div>
                <div><dt class="text-graphite-500">Service</dt><dd>{{ $booking->service?->name }}</dd></div>
                <div><dt class="text-graphite-500">Total</dt><dd class="font-semibold">{{ $booking->formattedPrice() }}</dd></div>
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
            @error('status')<p class="mb-3 text-sm text-red-600">{{ $message }}</p>@enderror
            @if($booking->allowedNextStatuses())
                <div class="space-y-2">
                    @foreach($booking->allowedNextStatuses() as $status)
                        <form method="POST" action="{{ route('admin.bookings.status', $booking) }}"
                              @if($status === 'cancelled') onsubmit="return confirm('Cancel this booking? The slot will be released immediately.')" @endif>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $status }}">
                            <x-button type="submit" class="w-full" :variant="$status === 'cancelled' ? 'secondary' : 'primary'">
                                {{ ['confirmed' => 'Confirm booking', 'completed' => 'Mark completed (balance collected)', 'cancelled' => 'Cancel booking', 'no_show' => 'Mark no-show'][$status] }}
                            </x-button>
                        </form>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-graphite-500">This booking is {{ $booking->statusLabel() }} and cannot be changed further.</p>
            @endif

            @if(in_array($booking->status, ['pending', 'confirmed'], true))
                <div class="mt-6 border-t border-graphite-200 pt-4 dark:border-graphite-700">
                    <h3 class="mb-2 font-semibold">Reschedule</h3>
                    @error('reschedule')<p class="mb-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    <form method="POST" action="{{ route('admin.bookings.reschedule', $booking) }}" class="space-y-3">
                        @csrf
                        @method('PATCH')
                        <x-input type="date" name="booking_date" :value="$booking->booking_date->toDateString()" required />
                        <x-input type="time" name="start_time" :value="substr($booking->start_time, 0, 5)" required />
                        <x-button type="submit" variant="secondary" class="w-full">Reschedule booking</x-button>
                    </form>
                </div>
            @endif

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

    @if($history->isNotEmpty())
        <x-card class="mt-6">
            <h3 class="mb-3 font-semibold">History</h3>
            <ul class="space-y-2 text-sm">
                @foreach($history as $entry)
                    <li class="flex flex-wrap justify-between gap-2 border-b border-graphite-100 pb-2 dark:border-graphite-800">
                        <span>{{ ucfirst(str_replace('_', ' ', $entry->action)) }}@if(!empty($entry->new_values['status'])) — {{ str_replace('_', ' ', $entry->new_values['status']) }}@endif</span>
                        <span class="text-graphite-500">{{ $entry->created_at->format('d M Y, g:i A') }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif
</x-layouts.admin>
