<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\StripeWebhookEvent;
use App\Services\CardPaymentService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

/**
 * Stripe → server payment notifications.
 *
 * Every request is checked against the endpoint's signing secret before
 * anything is read from it, and every event id is handled once only. Card
 * details never reach this server; we only learn whether money moved.
 */
class StripeWebhookController extends Controller
{
    public function __construct(private CardPaymentService $payments)
    {
    }

    public function handle(Request $request)
    {
        $secret = config('services.stripe.webhook_secret');
        if (!$secret) {
            Log::error('Stripe webhook received but STRIPE_WEBHOOK_SECRET is not configured.');
            return response()->json(['error' => 'Webhook not configured'], 500);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret
            );
        } catch (SignatureVerificationException|\UnexpectedValueException $e) {
            Log::warning('Rejected Stripe webhook: ' . $e->getMessage());
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        // ---- idempotency: one row per Stripe event id ------------------
        try {
            $ledger = StripeWebhookEvent::firstOrCreate(
                ['event_id' => $event->id],
                ['type' => $event->type, 'outcome' => 'processing']
            );
        } catch (QueryException $e) {
            // The same event is being handled by a parallel delivery.
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        if (!$ledger->wasRecentlyCreated && $ledger->outcome !== 'failed') {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        try {
            [$outcome, $message, $bookId] = $this->process($event);
            $ledger->update(['type' => $event->type, 'outcome' => $outcome, 'message' => $message, 'book_id' => $bookId]);
        } catch (\Throwable $e) {
            report($e);
            $ledger->update(['outcome' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000)]);
            // 5xx makes Stripe retry later; the 'failed' row lets that retry run.
            return response()->json(['error' => 'Processing failed'], 500);
        }

        return response()->json(['received' => true]);
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?int} [outcome, message, booking id]
     */
    private function process(\Stripe\Event $event): array
    {
        $object = $event->data->object;

        switch ($event->type) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $booking = $this->bookingForSession($object);
                if (!$booking) {
                    return ['ignored', 'No booking for session ' . $object->id, null];
                }
                if (($object->payment_status ?? null) !== 'paid') {
                    // e.g. a bank debit still clearing: wait for async_payment_succeeded.
                    if ($booking->hasPaymentLink()) {
                        $booking->logTimeline('Payment Processing', 'Checkout completed; Stripe is waiting for the payment to clear.', 'Stripe');
                    }
                    return ['pending', 'Checkout complete, payment not yet settled', $booking->id];
                }
                $result = $this->payments->recordStripePayment($booking, $object, 'Stripe webhook');
                return [$result, null, $booking->id];

            case 'checkout.session.async_payment_failed':
                $booking = $this->bookingForSession($object);
                if (!$booking || !$booking->hasPaymentLink()) {
                    return ['ignored', 'Not a payment-link booking', $booking?->id];
                }
                $changed = $this->payments->markPaymentLinkFailed($booking, $object->id, 'the payment did not clear');
                return [$changed ? 'link_failed' : 'ignored', null, $booking->id];

            case 'checkout.session.expired':
                $booking = $this->bookingForSession($object);
                if (!$booking || !$booking->hasPaymentLink()) {
                    // Web checkouts keep their existing timeout handling.
                    return ['ignored', 'Not a payment-link booking', $booking?->id];
                }
                $changed = $this->payments->markPaymentLinkExpired($booking, $object->id, 'Stripe webhook');
                return [$changed ? 'link_expired' : 'ignored', null, $booking->id];

            case 'payment_intent.payment_failed':
                // A declined card on the Checkout page. The session stays open,
                // so the customer can simply try again; we only note it.
                $bookingId = $object->metadata->booking_id ?? null;
                $booking = $bookingId ? Book::find($bookingId) : null;
                if (!$booking || !$booking->hasPaymentLink() || $booking->isPaid()) {
                    return ['ignored', null, $booking?->id];
                }
                $reason = $object->last_payment_error->message ?? 'the card was declined';
                $booking->logTimeline('Payment Attempt Failed', 'A card payment attempt failed: ' . $reason . '. The payment link is still open.', 'Stripe');
                return ['attempt_failed', $reason, $booking->id];
        }

        return ['ignored', 'Unhandled event type', null];
    }

    /**
     * The booking a Checkout session belongs to: by the booking id we put in
     * the session metadata, else by the stored session id (web checkouts).
     */
    private function bookingForSession(object $session): ?Book
    {
        $bookingId = $session->metadata->booking_id ?? null;
        if ($bookingId) {
            $booking = Book::find($bookingId);
            $ref = $session->metadata->booking_ref ?? null;
            if ($booking && (!$ref || $ref === $booking->booking_id)) {
                return $booking;
            }
        }

        return Book::where('stripe_session_id', $session->id)->first();
    }
}
