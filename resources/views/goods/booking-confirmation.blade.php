<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Booking Confirmation | BN Taxi Anytime</title>

    @include('goods.include.assets')

    @stylesheet('goods/css/pages/booking-confirmation.css')
</head>
<body>
@include('goods.include.header')

<div class="bnc-wrap">
    <div class="bnc-card">
        @php
            $paymentNotCompleted = $booking->status === 'CANCELLED' && $booking->payment_status === 'payment_failed';
        @endphp
        <div class="bnc-hero">
            @if($paymentNotCompleted)
                <div class="tick">&#10007;</div>
                <h1>Booking not completed</h1>
                <p>The card payment was not made, so no taxi has been booked and no money has been taken.</p>
            @else
                <div class="tick">&#10003;</div>
                <h1>Thank you, {{ $booking->name }}</h1>
                <p>Your booking request has been received.</p>
            @endif
        </div>

        <div class="bnc-ref">
            <div class="label">Your booking reference</div>
            <div class="value">{{ $booking->booking_id }}</div>
        </div>

        <div class="bnc-body">
            @php
                $statusClass = match($booking->status) {
                    'CONFIRMED' => 'confirmed',
                    'CANCELLED' => 'cancelled',
                    'REJECTED'  => 'rejected',
                    default     => 'pending',
                };
            @endphp
            <span class="bnc-status {{ $statusClass }}">{{ $booking->status }}</span>

            @if(session('success'))
                <div class="bnc-flash ok" role="status">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="bnc-flash err" role="alert">{{ session('error') }}</div>
            @endif

            @php
                // Booking set up by our office and paid through a Stripe payment link.
                $linkState = $booking->hasPaymentLink() && !in_array($booking->payment_status, ['paid', 'partially_paid', 'refunded'], true)
                    && !in_array($booking->status, ['CANCELLED', 'REJECTED', 'COMPLETED'], true)
                    ? $booking->paymentLinkState() : null;
            @endphp
            @if($linkState === 'active')
                <div class="bnc-pay">
                    <div>
                        <strong>Payment required: £{{ number_format((float) $booking->price, 2) }}</strong>
                        <span>Pay securely by card with Stripe to secure this booking.
                            @if($booking->payment_link_expires_at)
                                Please pay by {{ $booking->payment_link_expires_at->copy()->timezone('Europe/London')->format('D j M Y, H:i') }} (UK time).
                            @endif
                        </span>
                    </div>
                    <a href="{{ $booking->paymentShareUrl() }}" class="bnc-btn primary">Pay £{{ number_format((float) $booking->price, 2) }} now</a>
                </div>
            @elseif($linkState)
                <div class="bnc-pay warn">
                    <div>
                        <strong>{{ $linkState === 'failed' ? 'Your payment did not go through' : 'This payment link is no longer valid' }}</strong>
                        <span>No money has been taken. Please call us on <a href="tel:+441273757373">01273 757373</a> and we will send you a new payment link.</span>
                    </div>
                </div>
            @endif

            <p class="bnc-note">
                @if($linkState)
                    Your booking is held for you while we wait for payment. Once it is paid we will email you
                    at <strong>{{ $booking->email }}</strong>.
                @elseif($booking->status === 'PENDING APPROVAL')
                    We are checking driver availability now. Your journey is confirmed only once BN Taxi
                    sends you a confirmation email. A copy of these details and a PDF receipt have been
                    emailed to <strong>{{ $booking->email }}</strong>.
                @elseif($booking->status === 'CONFIRMED')
                    Your journey is confirmed. See you at your pickup time.
                @elseif($paymentNotCompleted)
                    This booking was cancelled because the card payment was not completed. If you still need
                    this journey, please <a href="{{ url('/') }}">make a new booking</a> or call us.
                @elseif(in_array($booking->status, ['CANCELLED', 'REJECTED']))
                    This booking is no longer active. If you believe this is a mistake, please contact us.
                @else
                    A copy of these details and a PDF receipt have been emailed to <strong>{{ $booking->email }}</strong>.
                @endif
            </p>

            <div class="bnc-sec">Journey</div>
            <table class="bnc-tbl">
                <tr><th>Pickup date &amp; time</th><td><strong>{{ $booking->pickup_date }}</strong> at <strong>{{ $booking->pickup_time }}</strong></td></tr>
                @if($booking->is_return)
                    <tr><th>Return date &amp; time</th><td>{{ $booking->return_date }} at {{ $booking->return_time }}</td></tr>
                @endif
                <tr><th>Pickup address</th><td>{{ $booking->pickup }}</td></tr>
                @if(is_array($booking->vias) && count($booking->vias) > 2)
                    <tr><th>Stops (via)</th><td>
                        @foreach($booking->vias as $i => $via)
                            @if($i > 0 && $i < count($booking->vias) - 1)&bull; {{ $via }}<br>@endif
                        @endforeach
                    </td></tr>
                @endif
                <tr><th>Destination</th><td>{{ $booking->dropoff }}</td></tr>
                <tr><th>Vehicle</th><td>{{ optional($booking->carDetail)->name ?? 'To be assigned' }}</td></tr>
                <tr><th>Passengers</th><td>{{ $booking->passengers ?? 1 }}</td></tr>
                <tr><th>Bags</th><td>{{ $booking->bags ?? 0 }}</td></tr>
                @if($booking->distance)
                    <tr><th>Estimated distance</th><td>{{ number_format((float) $booking->distance, 1) }} miles</td></tr>
                @endif
                @if(!empty($booking->special_instructions))
                    <tr><th>Special instructions</th><td>{{ $booking->special_instructions }}</td></tr>
                @endif
            </table>

            @if(!empty($booking->flight_number))
                <div class="bnc-sec">Flight</div>
                <table class="bnc-tbl">
                    <tr><th>Flight number</th><td>{{ $booking->flight_number }}</td></tr>
                    <tr><th>Airline</th><td>{{ $booking->airline ?? 'N/A' }}</td></tr>
                    <tr><th>Airport</th><td>{{ $booking->flight_airport ?? 'N/A' }}</td></tr>
                    <tr><th>Direction</th><td>{{ $booking->flight_direction ?? 'N/A' }}</td></tr>
                    <tr><th>Scheduled time</th><td>{{ $booking->flight_scheduled_time ?? 'N/A' }}</td></tr>
                </table>
            @endif

            <div class="bnc-sec">Fare &amp; Payment</div>
            <table class="bnc-tbl">
                <tr><th>Total price</th><td><strong style="color:#0b3c5d;font-size:15px;">£{{ number_format((float) $booking->price, 2) }}</strong></td></tr>
                <tr><th>Payment method</th><td>{{ $booking->payment_method_display }}</td></tr>
                <tr><th>Payment status</th><td>{{ $booking->payment_status_label }}</td></tr>
                @if((float) $booking->amount_paid > 0 && $booking->outstandingBalance() > 0)
                    <tr><th>Amount paid</th><td>£{{ number_format((float) $booking->amount_paid, 2) }}</td></tr>
                    <tr><th>Outstanding balance</th><td>£{{ number_format($booking->outstandingBalance(), 2) }}</td></tr>
                @endif
            </table>

            <div class="bnc-actions">
                <a href="{{ $booking->receiptUrl() }}" class="bnc-btn primary" target="_blank" rel="noopener">Download receipt (PDF)</a>
                <a href="{{ url('/contact') }}" class="bnc-btn blue">Contact us</a>
                @auth
                    <a href="{{ url('/my-booking') }}" class="bnc-btn ghost">My bookings</a>
                @endauth
                @if($booking->isCancellable())
                    <a href="{{ $booking->cancelUrl() }}" class="bnc-btn danger">Cancel this booking</a>
                @endif
            </div>

            <p class="bnc-help">
                Need help? Call <a href="tel:+441273757373">+44 1273 757373</a> or
                <a href="{{ url('/contact') }}">contact us online</a>.
            </p>
        </div>
    </div>
</div>

@include('goods.include.footer')
</body>
</html>
