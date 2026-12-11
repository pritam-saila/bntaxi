@include('admin.include.sidebar')

@php
    $statusChip = match ($booking->status) {
        'CONFIRMED', 'COMPLETED' => 'green',
        'CANCELLED', 'REJECTED'  => 'red',
        default                  => 'amber',
    };
    $payChip = match ($booking->payment_status) {
        'paid'           => 'green',
        'payment_failed' => 'red',
        'partially_paid' => 'amber',
        default          => 'slate',
    };
@endphp
<link rel="stylesheet" href="{{ url('admin/css/admin-booking.css') }}?v={{ @filemtime(public_path('admin/css/admin-booking.css')) }}">

<div class="wrapper">
<div id="content">
<div class="nb-page" id="nbPayPage">
    @csrf
    @if(session('success'))
        <div class="nb-note ok"><i class="fas fa-check-circle"></i><div>{{ session('success') }}</div></div>
    @endif
    @if(session('error'))
        <div class="nb-note err"><i class="fas fa-exclamation-circle"></i><div>{{ session('error') }}</div></div>
    @endif

    <div class="nb-head">
        <div>
            <h2>Booking {{ $booking->booking_id }}</h2>
            <div class="nb-chips" style="margin-top:8px;">
                <span class="nb-chip slate"><i class="fas fa-user-shield"></i> Created by {{ optional($booking->createdByAdmin)->name ?? 'the office' }}</span>
                <span class="nb-chip {{ $statusChip }}" id="nbBookingStatus">{{ $booking->status }}</span>
                <span class="nb-chip {{ $payChip }}" id="nbPayStatus">{{ $booking->payment_status_label }}</span>
            </div>
        </div>
        <div class="nb-actions">
            <a href="{{ route('admbook.show', $booking->id) }}" class="nb-btn ghost"><i class="fas fa-eye"></i> Full booking</a>
            <a href="{{ route('admbook.create') }}" class="nb-btn ghost"><i class="fas fa-plus"></i> New booking</a>
        </div>
    </div>

    <div class="nb-grid">
        <div>
            <section class="nb-card">
                <div class="nb-card-h">
                    <span class="ic"><i class="fab fa-stripe-s"></i></span>
                    <div><h3>Payment link</h3><small>£{{ number_format((float) $booking->price, 2) }} by card through Stripe Checkout</small></div>
                </div>
                <div class="nb-card-b" id="nbPanel">
                    @include('admin.book.partials.payment-link-panel')
                </div>
            </section>

            <section class="nb-card">
                <div class="nb-card-h">
                    <span class="ic"><i class="fas fa-clipboard-list"></i></span>
                    <div><h3>Booking summary</h3><small>Exactly what the customer sees in the WhatsApp message and the email.</small></div>
                </div>
                <div class="nb-card-b">
                    <dl class="nb-dl">
                        <dt>Customer</dt><dd>{{ $booking->name }}</dd>
                        <dt>Email</dt><dd>{{ $booking->email }}</dd>
                        <dt>Mobile</dt><dd>{{ $booking->phone }}</dd>
                        @foreach($summary as $label => $value)
                            @continue($label === 'Booking ref')
                            <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                        @endforeach
                        <dt>Fare</dt>
                        <dd>
                            £{{ number_format((float) $booking->price, 2) }}
                            @if($booking->quoted_price !== null && abs((float) $booking->quoted_price - (float) $booking->price) >= 0.005)
                                <span style="color:#64748b;font-weight:500;">(calculated £{{ number_format((float) $booking->quoted_price, 2) }})</span>
                            @endif
                        </dd>
                        @if($booking->price_adjustment_reason)
                            <dt>Fare note</dt><dd>{{ $booking->price_adjustment_reason }}</dd>
                        @endif
                        <dt>When paid</dt><dd>{{ $booking->auto_confirm_on_payment ? 'Confirm the booking automatically' : 'Wait for approval in Bookings' }}</dd>
                    </dl>
                </div>
            </section>
        </div>

        <aside class="nb-side">
            <div class="nb-card">
                <div class="nb-card-h">
                    <span class="ic"><i class="fas fa-history"></i></span>
                    <div><h3>History</h3><small>Payment and booking events, newest first (UK time).</small></div>
                </div>
                <div class="nb-card-b" id="nbTimeline" style="max-height:640px;overflow:auto;">
                    @include('admin.book.partials.payment-link-timeline')
                </div>
            </div>
        </aside>
    </div>
</div>
</div>
</div>

<script src="{{ url('admin/js/admin-booking.js') }}?v={{ @filemtime(public_path('admin/js/admin-booking.js')) }}"></script>
<script>
(function () {
    'use strict';

    var URLS = {
        generate: @json(route('admin.paylink.generate', $booking->id)),
        email: @json(route('admin.paylink.email', $booking->id)),
        whatsapp: @json(route('admin.paylink.whatsapp', $booking->id)),
        status: @json(route('admin.paylink.status', $booking->id)),
        void: @json(route('admin.paylink.void', $booking->id))
    };
    var CUSTOMER = @json(['email' => $booking->email, 'price' => '£' . number_format((float) $booking->price, 2)]);
    var panel = document.getElementById('nbPanel');
    var timeline = document.getElementById('nbTimeline');
    var pending = false;

    function apply(r, btn) {
        NB.busy(btn, false);
        pending = false;
        var d = r.data || {};
        if (d.panel) panel.innerHTML = d.panel;
        if (d.timeline) timeline.innerHTML = d.timeline;
        if (d.paid) {
            // Payment changes the booking's chips; reload them quietly.
            document.getElementById('nbPayStatus').textContent = 'Paid';
            document.getElementById('nbPayStatus').className = 'nb-chip green';
        }
        if (r.status === 422 && d.errors) {
            NB.toast(Object.values(d.errors)[0][0], 'err');
        } else {
            NB.toast(d.message || 'Something went wrong. Please try again.', d.ok ? 'ok' : 'err');
        }
    }

    function run(btn, url, body) {
        if (pending) return;
        pending = true;
        NB.busy(btn, true);
        NB.request(url, body || {}).then(function (r) { apply(r, btn); });
    }

    panel.addEventListener('click', function (e) {
        var copy = e.target.closest('[data-copy]');
        if (copy) {
            var input = document.querySelector(copy.dataset.copy);
            var done = function () { NB.toast('Link copied.', 'ok', 2500); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(done, function () { input.select(); document.execCommand('copy'); done(); });
            } else {
                input.select(); document.execCommand('copy'); done();
            }
            return;
        }

        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var action = btn.dataset.action;

        if (action === 'whatsapp') {
            // The link itself opens WhatsApp in a new tab; just record that it was shared.
            NB.request(URLS.whatsapp, {}).then(function (r) {
                var d = r.data || {};
                if (d.timeline) timeline.innerHTML = d.timeline;
                if (d.panel) panel.innerHTML = d.panel;
                if (!d.ok) NB.toast(d.message || 'Could not record the WhatsApp share.', 'err');
            });
            return;
        }

        e.preventDefault();

        if (action === 'email') {
            NB.confirm({ title: 'Email the payment link?', text: 'Send the booking summary and the ' + CUSTOMER.price + ' payment link to ' + CUSTOMER.email + '.', confirm: 'Send email', icon: 'fa-envelope' })
                .then(function (ok) { if (ok) run(btn, URLS.email); });
        } else if (action === 'status') {
            run(btn, URLS.status);
        } else if (action === 'generate') {
            var hours = document.getElementById('nbHours');
            run(btn, URLS.generate, { hours: hours ? Number(hours.value) : null, replace: true });
        } else if (action === 'replace') {
            NB.confirm({
                title: 'Replace the payment link?',
                text: 'The current Stripe checkout will be closed and a new one opened, valid for the default period. The link you already sent keeps working and opens the new checkout.',
                confirm: 'Replace link', tone: 'warn', icon: 'fa-redo'
            }).then(function (ok) { if (ok) run(btn, URLS.generate, { replace: true }); });
        } else if (action === 'void') {
            NB.confirm({
                title: 'Cancel the payment link?',
                text: 'The customer will no longer be able to pay with it. The booking itself stays open.',
                confirm: 'Cancel link', tone: 'danger', icon: 'fa-unlink',
                input: { placeholder: 'Reason (kept in the booking history)', required: true }
            }).then(function (reason) { if (reason) run(btn, URLS.void, { reason: reason }); });
        }
    });

    // While the link is open, look for the payment every 30 s (only when the tab is visible).
    setInterval(function () {
        if (document.hidden || pending || !panel.querySelector('.nb-status.active')) return;
        NB.request(URLS.status, {}).then(function (r) {
            var d = r.data || {};
            if (d.ok && d.paid) apply(r, null);
            else if (d.ok && d.state !== 'active' && d.panel) { panel.innerHTML = d.panel; if (d.timeline) timeline.innerHTML = d.timeline; }
        });
    }, 30000);
})();
</script>
