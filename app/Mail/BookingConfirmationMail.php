<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public ?string $cancelUrl = null;

    public ?string $cancellationSummary = null;

    public function __construct(public Booking $booking)
    {
        $policy = app(\App\Services\CancellationPolicy::class);
        if ($policy->enabled() && $booking->isCancellable()) {
            $this->cancelUrl = \Illuminate\Support\Facades\URL::signedRoute(
                'booking.cancel',
                ['reference' => $booking->reference]
            );
            $this->cancellationSummary = $policy->summary();
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Booking confirmation '.$this->booking->reference,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.booking-confirmation',
        );
    }
}
