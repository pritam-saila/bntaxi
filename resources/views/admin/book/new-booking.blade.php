@include('admin.include.sidebar')

@php
    $v = fn ($key, $default = '') => $input[$key] ?? $default;
    $today = \Carbon\Carbon::now(\App\Services\AdminBookingService::TIMEZONE)->format('Y-m-d');
    $stops = $input['stops'] ?? [];
@endphp
<link rel="stylesheet" href="{{ url('admin/css/admin-booking.css') }}?v={{ @filemtime(public_path('admin/css/admin-booking.css')) }}">

<div class="wrapper">
<div id="content">
<div class="nb-page">
    @csrf

    @if(session('error'))
        <div class="nb-note err"><i class="fas fa-exclamation-circle"></i><div>{{ session('error') }}</div></div>
    @endif

    <div class="nb-head">
        <div>
            <h2>{{ $draftToken ? 'Edit booking details' : 'New booking' }}</h2>
            <p>Book a journey for a customer. Prices come from the same fare tables as the website; the customer pays by a secure Stripe link.</p>
        </div>
        <div class="nb-steps" aria-label="Progress">
            <span class="on"><b>1</b> Details</span>
            <span><b>2</b> Review</span>
            <span><b>3</b> Payment link</span>
        </div>
    </div>

    <form id="nbForm" novalidate autocomplete="off">
        <input type="hidden" name="draft_token" value="{{ $draftToken }}">
        <input type="hidden" name="user_id" id="nbUserId" value="{{ $v('user_id') }}">
        <input type="hidden" name="car_id" id="nbCarId" value="{{ $carId }}">

        <div class="nb-grid">
            <div>
                {{-- ============ Customer ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-user"></i></span>
                        <div><h3>Customer</h3><small>Find an existing customer or enter new details.</small></div>
                    </div>
                    <div class="nb-card-b">
                        <div class="nb-search" style="margin-bottom:14px;">
                            <label class="nb-label" for="nbCustSearch">Find customer <span class="opt">(optional)</span></label>
                            <div class="nb-ico-input">
                                <i class="fas fa-search"></i>
                                <input type="search" id="nbCustSearch" class="nb-input" placeholder="Search by name, email or phone" aria-autocomplete="list" aria-controls="nbCustResults">
                            </div>
                            <div class="nb-results" id="nbCustResults" role="listbox"></div>
                            <div class="nb-picked" id="nbPicked">
                                <i class="fas fa-user-check"></i>
                                <span>Linked to account: <strong id="nbPickedName"></strong></span>
                                <button type="button" class="nb-link-btn" id="nbUnpick">Unlink</button>
                            </div>
                        </div>
                        <div class="nb-row">
                            <div class="full">
                                <label class="nb-label" for="f_name">Full name<span class="req">*</span></label>
                                <input type="text" id="f_name" name="name" class="nb-input" maxlength="255" value="{{ $v('name') }}">
                                <div class="nb-err" data-err="name"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_email">Email<span class="req">*</span></label>
                                <input type="email" id="f_email" name="email" class="nb-input" maxlength="255" value="{{ $v('email') }}">
                                <div class="nb-err" data-err="email"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_phone">Mobile number<span class="req">*</span></label>
                                <input type="tel" id="f_phone" name="phone" class="nb-input" maxlength="50" value="{{ $v('phone') }}" placeholder="e.g. 07700 900123">
                                <div class="nb-hint">Used for the WhatsApp payment message.</div>
                                <div class="nb-err" data-err="phone"></div>
                            </div>
                            <div class="full" id="nbCreateAccWrap">
                                <label class="nb-switch">
                                    <input type="checkbox" name="create_account" value="1" @checked($v('create_account'))>
                                    <span class="tr"></span>
                                    <span>Create a customer account <small>So they can see this booking when they log in. Existing accounts with this email are linked automatically.</small></span>
                                </label>
                            </div>
                        </div>
                        <div class="nb-err" data-err="user_id"></div>
                    </div>
                </section>

                {{-- ============ Journey ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-route"></i></span>
                        <div><h3>Journey</h3><small>Addresses are matched with Google, as on the website.</small></div>
                    </div>
                    <div class="nb-card-b">
                        <div class="nb-row">
                            <div class="full">
                                <label class="nb-label" for="f_pickup">Pickup address<span class="req">*</span></label>
                                <div class="nb-ico-input"><span class="nb-dot a"></span>
                                    <input type="text" id="f_pickup" name="pickup" class="nb-input nb-place" maxlength="500" value="{{ $v('pickup') }}" placeholder="Start typing an address or postcode">
                                </div>
                                <div class="nb-err" data-err="pickup"></div>
                            </div>
                            <div class="full">
                                <div class="nb-stops" id="nbStops"></div>
                                <button type="button" class="nb-link-btn" id="nbAddStop" style="margin-top:2px;"><i class="fas fa-plus-circle"></i> Add a stop</button>
                                <div class="nb-err" data-err="stops"></div>
                            </div>
                            <div class="full">
                                <label class="nb-label" for="f_dropoff">Destination<span class="req">*</span></label>
                                <div class="nb-ico-input"><span class="nb-dot b"></span>
                                    <input type="text" id="f_dropoff" name="dropoff" class="nb-input nb-place" maxlength="500" value="{{ $v('dropoff') }}" placeholder="Start typing an address or postcode">
                                </div>
                                <div class="nb-err" data-err="dropoff"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_pdate">Pickup date<span class="req">*</span></label>
                                <input type="date" id="f_pdate" name="pickup_date" class="nb-input" min="{{ $today }}" value="{{ $v('pickup_date') }}">
                                <div class="nb-err" data-err="pickup_date"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_ptime">Pickup time (UK)<span class="req">*</span></label>
                                <input type="time" id="f_ptime" name="pickup_time" class="nb-input" value="{{ $v('pickup_time') }}">
                                <div class="nb-err" data-err="pickup_time"></div>
                            </div>
                            <div class="full">
                                <label class="nb-switch">
                                    <input type="checkbox" name="is_return" id="f_return" value="1" @checked($v('is_return'))>
                                    <span class="tr"></span>
                                    <span>Return journey <small>Priced the same way as a website return booking.</small></span>
                                </label>
                            </div>
                            <div id="nbReturnFields" @if(!$v('is_return')) hidden @endif>
                                <label class="nb-label" for="f_rdate">Return date<span class="req">*</span></label>
                                <input type="date" id="f_rdate" name="return_date" class="nb-input" min="{{ $today }}" value="{{ $v('return_date') }}">
                                <div class="nb-err" data-err="return_date"></div>
                            </div>
                            <div id="nbReturnFields2" @if(!$v('is_return')) hidden @endif>
                                <label class="nb-label" for="f_rtime">Return time (UK)<span class="req">*</span></label>
                                <input type="time" id="f_rtime" name="return_time" class="nb-input" value="{{ $v('return_time') }}">
                                <div class="nb-err" data-err="return_time"></div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ Vehicle ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-car"></i></span>
                        <div><h3>Vehicle</h3><small id="nbRouteInfo">Enter the pickup and destination to see live prices.</small></div>
                        <div class="right"><button type="button" class="nb-link-btn" id="nbRequote" hidden><i class="fas fa-sync-alt"></i> Refresh prices</button></div>
                    </div>
                    <div class="nb-card-b">
                        <div id="nbQuoteNote"></div>
                        <div class="nb-cars" id="nbCars">
                            <div class="nb-empty" style="grid-column:1/-1;"><i class="fas fa-map-marked-alt"></i>Prices appear here once both addresses are filled in.</div>
                        </div>
                        <div class="nb-err" data-err="car_id"></div>

                        <div id="nbMinBox" class="nb-sub" hidden>
                            <label class="nb-switch">
                                <input type="checkbox" name="min_distance_override" id="f_minov" value="1" @checked($v('min_distance_override'))>
                                <span class="tr"></span>
                                <span>Override minimum distance <small>Allow this short journey for this customer.</small></span>
                            </label>
                            <div id="nbMinReason" style="margin-top:12px;" @if(!$v('min_distance_override')) hidden @endif>
                                <label class="nb-label" for="f_minreason">Reason<span class="req">*</span></label>
                                <input type="text" id="f_minreason" name="min_distance_override_reason" class="nb-input" maxlength="1000" value="{{ $v('min_distance_override_reason') }}" placeholder="e.g. Regular customer, agreed by phone">
                            </div>
                            <div class="nb-err" data-err="min_distance_override"></div>
                            <div class="nb-err" data-err="min_distance_override_reason"></div>
                        </div>
                    </div>
                </section>

                {{-- ============ Passengers ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-users"></i></span>
                        <div><h3>Passengers &amp; luggage</h3><small>Up to {{ $limits['passengers'] }} passengers and {{ $limits['bags'] }} bags (2 large suitcases + 2 small bags).</small></div>
                    </div>
                    <div class="nb-card-b">
                        <div class="nb-row">
                            <div>
                                <label class="nb-label" for="f_pax">Passengers<span class="req">*</span></label>
                                <div class="nb-stepper">
                                    <button type="button" data-step="-1" data-for="f_pax" aria-label="Fewer passengers">&minus;</button>
                                    <input type="number" id="f_pax" name="passengers" min="1" max="{{ $limits['passengers'] }}" value="{{ $v('passengers', 1) }}">
                                    <button type="button" data-step="1" data-for="f_pax" aria-label="More passengers">+</button>
                                </div>
                                <div class="nb-err" data-err="passengers"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_bags">Bags<span class="req">*</span></label>
                                <div class="nb-stepper">
                                    <button type="button" data-step="-1" data-for="f_bags" aria-label="Fewer bags">&minus;</button>
                                    <input type="number" id="f_bags" name="bags" min="0" max="{{ $limits['bags'] }}" value="{{ $v('bags', 0) }}">
                                    <button type="button" data-step="1" data-for="f_bags" aria-label="More bags">+</button>
                                </div>
                                <div class="nb-err" data-err="bags"></div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ Flight ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-plane"></i></span>
                        <div><h3>Flight details <span class="opt" style="font-weight:500;color:#94a3b8;font-size:12px;">(optional)</span></h3><small>For airport pickups and drop-offs.</small></div>
                        <div class="right">
                            <label class="nb-switch"><input type="checkbox" id="nbFlightToggle" @checked($v('flight_number'))><span class="tr"></span></label>
                        </div>
                    </div>
                    <div class="nb-card-b" id="nbFlight" @if(!$v('flight_number')) hidden @endif>
                        <div class="nb-row three">
                            <div>
                                <label class="nb-label" for="f_fno">Flight number</label>
                                <input type="text" id="f_fno" name="flight_number" class="nb-input" maxlength="50" value="{{ $v('flight_number') }}" placeholder="e.g. BA2490">
                                <div class="nb-err" data-err="flight_number"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_airline">Airline</label>
                                <input type="text" id="f_airline" name="airline" class="nb-input" maxlength="100" value="{{ $v('airline') }}">
                                <div class="nb-err" data-err="airline"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_airport">Airport</label>
                                <input type="text" id="f_airport" name="flight_airport" class="nb-input" maxlength="150" value="{{ $v('flight_airport') }}" placeholder="e.g. Gatwick North">
                                <div class="nb-err" data-err="flight_airport"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_fdir">Direction</label>
                                <select id="f_fdir" name="flight_direction" class="nb-input">
                                    <option value="">Select</option>
                                    <option value="Arrival" @selected($v('flight_direction') === 'Arrival')>Arrival</option>
                                    <option value="Departure" @selected($v('flight_direction') === 'Departure')>Departure</option>
                                </select>
                                <div class="nb-err" data-err="flight_direction"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_forig">Arriving from / flying to</label>
                                <input type="text" id="f_forig" name="flight_origin_destination" class="nb-input" maxlength="150" value="{{ $v('flight_origin_destination') }}">
                                <div class="nb-err" data-err="flight_origin_destination"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_ftime">Scheduled time</label>
                                <input type="time" id="f_ftime" name="flight_scheduled_time" class="nb-input" value="{{ $v('flight_scheduled_time') }}">
                                <div class="nb-err" data-err="flight_scheduled_time"></div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ Notes ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-sticky-note"></i></span>
                        <div><h3>Notes</h3><small>Customer instructions are shown to the customer and driver; internal notes are staff-only.</small></div>
                    </div>
                    <div class="nb-card-b">
                        <div class="nb-row">
                            <div>
                                <label class="nb-label" for="f_si">Special instructions <span class="opt">(optional)</span></label>
                                <textarea data-no-richtext id="f_si" name="special_instructions" class="nb-input" maxlength="2000" placeholder="e.g. Child seat needed, meet at arrivals">{{ $v('special_instructions') }}</textarea>
                                <div class="nb-err" data-err="special_instructions"></div>
                            </div>
                            <div>
                                <label class="nb-label" for="f_in">Internal notes <span class="opt">(staff only)</span></label>
                                <textarea data-no-richtext id="f_in" name="internal_notes" class="nb-input" maxlength="2000">{{ $v('internal_notes') }}</textarea>
                                <div class="nb-err" data-err="internal_notes"></div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ Fare & payment ============ --}}
                <section class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-pound-sign"></i></span>
                        <div><h3>Fare &amp; payment link</h3><small>Paid by card through Stripe Checkout.</small></div>
                    </div>
                    <div class="nb-card-b">
                        <label class="nb-switch">
                            <input type="checkbox" name="adjust_price" id="f_adjust" value="1" @checked($v('adjust_price'))>
                            <span class="tr"></span>
                            <span>Adjust the fare <small>Charge a different amount from the calculated price. A reason is required.</small></span>
                        </label>
                        <div id="nbAdjust" class="nb-sub" @if(!$v('adjust_price')) hidden @endif>
                            <div class="nb-row">
                                <div>
                                    <label class="nb-label" for="f_final">Fare to charge (£)<span class="req">*</span></label>
                                    <div class="nb-ico-input"><i class="fas fa-pound-sign"></i>
                                        <input type="number" id="f_final" name="final_price" class="nb-input" min="0.5" max="10000" step="0.01" value="{{ $v('final_price') }}">
                                    </div>
                                    <div class="nb-err" data-err="final_price"></div>
                                </div>
                                <div>
                                    <label class="nb-label" for="f_reason">Reason for the change<span class="req" id="nbReasonReq">*</span></label>
                                    <input type="text" id="f_reason" name="price_adjustment_reason" class="nb-input" maxlength="1000" value="{{ $v('price_adjustment_reason') }}" placeholder="e.g. Agreed discount for a regular customer">
                                    <div class="nb-err" data-err="price_adjustment_reason"></div>
                                </div>
                            </div>
                        </div>

                        <div class="nb-row" style="margin-top:16px;">
                            <div>
                                <label class="nb-label" for="f_hours">Payment link valid for</label>
                                <select id="f_hours" name="link_hours" class="nb-input">
                                    @foreach($hourOptions as $h)
                                        <option value="{{ $h }}" @selected((int) $v('link_hours', $defaultHours) === $h)>{{ $h }} {{ $h === 1 ? 'hour' : 'hours' }}</option>
                                    @endforeach
                                </select>
                                <div class="nb-hint">Stripe allows at most 24 hours. You can issue a new link later.</div>
                                <div class="nb-err" data-err="link_hours"></div>
                            </div>
                            <div style="display:flex;align-items:center;">
                                <label class="nb-switch">
                                    <input type="checkbox" name="auto_confirm_on_payment" value="1" @checked($v('auto_confirm_on_payment'))>
                                    <span class="tr"></span>
                                    <span>Confirm automatically when paid <small>Otherwise it waits for approval in Bookings, like website bookings.</small></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            {{-- ============ Summary ============ --}}
            <aside class="nb-side">
                <div class="nb-card">
                    <div class="nb-card-h">
                        <span class="ic"><i class="fas fa-receipt"></i></span>
                        <div><h3>Fare summary</h3><small>Recalculated on the server before the link is made.</small></div>
                    </div>
                    <div class="nb-card-b">
                        <div class="nb-sum-row"><span>Distance</span><strong id="sDist">—</strong></div>
                        <div class="nb-sum-row"><span>Driving time</span><strong id="sDur">—</strong></div>
                        <div class="nb-sum-row"><span>Vehicle</span><strong id="sCar">Not chosen</strong></div>
                        <div class="nb-sum-row"><span>Calculated fare</span><strong id="sQuoted">—</strong></div>
                        <div class="nb-total"><span>Total</span><strong id="sTotal">£0.00</strong></div>
                        <div class="nb-adj" id="sAdj"></div>
                        <button type="submit" class="nb-btn primary block lg" id="nbSubmit" style="margin-top:16px;">
                            <i class="fas fa-arrow-right ic"></i> Review booking
                        </button>
                        <p class="nb-hint" style="text-align:center;margin-top:10px;">Nothing is saved until you confirm on the next page.</p>
                    </div>
                </div>
            </aside>
        </div>
    </form>
</div>
</div>
</div>

<script src="{{ url('admin/js/admin-booking.js') }}?v={{ @filemtime(public_path('admin/js/admin-booking.js')) }}"></script>
<script>
(function () {
    'use strict';

    var URLS = {
        quote: @json(route('admin.newbook.quote')),
        customers: @json(route('admin.newbook.customers')),
        review: @json(route('admin.newbook.review'))
    };
    var LIMITS = @json($limits);
    var INITIAL_STOPS = @json(array_values($stops));

    var form = document.getElementById('nbForm');
    var $ = function (id) { return document.getElementById(id); };
    var state = { quote: null, carId: $('nbCarId').value ? Number($('nbCarId').value) : null, seq: 0 };

    /* ---------- Google Places ---------- */
    function attachPlaces(input) {
        if (!input || input.dataset.placesBound) return;
        if (typeof google === 'undefined' || !google.maps || !google.maps.places) return;
        input.dataset.placesBound = '1';
        var ac = new google.maps.places.Autocomplete(input, { componentRestrictions: { country: 'gb' }, fields: ['formatted_address', 'name'] });
        ac.addListener('place_changed', function () {
            var p = ac.getPlace();
            if (p && (p.formatted_address || p.name)) {
                // Keep the place name for airports, stations, hotels etc.
                input.value = p.name && p.formatted_address && p.formatted_address.indexOf(p.name) !== 0
                    ? p.name + ', ' + p.formatted_address : (p.formatted_address || p.name);
            }
            requote();
        });
    }
    function bindPlaces() { document.querySelectorAll('.nb-place').forEach(attachPlaces); }
    window.nbPlacesReady = bindPlaces;
    document.querySelectorAll('.nb-place').forEach(function (i) {
        i.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        i.addEventListener('change', requote);
    });

    /* ---------- Stops ---------- */
    var stopsBox = $('nbStops');
    function addStop(value) {
        if (stopsBox.children.length >= LIMITS.stops) return;
        var row = document.createElement('div');
        row.className = 'nb-stop';
        row.innerHTML = '<div class="nb-ico-input"><span class="nb-dot s"></span>' +
            '<input type="text" name="stops[]" class="nb-input nb-place" maxlength="500" placeholder="Stop address"></div>' +
            '<button type="button" class="nb-icon-btn danger" aria-label="Remove stop"><i class="fas fa-times"></i></button>';
        var input = row.querySelector('input');
        input.value = value || '';
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        input.addEventListener('change', requote);
        row.querySelector('button').addEventListener('click', function () { row.remove(); syncStopBtn(); requote(); });
        stopsBox.appendChild(row);
        attachPlaces(input);
        syncStopBtn();
        return input;
    }
    function syncStopBtn() { $('nbAddStop').disabled = stopsBox.children.length >= LIMITS.stops; }
    $('nbAddStop').addEventListener('click', function () { var i = addStop(''); if (i) i.focus(); });
    INITIAL_STOPS.forEach(addStop);

    /* ---------- Toggles ---------- */
    function toggle(chk, targets, after) {
        var run = function () {
            targets.forEach(function (t) { $(t).hidden = !chk.checked; });
            if (after) after();
        };
        chk.addEventListener('change', run);
    }
    toggle($('f_return'), ['nbReturnFields', 'nbReturnFields2'], requote);
    toggle($('f_minov'), ['nbMinReason']);
    toggle($('f_adjust'), ['nbAdjust'], updateSummary);
    $('nbFlightToggle').addEventListener('change', function () {
        $('nbFlight').hidden = !this.checked;
        if (!this.checked) $('nbFlight').querySelectorAll('input,select').forEach(function (i) { i.value = ''; });
    });
    $('f_final').addEventListener('input', updateSummary);
    $('f_pdate').addEventListener('change', function () { $('f_rdate').min = this.value || $('f_rdate').min; });

    /* ---------- Steppers ---------- */
    document.querySelectorAll('[data-step]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = $(b.dataset.for);
            var n = (parseInt(input.value, 10) || 0) + Number(b.dataset.step);
            input.value = Math.min(Number(input.max), Math.max(Number(input.min), n));
        });
    });

    /* ---------- Customer search ---------- */
    var search = $('nbCustSearch'), results = $('nbCustResults'), timer = null, lastQ = '';
    search.addEventListener('input', function () {
        clearTimeout(timer);
        var q = search.value.trim();
        if (q.length < 2) { results.classList.remove('show'); return; }
        timer = setTimeout(function () {
            lastQ = q;
            NB.request(URLS.customers + '?q=' + encodeURIComponent(q), undefined, 'GET').then(function (r) {
                if (q !== lastQ) return;
                var list = (r.data && r.data.results) || [];
                results.innerHTML = list.length ? list.map(function (c, i) {
                    return '<button type="button" role="option" data-i="' + i + '"><strong>' + NB.esc(c.name) + '</strong><span>' +
                        NB.esc(c.email || '') + (c.phone ? ' · ' + NB.esc(c.phone) : '') + '</span></button>';
                }).join('') : '<div class="none">No customer found. Enter their details below.</div>';
                results.querySelectorAll('button').forEach(function (b) {
                    b.addEventListener('click', function () { pick(list[Number(b.dataset.i)]); });
                });
                results.classList.add('show');
            });
        }, 250);
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.nb-search')) results.classList.remove('show'); });
    function pick(c) {
        $('nbUserId').value = c.id;
        $('f_name').value = c.name || '';
        $('f_email').value = c.email || '';
        if (c.phone) $('f_phone').value = c.phone;
        $('nbPickedName').textContent = c.name + (c.email ? ' (' + c.email + ')' : '');
        $('nbPicked').classList.add('show');
        $('nbCreateAccWrap').hidden = true;
        results.classList.remove('show');
        search.value = '';
    }
    $('nbUnpick').addEventListener('click', function () {
        $('nbUserId').value = '';
        $('nbPicked').classList.remove('show');
        $('nbCreateAccWrap').hidden = false;
    });
    @if($v('user_id'))
        $('nbPickedName').textContent = @json($v('name') . ($v('email') ? ' (' . $v('email') . ')' : ''));
        $('nbPicked').classList.add('show');
        $('nbCreateAccWrap').hidden = true;
    @endif

    /* ---------- Live quote ---------- */
    var quoteTimer = null;
    function stopValues() {
        return Array.prototype.map.call(stopsBox.querySelectorAll('input'), function (i) { return i.value.trim(); })
            .filter(function (s) { return s; });
    }
    function requote() {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(runQuote, 350);
    }
    $('nbRequote').addEventListener('click', runQuote);

    function runQuote() {
        var pickup = $('f_pickup').value.trim(), dropoff = $('f_dropoff').value.trim();
        if (!pickup || !dropoff) return;
        var seq = ++state.seq;
        $('nbCars').innerHTML = '<div class="nb-skel"></div><div class="nb-skel"></div><div class="nb-skel"></div>';
        $('nbQuoteNote').innerHTML = '';
        $('nbRouteInfo').textContent = 'Working out the route and prices…';

        NB.request(URLS.quote, { pickup: pickup, dropoff: dropoff, stops: stopValues(), is_return: $('f_return').checked ? 1 : 0 })
            .then(function (r) {
                if (seq !== state.seq) return; // a newer request is on its way
                $('nbRequote').hidden = false;
                var d = r.data || {};
                if (r.status !== 200 || !d.ok) {
                    state.quote = null;
                    $('nbRouteInfo').textContent = 'No prices available.';
                    $('nbCars').innerHTML = '<div class="nb-empty" style="grid-column:1/-1;"><i class="fas fa-exclamation-triangle"></i>' +
                        NB.esc(d.error || d.message || 'We could not find a driving route between these addresses. Check them and try again.') + '</div>';
                    updateSummary();
                    return;
                }
                state.quote = d;
                $('nbRouteInfo').textContent = Number(d.distance).toFixed(1) + ' miles · ' + d.duration_human +
                    ($('f_return').checked ? ' · return trip' : '') + (d.is_airport_trip ? ' · airport journey' : '');
                renderMinimum(d.minimum);
                renderCars(d.cars);
                updateSummary();
            });
    }

    function renderMinimum(m) {
        var box = $('nbMinBox');
        if (m && m.below_minimum) {
            $('nbQuoteNote').innerHTML = '<div class="nb-note ' + (m.blocked ? 'warn' : 'info') + '"><i class="fas fa-ruler-horizontal"></i><div>' +
                NB.esc(m.message || ('This journey is below the ' + m.minimum_miles + '-mile minimum.')) +
                (m.blocked ? ' Use the override below if the office has agreed to it.' : '') + '</div></div>';
            box.hidden = !m.blocked;
        } else {
            box.hidden = true;
        }
    }

    function renderCars(cars) {
        var wrap = $('nbCars');
        if (!cars.length) {
            wrap.innerHTML = '<div class="nb-empty" style="grid-column:1/-1;"><i class="fas fa-car"></i>No vehicles are set up yet.</div>';
            return;
        }
        if (state.carId && !cars.some(function (c) { return c.id === state.carId; })) state.carId = null;
        wrap.innerHTML = cars.map(function (c) {
            return '<button type="button" class="nb-car' + (c.id === state.carId ? ' sel' : '') + '" data-id="' + c.id + '" aria-pressed="' + (c.id === state.carId) + '">' +
                (c.image ? '<img src="' + NB.esc(c.image) + '" alt="" loading="lazy">' : '') +
                '<span class="nm">' + NB.esc(c.name) + '</span>' +
                (c.description ? '<span class="ds">' + NB.esc(c.description) + '</span>' : '') +
                (c.call_for_quote ? '<span class="pr q">Price on request: enter agreed fare</span>' : '<span class="pr">' + NB.money(c.price) + '</span>') +
                '</button>';
        }).join('');
        wrap.querySelectorAll('.nb-car').forEach(function (b) {
            b.addEventListener('click', function () {
                state.carId = Number(b.dataset.id);
                $('nbCarId').value = state.carId;
                wrap.querySelectorAll('.nb-car').forEach(function (x) {
                    x.classList.toggle('sel', x === b);
                    x.setAttribute('aria-pressed', x === b);
                });
                clearError('car_id');
                updateSummary();
            });
        });
    }

    function selectedCar() {
        if (!state.quote || !state.carId) return null;
        return state.quote.cars.filter(function (c) { return c.id === state.carId; })[0] || null;
    }

    function updateSummary() {
        var q = state.quote, car = selectedCar();
        $('sDist').textContent = q ? Number(q.distance).toFixed(1) + ' miles' : '—';
        $('sDur').textContent = q ? q.duration_human : '—';
        $('sCar').textContent = car ? car.name : 'Not chosen';

        var cfq = car && car.call_for_quote;
        // A vehicle priced on request always needs an agreed fare.
        if (cfq && !$('f_adjust').checked) { $('f_adjust').checked = true; $('nbAdjust').hidden = false; }
        $('f_adjust').disabled = !!cfq;
        $('nbReasonReq').hidden = !!cfq;

        var quoted = car && !cfq ? Number(car.price) : null;
        $('sQuoted').textContent = car ? (cfq ? 'On request' : NB.money(quoted)) : '—';

        var adjusted = $('f_adjust').checked && $('f_final').value !== '' ? Number($('f_final').value) : null;
        var total = adjusted !== null ? adjusted : quoted;
        $('sTotal').textContent = total !== null && !isNaN(total) ? NB.money(total) : '£0.00';

        var adj = $('sAdj');
        adj.className = 'nb-adj';
        adj.textContent = '';
        if (quoted !== null && adjusted !== null && Math.abs(adjusted - quoted) >= 0.005) {
            var diff = adjusted - quoted;
            adj.className = 'nb-adj ' + (diff > 0 ? 'up' : 'down');
            adj.textContent = (diff > 0 ? '+' : '−') + NB.money(Math.abs(diff)) + ' vs calculated fare';
        }
    }

    /* ---------- Errors ---------- */
    function clearError(key) {
        var e = form.querySelector('[data-err="' + key + '"]');
        if (e) { e.textContent = ''; e.classList.remove('show'); }
        var f = form.querySelector('[name="' + key + '"]');
        if (f) f.classList.remove('is-invalid');
    }
    function clearErrors() {
        form.querySelectorAll('.nb-err').forEach(function (e) { e.textContent = ''; e.classList.remove('show'); });
        form.querySelectorAll('.is-invalid').forEach(function (e) { e.classList.remove('is-invalid'); });
    }
    function showErrors(errors) {
        var first = null;
        Object.keys(errors).forEach(function (key) {
            var base = key.split('.')[0];
            var box = form.querySelector('[data-err="' + base + '"]');
            var field = form.querySelector('[name="' + base + '"]') || form.querySelector('[name="' + base + '[]"]');
            if (field && field.type !== 'hidden') field.classList.add('is-invalid');
            if (box) {
                box.textContent = errors[key][0];
                box.classList.add('show');
                // Reveal the section holding the error.
                var hidden = box.closest('[hidden]');
                if (hidden) hidden.hidden = false;
                first = first || box;
            } else {
                NB.toast(errors[key][0], 'err');
            }
        });
        if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    form.addEventListener('input', function (e) { if (e.target.name) clearError(e.target.name.replace('[]', '')); });

    /* ---------- Submit -> review ---------- */
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearErrors();
        if (!$('nbCarId').value) {
            showErrors({ car_id: [state.quote ? 'Please choose a vehicle.' : 'Fill in both addresses and choose a vehicle.'] });
            return;
        }
        var btn = $('nbSubmit');
        NB.busy(btn, true);
        var fd = new FormData(form);
        if ($('f_adjust').disabled && $('f_adjust').checked) fd.set('adjust_price', '1');
        ['is_return', 'create_account', 'adjust_price', 'min_distance_override', 'auto_confirm_on_payment'].forEach(function (k) {
            if (!fd.has(k)) fd.append(k, '0');
        });

        NB.request(URLS.review, fd).then(function (r) {
            if (r.status === 200 && r.data.redirect) {
                window.location.href = r.data.redirect;
                return;
            }
            NB.busy(btn, false);
            if (r.status === 422 && r.data.errors) {
                showErrors(r.data.errors);
                NB.toast('Please check the highlighted fields.', 'err');
            } else {
                NB.toast(r.data.message || 'Something went wrong. Please try again.', 'err');
            }
        });
    });

    /* ---------- Initial state (editing a draft) ---------- */
    if ($('f_pickup').value.trim() && $('f_dropoff').value.trim()) runQuote();
    updateSummary();
})();
</script>
@if(env('GOOGLE_API_KEY'))
<script src="https://maps.googleapis.com/maps/api/js?key={{ urlencode(env('GOOGLE_API_KEY')) }}&libraries=places&callback=nbPlacesReady" async defer></script>
@endif
