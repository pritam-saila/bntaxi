<?php

namespace App\Mail;

use App\Models\Book;
use App\Services\PaymentLinkMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent by the office: the booking summary and a button to pay for it through
 * the booking's Stripe payment link.
 */
class BookingPaymentLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Book $booking)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payment for your BN Taxi booking – ' . $this->booking->booking_id,
        );
    }

    public function content(): Content
    {
        $message = app(PaymentLinkMessage::class);

        return new Content(
            view: 'emails.booking-payment-link',
            with: [
                'booking' => $this->booking,
                'summary' => $message->summary($this->booking),
                'amount'  => $message->amount($this->booking),
                'payUrl'  => $this->booking->paymentShareUrl(),
                'expires' => $message->expiresText($this->booking),
                'phone'   => config('services.business.phone'),
            ],
        );
    }
}
