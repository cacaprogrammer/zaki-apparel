<?php

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\User;
use Carbon\Carbon;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $filterStatus = 'all';
    public string $sortBy = 'newest';

    // Pelanggan dianggap "Aktif" kalau pernah checkout dalam N hari terakhir.
    // Ubah angka ini kalau mau definisi berbeda.
    protected int $activeDays = 90;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatingSortBy(): void
    {
        $this->resetPage();
    }

    protected function baseQuery()
    {
        return User::where('role', 'customer')
            ->withCount(['orders as orders_count' => fn($q) => $q->where('status', '!=', 'cancelled')])
            ->withSum(['orders as total_spend' => fn($q) => $q->where('status', '!=', 'cancelled')], 'total')
            ->withMax('orders as last_order_at', 'created_at')
            ->with('defaultAddress');
    }

    public function getStatsProperty(): array
    {
        $activeSince = Carbon::now()->subDays($this->activeDays);

        return [
            'total' => User::where('role', 'customer')->count(),
            'new_30d' => User::where('role', 'customer')->where('created_at', '>=', Carbon::now()->subDays(30))->count(),
            'active' => User::where('role', 'customer')
                ->whereHas('orders', fn($q) => $q->where('status', '!=', 'cancelled')->where('created_at', '>=', $activeSince))
                ->count(),
            'avg_spend' => (int) round(\App\Models\Order::where('status', '!=', 'cancelled')->avg('total') ?? 0),
        ];
    }

    public function getStatusCountsProperty(): array
    {
        $activeSince = Carbon::now()->subDays($this->activeDays);

        $activeCount = User::where('role', 'customer')
            ->whereHas('orders', fn($q) => $q->where('status', '!=', 'cancelled')->where('created_at', '>=', $activeSince))
            ->count();

        $total = User::where('role', 'customer')->count();

        return [
            'all' => $total,
            'active' => $activeCount,
            'inactive' => $total - $activeCount,
        ];
    }

    public function getCustomersProperty()
    {
        $activeSince = Carbon::now()->subDays($this->activeDays);

        $query = $this->baseQuery()
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)->orWhere('email', 'like', $term);
                });
            })
            ->when($this->filterStatus === 'active', fn($q) => $q->whereHas(
                'orders',
                fn($o) => $o->where('status', '!=', 'cancelled')->where('created_at', '>=', $activeSince)
            ))
            ->when($this->filterStatus === 'inactive', fn($q) => $q->whereDoesntHave(
                'orders',
                fn($o) => $o->where('status', '!=', 'cancelled')->where('created_at', '>=', $activeSince)
            ));

        match ($this->sortBy) {
            'highest_spend' => $query->orderByDesc('total_spend'),
            'most_orders' => $query->orderByDesc('orders_count'),
            'name_az' => $query->orderBy('name'),
            default => $query->orderByDesc('created_at'),
        };

        return $query->paginate(8);
    }

    public function isActive(?string $lastOrderAt): bool
    {
        if (!$lastOrderAt) {
            return false;
        }
        return Carbon::parse($lastOrderAt)->greaterThanOrEqualTo(Carbon::now()->subDays($this->activeDays));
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
};
?>

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-customers.page_title') }}</h1>
            <p>{{ __('admin-customers.subtitle', ['total' => $this->stats['total'], 'new' => $this->stats['new_30d']]) }}</p>
        </div>
    </div>

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/><circle cx="17.5" cy="8.5" r="2.6"/><path d="M15.5 13.2c2.7.5 4.9 2.9 4.9 6.8"/></svg></div>
            <div><div class="value">{{ number_format($this->stats['total'], 0, ',', '.') }}</div><div class="label">{{ __('admin-customers.stat_total') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M16 11h6"/></svg></div>
            <div><div class="value">{{ number_format($this->stats['new_30d'], 0, ',', '.') }}</div><div class="label">{{ __('admin-customers.stat_new_30d') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg></div>
            <div><div class="value">{{ number_format($this->stats['active'], 0, ',', '.') }}</div><div class="label">{{ __('admin-customers.stat_active') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
            <div><div class="value">Rp {{ number_format($this->stats['avg_spend'], 0, ',', '.') }}</div><div class="label">{{ __('admin-customers.stat_avg_spend') }}</div></div>
        </div>
    </div>

    <div class="admin-filter-row">
        <div class="admin-filter-left">
            <select class="admin-mini-select" wire:model.live="filterStatus">
                <option value="all">{{ __('admin-customers.all_status') }} ({{ $this->statusCounts['all'] }})</option>
                <option value="active">{{ __('admin-customers.status_active') }} ({{ $this->statusCounts['active'] }})</option>
                <option value="inactive">{{ __('admin-customers.status_inactive') }} ({{ $this->statusCounts['inactive'] }})</option>
            </select>
            <select class="admin-mini-select" wire:model.live="sortBy">
                <option value="newest">{{ __('admin-customers.sort_newest') }}</option>
                <option value="highest_spend">{{ __('admin-customers.sort_highest_spend') }}</option>
                <option value="most_orders">{{ __('admin-customers.sort_most_orders') }}</option>
                <option value="name_az">{{ __('admin-customers.sort_name_az') }}</option>
            </select>
        </div>
        <div class="admin-search-box" style="width:280px;">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('admin-customers.search_placeholder') }}">
        </div>
    </div>

    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>{{ __('admin-customers.col_customer') }}</th>
                    <th>{{ __('admin-customers.col_location') }}</th>
                    <th>{{ __('admin-customers.col_orders') }}</th>
                    <th>{{ __('admin-customers.col_total_spend') }}</th>
                    <th>{{ __('admin-customers.col_status') }}</th>
                    <th>{{ __('admin-customers.col_joined') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->customers as $customer)
                    @php $active = $this->isActive($customer->last_order_at); @endphp
                    <tr wire:key="cust-{{ $customer->id }}">
                        <td>
                            <div class="admin-cust-cell">
                                <div class="avatar">{{ $this->initials($customer->name) }}</div>
                                <div>
                                    <div class="name">{{ $customer->name }}</div>
                                    <div class="loc">{{ $customer->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td>{{ $customer->defaultAddress->city ?? '-' }}</td>
                        <td>{{ trans_choice('admin-customers.orders_count', $customer->orders_count, ['count' => $customer->orders_count]) }}</td>
                        <td class="admin-order-id">Rp {{ number_format($customer->total_spend ?? 0, 0, ',', '.') }}</td>
                        <td>
                            <span class="admin-status-pill {{ $active ? 'active' : 'inactive' }}">
                                {{ $active ? __('admin-customers.status_active') : __('admin-customers.status_inactive') }}
                            </span>
                        </td>
                        <td>{{ $customer->created_at->translatedFormat('M Y') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="admin-empty">{{ __('admin-customers.no_customers') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($this->customers->hasPages())
            <div class="admin-pagination">
                <div class="info">{{ __('admin-customers.pagination_info', ['from' => $this->customers->firstItem(), 'to' => $this->customers->lastItem(), 'total' => $this->customers->total()]) }}</div>
                {{ $this->customers->links('vendor.pagination.admin') }}
            </div>
        @endif
    </div>
</div>