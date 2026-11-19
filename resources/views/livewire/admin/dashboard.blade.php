<?php

use Livewire\Component;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

new class extends Component {
    public string $selectedMonth; // format Y-m

    // Target bulanan penjualan (pcs) — ini ANGKA BISNIS yang ditentukan Admin
    // sendiri, bukan hasil hitungan dari database (tidak ada tabel "target").
    // Ubah 2 angka ini langsung di sini kalau targetnya berubah.
    protected int $monthlyTargetPcs = 14500;
    protected int $dailyTargetPcs = 650;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
        $this->selectedMonth = now()->format('Y-m');
    }

    public function getMonthOptionsProperty(): array
    {
        $options = [];
        for ($i = 0; $i < 6; $i++) {
            $date = now()->subMonths($i);
            $options[$date->format('Y-m')] = $date->translatedFormat('F Y');
        }
        return $options;
    }

    protected function monthRange(string $ym): array
    {
        $anchor = Carbon::createFromFormat('Y-m', $ym);
        return [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()];
    }

    /**
     * Persentase perubahan vs periode sebelumnya. Null kalau tidak ada
     * data pembanding sama sekali (biar tidak menampilkan trend palsu).
     */
    protected function percentChange(float $current, float $previous): ?float
    {
        if ($previous == 0.0) {
            return null;
        }
        return round((($current - $previous) / $previous) * 100, 1);
    }

    public function getStatsProperty(): array
    {
        $thisMonthStart = now()->startOfMonth();
        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();
        $lastMonthEnd = now()->subMonthNoOverflow()->endOfMonth();

        $revenueThisMonth = (float) Order::where('status', '!=', 'cancelled')
            ->where('created_at', '>=', $thisMonthStart)->sum('total');
        $revenueLastMonth = (float) Order::where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$lastMonthStart, $lastMonthEnd])->sum('total');

        $ordersThisMonth = Order::where('created_at', '>=', $thisMonthStart)->count();
        $ordersLastMonth = Order::whereBetween('created_at', [$lastMonthStart, $lastMonthEnd])->count();

        $productsThisMonth = Product::where('created_at', '>=', $thisMonthStart)->count();
        $productsLastMonth = Product::whereBetween('created_at', [$lastMonthStart, $lastMonthEnd])->count();

        $customersThisMonth = User::where('role', 'customer')->where('created_at', '>=', $thisMonthStart)->count();
        $customersLastMonth = User::where('role', 'customer')->whereBetween('created_at', [$lastMonthStart, $lastMonthEnd])->count();

        return [
            'revenue_total' => (int) Order::where('status', '!=', 'cancelled')->sum('total'),
            'revenue_trend' => $this->percentChange($revenueThisMonth, $revenueLastMonth),
            'revenue_month' => (int) $revenueThisMonth,

            'orders_total' => Order::count(),
            'orders_trend' => $this->percentChange($ordersThisMonth, $ordersLastMonth),
            'orders_pending' => Order::where('status', 'processing')->count(),

            'products_total' => Product::count(),
            'products_trend' => $this->percentChange($productsThisMonth, $productsLastMonth),
            'products_month' => $productsThisMonth,

            'customers_total' => User::where('role', 'customer')->count(),
            'customers_trend' => $this->percentChange($customersThisMonth, $customersLastMonth),
            'unpaid_orders' => Order::where('payment_status', 'unpaid')->count(),
        ];
    }

    /**
     * Grafik garis: total pendapatan per hari-dalam-minggu (Senin..Minggu),
     * dijumlahkan dari semua order pada bulan yang dipilih di dropdown.
     *
     * Mengembalikan:
     *  - points    : data tiap hari (label, total, h = tinggi titik dalam %, peak)
     *  - line_path : path SVG garis (viewBox 0 0 100 100)
     *  - area_path : path SVG area gradient di bawah garis
     */
    public function getWeeklyChartProperty(): array
    {
        [$start, $end] = $this->monthRange($this->selectedMonth);

        $orders = Order::where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$start, $end])
            ->get(['total', 'created_at']);

        $labels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        $totals = array_fill(0, 7, 0);

        foreach ($orders as $order) {
            $idx = $order->created_at->dayOfWeekIso - 1; // 0=Senin .. 6=Minggu
            $totals[$idx] += $order->total;
        }

        $max = max($totals) ?: 1;
        $peakIndex = array_search($max, $totals);
        $count = count($labels);

        $points = [];
        $coords = [];
        foreach ($labels as $i => $label) {
            // Titik ditaruh di rentang 8%..92% tinggi grafik supaya titik
            // (termasuk hari tanpa penjualan) tidak menempel di tepi bawah.
            $h = 8 + ($totals[$i] / $max) * 84;
            $x = (($i + 0.5) / $count) * 100;
            $y = 100 - $h;

            $coords[] = number_format($x, 2, '.', '') . ',' . number_format($y, 2, '.', '');
            $points[] = [
                'label' => $label,
                'total' => $totals[$i],
                'h' => number_format($h, 2, '.', ''),
                'peak' => $i === $peakIndex && $totals[$i] > 0,
            ];
        }

        $firstX = number_format((0.5 / $count) * 100, 2, '.', '');
        $lastX = number_format((($count - 0.5) / $count) * 100, 2, '.', '');
        $linePath = 'M' . implode(' L', $coords);

        return [
            'points' => $points,
            'line_path' => $linePath,
            'area_path' => $linePath . ' L' . $lastX . ',100 L' . $firstX . ',100 Z',
        ];
    }

    public function getMiniStatsProperty(): array
    {
        [$start, $end] = $this->monthRange($this->selectedMonth);
        $prevAnchor = Carbon::createFromFormat('Y-m', $this->selectedMonth)->subMonthNoOverflow();
        $prevStart = $prevAnchor->copy()->startOfMonth();
        $prevEnd = $prevAnchor->copy()->endOfMonth();

        $revenue = (int) Order::where('status', '!=', 'cancelled')->whereBetween('created_at', [$start, $end])->sum('total');
        $prevRevenue = (int) Order::where('status', '!=', 'cancelled')->whereBetween('created_at', [$prevStart, $prevEnd])->sum('total');

        return [
            'revenue' => $revenue,
            'revenue_trend' => $this->percentChange($revenue, $prevRevenue),
        ];
    }

    /**
     * Target Bulanan: persentase tercapai dari target pcs terjual bulan ini.
     * $monthlyTargetPcs adalah angka target bisnis (lihat komentar di atas
     * class), bukan dihitung dari database — hanya "pcs terjual"-nya yang asli.
     */
    public function getMonthlyTargetProperty(): array
    {
        [$start, $end] = $this->monthRange($this->selectedMonth);

        $soldPcs = (int) OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', '!=', 'cancelled')
            ->whereBetween('orders.created_at', [$start, $end])
            ->sum('order_items.qty');

        $percent = $this->monthlyTargetPcs > 0
            ? min(100, (int) round(($soldPcs / $this->monthlyTargetPcs) * 100))
            : 0;

        return [
            'percent' => $percent,
            'sold_pcs' => $soldPcs,
            'daily_target' => $this->dailyTargetPcs,
            'monthly_target' => $this->monthlyTargetPcs,
        ];
    }

    public function getRecentOrdersProperty()
    {
        return Order::with('user.defaultAddress')
            ->orderByDesc('created_at')
            ->limit(4)
            ->get();
    }

    public function getTopProductsProperty()
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', '!=', 'cancelled')
            ->select(
                'order_items.product_id',
                'order_items.name',
                DB::raw('MIN(order_items.color) as color'),
                DB::raw('MIN(order_items.size) as size'),
                DB::raw('MIN(order_items.image) as image'),
                DB::raw('SUM(order_items.qty) as total_qty'),
                DB::raw('SUM(order_items.qty * order_items.price) as total_revenue')
            )
            ->groupBy('order_items.product_id', 'order_items.name')
            ->orderByDesc('total_qty')
            ->limit(4)
            ->get();
    }

    public function initials(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '?';
        }
        $parts = preg_split('/\s+/', $name);
        $first = mb_substr($parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
        return strtoupper($first . $last);
    }

    public function formatShort(int $value, int $decimals = 2): string
    {
        if ($value >= 1000000) {
            return 'Rp ' . number_format($value / 1000000, $decimals, ',', '.') . 'jt';
        }
        return 'Rp ' . number_format($value, 0, ',', '.');
    }
};
?>

<div class="admin-dashboard">
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-dashboard.page_title') }}</h1>
            <p>{{ __('admin-dashboard.subtitle', ['date' => now()->translatedFormat('j F Y')]) }}</p>
        </div>
    </div>

    {{-- STAT CARDS --}}
    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="top-row">
                <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M12 2v20"/><path d="M17 5.5c0-1.9-2.2-3.5-5-3.5s-5 1.6-5 3.5S9.2 9 12 9s5 1.6 5 3.5-2.2 3.5-5 3.5-5-1.6-5-3.5"/></svg></div>
                @if($this->stats['revenue_trend'] !== null)
                    <div class="trend {{ $this->stats['revenue_trend'] >= 0 ? 'up' : 'down' }}">{{ $this->stats['revenue_trend'] >= 0 ? '+' : '' }}{{ $this->stats['revenue_trend'] }}%</div>
                @endif
            </div>
            <div class="value">{{ $this->formatShort($this->stats['revenue_total']) }}</div>
            <div class="label">{{ __('admin-dashboard.stat_revenue') }}</div>
            <div class="sub-note">{{ $this->formatShort($this->stats['revenue_month']) }} bulan ini</div>
        </div>

        <div class="admin-stat-card">
            <div class="top-row">
                <div class="icon-box"><svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1.5"/><path d="M16 10h4l3 3v4h-7z"/><circle cx="6" cy="19" r="1.6"/><circle cx="18.5" cy="19" r="1.6"/></svg></div>
                @if($this->stats['orders_trend'] !== null)
                    <div class="trend {{ $this->stats['orders_trend'] >= 0 ? 'up' : 'down' }}">{{ $this->stats['orders_trend'] >= 0 ? '+' : '' }}{{ $this->stats['orders_trend'] }}%</div>
                @endif
            </div>
            <div class="value">{{ number_format($this->stats['orders_total'], 0, ',', '.') }}</div>
            <div class="label">{{ __('admin-dashboard.stat_orders') }}</div>
            <div class="sub-note">{{ __('admin-dashboard.orders_pending_note', ['count' => $this->stats['orders_pending']]) }}</div>
        </div>

        <div class="admin-stat-card">
            <div class="top-row">
                <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M20 7 12 3 4 7v10l8 4 8-4z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/></svg></div>
                @if($this->stats['products_trend'] !== null)
                    <div class="trend {{ $this->stats['products_trend'] >= 0 ? 'up' : 'down' }}">{{ $this->stats['products_trend'] >= 0 ? '+' : '' }}{{ $this->stats['products_trend'] }}%</div>
                @endif
            </div>
            <div class="value">{{ number_format($this->stats['products_total'], 0, ',', '.') }}</div>
            <div class="label">{{ __('admin-dashboard.stat_products') }}</div>
            <div class="sub-note">{{ $this->stats['products_month'] }} produk baru bulan ini</div>
        </div>

        <div class="admin-stat-card">
            <div class="top-row">
                <div class="icon-box"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/><circle cx="17.5" cy="8.5" r="2.6"/><path d="M15.5 13.2c2.7.5 4.9 2.9 4.9 6.8"/></svg></div>
                @if($this->stats['customers_trend'] !== null)
                    <div class="trend {{ $this->stats['customers_trend'] >= 0 ? 'up' : 'down' }}">{{ $this->stats['customers_trend'] >= 0 ? '+' : '' }}{{ $this->stats['customers_trend'] }}%</div>
                @endif
            </div>
            <div class="value">{{ number_format($this->stats['customers_total'], 0, ',', '.') }}</div>
            <div class="label">{{ __('admin-dashboard.stat_customers') }}</div>
            <div class="sub-note">{{ __('admin-dashboard.unpaid_note', ['count' => $this->stats['unpaid_orders']]) }}</div>
        </div>
    </div>

    {{-- ANALYTICS: LINE CHART + DONUT --}}
    @php $chart = $this->weeklyChart; @endphp
    <div class="admin-analytics-grid">
        <div class="admin-card">
            <div class="head-row">
                <h2>{{ __('admin-dashboard.sales_chart') }}</h2>
                <select class="admin-mini-select" wire:model.live="selectedMonth">
                    @foreach($this->monthOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="admin-mini-stats-row">
                <div class="admin-mini-stat">
                    <div class="dot-label"><span class="dot gold"></span>{{ __('admin-dashboard.revenue') }}</div>
                    <div class="val-row">
                        <b>{{ $this->formatShort($this->miniStats['revenue']) }}</b>
                        @if($this->miniStats['revenue_trend'] !== null)
                            <span class="chip {{ $this->miniStats['revenue_trend'] >= 0 ? 'up' : 'down' }}">{{ $this->miniStats['revenue_trend'] >= 0 ? '+' : '' }}{{ $this->miniStats['revenue_trend'] }}%</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="admin-line-chart" role="img" aria-label="{{ __('admin-dashboard.sales_chart') }}">
                <div class="admin-line-plot">
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none">
                        <defs>
                            <linearGradient id="lineAreaGradient" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#D4AF37" stop-opacity="0.28"/>
                                <stop offset="100%" stop-color="#D4AF37" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <path class="area-path" d="{{ $chart['area_path'] }}"/>
                        <path class="line-path" d="{{ $chart['line_path'] }}"/>
                    </svg>
                    <div class="admin-line-cols">
                        @foreach($chart['points'] as $point)
                            <div class="admin-line-col {{ $point['peak'] ? 'peak' : '' }}" style="--h:{{ $point['h'] }}%">
                                <div class="pt-value">{{ $this->formatShort((int) $point['total'], 1) }}</div>
                                <div class="pt"></div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="admin-line-day-labels">
                    @foreach($chart['points'] as $point)
                        <span>{{ $point['label'] }}</span>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="admin-card">
            <div class="head-row">
                <h2>{{ __('admin-dashboard.monthly_target') }}</h2>
            </div>
            <div class="admin-donut-outer">
                <div class="ring" style="background: conic-gradient(var(--gold) 0deg {{ $this->monthlyTarget['percent'] * 3.6 }}deg, var(--surface-2) {{ $this->monthlyTarget['percent'] * 3.6 }}deg 360deg);"></div>
                <div class="hole"><b>{{ $this->monthlyTarget['percent'] }}%</b><span>{{ __('admin-dashboard.achieved') }}</span></div>
            </div>
            <ul class="admin-target-legend">
                <li><span class="dot grey"></span><span class="lbl">{{ __('admin-dashboard.daily_target') }}</span><b>{{ number_format($this->monthlyTarget['daily_target'], 0, ',', '.') }} pcs</b></li>
                <li><span class="dot gold"></span><span class="lbl">{{ __('admin-dashboard.monthly_target_label') }}</span><b>{{ number_format($this->monthlyTarget['monthly_target'], 0, ',', '.') }} pcs</b></li>
                <li><span class="dot green"></span><span class="lbl">{{ __('admin-dashboard.sold_this_month') }}</span><b>{{ number_format($this->monthlyTarget['sold_pcs'], 0, ',', '.') }} pcs</b></li>
            </ul>
        </div>
    </div>

    {{-- MAIN GRID --}}
    <div class="admin-grid-layout">
        <div class="admin-card">
            <div class="head-row">
                <h2>{{ __('admin-dashboard.recent_orders') }}</h2>
                <a href="{{ route('admin.orders') }}" class="see-all">{{ __('admin-dashboard.see_all') }}</a>
            </div>
            <table class="admin-table" style="border:none;">
                <thead>
                    <tr>
                        <th>{{ __('admin-orders.col_order_id') }}</th>
                        <th>{{ __('admin-orders.col_customer') }}</th>
                        <th>{{ __('admin-orders.col_total') }}</th>
                        <th>{{ __('admin-orders.col_status') }}</th>
                        <th>{{ __('admin-orders.col_date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->recentOrders as $order)
                        <tr wire:key="recent-{{ $order->id }}">
                            <td class="admin-order-id">#{{ $order->order_number }}</td>
                            <td>
                                <div class="admin-cust-cell">
                                    <div class="avatar">{{ $this->initials($order->user->name ?? null) }}</div>
                                    <div>
                                        <div class="name">{{ $order->user->name ?? '-' }}</div>
                                        <div class="loc">{{ $order->user->defaultAddress->city ?? \Illuminate\Support\Str::limit($order->shipping_address, 24) }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>Rp {{ number_format($order->total, 0, ',', '.') }}</td>
                            <td><span class="admin-status-pill {{ $order->status }}">{{ __('admin-orders.status_' . $order->status) }}</span></td>
                            <td>{{ $order->created_at->format('j M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="admin-empty">{{ __('admin-orders.no_orders') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="admin-card">
            <div class="head-row">
                <h2>{{ __('admin-dashboard.top_products') }}</h2>
                <a href="{{ route('admin.products') }}" class="see-all">{{ __('admin-dashboard.see_all') }}</a>
            </div>

            @forelse($this->topProducts as $product)
                <div class="admin-product-row">
                    <div class="thumb">
                        @if($product->image)
                            <img src="{{ $product->image }}" alt="{{ $product->name }}">
                        @else
                            <svg viewBox="0 0 64 72" fill="none" stroke="var(--gold)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"><path d="M20 6 L8 16 L14 26 L20 22 L20 66 L44 66 L44 22 L50 26 L56 16 L44 6 L38 12 L26 12 Z"/></svg>
                        @endif
                    </div>
                    <div class="info">
                        <div class="name">{{ $product->name }}</div>
                        <div class="meta">{{ $product->color }} · {{ __('order-detail.size') }} {{ $product->size }}</div>
                    </div>
                    <div class="sales">
                        <div class="amt">{{ $this->formatShort((int) $product->total_revenue, 1) }}</div>
                        <div class="units">{{ __('admin-dashboard.units_sold', ['count' => number_format($product->total_qty, 0, ',', '.')]) }}</div>
                    </div>
                </div>
            @empty
                <div class="admin-empty">{{ __('admin-dashboard.no_sales_yet') }}</div>
            @endforelse
        </div>
    </div>
</div>