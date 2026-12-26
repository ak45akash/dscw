<x-mail::message>
# Booking confirmed

Hi {{ $booking->customer_name }},

Your booking **{{ $booking->reference }}** has been received.

- **Service:** {{ $booking->service?->name }}
- **Location:** {{ $booking->location?->name }}
- **Date:** {{ $booking->booking_date->format('D, M j, Y') }}
- **Time:** {{ substr((string) $booking->start_time, 0, 5) }}
- **Total:** {{ $booking->formattedPrice() }}
@if((float) $booking->amount_paid > 0)
- **Advance paid online:** ₹{{ number_format((float) $booking->amount_paid, 0) }}
@endif
@if((float) $booking->balance_due > 0)
- **Balance due at location:** ₹{{ number_format((float) $booking->balance_due, 0) }}
@endif
- **Status:** {{ $booking->statusLabel() }}

<x-mail::button :url="route('booking.confirmation', $booking->reference)">
View confirmation
</x-mail::button>

@if($cancelUrl ?? null)
{{ $cancellationSummary }}

[Cancel this booking]({{ $cancelUrl }})
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
