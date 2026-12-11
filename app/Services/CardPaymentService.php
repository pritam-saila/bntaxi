<?php

namespace App\Services;

use App\Exceptions\PaymentLinkException;
use App\Mail\AdminBookingNotificationMail;
use App\Mail\BookingMail;
use App\Mail\BookingPaymentIncompleteMail;
use App\Mail\CustomerBookingConfirmationMail;
use App\Models\Book;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Online card payment for a web booking: opens the Stripe Checkout session,
 * records the payment when it lands, and cancels the booking (telling the
 * customer and the office) when the customer never completes it.
 */
class CardPaymentService
{
    /** Stripe will not expire a Checkout session sooner than this. */
    public const STRIPE_MIN_SESSION_MINUTES = 30;

    public const CANCELLATION_REASON = 'Card payment was not completed.';

    /**
     * How long a card booking may sit unpaid before it is cancelled.
     */
    public function timeoutMinutes(): int
    {
        return max(1, (int) Setting::get('unpaid_card_booking_timeout_minutes', self::STRIPE_MIN_SESSION_MINUTES));
    }

    /**
     * Open a Checkout session for the booking and return the URL to send the
     * customer to.
     */
    public function startCheckout(Book $booking): string
    {
        $stripe = $this->stripe();

        $product = $stripe->products->create(['name' => 'Booking ' . $booking->booking_id]);
        $price = $stripe->prices->create([
            'product' => $product->id,
            'unit_amount' => (int) round(floatval($booking->price) * 100),
            'currency' => 'GBP',
        ]);

        $session = $stripe->checkout->sessions->create([
            'line_items' => [[
                'price' => $price->id,
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'client_reference_id' => $booking->booking_id,
            'customer_email' => $booking->email,
            // The payment page closes itself once the booking would be cancelled.
            'expires_at' => now()->addMinutes(max($this->timeoutMinutes(), self::STRIPE_MIN_SESSION_MINUTES) + 1)->timestamp,
            'success_url' => url('success?session_id={CHECKOUT_SESSION_ID}'),
            'cancel_url' => route('booking.payment.cancelled', $booking->access_token),
        ]);

        $booking->stripe_session_id = $session->id;
        $booking->save();

        return $session->url;
    }

    public function retrieveSession(string $sessionId)
    {
        return $this->stripe()->checkout->sessions->retrieve($sessionId);
    }

    public function expireSession(string $sessionId): void
    {
        $this->stripe()->checkout->sessions->expire($sessionId);
    }

    /**
     * Record a successful online payment and send the booking emails.
     */
    public function markPaid(Book $booking, ?string $paymentIntentId): void
    {
        $booking->update([
            'status' => 'PENDING APPROVAL',
            'payment_method' => 'stripe',
            'payment_status' => 'paid',
            'payment_actual_method' => 'stripe',
            'amount_paid' => $booking->price,
            'outstanding_amount' => 0,
            'payment_date' => now(),
            'payment_confirmed_by' => 'Stripe (online)',
            'refund_transaction_reference' => $paymentIntentId,
        ]);

        $booking->logTimeline('Payment Received', 'Online payment of £' . number_format($booking->price, 2) . ' received successfully via Stripe.', 'Stripe');

        try {
            Mail::to($booking->email)->send(new CustomerBookingConfirmationMail($booking));
            Mail::to(Book::adminNotificationRecipients())->send(new AdminBookingNotificationMail($booking));
            $booking->logTimeline('Confirmation Emails Sent', 'Customer confirmation (with receipt) and admin notification sent.', 'System');
        } catch (\Exception $e) {
            $booking->logTimeline('Confirmation Email Failed', 'Could not send booking emails: ' . $e->getMessage(), 'System');
        }
    }

    /**
     * Cancel a card booking whose payment was never completed, and email the
     * customer and the office. Stripe is asked first, so a booking that was
     * in fact paid is recorded as paid instead of being cancelled.
     *
     * @return string 'cancelled' | 'paid' | 'skipped'
     */
    public function cancelIfUnpaid(Book $booking, string $trigger): string
    {
        if (!$booking->isAwaitingCardPayment()) {
            return 'skipped';
        }

        if ($booking->stripe_session_id) {
            try {
                $session = $this->retrieveSession($booking->stripe_session_id);

                if ($session->payment_status === 'paid') {
                    $this->markPaid($booking, $session->payment_intent);
                    return 'paid';
                }

                if ($session->status === 'complete') {
                    // Checkout finished but the money has not settled yet - leave it for the next pass.
                    return 'skipped';
                }

                if ($session->status === 'open') {
                    // Close the payment page so the customer cannot pay for a cancelled booking.
                    $this->expireSession($booking->stripe_session_id);
                }
            } catch (\Throwable $e) {
                // Without Stripe's answer we cannot be sure it is unpaid; try again on the next pass.
                Log::warning("Could not verify card payment for booking {$booking->booking_id}: " . $e->getMessage());
                return 'skipped';
            }
        }

        $booking->status = 'CANCELLED';
        $booking->cancelled_at = now();
        $booking->cancelled_by = 'System';
        $booking->cancellation_reason = self::CANCELLATION_REASON;
        $booking->payment_status = 'payment_failed';
        $booking->save();

        $booking->logTimeline('Booking Not Completed', 'Booking cancelled automatically: card payment was not completed (' . $trigger . ').', 'System');

        $this->sendPaymentIncompleteEmails($booking);

        return 'cancelled';
    }

    /**
     * Cancel every card booking that has been left unpaid past the timeout.
     *
     * @return array{cancelled:int, paid:int, skipped:int}
     */
    public function cancelAbandoned(): array
    {
        $results = ['cancelled' => 0, 'paid' => 0, 'skipped' => 0];

        $bookings = Book::where('source', 'web')
            ->where('payment_method', 'stripe')
            ->where('payment_status', 'pending_payment')
            ->where('status', 'PENDING APPROVAL')
            ->where('created_at', '<=', now()->subMinutes($this->timeoutMinutes()))
            ->get();

        foreach ($bookings as $booking) {
            $results[$this->cancelIfUnpaid($booking, 'checkout abandoned')]++;
        }

        return $results;
    }

    protected function sendPaymentIncompleteEmails(Book $booking): void
    {
        $sent = [];
        $failed = [];

        // Sent separately so a bad customer address cannot stop the office hearing about it.
        try {
            Mail::to($booking->email)->send(new BookingPaymentIncompleteMail($booking));
            $sent[] = 'customer';
        } catch (\Exception $e) {
            $failed[] = 'customer (' . $e->getMessage() . ')';
        }

        try {
            Mail::to(Book::adminNotificationRecipients())->send(new BookingPaymentIncompleteMail($booking, true));
            $sent[] = 'admin';
        } catch (\Exception $e) {
            $failed[] = 'admin (' . $e->getMessage() . ')';
        }

        if ($sent) {
            $booking->logTimeline('Payment Not Completed Emails Sent', 'Notified: ' . implode(', ', $sent) . '.', 'System');
        }
        if ($failed) {
            $booking->logTimeline('Payment Not Completed Email Failed', 'Could not notify: ' . implode(', ', $failed) . '.', 'System');
        }
    }

    /* =====================================================================
     |  Payment links for admin-created bookings
     |
     |  The admin creates the booking, we open a Stripe Checkout session for
     |  the exact booking price (worked out on the server), and the customer
     |  pays through the link we send by WhatsApp or email. Unlike a web
     |  checkout, an unpaid link never cancels the booking: when it expires
     |  the admin simply issues a new one.
     * ===================================================================== */

    /** Stripe keeps a Checkout session open for at most 24 hours. */
    public const STRIPE_MAX_SESSION_MINUTES = 24 * 60;

    /** Allowed link lifetimes offered to the admin, in hours. */
    public const PAYMENT_LINK_HOUR_OPTIONS = [1, 3, 6, 12, 24];

    public function defaultPaymentLinkHours(): int
    {
        $hours = (int) Setting::get('admin_payment_link_hours', 24);
        return in_array($hours, self::PAYMENT_LINK_HOUR_OPTIONS, true) ? $hours : 24;
    }

    /**
     * Open (or reuse) the payment link for a booking.
     *
     * A second click while a link is still open returns that same link
     * instead of creating another one. Pass $replace to close the current
     * session and issue a fresh one (e.g. after it expired or the fare
     * changed).
     *
     * @throws PaymentLinkException when the booking cannot take a payment
     */
    public function createPaymentLink(Book $booking, string $actor, ?int $hours = null, bool $replace = false): Book
    {
        $hours = in_array($hours, self::PAYMENT_LINK_HOUR_OPTIONS, true) ? $hours : $this->defaultPaymentLinkHours();

        return DB::transaction(function () use ($booking, $actor, $hours, $replace) {
            // Serialise concurrent clicks on the same booking.
            $booking = Book::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($booking->isPaid() || $booking->payment_status === 'refunded') {
                throw new PaymentLinkException('This booking has already been paid, so no payment link is needed.');
            }
            if (in_array($booking->status, ['CANCELLED', 'REJECTED', 'COMPLETED', 'REFUNDED'], true)) {
                throw new PaymentLinkException('A payment link cannot be issued for a ' . strtolower($booking->status) . ' booking.');
            }

            $amount = (int) round((float) $booking->price * 100);
            if ($amount < 50) {
                // Stripe's minimum charge in GBP is 30p; anything this small is almost certainly a mistake.
                throw new PaymentLinkException('The booking total must be at least £0.50 before a payment link can be created.');
            }

            if ($booking->paymentLinkIsActive() && !$replace) {
                return $booking; // the link the customer may already have is still good
            }

            // Close the old session first so only one link can ever take money.
            if ($booking->stripe_session_id && $booking->payment_link_status === 'active') {
                $this->closeSession($booking);
                if ($this->alreadyPaid($booking)) {
                    // The customer paid with the previous link just now. Keep that
                    // payment (do not throw: it would roll it back); callers check isPaid().
                    return $booking;
                }
            }

            $minutes = min($hours * 60, self::STRIPE_MAX_SESSION_MINUTES) - 1; // Stripe requires < 24 h
            $minutes = max($minutes, self::STRIPE_MIN_SESSION_MINUTES);
            $expiresAt = now()->addMinutes($minutes);

            $session = $this->createCheckoutSession($this->paymentLinkSessionParams($booking, $amount, $expiresAt->timestamp));

            $previousSession = $booking->stripe_session_id;
            $booking->fill([
                'payment_method'          => 'stripe',
                'payment_status'          => 'pending_payment',
                'stripe_session_id'       => $session->id,
                'payment_link_status'     => 'active',
                'payment_link_url'        => $session->url,
                'payment_link_created_at' => now(),
                'payment_link_expires_at' => $expiresAt,
                'outstanding_amount'      => max((float) $booking->price - (float) $booking->amount_paid, 0),
            ])->save();

            $booking->logTimeline(
                $previousSession ? 'Payment Link Replaced' : 'Payment Link Generated',
                'Stripe payment link for £' . number_format((float) $booking->price, 2)
                . ' created (session ' . $session->id . '). Valid until '
                . $expiresAt->copy()->timezone('Europe/London')->format('d M Y H:i') . ' UK time.'
                . ($previousSession ? ' Previous session ' . $previousSession . ' closed.' : ''),
                $actor
            );

            return $booking;
        });
    }

    /**
     * Stop the booking's current link from taking money, e.g. because the
     * booking was cancelled or its fare changed. If Stripe reports that the
     * customer already paid, the payment is recorded instead.
     */
    public function voidPaymentLink(Book $booking, string $reason, string $actor): void
    {
        if ($booking->payment_link_status !== 'active' || !$booking->stripe_session_id) {
            return;
        }

        DB::transaction(function () use ($booking, $reason, $actor) {
            $locked = Book::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_link_status === 'active' && $locked->stripe_session_id) {
                $this->closeSession($locked);

                if (!$this->alreadyPaid($locked)) {
                    $locked->payment_link_status = 'void';
                    $locked->save();
                    $locked->logTimeline('Payment Link Cancelled', 'The payment link was closed: ' . $reason, $actor);
                }
            }

            $booking->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Has Stripe money already been recorded against this booking?
     */
    protected function alreadyPaid(Book $booking): bool
    {
        return in_array($booking->payment_status, ['paid', 'refunded'], true)
            || ($booking->payment_status === 'partially_paid' && !empty($booking->stripe_payment_details));
    }

    /**
     * Ask Stripe for the latest state of the booking's session and bring the
     * booking in line (used by the admin "Check payment status" button and
     * by the customer-facing pay page).
     *
     * @return string 'paid' | 'open' | 'expired' | 'complete' | 'none'
     */
    public function syncPaymentLink(Book $booking, string $via): string
    {
        if (!$booking->stripe_session_id) {
            return 'none';
        }

        $session = $this->retrieveSession($booking->stripe_session_id);

        if (($session->payment_status ?? null) === 'paid') {
            $this->recordStripePayment($booking, $session, $via);
            return 'paid';
        }

        if (($session->status ?? null) === 'expired') {
            $this->markPaymentLinkExpired($booking, $session->id, $via);
            return 'expired';
        }

        return $session->status ?? 'none';
    }

    /**
     * Record a verified Stripe payment exactly once.
     *
     * Called from the webhook, the customer's return page and the admin
     * status check; the row lock plus the "already paid" check make the
     * second and later calls no-ops.
     *
     * @param  object|null  $session  Stripe Checkout session (verified server-side)
     * @return string 'recorded' | 'duplicate'
     */
    public function recordStripePayment(Book $booking, ?object $session, string $via): string
    {
        return DB::transaction(function () use ($booking, $session, $via) {
            $locked = Book::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($this->alreadyPaid($locked)) {
                $booking->setRawAttributes($locked->getAttributes(), true);
                return 'duplicate';
            }

            if ($locked->hasPaymentLink()) {
                $this->markLinkPaid($locked, $session, $via);
            } else {
                // Web checkout: unchanged behaviour, plus a record of what Stripe told us.
                $this->markPaid($locked, $session->payment_intent ?? null);
                if ($session) {
                    $locked->stripe_payment_details = $this->paymentDetails($session, $via);
                    $locked->save();
                }
            }

            $booking->setRawAttributes($locked->getAttributes(), true);
            return 'recorded';
        });
    }

    /**
     * Stripe closed the session without payment. The booking stays open;
     * the admin can send a new link.
     */
    public function markPaymentLinkExpired(Book $booking, string $sessionId, string $via): bool
    {
        return DB::transaction(function () use ($booking, $sessionId, $via) {
            $locked = Book::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->stripe_session_id !== $sessionId
                || $locked->payment_link_status !== 'active'
                || $locked->isPaid()) {
                return false; // an older, already-replaced session, or nothing to change
            }

            $locked->payment_link_status = 'expired';
            $locked->save();
            $locked->logTimeline('Payment Link Expired', 'The Stripe payment link expired before the customer paid. A new link can be generated from the booking. (' . $via . ')', 'Stripe');

            $booking->setRawAttributes($locked->getAttributes(), true);
            return true;
        });
    }

    /**
     * A delayed payment method (e.g. bank debit) failed after checkout.
     */
    public function markPaymentLinkFailed(Book $booking, string $sessionId, string $reason): bool
    {
        return DB::transaction(function () use ($booking, $sessionId, $reason) {
            $locked = Book::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->stripe_session_id !== $sessionId || $locked->isPaid()) {
                return false;
            }

            $locked->payment_link_status = 'failed';
            $locked->payment_status = 'payment_failed';
            $locked->save();
            $locked->logTimeline('Payment Failed', 'Stripe reported the payment failed: ' . $reason . '. The booking is still open; send the customer a new payment link.', 'Stripe');

            $booking->setRawAttributes($locked->getAttributes(), true);
            return true;
        });
    }

    /**
     * Payment received through an admin payment link.
     */
    protected function markLinkPaid(Book $booking, ?object $session, string $via): void
    {
        $price = round((float) $booking->price, 2);
        $paid = isset($session->amount_total) ? round($session->amount_total / 100, 2) : $price;
        $currencyOk = !isset($session->currency) || strtolower($session->currency) === config('services.stripe.currency', 'gbp');
        $fullyPaid = $currencyOk && $paid + 0.005 >= $price;
        $wasClosed = in_array($booking->status, ['CANCELLED', 'REJECTED'], true);

        $booking->fill([
            'payment_method'               => 'stripe',
            'payment_status'               => $fullyPaid ? 'paid' : 'partially_paid',
            'payment_actual_method'        => 'stripe',
            'amount_paid'                  => $paid,
            'outstanding_amount'           => max($price - $paid, 0),
            'payment_date'                 => now(),
            'payment_confirmed_by'         => 'Stripe (payment link)',
            'refund_transaction_reference' => $session->payment_intent ?? null,
            'payment_link_status'          => 'paid',
            'stripe_payment_details'       => $session ? $this->paymentDetails($session, $via) : null,
        ]);

        $autoConfirmed = false;
        if ($wasClosed) {
            $booking->refund_status = 'Manual Refund Required';
            $booking->refund_amount = $paid;
        } elseif ($fullyPaid && $booking->auto_confirm_on_payment
            && in_array($booking->status, ['NEW', 'PENDING APPROVAL'], true)) {
            $booking->status = 'CONFIRMED';
            $booking->confirmed_at = now();
            $booking->confirmed_by = $booking->created_by_admin_id;
            $autoConfirmed = true;
        }

        $booking->save();

        $booking->logTimeline(
            'Payment Received',
            'Payment of £' . number_format($paid, 2) . ' received via Stripe payment link'
            . (isset($session->payment_intent) ? ' (payment ' . $session->payment_intent . ')' : '') . '. Confirmed by ' . $via . '.',
            'Stripe'
        );

        if (!$fullyPaid) {
            Log::warning("Stripe payment for booking {$booking->booking_id} did not match the fare", [
                'paid' => $paid, 'price' => $price, 'currency' => $session->currency ?? null,
            ]);
            $booking->logTimeline('Payment Amount Mismatch', 'Stripe received £' . number_format($paid, 2) . ' but the booking total is £' . number_format($price, 2) . '. Please review this booking.', 'System');
        }
        if ($wasClosed) {
            $booking->logTimeline('Refund Needed', 'Payment arrived for a ' . strtolower($booking->status) . ' booking. Refund £' . number_format($paid, 2) . ' to the customer.', 'System');
        }
        if ($autoConfirmed) {
            $booking->logTimeline('Booking Confirmed', 'Booking confirmed automatically on payment, as set when the booking was created.', 'System');
        }

        $this->sendLinkPaidEmails($booking, $autoConfirmed, $wasClosed);
    }

    protected function sendLinkPaidEmails(Book $booking, bool $autoConfirmed, bool $wasClosed): void
    {
        $sent = [];
        $failed = [];

        if (!$wasClosed) {
            try {
                // A confirmed booking gets the "confirmed" email; otherwise the
                // usual "received, pending approval" email with its receipt.
                Mail::to($booking->email)->send(
                    $autoConfirmed ? new BookingMail($booking) : new CustomerBookingConfirmationMail($booking)
                );
                $sent[] = 'customer';
            } catch (\Throwable $e) {
                $failed[] = 'customer (' . $e->getMessage() . ')';
            }
        }

        try {
            Mail::to(Book::adminNotificationRecipients())->send(new AdminBookingNotificationMail($booking));
            $sent[] = 'office';
        } catch (\Throwable $e) {
            $failed[] = 'office (' . $e->getMessage() . ')';
        }

        if ($sent) {
            $booking->logTimeline('Payment Emails Sent', 'Notified: ' . implode(', ', $sent) . '.', 'System');
        }
        if ($failed) {
            Log::warning("Payment emails failed for booking {$booking->booking_id}", $failed);
            $booking->logTimeline('Payment Email Failed', 'Could not notify: ' . implode(', ', $failed) . '.', 'System');
        }
    }

    /**
     * Expire the booking's open session. If it turns out to be paid already,
     * record that payment on $booking instead.
     */
    protected function closeSession(Book $booking): void
    {
        try {
            $this->expireSession($booking->stripe_session_id);
        } catch (\Throwable $e) {
            // Stripe refuses to expire a session that is no longer open: find out why.
            $session = $this->retrieveSession($booking->stripe_session_id);
            if (($session->payment_status ?? null) === 'paid') {
                // Already inside the caller's transaction/lock for this row.
                $this->markLinkPaid($booking, $session, 'status check');
                return;
            }
            if (($session->status ?? null) !== 'expired') {
                throw new PaymentLinkException('Stripe would not close the current payment link: ' . $e->getMessage());
            }
        }
    }

    protected function paymentLinkSessionParams(Book $booking, int $amountPence, int $expiresAt): array
    {
        $when = trim(($booking->pickup_date ?? '') . ' ' . ($booking->pickup_time ?? ''));
        $description = \Illuminate\Support\Str::limit(
            trim(($booking->pickup ?? '') . ' → ' . ($booking->dropoff ?? '')) . ($when ? ' · ' . $when : '')
            . ($booking->is_return ? ' · return journey' : ''),
            480
        );
        $metadata = [
            'booking_id'  => (string) $booking->id,
            'booking_ref' => (string) $booking->booking_id,
            'origin'      => 'admin_payment_link',
        ];

        return [
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => config('services.stripe.currency', 'gbp'),
                    'unit_amount' => $amountPence,
                    'product_data' => [
                        'name' => 'BN Taxi booking ' . $booking->booking_id,
                        'description' => $description,
                    ],
                ],
            ]],
            'client_reference_id' => $booking->booking_id,
            'customer_email' => $booking->email,
            'metadata' => $metadata,
            'payment_intent_data' => [
                'description' => 'BN Taxi booking ' . $booking->booking_id,
                'metadata' => $metadata,
            ],
            'expires_at' => $expiresAt,
            'success_url' => url('success?session_id={CHECKOUT_SESSION_ID}'),
            // Backing out keeps the booking and the link; the customer can try again.
            'cancel_url' => route('booking.pay', $booking->access_token) . '?cancelled=1',
        ];
    }

    /**
     * The parts of a Checkout session worth keeping as the payment record.
     */
    protected function paymentDetails(object $session, string $via): array
    {
        return array_filter([
            'session_id'     => $session->id ?? null,
            'payment_intent' => $session->payment_intent ?? null,
            'amount'         => isset($session->amount_total) ? round($session->amount_total / 100, 2) : null,
            'currency'       => isset($session->currency) ? strtoupper($session->currency) : null,
            'customer_email' => $session->customer_details->email ?? ($session->customer_email ?? null),
            'customer_name'  => $session->customer_details->name ?? null,
            'confirmed_via'  => $via,
            'recorded_at'    => now()->toIso8601String(),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * The only place a Checkout session is created for a payment link
     * (kept separate so tests can stand in for Stripe).
     */
    public function createCheckoutSession(array $params): object
    {
        return $this->stripe()->checkout->sessions->create($params);
    }

    protected function stripe(): \Stripe\StripeClient
    {
        return new \Stripe\StripeClient(config('services.stripe.secret') ?: env('STRIPE_SECRET'));
    }
}
