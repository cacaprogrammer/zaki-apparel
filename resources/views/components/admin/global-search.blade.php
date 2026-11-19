<?php

use Livewire\Component;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;

new class extends Component {
    public string $query = '';

    /**
     * Hasil pencarian dikelompokkan: pesanan, produk, pelanggan.
     * Minimal 2 karakter supaya tidak menembak database di setiap ketikan pertama.
     */
    public function getResultsProperty(): array
    {
        $q = trim($this->query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $like = '%' . addcslashes($q, '%_\\') . '%';

        $orders = Order::with('user')
            ->where(function ($w) use ($like) {
                $w->where('order_number', 'like', $like)
                  ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
            })
            ->orderByDesc('created_at')
            ->limit(4)
            ->get()
            ->map(fn ($o) => [
                'title' => '#' . $o->order_number,
                'subtitle' => ($o->user->name ?? '-') . ' · Rp ' . number_format($o->total, 0, ',', '.'),
                'url' => route('admin.orders.show', $o->order_number),
            ])->all();

        $products = Product::where('name', 'like', $like)
            ->orderBy('name')
            ->limit(4)
            ->get()
            ->map(fn ($p) => [
                'title' => $p->name,
                'subtitle' => 'Rp ' . number_format($p->price ?? 0, 0, ',', '.'),
                'url' => route('admin.products'),
            ])->all();

        $customers = User::where('role', 'customer')
            ->where(function ($w) use ($like) {
                $w->where('name', 'like', $like)->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(4)
            ->get()
            ->map(fn ($u) => [
                'title' => $u->name,
                'subtitle' => Str::limit($u->email, 32),
                'url' => route('admin.customers'),
            ])->all();

        return array_filter([
            'orders' => $orders,
            'products' => $products,
            'customers' => $customers,
        ]);
    }

    public function clear(): void
    {
        $this->query = '';
    }
};
?>

<div class="admin-search-wrap" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <div class="admin-search-box">
        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
        <input
            type="text"
            wire:model.live.debounce.300ms="query"
            @focus="open = true"
            @input="open = true"
            placeholder="{{ __('admin-layout.search_placeholder') }}"
            autocomplete="off"
        >
    </div>

    @if(mb_strlen(trim($query)) >= 2)
        @php $results = $this->results; @endphp
        <div class="admin-search-dropdown" x-show="open">
            @forelse($results as $group => $items)
                <div class="admin-search-group">
                    <div class="admin-search-group-label">
                        {{ ['orders' => 'Pesanan', 'products' => 'Produk', 'customers' => 'Pelanggan'][$group] }}
                    </div>
                    @foreach($items as $item)
                        <a href="{{ $item['url'] }}" class="admin-search-item" wire:key="search-{{ $group }}-{{ $loop->index }}">
                            <div class="icon-box">
                                @if($group === 'orders')
                                    <svg viewBox="0 0 24 24" width="15" height="15"><rect x="1" y="7" width="15" height="10" rx="1.5"/><path d="M16 10h4l3 3v4h-7z"/><circle cx="6" cy="19" r="1.6"/><circle cx="18.5" cy="19" r="1.6"/></svg>
                                @elseif($group === 'products')
                                    <svg viewBox="0 0 24 24" width="15" height="15"><path d="M20 7 12 3 4 7v10l8 4 8-4z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/></svg>
                                @else
                                    <svg viewBox="0 0 24 24" width="15" height="15"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/><circle cx="17.5" cy="8.5" r="2.6"/><path d="M15.5 13.2c2.7.5 4.9 2.9 4.9 6.8"/></svg>
                                @endif
                            </div>
                            <div class="txt">
                                <div class="title">{{ $item['title'] }}</div>
                                <div class="sub">{{ $item['subtitle'] }}</div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @empty
                <div class="admin-search-empty">Tidak ada hasil untuk "{{ $query }}"</div>
            @endforelse
        </div>
    @endif
</div>