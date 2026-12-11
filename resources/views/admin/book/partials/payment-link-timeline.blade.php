{{-- Booking history (newest first). Re-rendered after every AJAX action. --}}
@php
    $events = array_reverse($booking->timeline ?? []);
    $tz = \App\Services\AdminBookingService::TIMEZONE;
    $tone = function ($event) {
        $e = strtolower($event);
        if (str_contains($e, 'fail') || str_contains($e, 'refund') || str_contains($e, 'mismatch') || str_contains($e, 'cancel') || str_contains($e, 'reject')) return 'bad';
        if (str_contains($e, 'payment received') || str_contains($e, 'confirmed')) return 'pay';
        if (str_contains($e, 'expired')) return 'muted';
        return '';
    };
@endphp
@if($events)
    <ul class="nb-timeline">
        @foreach($events as $log)
            <li class="{{ $tone($log['event'] ?? '') }}">
                <div class="ev">{{ $log['event'] ?? '' }}</div>
                <div class="tm">
                    @php
                        try { $at = \Carbon\Carbon::parse($log['timestamp'], config('app.timezone'))->timezone($tz)->format('d M Y, H:i'); }
                        catch (\Throwable $e) { $at = $log['timestamp'] ?? ''; }
                    @endphp
                    {{ $at }} · {{ $log['actor'] ?? 'System' }}
                </div>
                @if(!empty($log['details']))<div class="dt">{{ $log['details'] }}</div>@endif
            </li>
        @endforeach
    </ul>
@else
    <div class="nb-empty"><i class="fas fa-history"></i>No history yet.</div>
@endif
