<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BN Taxi - Payment for your booking</title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; background-color: #f4f6f9; margin: 0; padding: 0; color: #333; }
        .container { max-width: 600px; margin: 30px auto; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,.05); }
        .header { background-color: #0b3c5d; padding: 28px 20px; text-align: center; color: #fff; }
        .header img { height: 46px; background: #fff; border-radius: 8px; padding: 6px 10px; }
        .header h1 { margin: 12px 0 0; font-size: 20px; font-weight: 700; letter-spacing: .5px; }
        .status-banner { padding: 14px; text-align: center; font-weight: bold; font-size: 14px; text-transform: uppercase; background-color: #eaf3ff; color: #0b3c5d; border-bottom: 2px solid #cfe2ff; }
        .content { padding: 28px 25px; }
        .reference { text-align: center; background: #eaf3ff; border: 1px dashed #9cc4ee; border-radius: 10px; padding: 16px; margin-bottom: 22px; }
        .reference .label { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #55708c; }
        .reference .value { font-size: 22px; font-weight: 800; color: #0b3c5d; margin-top: 4px; }
        .section-title { font-size: 15px; font-weight: bold; color: #0b3c5d; border-bottom: 2px solid #eaeaea; padding-bottom: 8px; margin: 25px 0 12px; text-transform: uppercase; }
        .detail-table { width: 100%; border-collapse: collapse; }
        .detail-table th { text-align: left; padding: 10px; background-color: #f8f9fa; border-bottom: 1px solid #eee; width: 38%; font-weight: 600; font-size: 13px; vertical-align: top; }
        .detail-table td { padding: 10px; border-bottom: 1px solid #eee; font-size: 13px; }
        .total { margin: 22px 0 6px; padding: 16px; border-radius: 10px; background: #f0fdf4; border: 1px solid #bbf7d0; text-align: center; }
        .total .label { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #166534; }
        .total .value { font-size: 28px; font-weight: 800; color: #14532d; margin-top: 2px; }
        .btn-row { text-align: center; margin: 24px 0 6px; }
        .btn { display: inline-block; padding: 14px 30px; border-radius: 8px; font-size: 16px; font-weight: 700; text-decoration: none; background: #2563eb; color: #fff !important; }
        .deadline { text-align: center; font-size: 13px; color: #92400e; background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 12px; margin-top: 16px; }
        .fallback { font-size: 12px; color: #666; word-break: break-all; margin-top: 18px; }
        .secure { font-size: 12px; color: #555; text-align: center; margin-top: 14px; }
        .footer { background-color: #f8f9fa; text-align: center; padding: 20px; font-size: 12px; color: #777; border-top: 1px solid #eee; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <img src="{{ url('goods/images/logo.png') }}" alt="BN Taxi Anytime">
        <h1>BN TAXI ANYTIME</h1>
    </div>

    <div class="status-banner">Payment required to secure your booking</div>

    <div class="content">
        <p>Hi {{ $booking->name }},</p>
        <p>
            Thank you for booking with BN Taxi. We have set up your journey below. To secure it,
            please pay online using the secure Stripe payment button.
        </p>

        <div class="reference">
            <div class="label">Your booking reference</div>
            <div class="value">{{ $booking->booking_id }}</div>
        </div>

        <div class="section-title">Booking Summary</div>
        <table class="detail-table">
            <tr><th>Name</th><td>{{ $booking->name }}</td></tr>
            <tr><th>Email</th><td>{{ $booking->email }}</td></tr>
            <tr><th>Phone</th><td>{{ $booking->phone }}</td></tr>
            @foreach($summary as $label => $value)
                @continue($label === 'Booking ref')
                <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
            @endforeach
            @if($booking->special_instructions)
                <tr><th>Your notes</th><td>{{ strip_tags($booking->special_instructions) }}</td></tr>
            @endif
        </table>

        <div class="total">
            <div class="label">Total to pay</div>
            <div class="value">{{ $amount }}</div>
        </div>

        <div class="btn-row">
            <a href="{{ $payUrl }}" class="btn">Pay {{ $amount }} securely</a>
        </div>

        @if($expires)
            <div class="deadline">Please pay by <strong>{{ $expires }}</strong>. After that the link expires and we will need to send you a new one.</div>
        @endif

        <p class="secure">Payments are processed by Stripe. BN Taxi never sees or stores your card details.</p>

        <p class="fallback">If the button does not work, copy this link into your browser:<br>{{ $payUrl }}</p>

        <p style="margin-top:22px;">Questions about your booking? Call us on <strong>{{ $phone }}</strong> and quote <strong>{{ $booking->booking_id }}</strong>.</p>
    </div>

    <div class="footer">
        &copy; {{ date('Y') }} BN Taxi Anytime, Brighton &amp; Hove.<br>
        You received this email because a booking was made for you with BN Taxi.
    </div>
</div>
</body>
</html>
