<?php

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Order;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $filterStatus = 'all';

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

    /**
     * Jumlah order per status, dipakai buat label di dropdown filter
     * (misal "Shipped (96)"), sama seperti pola stats di Manage Products.
     */
    public function getStatusCountsProperty(): array
    {
        return [
            'all' => Order::count(),
            'processing' => Order::where('status', 'processing')->count(),
            'shipped' => Order::where('status', 'shipped')->count(),
            'delivered' => Order::where('status', 'delivered')->count(),
            'cancelled' => Order::where('status', 'cancelled')->count(),
        ];
    }

    public function getOrdersProperty()
    {
        return Order::with(['user', 'items'])
            ->when($this->filterStatus !== 'all', fn($q) => $q->where('status', $this->filterStatus))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('order_number', 'like', $term)
                        ->orWhereHas('user', fn($u) => $u->where('name', 'like', $term));
                });
            })
            ->orderByDesc('id')
            ->paginate(8);
    }

    /**
     * Inisial 2 huruf dari nama, buat avatar bulat di tabel (mis. "Siti Rahayu" -> "SR").
     */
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

    public function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'card' => __('order-detail.credit_debit_card'),
            'bank_transfer' => __('order-detail.bank_transfer'),
            'qris' => __('order-detail.qris'),
            'gopay' => __('order-detail.gopay'),
            'ovo' => __('order-detail.ovo'),
            'shopeepay' => __('order-detail.shopeepay'),
            default => $method ?? '-',
        };
    }
};
?>

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-orders.page_title') }}</h1>
            <p>{{ __('admin-orders.subtitle', ['total' => $this->statusCounts['all'], 'processing' => $this->statusCounts['processing']]) }}</p>
        </div>
    </div>

    <div class="admin-filter-row">
        <div class="admin-filter-left">
            <select class="admin-mini-select" wire:model.live="filterStatus">
                <option value="all">{{ __('admin-orders.all_status') }} ({{ $this->statusCounts['all'] }})</option>
                <option value="processing">{{ __('admin-orders.status_processing') }} ({{ $this->statusCounts['processing'] }})</option>
                <option value="shipped">{{ __('admin-orders.status_shipped') }} ({{ $this->statusCounts['shipped'] }})</option>
                <option value="delivered">{{ __('admin-orders.status_delivered') }} ({{ $this->statusCounts['delivered'] }})</option>
                <option value="cancelled">{{ __('admin-orders.status_cancelled') }} ({{ $this->statusCounts['cancelled'] }})</option>
            </select>
        </div>
        <div class="admin-search-box" style="width:280px;">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('admin-orders.search_placeholder') }}">
        </div>
    </div>

    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>{{ __('admin-orders.col_order_id') }}</th>
                    <th>{{ __('admin-orders.col_customer') }}</th>
                    <th>{{ __('admin-orders.col_product') }}</th>
                    <th>{{ __('admin-orders.col_payment') }}</th>
                    <th>{{ __('admin-orders.col_total') }}</th>
                    <th>{{ __('admin-orders.col_status') }}</th>
                    <th>{{ __('admin-orders.col_date') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($this->orders as $order)
                    <tr wire:key="order-{{ $order->id }}">
                        <td class="admin-order-id">#{{ $order->order_number }}</td>
                        <td>
                            <div class="admin-cust-cell">
                                <div class="avatar">{{ $this->initials($order->user->name ?? null) }}</div>
                                <div>
                                    <div class="name">{{ $order->user->name ?? '-' }}</div>
                                    <div class="loc">{{ \Illuminate\Support\Str::limit($order->shipping_address, 28) }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="admin-item-count">
                            {{ trans_choice('admin-orders.items_count', $order->items->count(), ['count' => $order->items->count()]) }}
                        </td>
                        <td class="admin-pay-cell">
                            <div class="method">{{ $this->paymentMethodLabel($order->payment_method) }}</div>
                            <div class="{{ $order->payment_status === 'paid' ? 'paid' : 'unpaid' }}">
                                {{ $order->payment_status === 'paid' ? __('admin-orders.paid') : __('admin-orders.unpaid') }}
                            </div>
                        </td>
                        <td>Rp {{ number_format($order->total, 0, ',', '.') }}</td>
                        <td>
                            <span class="admin-status-pill {{ $order->status }}">
                                {{ __('admin-orders.status_' . $order->status) }}
                            </span>
                        </td>
                        <td>{{ $order->created_at->format('j M Y') }}</td>
                        <td>
                            <a class="admin-row-action" href="{{ route('admin.orders.show', $order->order_number) }}" title="{{ __('admin-orders.view_details') }}">
                                <svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="admin-empty">{{ __('admin-orders.no_orders') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($this->orders->hasPages())
            <div class="admin-pagination">
                <div class="info">{{ __('admin-orders.pagination_info', ['from' => $this->orders->firstItem(), 'to' => $this->orders->lastItem(), 'total' => $this->orders->total()]) }}</div>
                {{ $this->orders->links('vendor.pagination.admin') }}
            </div>
        @endif
    </div>
</div>