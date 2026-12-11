@include('admin.include.sidebar')

@php
    $in = $draft['input'];
    $q = $draft['quote'];
    $p = $draft['pricing'];
    $car = $draft['car'];
    $tz = \App\Services\AdminBookingService::TIMEZONE;
    $fmt = fn ($d, $t) => \Carbon\Carbon::createFromFormat('Y-m-d H:i', $d . ' ' . $t, $tz)->format('D j M Y, H:i');
    $customer = !empty($in['user_id']) ? \App\Models\User::find($in['user_id']) : null;
@endphp
<link rel="stylesheet" href="{{ url('admin/css/admin-booking.css') }}?v={{ @filemtime(public_path('admin/css/admin-booking.css')) }}">

<div class="wrapper">
<div id="content">
<div class="nb-page">
    @if(session('error'))
        <div class="nb-note warn"><i class="fas fa-exclamation-triangle"></i><div>{{ session('error') }}</div></div>
    @endif

    <div class="nb-head">
        <div>
            <h2>Review booking</h2>
            <p>Check every detail with the customer. Confirming creates the booking and its Stripe payment link.</p>
        </div>
        <div class="nb-steps" aria-label="Progress">
            <span class="done"><b>&#10003;</b> Details</span>
            <span class="on"><b>2</b> Review</span>
            <span><b>3</b> Payment link</span>
        </div>
    </div>

    <div class="nb-grid">
        <div>
            <section class="nb-card">
                <div class="nb-card-h">
                    <span class="ic"><i class="fas fa-user"></i></span>
                    <div><h3>Customer</h3></div>
                    <div class="right"><a href="{{ route('admbook.create', ['draft' => $token]) }}" class="nb-link-btn"><i class="fas fa-pen"></i> Edit</a></div>
                </div>
                <div class="nb-card-b">
                    <dl class="nb-dl">
                        <dt>Name</dt><dd>{{ $in['name'] }}</dd>
                        <dt>Email</dt><dd>{{ $in['email'] }}</dd>
                        <dt>Mobile</dt><dd>{{ $in['phone'] }}</dd>
                        <dt>Account</dt>
                        <dd>
                            @if($customer)
                                Linked to {{ $customer->name }} (#{{ $customer->id }})
                            @elseif(\App\Models\User::where('type', 0)->where('email', $in['email'])->exists())
                                Will be linked to the existing account with this email
                            @elseif(!empty($in['create_account']))
                                A new customer account will be created
                            @else
                                <span style="color:#64748b;font-weight:500;">Guest booking (no account)</span>
                            @endif
                        </dd>
                    </dl>
                </div>
            </section>

            <section class="nb-card">
                <div class="nb-card-h">
                    <span class="ic"><i class="fas fa-route"></i></span>
                    <div><h3>Journey</h3><small>{{ number_format($q['distance'], 1) }} miles · {{ \App\Services\RouteService::humanDuration($q['duration_minutes']) }}{{ $in['is_return'] ? ' · return trip' : '' }}</small></div>
                    <div class="right"><a href="{{ route('admbook.create', ['draft' => $token]) }}" class="nb-link-btn"><i class="fas fa-pen"></i> Edit</a></div>
                </div>
                <div class="nb-card-b">
                    <ul class="nb-route">
                        <li class="a"><small>Pickup</small>{{ $in['pickup'] }}</li>
                        @foreach($in['stops'] as $i => $stop)
                            <li><small>Stop {{ $i + 1 }}</small>{{ $stop }}</li>
                        @endforeach
                        <li class="b"><small>Destination</small>{{ $in['dropoff'] }}</li>
                    </ul>
                    <dl class="nb-dl" style="margin-top:12px;">
                        <dt>Pickup</dt><dd>{{ $fmt($in['pickup_date'], $in['pickup_time']) }} <span style="color:#94a3b8;font-weight:500;">UK time</span></dd>
                        @if($in['is_return'])
                            <dt>Return</dt><dd>{{ $fmt($in['return_date'], $in['return_time']) }}</dd>
                        @endif
                        <dt>Vehicle</dt><dd>{{ $car['name'] }}</dd>
                        <dt>Passengers</dt><dd>{{ $in['passengers'] }}</dd>
                        <dt>Bags</dt><dd>{{ $in['bags'] }}</dd>
                    </dl>
                    <div class="nb-chips">
                        @if($q['is_airport_trip'])<span class="nb-chip blue"><i class="fas fa-plane"></i> Airport journey</span>@endif
                        @if($q['minimum']['blocked'])<span class="nb-chip amber"><i class="fas fa-ruler-horizontal"></i> Minimum distance overridden</span>@endif
                        @if(!empty($in['auto_confirm_on_payment']))<span class="nb-chip green"><i class="fas fa-check"></i> Confirms automatically when paid</span>@endif
                    </div>
                    @if($q['minimum']['blocked'])
                        <div class="nb-note warn" style="margin-top:14px;"><i class="fas fa-info-circle"></i>
                            <div>Below the {{ rtrim(rtrim(number_format($q['minimum']['minimum_miles'], 1), '0'), '.') }}-mile minimum. Reason: {{ $in['min_distance_override_reason'] }}</div>
                        </div>
                    @endif
                </div>
            </section>

            @if(!empty($in['flight_number']) || !empty($in['flight_airport']))
            <section class="nb-card">
                <div class="nb-card-h"><span class="ic"><i class="fas fa-plane"></i></span><div><h3>Flight</h3></div></div>
                <div class="nb-card-b">
                    <dl class="nb-dl">
                        @foreach(['flight_number' => 'Flight number', 'airline' => 'Airline', 'flight_airport' => 'Airport', 'flight_direction' => 'Direction', 'flight_origin_destination' => 'From / to', 'flight_scheduled_time' => 'Scheduled time'] as $key => $label)
                            @if(!empty($in[$key]))<dt>{{ $label }}</dt><dd>{{ $in[$key] }}</dd>@endif
                        @endforeach
                    </dl>
                </div>
            </section>
            @endif

            @if(!empty($in['special_instructions']) || !empty($in['internal_notes']))
            <section class="nb-card">
                <div class="nb-card-h"><span class="ic"><i class="fas fa-sticky-note"></i></span><div><h3>Notes</h3></div></div>
                <div class="nb-card-b">
                    <dl class="nb-dl">
                        @if(!empty($in['special_instructions']))<dt>Special instructions</dt><dd style="white-space:pre-line;">{{ $in['special_instructions'] }}</dd>@endif
                        @if(!empty($in['internal_notes']))<dt>Internal notes</dt><dd style="white-space:pre-line;">{{ $in['internal_notes'] }}</dd>@endif
                    </dl>
                </div>
            </section>
            @endif
        </div>

        <aside class="nb-side">
            <div class="nb-card">
                <div class="nb-card-h">
                    <span class="ic"><i class="fas fa-receipt"></i></span>
                    <div><h3>Fare</h3><small>Priced {{ \Carbon\Carbon::parse($draft['priced_at'])->timezone($tz)->format('H:i') }}; checked again when you confirm.</small></div>
                </div>
                <div class="nb-card-b">
                    @if($car)
                        @if($carImg)<img src="{{ $carImg }}" alt="" style="width:100%;height:90px;object-fit:contain;margin-bottom:8px;">@endif
                    @endif
                    <div class="nb-sum-row"><span>Vehicle</span><strong>{{ $car['name'] }}</strong></div>
                    <div class="nb-sum-row"><span>Calculated fare</span><strong>{{ $p['quoted'] !== null ? '£' . number_format($p['quoted'], 2) : 'On request' }}</strong></div>
                    @if($p['adjustment'] !== null && abs($p['adjustment']) >= 0.005)
                        <div class="nb-sum-row"><span>Adjustment</span><strong style="color:{{ $p['adjustment'] > 0 ? '#b45309' : '#15803d' }}">{{ $p['adjustment'] > 0 ? '+' : '−' }}£{{ number_format(abs($p['adjustment']), 2) }}</strong></div>
                    @endif
                    @if($p['reason'])
                        <div class="nb-sum-row"><span>Reason</span><strong style="font-weight:600;max-width:65%;">{{ $p['reason'] }}</strong></div>
                    @endif
                    <div class="nb-total"><span>Customer pays</span><strong>£{{ number_format($p['final'], 2) }}</strong></div>

                    <div class="nb-sum-row" style="margin-top:12px;"><span>Payment</span><strong>Stripe card payment link</strong></div>
                    <div class="nb-sum-row"><span>Link valid for</span><strong>{{ $in['link_hours'] }} {{ $in['link_hours'] == 1 ? 'hour' : 'hours' }}</strong></div>

                    <form method="POST" action="{{ route('admin.newbook.confirm', $token) }}" id="nbConfirmForm" style="margin-top:16px;">
                        @csrf
                        <button type="submit" class="nb-btn success block lg" id="nbConfirmBtn"><i class="fas fa-link ic"></i> Create booking &amp; payment link</button>
                    </form>
                    <a href="{{ route('admbook.create', ['draft' => $token]) }}" class="nb-btn ghost block" style="margin-top:10px;"><i class="fas fa-arrow-left"></i> Back to edit</a>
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
    var form = document.getElementById('nbConfirmForm');
    var sending = false;
    form.addEventListener('submit', function (e) {
        if (sending) { e.preventDefault(); return; }
        e.preventDefault();
        NB.confirm({
            title: 'Create this booking?',
            text: @json('Booking for ' . $in['name'] . ' at £' . number_format($p['final'], 2) . '. A Stripe payment link will be created for this amount; you can then send it by WhatsApp or email.'),
            confirm: 'Create booking',
            icon: 'fa-link'
        }).then(function (ok) {
            if (!ok) return;
            sending = true;
            NB.busy(document.getElementById('nbConfirmBtn'), true);
            NB.overlay('Creating the booking and the Stripe payment link…');
            form.submit();
        });
    });
})();
</script>
