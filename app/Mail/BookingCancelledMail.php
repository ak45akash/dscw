<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingCancelledMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public float $refundAmount = 0,
        public bool $forOwner = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->forOwner ? 'Booking cancelled ' : 'Your booking is cancelled ')
                .$this->booking->reference,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.booking-cancelled',
        );
    }
}
