<x-layouts.public :seo-title="$seoTitle" :seo-description="$seoDescription">
    <section class="bg-graphite-50 py-16 dark:bg-graphite-950 sm:py-20">
        <div class="container-custom max-w-2xl">
            <div class="rounded-2xl border border-graphite-200 bg-white p-6 shadow-lg dark:border-graphite-700 dark:bg-graphite-900 md:p-8">
                <h1 class="text-2xl font-bold text-graphite-900 dark:text-white">Cancel booking {{ $booking->reference }}</h1>

                <dl class="mt-6 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-graphite-500 dark:text-graphite-400">Service</dt>
                        <dd class="font-semibold text-graphite-900 dark:text-white">{{ $booking->service?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-graphite-500 dark:text-graphite-400">Location</dt>
                        <dd class="font-semibold text-graphite-900 dark:text-white">{{ $booking->location?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-graphite-500 dark:text-graphite-400">Date</dt>
                        <dd class="font-semibold text-graphite-900 dark:text-white">{{ $booking->booking_date->format('l, d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-graphite-500 dark:text-graphite-400">Time</dt>
                        <dd class="font-semibold text-graphite-900 dark:text-white">{{ \Carbon\Carbon::parse($booking->start_time)->format('g:i A') }}</dd>
                    </div>
                    <div>
                        <dt class="text-graphite-500 dark:text-graphite-400">Status</dt>
                        <dd class="font-semibold capitalize text-graphite-900 dark:text-white">{{ $booking->statusLabel() }}</dd>
                    </div>
                    @if((float) $booking->amount_paid > 0)
                        <div>
                            <dt class="text-graphite-500 dark:text-graphite-400">Paid online</dt>
                            <dd class="font-semibold text-graphite-900 dark:text-white">₹{{ number_format((float) $booking->amount_paid, 0) }}</dd>
                        </div>
                    @endif
                </dl>

                @if($errors->any())
                    <p class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{{ $errors->first() }}</p>
                @endif

                @if($booking->status === 'cancelled')
                    <p class="mt-6 text-sm text-graphite-600 dark:text-graphite-300">This booking is already cancelled. The slot has been released.</p>
                @elseif(! $policyEnabled)
                    <p class="mt-6 text-sm text-graphite-600 dark:text-graphite-300">
                        Online cancellation is currently not available. Please call or WhatsApp us
                        @if($businessPhone) on <a class="font-semibold underline" href="tel:{{ preg_replace('/\s+/', '', $businessPhone) }}">{{ $businessPhone }}</a> @endif
                        to cancel or reschedule.
                    </p>
                @else
                    <p class="mt-6 text-sm text-graphite-600 dark:text-graphite-300">{{ $policySummary }}</p>
                    @if($refundAmount > 0)
                        <p class="mt-2 text-sm font-semibold text-graphite-900 dark:text-white">
                            If you cancel now, ₹{{ number_format($refundAmount, 0) }} will be refunded to your original payment method.
                        </p>
                    @elseif((float) $booking->amount_paid > 0)
                        <p class="mt-2 text-sm font-semibold text-graphite-900 dark:text-white">
                            If you cancel now, no refund is due as per the cancellation policy.
                        </p>
                    @endif

                    <form method="POST" action="{{ request()->fullUrl() }}" class="mt-8 flex flex-wrap gap-3">
                        @csrf
                        <button type="submit" class="rounded-lg bg-red-600 px-6 py-3.5 font-medium text-white transition hover:bg-red-700">
                            Yes, cancel my booking
                        </button>
                        <a href="{{ route('booking.confirmation', $booking->reference) }}" class="rounded-lg border border-graphite-300 px-6 py-3.5 font-medium text-graphite-700 transition hover:bg-graphite-50 dark:border-graphite-600 dark:text-graphite-200 dark:hover:bg-graphite-800">
                            Keep my booking
                        </a>
                    </form>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
