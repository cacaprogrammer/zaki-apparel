<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use App\Models\Order;

new class extends Component {
    public bool $showLogoutModal = false;

    public string $name = '';
    public string $email = '';
    public string $avatarInitial = '';

    public string $activeTab = 'all';

    // [FIX] Order yang sedang diminta untuk dibatalkan (menunggu konfirmasi
    // di modal). Disimpan sebagai order_number, null berarti modal tertutup.
    public ?string $cancellingOrderNumber = null;
    public bool $isCancelling = false;

    // Tab di UI ('completed') dipetakan ke status asli di database ('delivered'),
    // karena skema `orders` cuma punya pending/processing/shipped/delivered/cancelled.
    protected array $tabToStatus = [
        'pending' => 'pending', // [FIX] tab baru untuk order yang belum dibayar
        'processing' => 'processing',
        'shipped' => 'shipped',
        'completed' => 'delivered',
        'cancelled' => 'cancelled',
    ];

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name ?? 'User';
        $this->email = $user->email ?? '';
        $this->avatarInitial = strtoupper(substr(trim($this->name), 0, 1)) ?: 'U';
    }

    /**
     * Jumlah notifikasi belum dibaca milik pengguna yang login (untuk lencana di sidebar).
     */
    public function getUnreadNotificationCountProperty(): int
    {
        return Auth::check() ? Auth::user()->unreadNotifications()->count() : 0;
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function getTabCountsProperty(): array
    {
        $counts = Order::where('user_id', Auth::id())
            ->selectRaw('status, count(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        return [
            'all' => (int) $counts->sum(),
            'pending' => (int) ($counts['pending'] ?? 0), // [FIX]
            'processing' => (int) ($counts['processing'] ?? 0),
            'shipped' => (int) ($counts['shipped'] ?? 0),
            'completed' => (int) ($counts['delivered'] ?? 0),
            'cancelled' => (int) ($counts['cancelled'] ?? 0),
        ];
    }

    public function getOrdersProperty()
    {
        return Order::with('items')
            ->where('user_id', Auth::id())
            ->when($this->activeTab !== 'all', fn($q) => $q->where('status', $this->tabToStatus[$this->activeTab]))
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Kunci badge/tab UI untuk status DB tertentu ('delivered' -> 'completed',
     * selain itu sama persis) — dipakai buat pilih class CSS & key lang yang benar.
     */
    public function badgeKey(string $dbStatus): string
    {
        return $dbStatus === 'delivered' ? 'completed' : $dbStatus;
    }

    // [FIX] Buka modal konfirmasi, bukan langsung membatalkan order.
    public function confirmCancel(string $orderNumber): void
    {
        $this->cancellingOrderNumber = $orderNumber;
    }

    public function closeCancelModal(): void
    {
        $this->cancellingOrderNumber = null;
    }

    /**
     * [FIX] Dipanggil setelah user menekan "Ya, Batalkan" di modal.
     * Dikunci di server: hanya order milik user ini sendiri, dan hanya
     * kalau statusnya masih 'processing' — sama seperti kondisi yang
     * dipakai untuk menampilkan tombol Batalkan di daftar order
     * ({{ $order->status === 'processing' }}), supaya order yang sudah
     * dikirim/selesai tidak bisa dibatalkan lewat request yang dipalsukan.
     */
    public function cancelOrder(): void
    {
        if (!$this->cancellingOrderNumber) {
            return;
        }

        $this->isCancelling = true;

        $order = Order::where('order_number', $this->cancellingOrderNumber)
            ->where('user_id', Auth::id())
            ->where('status', 'processing')
            ->first();

        if ($order) {
            $order->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);
        }

        $this->isCancelling = false;
        $this->cancellingOrderNumber = null;
    }
};
?>

<div class="profile-wrap">
    <div class="profile-layout">

        {{-- SIDEBAR (sama seperti Profile) --}}
        <div class="profile-sidebar">
            <div class="profile-sidebar-head">
                <div class="profile-avatar profile-avatar-initial">{{ $avatarInitial }}</div>
                <div>
                    <div class="name">{{ $name }}</div>
                    <div class="email">{{ $email }}</div>
                </div>
            </div>

            <div class="profile-nav">
                <a href="{{ route('profile') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 000 18z" fill="currentColor" stroke="none"/></svg>
                    {{ __('profile.personal_information') }}
                </a>
                <a href="{{ route('my-orders') }}" class="active">
                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v2M16 4v2"/></svg>
                    {{ __('profile.my_orders') }}
                </a>
                <a href="{{ route('address') }}">
                    <svg viewBox="0 0 24 24"><path d="M12 21s-7-6.5-7-11a7 7 0 0114 0c0 4.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    {{ __('profile.address') }}
                </a>
                <a href="{{ route('settings') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 01-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 010-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 014 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 010 4h-.09a1.7 1.7 0 00-1.55 1z"/></svg>
                    {{ __('profile.settings') }}
                </a>
                <a href="{{ route('chat') }}">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    {{ __('profile.chat') }}
                    <livewire:chat-unread />
                </a>
                <a href="{{ route('notifications') }}">
                    <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>
                    {{ __('profile.notifications') }}
                    @if($this->unreadNotificationCount > 0)
                        <span class="nav-badge-count">{{ $this->unreadNotificationCount }}</span>
                    @endif
                </a>

                <button type="button" class="logout" wire:click="$set('showLogoutModal', true)">
                    <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    {{ __('profile.logout') }}
                </button>
            </div>
        </div>

        @if($showLogoutModal)
            <div class="logout-modal-overlay">
                <div class="logout-modal-box">
                    <div class="logout-modal-icon">
                        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    </div>
                    <h3>{{ __('profile.logout_confirm_title') }}</h3>
                    <p>{{ __('profile.logout_confirm_desc') }}</p>
                    <div class="logout-modal-actions">
                        <button type="button" class="logout-cancel-btn" wire:click="$set('showLogoutModal', false)">{{ __('profile.cancel') }}</button>
                        <form method="POST" action="{{ route('logout') }}" style="flex:1;">
                            @csrf
                            <button type="submit" class="logout-confirm-btn" style="width:100%;">{{ __('profile.confirm_logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- [FIX] MODAL KONFIRMASI BATALKAN PESANAN — pola sama seperti modal
             logout di atas, supaya konsisten secara visual. --}}
        @if($cancellingOrderNumber)
            <div class="logout-modal-overlay" wire:click="closeCancelModal">
                <div class="logout-modal-box" wire:click.stop>
                    <div class="logout-modal-icon">
                        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/></svg>
                    </div>
                    <h3>{{ __('my-orders.cancel_confirm_title') }}</h3>
                    <p>{{ __('my-orders.cancel_confirm_desc', ['number' => $cancellingOrderNumber]) }}</p>
                    <div class="logout-modal-actions">
                        <button type="button" class="logout-cancel-btn" wire:click="closeCancelModal" wire:loading.attr="disabled" wire:target="cancelOrder">
                            {{ __('my-orders.cancel_confirm_dismiss') }}
                        </button>
                        <button type="button" class="logout-confirm-btn" style="width:100%;" wire:click="cancelOrder" wire:loading.attr="disabled" wire:target="cancelOrder">
                            <span wire:loading.remove wire:target="cancelOrder">{{ __('my-orders.cancel_confirm_submit') }}</span>
                            <span wire:loading wire:target="cancelOrder">{{ __('my-orders.cancelling') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        @endif

        {{-- MAIN --}}
        <div class="my-orders-main">
            <div class="my-orders-head">
                <h2>{{ __('my-orders.page_title') }}</h2>
                <div class="sub">{{ __('my-orders.subtitle') }}</div>
            </div>

            <div class="order-tabs">
                <button type="button" class="order-tab {{ $activeTab === 'all' ? 'active' : '' }}" wire:click="setTab('all')">
                    {{ __('my-orders.tab_all') }} ({{ $this->tabCounts['all'] }})
                </button>
                {{-- [FIX] tab baru untuk order pending --}}
                <button type="button" class="order-tab {{ $activeTab === 'pending' ? 'active' : '' }}" wire:click="setTab('pending')">
                    {{ __('my-orders.tab_pending') }} ({{ $this->tabCounts['pending'] }})
                </button>
                <button type="button" class="order-tab {{ $activeTab === 'processing' ? 'active' : '' }}" wire:click="setTab('processing')">
                    {{ __('my-orders.tab_processing') }} ({{ $this->tabCounts['processing'] }})
                </button>
                <button type="button" class="order-tab {{ $activeTab === 'shipped' ? 'active' : '' }}" wire:click="setTab('shipped')">
                    {{ __('my-orders.tab_shipped') }} ({{ $this->tabCounts['shipped'] }})
                </button>
                <button type="button" class="order-tab {{ $activeTab === 'completed' ? 'active' : '' }}" wire:click="setTab('completed')">
                    {{ __('my-orders.tab_completed') }} ({{ $this->tabCounts['completed'] }})
                </button>
                <button type="button" class="order-tab {{ $activeTab === 'cancelled' ? 'active' : '' }}" wire:click="setTab('cancelled')">
                    {{ __('my-orders.tab_cancelled') }} ({{ $this->tabCounts['cancelled'] }})
                </button>
            </div>

            <div class="order-list">
                @forelse($this->orders as $order)
                    @php
                        $badgeKey = $this->badgeKey($order->status);
                        $thumbs = $order->items->take(3);
                        $moreCount = max(0, $order->items->count() - 3);
                    @endphp
                    <div class="order-box" wire:key="order-{{ $order->id }}">
                        <div class="order-box-header">
                            <div class="order-box-header-left">
                                <div class="order-id">
                                    {{ __('my-orders.order') }}
                                    <span class="val">#{{ $order->order_number }}</span>
                                </div>
                                <div class="placed-on">
                                    {{ __('my-orders.placed_on') }}
                                    <span class="val">{{ $order->created_at->format('j M Y') }}</span>
                                </div>
                            </div>
                            <span class="status-badge {{ $badgeKey }}">{{ __('my-orders.status_' . $badgeKey) }}</span>
                        </div>

                        <div class="order-box-body">
                            <div class="order-thumbs">
                                @foreach($thumbs as $item)
                                    <div class="order-thumb">
                                        <img src="{{ $item->image }}" alt="{{ $item->name }}">
                                    </div>
                                @endforeach
                                @if($moreCount > 0)
                                    <div class="order-thumb more-count">+{{ $moreCount }}</div>
                                @endif
                            </div>

                            <div class="order-box-footer">
                                <div class="summary">
                                    {{ $order->items->count() }} {{ $order->items->count() > 1 ? __('my-orders.items') : __('my-orders.item') }}
                                    · {{ $order->status === 'pending' ? __('my-orders.total_due') : __('my-orders.total_paid') }}
                                    {{-- [FIX] label total mengikuti status bayar --}}
                                    <span class="amount">Rp {{ number_format($order->total, 0, ',', '.') }}</span>
                                </div>
                                <div class="order-actions">
                                    @if($order->status === 'processing')
                                        {{-- [FIX] buka modal konfirmasi, bukan langsung membatalkan --}}
                                        <button type="button" class="btn-outline-danger" wire:click="confirmCancel('{{ $order->order_number }}')">
                                            {{ __('my-orders.cancel_order') }}
                                        </button>
                                    @elseif(in_array($order->status, ['shipped', 'delivered']))
                                        <button type="button" class="btn-outline">{{ __('my-orders.buy_again') }}</button>
                                    @endif
                                    <a href="{{ route('order.detail', $order->order_number) }}" class="btn-solid">{{ __('my-orders.view_order') }}</a>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="orders-empty">{{ __('my-orders.no_orders') }}</div>
                @endforelse
            </div>
        </div>

    </div>
</div>