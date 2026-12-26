<x-mail::message>
# Booking cancelled

@if($forOwner)
Booking **{{ $booking->reference }}** was cancelled by the customer.
@else
Hi {{ $booking->customer_name }},

Your booking **{{ $booking->reference }}** has been cancelled and the slot is released.
@endif

- **Customer:** {{ $booking->customer_name }} ({{ $booking->customer_phone }})
- **Service:** {{ $booking->service?->name }}
- **Location:** {{ $booking->location?->name }}
- **Date:** {{ $booking->booking_date->format('D, M j, Y') }}
- **Time:** {{ substr((string) $booking->start_time, 0, 5) }}
@if($refundAmount > 0)
- **Refund:** ₹{{ number_format($refundAmount, 0) }} to the original payment method (Razorpay usually takes 5–7 working days)
@elseif((float) $booking->amount_paid > 0)
- **Refund:** No refund as per the cancellation policy
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
