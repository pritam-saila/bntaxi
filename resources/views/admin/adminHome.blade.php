@include('admin.include.sidebar')

@php
    $statusBadge = [
        'PENDING APPROVAL'  => 'warning',
        'NEW'               => 'info',
        'CONFIRMED'         => 'primary',
        'DRIVER ASSIGNED'   => 'indigo',
        'IN PROGRESS'       => 'teal',
        'COMPLETED'         => 'success',
        'REJECTED'          => 'danger',
        'CANCELLED'         => 'secondary',
        'REFUND PROCESSING' => 'orange',
        'REFUNDED'          => 'secondary',
    ];
    $hasDaily = array_sum($daily['counts']) > 0;
    $trendBadge = function ($t) {
        if ($t === null) {
            return '<span class="adm-trend flat">New</span>';
        }
        $dir = $t >= 0 ? 'up' : 'down';
        $icon = $t >= 0 ? 'fa-arrow-up' : 'fa-arrow-down';
        return '<span class="adm-trend ' . $dir . '"><i class="fa ' . $icon . '"></i> ' . abs($t) . '%</span>';
    };
@endphp

<style>
    /* =========================================
       ADMIN DASHBOARD
       ========================================= */
    .adm-dash {
        --adm-primary: #2563eb;
        --adm-teal: #0d9488;
        --adm-amber: #f59e0b;
        --adm-rose: #e11d48;
        --adm-violet: #7c3aed;
        --adm-green: #16a34a;
        --adm-ink: #0f172a;
        --adm-muted: #64748b;
        --adm-line: #e2e8f0;
        padding: 0 var(--adm-gutter, 32px);
        color: var(--adm-ink);
        font-size: 14px;
    }
    .adm-dash .adm-card {
        background: #fff;
        border: 1px solid var(--adm-line);
        border-radius: 16px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 4px 16px rgba(15, 23, 42, .04);
        padding: 20px 22px;
        height: 100%;
    }
    .adm-dash .adm-card-title {
        font-size: 15px;
        font-weight: 600;
        margin: 0 0 2px;
    }
    .adm-dash .adm-card-sub {
        color: var(--adm-muted);
        font-size: 12.5px;
        margin-bottom: 14px;
    }

    /* Header */
    .adm-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 24px;
    }
    .adm-header h2 {
        font-size: 22px;
        font-weight: 700;
        margin: 0;
        letter-spacing: -0.4px;
    }
    .adm-header p {
        margin: 4px 0 0;
        color: var(--adm-muted);
    }
    .adm-actions .btn {
        border-radius: 10px;
        font-weight: 600;
        padding: 9px 16px;
        margin-left: 6px;
    }

    /* KPI cards */
    .adm-kpi {
        position: relative;
        overflow: hidden;
    }
    .adm-kpi::after {
        content: "";
        position: absolute;
        right: -30px;
        top: -30px;
        width: 110px;
        height: 110px;
        border-radius: 50%;
        background: var(--kpi-tint, #eff6ff);
        opacity: .9;
        z-index: 0;
    }
    .adm-kpi > * { position: relative; z-index: 1; }
    .adm-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        background: var(--kpi-color);
        font-size: 18px;
        box-shadow: 0 6px 14px -6px var(--kpi-color);
    }
    .adm-kpi-label {
        color: var(--adm-muted);
        font-size: 12.5px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .6px;
        margin-top: 16px;
    }
    .adm-kpi-value {
        font-size: 28px;
        font-weight: 700;
        letter-spacing: -0.5px;
        line-height: 1.2;
    }
    .adm-kpi-foot {
        font-size: 12.5px;
        color: var(--adm-muted);
        margin-top: 6px;
    }
    .adm-trend {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 12px;
        margin-right: 6px;
    }
    .adm-trend.up { background: #dcfce7; color: #15803d; }
    .adm-trend.down { background: #fee2e2; color: #b91c1c; }
    .adm-trend.flat { background: #f1f5f9; color: #475569; }
    .adm-kpi-link { color: inherit; }
    .adm-kpi-link:hover { text-decoration: none; }
    .adm-kpi-link:hover .adm-kpi-value { color: var(--kpi-color); }

    /* Secondary stat strip */
    .adm-strip {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 16px;
    }
    .adm-chip {
        display: flex;
        align-items: center;
        gap: 10px;
        background: #fff;
        border: 1px solid var(--adm-line);
        border-radius: 12px;
        padding: 10px 16px;
        flex: 1 1 200px;
    }
    .adm-chip i {
        color: var(--adm-primary);
        font-size: 16px;
        width: 20px;
        text-align: center;
    }
    .adm-chip strong {
        font-size: 17px;
    }
    .adm-chip span {
        color: var(--adm-muted);
        font-size: 12.5px;
    }

    /* Charts */
    .adm-chart-box {
        position: relative;
        height: 280px;
    }
    .adm-chart-box.short {
        height: 240px;
    }
    .adm-empty {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 100%;
        min-height: 160px;
        color: var(--adm-muted);
        font-size: 13px;
        text-align: center;
    }
    .adm-legend-note {
        font-size: 12px;
        color: var(--adm-muted);
        margin-top: 10px;
    }

    /* Tables */
    .adm-table {
        width: 100%;
        margin: 0;
    }
    .adm-table th {
        font-size: 11.5px;
        text-transform: uppercase;
        letter-spacing: .6px;
        color: var(--adm-muted);
        font-weight: 600;
        border-top: 0;
        border-bottom: 1px solid var(--adm-line);
        padding: 10px 8px;
    }
    .adm-table td {
        vertical-align: middle;
        border-top: 1px solid #f1f5f9;
        padding: 12px 8px;
    }
    .adm-table tbody tr:hover {
        background: #f8fafc;
    }
    .adm-table .adm-ref {
        font-weight: 600;
        color: var(--adm-primary);
    }
    .adm-table .adm-route {
        color: var(--adm-muted);
        font-size: 12.5px;
        max-width: 260px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .adm-pill {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 600;
        white-space: nowrap;
    }
    .adm-pill.warning { background: #fef3c7; color: #92400e; }
    .adm-pill.info { background: #e0f2fe; color: #075985; }
    .adm-pill.primary { background: #dbeafe; color: #1e40af; }
    .adm-pill.indigo { background: #e0e7ff; color: #3730a3; }
    .adm-pill.teal { background: #ccfbf1; color: #115e59; }
    .adm-pill.success { background: #dcfce7; color: #166534; }
    .adm-pill.danger { background: #fee2e2; color: #991b1b; }
    .adm-pill.secondary { background: #f1f5f9; color: #475569; }
    .adm-pill.orange { background: #ffedd5; color: #9a3412; }
    .adm-view-btn {
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 600;
        padding: 4px 10px;
    }

    .adm-footer-note {
        color: var(--adm-muted);
        font-size: 12px;
        margin-top: 24px;
        text-align: right;
    }

    @media (max-width: 991px) {
        .adm-dash { padding: 20px 16px 40px; }
        .adm-header h1 { font-size: 22px; }
    }
</style>

<div class="adm-dash">

    {{-- ===== Header ===== --}}
    <div class="adm-header">
        <div>
            @php
                $hour = (int) now()->format('G');
                $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
                $firstName = \Illuminate\Support\Str::before(trim(auth()->user()->name ?? ''), ' ') ?: 'there';
            @endphp
            <h2>{{ $greeting }}, {{ $firstName }}</h2>
            <p>Here's how bookings, revenue and operations look today &middot; {{ now()->format('l, j M Y') }}</p>
        </div>
        <div class="adm-actions">
            <a href="{{ route('admin.dv.index') }}" class="btn btn-outline-secondary">
                <i class="fa fa-clipboard-check"></i> Driver Verification
            </a>
            <a href="{{ route('admbook.index') }}?filter=pending" class="btn btn-primary">
                <i class="fa fa-inbox"></i> Review Approvals
            </a>
        </div>
    </div>

    {{-- ===== KPI cards ===== --}}
    <div class="row">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="adm-card adm-kpi" style="--kpi-color: #2563eb; --kpi-tint: #eff6ff;">
                <div class="adm-kpi-icon"><i class="fa fa-book"></i></div>
                <div class="adm-kpi-label">Bookings (30 days)</div>
                <div class="adm-kpi-value">{{ number_format($kpis['bookings']) }}</div>
                <div class="adm-kpi-foot">
                    {!! $trendBadge($kpis['bookings_trend']) !!}
                    vs previous 30 days
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="adm-card adm-kpi" style="--kpi-color: #16a34a; --kpi-tint: #f0fdf4;">
                <div class="adm-kpi-icon"><i class="fa fa-chart-line"></i></div>
                <div class="adm-kpi-label">Revenue (30 days)</div>
                <div class="adm-kpi-value">£{{ number_format($kpis['revenue'], 0) }}</div>
                <div class="adm-kpi-foot">
                    {!! $trendBadge($kpis['revenue_trend']) !!}
                    confirmed &amp; completed bookings
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <a class="adm-kpi-link" href="{{ route('admbook.index') }}?filter=pending">
                <div class="adm-card adm-kpi" style="--kpi-color: #f59e0b; --kpi-tint: #fffbeb;">
                    <div class="adm-kpi-icon"><i class="fa fa-hourglass-half"></i></div>
                    <div class="adm-kpi-label">Pending Approval</div>
                    <div class="adm-kpi-value">{{ number_format($kpis['pending']) }}</div>
                    <div class="adm-kpi-foot">Bookings waiting for your decision</div>
                </div>
            </a>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="adm-card adm-kpi" style="--kpi-color: #0d9488; --kpi-tint: #f0fdfa;">
                <div class="adm-kpi-icon"><i class="fa fa-calendar-alt"></i></div>
                <div class="adm-kpi-label">Trips Today</div>
                <div class="adm-kpi-value">{{ number_format($kpis['today_trips']) }}</div>
                <div class="adm-kpi-foot">Scheduled pickups for {{ now()->format('j M') }}</div>
            </div>
        </div>
    </div>

    <div class="adm-strip mb-4">
        <div class="adm-chip">
            <i class="fa fa-id-card"></i>
            <div><strong>{{ number_format($kpis['drivers']) }}</strong><br><span>Active drivers</span></div>
        </div>
        <a class="adm-chip" href="{{ route('admin.dv.index') }}" style="text-decoration:none;color:inherit;">
            <i class="fa fa-user-plus" style="color:#f59e0b;"></i>
            <div><strong>{{ number_format($kpis['driver_applications']) }}</strong><br><span>Driver applications pending</span></div>
        </a>
        <div class="adm-chip">
            <i class="fa fa-users" style="color:#7c3aed;"></i>
            <div><strong>{{ number_format($kpis['customers']) }}</strong><br><span>Registered customers</span></div>
        </div>
    </div>

    {{-- ===== Row 1: bookings trend + status mix ===== --}}
    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="adm-card">
                <h2 class="adm-card-title">Booking volume</h2>
                <div class="adm-card-sub">New bookings per day, last 30 days</div>
                <div class="adm-chart-box">
                    @if($hasDaily)
                        <canvas id="chartDaily"></canvas>
                    @else
                        <div class="adm-empty">No bookings in the last 30 days yet.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="adm-card">
                <h2 class="adm-card-title">Booking status</h2>
                <div class="adm-card-sub">Every booking, by current status</div>
                <div class="adm-chart-box">
                    @if(count($statusMix))
                        <canvas id="chartStatus"></canvas>
                    @else
                        <div class="adm-empty">No bookings recorded yet.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Row 2: revenue + top cars ===== --}}
    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="adm-card">
                <h2 class="adm-card-title">Revenue</h2>
                <div class="adm-card-sub">Confirmed, in-progress and completed bookings, last 6 months</div>
                <div class="adm-chart-box">
                    @if(array_sum($monthly['values']) > 0)
                        <canvas id="chartRevenue"></canvas>
                    @else
                        <div class="adm-empty">No revenue in the last 6 months.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="adm-card">
                <h2 class="adm-card-title">Most booked cars</h2>
                <div class="adm-card-sub">All-time bookings per vehicle</div>
                <div class="adm-chart-box short">
                    @if(count($topCars))
                        <canvas id="chartCars"></canvas>
                    @else
                        <div class="adm-empty">No car bookings yet.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Row 3: payments + upcoming pickups ===== --}}
    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="adm-card">
                <h2 class="adm-card-title">Payments</h2>
                <div class="adm-card-sub">Bookings by payment status</div>
                <div class="adm-chart-box short">
                    @if(count($paymentMix))
                        <canvas id="chartPayment"></canvas>
                    @else
                        <div class="adm-empty">No payment data yet.</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-8 mb-4">
            <div class="adm-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <h2 class="adm-card-title">Upcoming pickups</h2>
                        <div class="adm-card-sub mb-0">Next 7 days, excluding cancelled and rejected</div>
                    </div>
                    <a href="{{ route('admbook.index') }}" class="btn btn-sm btn-outline-primary adm-view-btn">View all</a>
                </div>
                <div class="table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Customer</th>
                                <th>Route</th>
                                <th>Pickup</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($upcoming as $trip)
                                <tr>
                                    <td class="adm-ref">{{ $trip->booking_id ?: '#'.$trip->id }}</td>
                                    <td>{{ $trip->name ?: '—' }}</td>
                                    <td class="adm-route" title="{{ $trip->from }} → {{ $trip->to }}">{{ $trip->from }} → {{ $trip->to }}</td>
                                    <td>
                                        {{ $trip->pickup_date }}
                                        <div class="text-muted" style="font-size:12px;">{{ $trip->pickup_time }}</div>
                                    </td>
                                    <td><span class="adm-pill {{ $statusBadge[$trip->status] ?? 'secondary' }}">{{ ucwords(strtolower($trip->status ?? 'Unknown')) }}</span></td>
                                    <td class="text-right">
                                        <a href="{{ route('admbook.show', $trip->id) }}" class="btn btn-sm btn-light adm-view-btn">View</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No pickups scheduled in the next 7 days.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Row 4: recent bookings ===== --}}
    <div class="row">
        <div class="col-12 mb-4">
            <div class="adm-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div>
                        <h2 class="adm-card-title">Recent bookings</h2>
                        <div class="adm-card-sub mb-0">The latest six bookings received</div>
                    </div>
                    <a href="{{ route('admbook.index') }}" class="btn btn-sm btn-outline-primary adm-view-btn">All bookings</a>
                </div>
                <div class="table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Customer</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Received</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recent as $b)
                                <tr>
                                    <td class="adm-ref">{{ $b->booking_id ?: '#'.$b->id }}</td>
                                    <td>{{ $b->name ?: '—' }}</td>
                                    <td>£{{ number_format((float) $b->price, 2) }}</td>
                                    <td><span class="adm-pill {{ $statusBadge[$b->status] ?? 'secondary' }}">{{ ucwords(strtolower($b->status ?? 'Unknown')) }}</span></td>
                                    <td class="text-muted">{{ $b->created_at?->diffForHumans() }}</td>
                                    <td class="text-right">
                                        <a href="{{ route('admbook.show', $b->id) }}" class="btn btn-sm btn-light adm-view-btn">View</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No bookings yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="adm-footer-note">Last updated {{ $generatedAt->format('j M Y, H:i') }}</div>
</div>

</div>{{-- /#content --}}
</div>{{-- /.wrapper --}}

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (function () {
        if (typeof Chart === 'undefined') return;

        const palette = ['#2563eb', '#0d9488', '#f59e0b', '#e11d48', '#7c3aed', '#16a34a', '#64748b', '#ea580c', '#0ea5e9', '#db2777'];
        const ink = '#64748b';
        const grid = '#f1f5f9';

        Chart.defaults.font.family = "'Nunito', 'Segoe UI', system-ui, sans-serif";
        Chart.defaults.color = ink;
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.legend.labels.boxWidth = 8;
        Chart.defaults.plugins.tooltip.backgroundColor = '#0f172a';
        Chart.defaults.plugins.tooltip.padding = 10;
        Chart.defaults.plugins.tooltip.cornerRadius = 8;

        const money = v => '£' + Number(v).toLocaleString('en-GB', { maximumFractionDigits: 0 });

        const make = (id, config) => {
            const el = document.getElementById(id);
            if (el) new Chart(el, config);
        };

        // Bookings per day: smooth area line
        make('chartDaily', {
            type: 'line',
            data: {
                labels: @json($daily['labels']),
                datasets: [{
                    label: 'Bookings',
                    data: @json($daily['counts']),
                    borderColor: '#2563eb',
                    backgroundColor: (ctx) => {
                        const g = ctx.chart.ctx.createLinearGradient(0, 0, 0, 260);
                        g.addColorStop(0, 'rgba(37,99,235,.28)');
                        g.addColorStop(1, 'rgba(37,99,235,0)');
                        return g;
                    },
                    fill: true,
                    tension: .35,
                    borderWidth: 2.5,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                }]
            },
            options: {
                maintainAspectRatio: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                    y: { beginAtZero: true, grid: { color: grid }, ticks: { precision: 0 } }
                }
            }
        });

        // Status mix: doughnut
        make('chartStatus', {
            type: 'doughnut',
            data: {
                labels: @json(collect($statusMix)->pluck('label')->values()),
                datasets: [{
                    data: @json(collect($statusMix)->pluck('count')->values()),
                    backgroundColor: palette,
                    borderWidth: 0,
                    hoverOffset: 6
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: { legend: { position: 'bottom', labels: { padding: 14 } } }
            }
        });

        // Revenue: rounded bars
        make('chartRevenue', {
            type: 'bar',
            data: {
                labels: @json($monthly['labels']),
                datasets: [{
                    label: 'Revenue',
                    data: @json($monthly['values']),
                    backgroundColor: 'rgba(22,163,74,.85)',
                    hoverBackgroundColor: '#16a34a',
                    borderRadius: 8,
                    maxBarThickness: 46
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: ctx => ' ' + money(ctx.parsed.y) } }
                },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, grid: { color: grid }, ticks: { callback: v => money(v) } }
                }
            }
        });

        // Top cars: horizontal bars
        make('chartCars', {
            type: 'bar',
            data: {
                labels: @json(collect($topCars)->pluck('label')->values()),
                datasets: [{
                    label: 'Bookings',
                    data: @json(collect($topCars)->pluck('count')->values()),
                    backgroundColor: palette,
                    borderRadius: 6,
                    maxBarThickness: 22
                }]
            },
            options: {
                indexAxis: 'y',
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, grid: { color: grid }, ticks: { precision: 0 } },
                    y: { grid: { display: false } }
                }
            }
        });

        // Payments: doughnut
        make('chartPayment', {
            type: 'doughnut',
            data: {
                labels: @json(collect($paymentMix)->pluck('label')->values()),
                datasets: [{
                    data: @json(collect($paymentMix)->pluck('count')->values()),
                    backgroundColor: ['#16a34a', '#f59e0b', '#2563eb', '#7c3aed', '#e11d48', '#64748b'],
                    borderWidth: 0,
                    hoverOffset: 6
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '68%',
                plugins: { legend: { position: 'bottom', labels: { padding: 14 } } }
            }
        });
    })();
</script>
</body>
</html>
