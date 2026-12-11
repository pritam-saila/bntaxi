<?php

namespace App\Services;

use App\Models\Book;
use Carbon\Carbon;

/**
 * Customer-facing wording for a booking's payment link, shared by the
 * WhatsApp message and the email so both say the same thing and carry the
 * same URL.
 */
class PaymentLinkMessage
{
    /**
     * Booking summary lines: [label => value].
     */
    public function summary(Book $booking): array
    {
        $lines = [
            'Booking ref' => $booking->booking_id,
            'Pickup'      => $this->when($booking->pickup_date, $booking->pickup_time),
            'From'        => $booking->pickup,
        ];

        foreach ($booking->stops as $i => $stop) {
            $lines['Stop ' . ($i + 1)] = $stop->address;
        }

        $lines['To'] = $booking->dropoff;

        if ($booking->is_return) {
            $lines['Return'] = $this->when($booking->return_date, $booking->return_time);
        }

        $lines['Vehicle'] = optional($booking->carDetail)->name ?: '—';
        $lines['Passengers'] = (string) ($booking->passengers ?: 1);
        $lines['Luggage'] = (string) ($booking->bags ?? 0) . ' bag' . ((int) $booking->bags === 1 ? '' : 's');

        if ($booking->flight_number) {
            $lines['Flight'] = trim($booking->flight_number . ' ' . ($booking->flight_direction ? '(' . $booking->flight_direction . ')' : ''));
        }

        return array_filter($lines, fn ($v) => $v !== null && $v !== '');
    }

    public function amount(Book $booking): string
    {
        return '£' . number_format((float) $booking->price, 2);
    }

    public function expiresText(Book $booking): ?string
    {
        if (!$booking->payment_link_expires_at) {
            return null;
        }
        return $booking->payment_link_expires_at->copy()->timezone(AdminBookingService::TIMEZONE)->format('l j F Y, H:i') . ' (UK time)';
    }

    /**
     * Plain-text WhatsApp message.
     */
    public function whatsappText(Book $booking): string
    {
        $out = [];
        $out[] = 'Hello ' . $this->firstName($booking->name) . ',';
        $out[] = '';
        $out[] = 'Thank you for booking with BN Taxi Anytime. Here is a summary of your journey:';
        $out[] = '';
        foreach ($this->summary($booking) as $label => $value) {
            $out[] = '*' . $label . ':* ' . $value;
        }
        $out[] = '';
        $out[] = '*Total to pay: ' . $this->amount($booking) . '*';
        $out[] = '';
        $out[] = 'Please pay securely online with Stripe using this link:';
        $out[] = $booking->paymentShareUrl();
        if ($expires = $this->expiresText($booking)) {
            $out[] = '';
            $out[] = 'This payment link is valid until ' . $expires . '.';
        }
        $out[] = '';
        $out[] = 'Your booking is secured once payment is received. If you have any questions, call us on ' . config('services.business.phone') . '.';
        $out[] = '';
        $out[] = 'BN Taxi Anytime';

        return implode("\n", $out);
    }

    /**
     * wa.me link that opens WhatsApp with the message ready to send.
     */
    public function whatsappUrl(Book $booking): string
    {
        $number = $this->whatsappNumber($booking->phone);
        return 'https://wa.me/' . ($number ?? '') . '?text=' . rawurlencode($this->whatsappText($booking));
    }

    /**
     * International digits for wa.me (UK numbers by default), or null when
     * the number cannot be used (the admin then picks the chat in WhatsApp).
     */
    public function whatsappNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '44' . substr($digits, 1); // UK national format, e.g. 07700 900123
        } elseif (str_starts_with($digits, '440')) {
            $digits = '44' . substr($digits, 3); // "+44 (0)7700 ..." written with the 0
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }

    private function when(?string $date, ?string $time): string
    {
        if (!$date) {
            return (string) $time;
        }
        try {
            $label = Carbon::parse($date)->format('D j M Y');
        } catch (\Throwable $e) {
            $label = $date;
        }
        return trim($label . ($time ? ' at ' . $time : ''));
    }

    private function firstName(?string $name): string
    {
        $first = trim(strtok((string) $name, ' ') ?: '');
        return $first !== '' ? $first : 'there';
    }
}
