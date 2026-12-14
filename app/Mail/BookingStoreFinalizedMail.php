<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingStoreFinalizedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public array $summary,
        public string $orderUrl,
    ) {}

    public function envelope(): Envelope
    {
        $outstandingMinor = (int) ($this->summary['outstanding_minor'] ?? 0);
        $subject = $outstandingMinor > 0
            ? "Fresh Go — Your Booking {$this->booking->reference} Is Finalized | Payment Ready"
            : "Fresh Go — Your Booking {$this->booking->reference} Is Finalized | No Payment Due";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.booking-store-finalized',
            text: 'emails.booking-store-finalized-text',
        );
    }
}
