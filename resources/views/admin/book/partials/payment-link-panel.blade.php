{{-- Payment link status + actions. Re-rendered after every AJAX action (AdminBookingController::panelPayload). --}}
@php
    $tz = \App\Services\AdminBookingService::TIMEZONE;
    $paid = in_array($booking->payment_status, ['paid', 'partially_paid', 'refunded'], true) && $booking->payment_link_status === 'paid';
    $details = $booking->stripe_payment_details ?? [];
    $view = $paid ? 'paid' : ($closed ? 'closed' : ($state ?: 'none'));
    $time = fn ($dt) => $dt ? $dt->copy()->timezone($tz)->format('d M Y, H:i') : '—';
@endphp

@switch($view)
    @case('active')
        <div class="nb-status active">
            <span class="big"><i class="fas fa-link"></i></span>
            <div><h4>Waiting for payment</h4><p>Link open until {{ $expiresText }}.</p></div>
        </div>
        @break
    @case('paid')
        <div class="nb-status paid">
            <span class="big"><i class="fas fa-check"></i></span>
            <div>
                <h4>{{ $booking->payment_status === 'partially_paid' ? 'Part paid' : 'Paid' }} · £{{ number_format((float) $booking->amount_paid, 2) }}</h4>
                <p>Received {{ $time($booking->payment_date) }} via Stripe.
                    @if($booking->status === 'CONFIRMED') Booking confirmed. @elseif($booking->status === 'PENDING APPROVAL') Booking is waiting for approval in Bookings. @endif
                </p>
            </div>
        </div>
        @break
    @case('closed')
        <div class="nb-status void">
            <span class="big"><i class="fas fa-ban"></i></span>
            <div><h4>Booking {{ strtolower($booking->status) }}</h4><p>No payment can be taken for this booking.</p></div>
        </div>
        @break
    @case('expired')
        <div class="nb-status expired">
            <span class="big"><i class="fas fa-hourglass-end"></i></span>
            <div><h4>Link expired</h4><p>The customer did not pay in time. Generate a new link; the link already sent will open it.</p></div>
        </div>
        @break
    @case('failed')
        <div class="nb-status failed">
            <span class="big"><i class="fas fa-times"></i></span>
            <div><h4>Payment failed</h4><p>Stripe reported the payment failed. Generate a new link for the customer to try again.</p></div>
        </div>
        @break
    @case('void')
        <div class="nb-status void">
            <span class="big"><i class="fas fa-unlink"></i></span>
            <div><h4>Link cancelled</h4><p>The previous link was closed. Generate a new one when you are ready.</p></div>
        </div>
        @break
    @default
        <div class="nb-status none">
            <span class="big"><i class="fas fa-exclamation"></i></span>
            <div><h4>No payment link yet</h4><p>Generate a link to send to the customer.</p></div>
        </div>
@endswitch

@if($view === 'active')
    <label class="nb-label" for="nbShareUrl">Payment link to send</label>
    <div class="nb-copy">
        <input type="text" id="nbShareUrl" class="nb-input" readonly value="{{ $shareUrl }}">
        <button type="button" class="nb-btn ghost" data-copy="#nbShareUrl"><i class="far fa-copy"></i> Copy</button>
    </div>
    <div class="nb-hint">This address stays the same for this booking and always opens the current Stripe checkout.</div>

    <div class="nb-share">
        @if($whatsappOk)
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="nb-btn wa lg" data-action="whatsapp"><i class="fab fa-whatsapp ic"></i> Send on WhatsApp</a>
        @else
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="nb-btn wa lg" data-action="whatsapp" title="The phone number could not be read; choose the chat in WhatsApp."><i class="fab fa-whatsapp ic"></i> Share on WhatsApp</a>
        @endif
        <button type="button" class="nb-btn primary lg" data-action="email"><i class="fas fa-envelope ic"></i> Email to customer</button>
    </div>
    @unless($whatsappOk)
        <div class="nb-note warn" style="margin-top:12px;"><i class="fas fa-phone-slash"></i><div>The mobile number “{{ $booking->phone }}” is not a valid WhatsApp number, so WhatsApp will ask you to pick the chat.</div></div>
    @endunless

    <div class="nb-meta">
        <div><span>Created</span><strong>{{ $time($booking->payment_link_created_at) }}</strong></div>
        <div><span>Expires</span><strong>{{ $time($booking->payment_link_expires_at) }}</strong></div>
        <div><span>Last sent</span><strong>{{ $booking->payment_link_last_sent_at ? $time($booking->payment_link_last_sent_at) : 'Not yet' }}</strong></div>
    </div>

    <div class="nb-tools">
        <button type="button" class="nb-btn ghost sm" data-action="status"><i class="fas fa-sync-alt ic"></i> Check payment status</button>
        <button type="button" class="nb-btn ghost sm" data-action="replace"><i class="fas fa-redo ic"></i> Replace link</button>
        <button type="button" class="nb-btn danger sm" data-action="void"><i class="fas fa-unlink ic"></i> Cancel link</button>
        <a href="{{ $booking->payment_link_url }}" target="_blank" rel="noopener" class="nb-btn ghost sm" title="Opens Stripe Checkout directly"><i class="fab fa-stripe-s"></i> Open checkout</a>
    </div>
@elseif(in_array($view, ['expired', 'failed', 'void', 'none'], true))
    <div class="nb-row" style="align-items:end;">
        <div>
            <label class="nb-label" for="nbHours">New link valid for</label>
            <select id="nbHours" class="nb-input">
                @foreach($hourOptions as $h)
                    <option value="{{ $h }}" @selected($h === $defaultHours)>{{ $h }} {{ $h === 1 ? 'hour' : 'hours' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <button type="button" class="nb-btn primary block" data-action="generate"><i class="fas fa-link ic"></i> Generate payment link</button>
        </div>
    </div>
    <div class="nb-hint">Charges £{{ number_format((float) $booking->price, 2) }}, the booking’s current fare.</div>
    @if($booking->stripe_session_id)
        <div class="nb-tools">
            <button type="button" class="nb-btn ghost sm" data-action="status"><i class="fas fa-sync-alt ic"></i> Check with Stripe</button>
        </div>
    @endif
@endif

@if($paid || !empty($details))
    <div style="margin-top:16px;">
        <label class="nb-label">Payment confirmation</label>
        <dl class="nb-dl">
            <dt>Amount</dt><dd>£{{ number_format((float) ($details['amount'] ?? $booking->amount_paid), 2) }} {{ $details['currency'] ?? 'GBP' }}</dd>
            <dt>Paid at</dt><dd>{{ $time($booking->payment_date) }}</dd>
            @if(!empty($details['customer_name']) || !empty($details['customer_email']))
                <dt>Paid by</dt><dd>{{ trim(($details['customer_name'] ?? '') . ' ' . (!empty($details['customer_email']) ? '<' . $details['customer_email'] . '>' : '')) }}</dd>
            @endif
            <dt>Payment ID</dt><dd style="font-family:ui-monospace,Consolas,monospace;font-size:12px;word-break:break-all;">{{ $details['payment_intent'] ?? $booking->refund_transaction_reference ?? '—' }}</dd>
            <dt>Checkout session</dt><dd style="font-family:ui-monospace,Consolas,monospace;font-size:12px;word-break:break-all;">{{ $details['session_id'] ?? $booking->stripe_session_id ?? '—' }}</dd>
            <dt>Confirmed by</dt><dd>{{ $details['confirmed_via'] ?? ($booking->payment_confirmed_by ?: '—') }}</dd>
            @if($booking->outstandingBalance() > 0)
                <dt>Outstanding</dt><dd style="color:#b91c1c;">£{{ number_format($booking->outstandingBalance(), 2) }}</dd>
            @endif
            @if($booking->refund_status === 'Manual Refund Required')
                <dt>Refund</dt><dd style="color:#b91c1c;">Paid after the booking was closed: refund £{{ number_format((float) $booking->refund_amount, 2) }} in Stripe.</dd>
            @endif
        </dl>
    </div>
@elseif($booking->stripe_session_id)
    <div class="nb-hint" style="margin-top:12px;">Stripe session: <span style="font-family:ui-monospace,Consolas,monospace;">{{ $booking->stripe_session_id }}</span></div>
@endif
