<x-mail::message>
# Booking not completed

Hi {{ $booking->customer_name }},

Your booking **{{ $booking->reference }}** could not be completed because the online payment was not received within the payment hold time. The slot has been released, so it may no longer be available.

- **Service:** {{ $booking->service?->name }}
- **Location:** {{ $booking->location?->name }}
- **Date:** {{ $booking->booking_date->format('D, M j, Y') }}
- **Time:** {{ substr((string) $booking->start_time, 0, 5) }}
- **Total:** {{ $booking->formattedPrice() }}

No payment was collected for this booking. You can book again anytime:

<x-mail::button :url="route('booking.index')">
Book again
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
