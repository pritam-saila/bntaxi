<?php

namespace App\Http\Controllers\admin;

use App\Exceptions\PaymentLinkException;
use App\Http\Controllers\Controller;
use App\Mail\BookingPaymentLinkMail;
use App\Models\Book;
use App\Services\AdminBookingService;
use App\Services\CardPaymentService;
use App\Services\PaymentLinkMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Office-side booking creation and the Stripe payment link that goes with it.
 *
 * Flow: form (live prices) -> review page (draft kept in the session) ->
 * confirm (booking + Stripe Checkout session) -> payment page (share the
 * link by WhatsApp or email, follow its status).
 *
 * Routes sit in the admin group (auth + user-access:admin), so every action
 * here is admin-only; POSTs are CSRF-protected by the web middleware.
 */
class AdminBookingController extends Controller
{
    /** Session key holding reviewed-but-not-confirmed drafts. */
    private const DRAFTS = 'admin_booking_drafts';

    public function __construct(
        private AdminBookingService $bookings,
        private CardPaymentService $payments,
        private PaymentLinkMessage $message
    ) {
    }

    /* =====================================================================
     |  1. Booking form
     * ===================================================================== */

    public function create(Request $request)
    {
        $draftToken = $request->query('draft');
        $draft = $draftToken ? $this->draft($draftToken) : null;

        return view('admin.book.new-booking', [
            'draftToken'  => $draft ? $draftToken : null,
            'input'       => $draft['input'] ?? [],
            'carId'       => $draft['car']['id'] ?? null,
            'hourOptions' => CardPaymentService::PAYMENT_LINK_HOUR_OPTIONS,
            'defaultHours'=> $this->payments->defaultPaymentLinkHours(),
            'limits'      => [
                'passengers' => AdminBookingService::MAX_PASSENGERS,
                'bags'       => AdminBookingService::MAX_BAGS,
                'stops'      => AdminBookingService::MAX_STOPS,
            ],
        ]);
    }

    /** Live prices for every vehicle (same engine as the website). */
    public function quote(Request $request): JsonResponse
    {
        $request->validate([
            'pickup'    => 'required|string|max:500',
            'dropoff'   => 'required|string|max:500',
            'stops'     => 'nullable|array|max:' . AdminBookingService::MAX_STOPS,
            'stops.*'   => 'nullable|string|max:500',
            'is_return' => 'nullable|boolean',
        ]);

        try {
            return response()->json($this->bookings->quote($request->only('pickup', 'dropoff', 'stops', 'is_return')));
        } catch (\Throwable $e) {
            Log::error('Admin booking quote failed: ' . $e->getMessage());
            return response()->json(['ok' => false, 'error' => 'Prices could not be worked out just now. Please try again.'], 500);
        }
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->bookings->searchCustomers((string) $request->query('q', ''))]);
    }

    /* =====================================================================
     |  2. Review (nothing is saved yet)
     * ===================================================================== */

    public function review(Request $request): JsonResponse
    {
        // Validation errors come back as 422 JSON for the form to show.
        $draft = $this->bookings->buildDraft($request->except('_token', 'draft_token'));

        $token = $request->input('draft_token');
        if (!$token || !Str::isUuid($token) || !$this->draft($token)) {
            $token = (string) Str::uuid();
        }

        $this->putDraft($token, $draft);

        return response()->json(['redirect' => route('admin.newbook.review.show', $token)]);
    }

    public function showReview(string $draft)
    {
        // Already confirmed (e.g. back button after creating): go to the booking.
        if ($booking = Book::where('creation_token', $draft)->first()) {
            return redirect()->route('admin.paylink.show', $booking->id);
        }

        $data = $this->draft($draft);
        if (!$data) {
            return redirect()->route('admbook.create')
                ->with('error', 'That booking draft has expired. Please fill in the booking again.');
        }

        $car = \App\Models\Cars::find($data['car']['id']);

        return view('admin.book.new-booking-review', [
            'token'  => $draft,
            'draft'  => $data,
            'carImg' => $car && $car->image ? \Illuminate\Support\Facades\Storage::url($car->image) : null,
        ]);
    }

    /* =====================================================================
     |  3. Confirm: create the booking and its payment link
     * ===================================================================== */

    public function confirm(Request $request, string $draft)
    {
        // A second submit of the same draft never creates a second booking.
        if ($booking = Book::where('creation_token', $draft)->first()) {
            return redirect()->route('admin.paylink.show', $booking->id);
        }

        $data = $this->draft($draft);
        if (!$data) {
            return redirect()->route('admbook.create')
                ->with('error', 'That booking draft has expired. Please fill in the booking again.');
        }

        // Price it again now: time has passed since the review, and the date
        // or the fare tables may have changed.
        try {
            $fresh = $this->bookings->buildDraft($data['input']);
        } catch (ValidationException $e) {
            return redirect()->route('admbook.create', ['draft' => $draft])
                ->with('error', 'The booking needs attention before it can be created: ' . collect($e->errors())->flatten()->first());
        }

        if (abs($fresh['pricing']['final'] - $data['pricing']['final']) >= 0.005) {
            $this->putDraft($draft, $fresh);
            return redirect()->route('admin.newbook.review.show', $draft)
                ->with('error', 'The fare changed from £' . number_format($data['pricing']['final'], 2) . ' to £'
                    . number_format($fresh['pricing']['final'], 2) . ' since you reviewed it. Please check the summary and confirm again.');
        }

        $admin = Auth::user();
        $booking = $this->bookings->createFromDraft($fresh, $draft, $admin);
        $this->forgetDraft($draft);

        Log::info("Admin {$admin->id} created booking {$booking->booking_id} with a Stripe payment link");

        try {
            $this->payments->createPaymentLink($booking, $this->actor(), (int) $fresh['input']['link_hours']);
        } catch (PaymentLinkException $e) {
            return redirect()->route('admin.paylink.show', $booking->id)
                ->with('error', 'Booking ' . $booking->booking_id . ' was created, but the payment link was not: ' . $e->getMessage());
        } catch (\Throwable $e) {
            Log::error("Stripe payment link failed for booking {$booking->booking_id}: " . $e->getMessage());
            $booking->logTimeline('Payment Link Failed', 'Stripe did not create the payment link: ' . $e->getMessage(), 'System');
            return redirect()->route('admin.paylink.show', $booking->id)
                ->with('error', 'Booking ' . $booking->booking_id . ' was created, but Stripe could not create the payment link. Use "Generate payment link" to try again.');
        }

        return redirect()->route('admin.paylink.show', $booking->id)
            ->with('success', 'Booking ' . $booking->booking_id . ' created and its payment link is ready to send.');
    }

    /* =====================================================================
     |  4. Payment page and link actions
     * ===================================================================== */

    public function payment(int $id)
    {
        $booking = Book::with(['stops', 'carDetail', 'createdByAdmin'])->findOrFail($id);

        if (!$this->linkable($booking)) {
            return redirect()->route('admbook.show', $booking->id)
                ->with('error', 'Payment links are only used for bookings created by the office.');
        }

        return view('admin.book.payment-link', $this->panelData($booking));
    }

    public function generateLink(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'hours'   => 'nullable|integer|in:' . implode(',', CardPaymentService::PAYMENT_LINK_HOUR_OPTIONS),
            'replace' => 'nullable|boolean',
        ]);

        $booking = $this->linkableOrFail($id);
        $replace = $request->boolean('replace');

        try {
            $booking = $this->payments->createPaymentLink($booking, $this->actor(), $request->integer('hours') ?: null, $replace);
        } catch (PaymentLinkException $e) {
            return $this->fail($e->getMessage(), $booking);
        } catch (\Throwable $e) {
            Log::error("Stripe payment link failed for booking {$booking->booking_id}: " . $e->getMessage());
            return $this->fail('Stripe could not create the payment link just now. Please try again in a moment.', $booking, 502);
        }

        if ($booking->isPaid()) {
            return $this->ok('The customer has already paid with the previous link, so no new link was needed.', $booking);
        }

        return $this->ok($replace ? 'A new payment link was created. The link you already sent the customer now opens it.' : 'Payment link ready.', $booking);
    }

    public function sendEmail(int $id): JsonResponse
    {
        $booking = $this->linkableOrFail($id);

        if (!$booking->paymentLinkIsActive()) {
            return $this->fail('There is no active payment link to send. Generate a new link first.', $booking);
        }

        try {
            Mail::to($booking->email)->send(new BookingPaymentLinkMail($booking));
        } catch (\Throwable $e) {
            Log::error("Payment link email failed for booking {$booking->booking_id}: " . $e->getMessage());
            $booking->logTimeline('Payment Link Email Failed', 'Could not email the payment link to ' . $booking->email . ': ' . $e->getMessage(), $this->actor());
            return $this->fail('The email could not be sent: ' . Str::limit($e->getMessage(), 160) . '. You can share the link by WhatsApp instead.', $booking->fresh(), 502);
        }

        $booking->payment_link_last_sent_at = now();
        $booking->save();
        $booking->logTimeline('Payment Link Emailed', 'Payment link emailed to ' . $booking->email . '.', $this->actor());

        return $this->ok('Payment link emailed to ' . $booking->email . '.', $booking);
    }

    /** The WhatsApp message opens in the admin's browser; this records that it was shared. */
    public function logWhatsapp(int $id): JsonResponse
    {
        $booking = $this->linkableOrFail($id);

        if (!$booking->paymentLinkIsActive()) {
            return $this->fail('There is no active payment link to share. Generate a new link first.', $booking);
        }

        $booking->payment_link_last_sent_at = now();
        $booking->save();
        $booking->logTimeline('Payment Link Shared on WhatsApp', 'WhatsApp message with the payment link opened for ' . $booking->phone . '.', $this->actor());

        return $this->ok('WhatsApp opened with the message ready to send.', $booking);
    }

    public function checkStatus(int $id): JsonResponse
    {
        $booking = $this->linkableOrFail($id);

        if (!$booking->stripe_session_id) {
            return $this->ok('No payment link has been created yet.', $booking);
        }

        try {
            $state = $this->payments->syncPaymentLink($booking, 'admin status check');
        } catch (\Throwable $e) {
            Log::warning("Payment status check failed for booking {$booking->booking_id}: " . $e->getMessage());
            return $this->fail('Stripe could not be reached to check the payment. Please try again.', $booking, 502);
        }

        $booking->refresh();
        $message = match (true) {
            $booking->isPaid()                       => 'Paid. The payment has been recorded on this booking.',
            $state === 'expired'                     => 'The link has expired without payment. Generate a new link to send.',
            $state === 'complete'                    => 'Checkout finished; Stripe is still confirming the payment.',
            $booking->paymentLinkState() === 'failed'=> 'The last payment attempt failed. Generate a new link to send.',
            default                                  => 'Not paid yet. The link is still open.',
        };

        return $this->ok($message, $booking);
    }

    public function voidLink(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string|max:500']);
        $booking = $this->linkableOrFail($id);

        try {
            $this->payments->voidPaymentLink($booking, $request->input('reason'), $this->actor());
        } catch (\Throwable $e) {
            Log::warning("Could not cancel payment link for booking {$booking->booking_id}: " . $e->getMessage());
            return $this->fail('Stripe would not close the link just now. Please try again.', $booking, 502);
        }

        $booking->refresh();
        return $booking->isPaid()
            ? $this->ok('The customer had already paid, so the payment was recorded instead.', $booking)
            : $this->ok('Payment link cancelled. The customer can no longer pay with it.', $booking);
    }

    /* ------------------------------------------------------------------ */

    /** Data for the payment page and its live-updated panel. */
    private function panelData(Book $booking): array
    {
        $booking->loadMissing(['stops', 'carDetail', 'createdByAdmin']);

        return [
            'booking'      => $booking,
            'summary'      => $this->message->summary($booking),
            'state'        => $booking->paymentLinkState(),
            'shareUrl'     => $booking->paymentShareUrl(),
            'whatsappUrl'  => $booking->paymentLinkIsActive() ? $this->message->whatsappUrl($booking) : null,
            'whatsappOk'   => $this->message->whatsappNumber($booking->phone) !== null,
            'expiresText'  => $this->message->expiresText($booking),
            'hourOptions'  => CardPaymentService::PAYMENT_LINK_HOUR_OPTIONS,
            'defaultHours' => $this->payments->defaultPaymentLinkHours(),
            'closed'       => in_array($booking->status, ['CANCELLED', 'REJECTED', 'COMPLETED', 'REFUNDED'], true),
        ];
    }

    private function ok(string $message, Book $booking): JsonResponse
    {
        return response()->json(['ok' => true, 'message' => $message] + $this->panelPayload($booking));
    }

    private function fail(string $message, Book $booking, int $status = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message] + $this->panelPayload($booking), $status);
    }

    private function panelPayload(Book $booking): array
    {
        $booking = $booking->fresh() ?? $booking;
        $data = $this->panelData($booking);

        return [
            'state'    => $data['state'],
            'paid'     => $booking->isPaid(),
            'panel'    => view('admin.book.partials.payment-link-panel', $data)->render(),
            'timeline' => view('admin.book.partials.payment-link-timeline', $data)->render(),
        ];
    }

    private function linkable(Book $booking): bool
    {
        return $booking->source === 'admin';
    }

    private function linkableOrFail(int $id): Book
    {
        $booking = Book::findOrFail($id);
        abort_unless($this->linkable($booking), 404);
        return $booking;
    }

    private function actor(): string
    {
        return Auth::user()->name ?: 'Administrator';
    }

    private function draft(string $token): ?array
    {
        return session(self::DRAFTS . '.' . $token);
    }

    private function putDraft(string $token, array $draft): void
    {
        // Keep only the latest few drafts so the session stays small.
        $drafts = collect(session(self::DRAFTS, []))->except($token)->take(-4)->all();
        $drafts[$token] = $draft;
        session([self::DRAFTS => $drafts]);
    }

    private function forgetDraft(string $token): void
    {
        session()->forget(self::DRAFTS . '.' . $token);
    }
}
