<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Cars;
use App\Models\DriverProfile;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Builds every figure shown on the admin dashboard in one place, so the
 * controller stays thin and the view only renders ready-made numbers.
 */
class AdminDashboardService
{
    /** Booking statuses that count as money earned / committed. */
    private const REVENUE_STATUSES = ['CONFIRMED', 'DRIVER ASSIGNED', 'IN PROGRESS', 'COMPLETED'];

    /** Statuses that mean the trip will not happen. */
    private const DEAD_STATUSES = ['REJECTED', 'CANCELLED', 'REFUND PROCESSING', 'REFUNDED'];

    public function build(): array
    {
        $today = Carbon::today();
        $start30 = $today->copy()->subDays(29);
        $prevStart30 = $today->copy()->subDays(59);
        $prevEnd30 = $today->copy()->subDays(30)->endOfDay();

        // ----- KPI cards -------------------------------------------------
        $bookings30 = Book::where('created_at', '>=', $start30)->count();
        $bookingsPrev30 = Book::whereBetween('created_at', [$prevStart30, $prevEnd30])->count();

        $revenue30 = $this->revenueBetween($start30, $today->copy()->endOfDay());
        $revenuePrev30 = $this->revenueBetween($prevStart30, $prevEnd30);

        $pendingApproval = Book::where('status', 'PENDING APPROVAL')->count();
        $todayTrips = Book::whereDate('pickup_date', $today->toDateString())
            ->whereNotIn('status', self::DEAD_STATUSES)
            ->count();

        $kpis = [
            'bookings'        => $bookings30,
            'bookings_trend'  => $this->trend($bookings30, $bookingsPrev30),
            'revenue'         => $revenue30,
            'revenue_trend'   => $this->trend($revenue30, $revenuePrev30),
            'pending'         => $pendingApproval,
            'today_trips'     => $todayTrips,
            'drivers'         => User::where('type', 2)->where('status', 1)->count(),
            'driver_applications' => DriverProfile::where('application_status', DriverProfile::APPLICATION_PENDING)->count(),
            'customers'       => User::where('type', 0)->count(),
        ];

        // ----- Chart: bookings per day (last 30 days) --------------------
        $perDay = Book::where('created_at', '>=', $start30)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd');

        $dailyLabels = [];
        $dailyCounts = [];
        for ($i = 0; $i < 30; $i++) {
            $day = $start30->copy()->addDays($i);
            $dailyLabels[] = $day->format('d M');
            $dailyCounts[] = (int) ($perDay[$day->toDateString()] ?? 0);
        }

        // ----- Chart: booking status mix --------------------------------
        $statusCounts = Book::selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $statusMix = [];
        foreach (Book::BOOKING_STATUSES as $status) {
            $count = (int) ($statusCounts[$status] ?? 0);
            if ($count > 0) {
                $statusMix[] = ['label' => ucwords(strtolower($status)), 'count' => $count, 'key' => $status];
            }
        }

        // ----- Chart: revenue, last 6 months ----------------------------
        $monthStart = $today->copy()->startOfMonth()->subMonths(5);
        $monthRows = Book::where('created_at', '>=', $monthStart)
            ->whereIn('status', self::REVENUE_STATUSES)
            ->get(['created_at', 'price']);

        $monthLabels = [];
        $monthRevenue = [];
        $monthIndex = [];
        for ($i = 0; $i < 6; $i++) {
            $m = $monthStart->copy()->addMonths($i);
            $monthLabels[] = $m->format('M Y');
            $monthRevenue[] = 0.0;
            $monthIndex[$m->format('Y-m')] = $i;
        }
        foreach ($monthRows as $row) {
            $key = $row->created_at->format('Y-m');
            if (isset($monthIndex[$key])) {
                $monthRevenue[$monthIndex[$key]] += (float) $row->price;
            }
        }
        $monthRevenue = array_map(fn ($v) => round($v, 2), $monthRevenue);

        // ----- Chart: payment status ------------------------------------
        $paymentCounts = Book::selectRaw('payment_status, COUNT(*) as c')
            ->groupBy('payment_status')
            ->pluck('c', 'payment_status');

        $paymentMix = [];
        foreach (Book::PAYMENT_STATUSES as $key => $label) {
            $count = (int) ($paymentCounts[$key] ?? 0);
            if ($count > 0) {
                $paymentMix[] = ['label' => $label, 'count' => $count];
            }
        }

        // ----- Chart: top cars (all time, by bookings) -------------------
        $topCarRows = Book::whereNotNull('car_id')
            ->selectRaw('car_id, COUNT(*) as c')
            ->groupBy('car_id')
            ->orderByDesc('c')
            ->limit(6)
            ->get();

        $carNames = Cars::whereIn('id', $topCarRows->pluck('car_id'))->pluck('name', 'id');
        $topCars = $topCarRows->map(fn ($r) => [
            'label' => $carNames[$r->car_id] ?? ('Car #' . $r->car_id),
            'count' => (int) $r->c,
        ])->values()->all();

        // ----- Tables ----------------------------------------------------
        $upcoming = Book::whereDate('pickup_date', '>=', $today->toDateString())
            ->whereDate('pickup_date', '<=', $today->copy()->addDays(7)->toDateString())
            ->whereNotIn('status', self::DEAD_STATUSES)
            ->orderBy('pickup_date')
            ->orderBy('pickup_time')
            ->limit(8)
            ->get(['id', 'booking_id', 'name', 'from', 'to', 'pickup_date', 'pickup_time', 'status']);

        $recent = Book::orderByDesc('id')
            ->limit(6)
            ->get(['id', 'booking_id', 'name', 'price', 'status', 'created_at']);

        return [
            'kpis'          => $kpis,
            'daily'         => ['labels' => $dailyLabels, 'counts' => $dailyCounts],
            'statusMix'     => $statusMix,
            'monthly'       => ['labels' => $monthLabels, 'values' => $monthRevenue],
            'paymentMix'    => $paymentMix,
            'topCars'       => $topCars,
            'upcoming'      => $upcoming,
            'recent'        => $recent,
            'generatedAt'   => now(),
        ];
    }

    private function revenueBetween(Carbon $from, Carbon $to): float
    {
        return (float) Book::whereBetween('created_at', [$from, $to])
            ->whereIn('status', self::REVENUE_STATUSES)
            ->selectRaw('COALESCE(SUM(CAST(price AS DECIMAL(12,2))), 0) as total')
            ->value('total');
    }

    /**
     * Percentage change from the previous period, or null when there is no base.
     */
    private function trend(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous == 0.0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
