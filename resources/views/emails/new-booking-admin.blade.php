<x-mail::message>
# New booking

A new booking was placed on the website.

- **Reference:** {{ $booking->reference }}
- **Customer:** {{ $booking->customer_name }} ({{ $booking->customer_email }}, {{ $booking->customer_phone }})
- **Service:** {{ $booking->service?->name }}
- **Location:** {{ $booking->location?->name }}
- **When:** {{ $booking->booking_date->format('Y-m-d') }} {{ substr((string) $booking->start_time, 0, 5) }}
- **Total:** {{ $booking->formattedPrice() }}
@if((float) $booking->amount_paid > 0)
- **Advance paid online:** ₹{{ number_format((float) $booking->amount_paid, 0) }}
@endif
@if((float) $booking->balance_due > 0)
- **Balance due at location:** ₹{{ number_format((float) $booking->balance_due, 0) }}
@endif
- **Payment:** {{ $booking->payment_method }} / {{ $booking->payment_status }}
- **Status:** {{ $booking->statusLabel() }}

<x-mail::button :url="route('admin.bookings.show', $booking)">
Open in admin
</x-mail::button>
</x-mail::message>
