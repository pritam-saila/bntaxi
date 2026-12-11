<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Services\CardPaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The link we send the customer (WhatsApp + email): /booking/{token}/pay.
 *
 * It never changes for a booking. Each visit checks the booking's current
 * Stripe Checkout session and forwards the customer to it, so a link that
 * the office replaces after expiry keeps working from the same message.
 */
class PaymentLinkController extends Controller
{
    public function pay(Request $request, string $token, CardPaymentService $payments)
    {
        $booking = Book::where('access_token', $token)->firstOrFail();
        $back = redirect()->route('booking.confirmation', $token);

        if (!$booking->hasPaymentLink()) {
            return $back;
        }

        if (in_array($booking->payment_status, ['paid', 'refunded'], true)) {
            return $back->with('success', 'This booking has already been paid. Thank you!');
        }

        if (in_array($booking->status, ['CANCELLED', 'REJECTED', 'COMPLETED'], true)) {
            return $back->with('error', 'This booking is no longer active, so it cannot be paid. No money has been taken.');
        }

        // Ask Stripe for the session's real state rather than trusting our copy.
        if ($booking->stripe_session_id && in_array($booking->payment_link_status, ['active', 'expired'], true)) {
            try {
                $state = $payments->syncPaymentLink($booking, 'customer pay page');
            } catch (\Throwable $e) {
                Log::warning("Payment link check failed for booking {$booking->booking_id}: " . $e->getMessage());
                $state = $booking->paymentLinkIsActive() ? 'open' : 'unknown';
            }

            if ($state === 'paid') {
                return $back->with('success', 'Your payment has been received. Thank you!');
            }
            $booking->refresh();
        }

        if ($booking->paymentLinkIsActive() && $booking->payment_link_url) {
            if ($request->boolean('cancelled')) {
                // Came back from Stripe without paying: let them choose to try again.
                return $back->with('error', 'Your payment was not completed and no money has been taken. You can try again with the "Pay now" button below.');
            }
            return redirect()->away($booking->payment_link_url);
        }

        return $back->with('error', $booking->paymentLinkState() === 'failed'
            ? 'Your last payment attempt did not go through. Please call us on ' . config('services.business.phone') . ' and we will send you a new payment link.'
            : 'This payment link has expired. Please call us on ' . config('services.business.phone') . ' and we will send you a new one.');
    }
}
