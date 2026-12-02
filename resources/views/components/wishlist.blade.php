<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use App\Models\Product;
use App\Concerns\TogglesWishlist;

new class extends Component {
    use TogglesWishlist;

    public bool $showLogoutModal = false;

    public string $name = '';
    public string $email = '';
    public string $avatarInitial = '';

    public function mount(): void
    {
        $user = Auth::user();

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->avatarInitial = mb_strtoupper(mb_substr(trim($this->name), 0, 1)) ?: 'U';
    }

    public function getWishlistItemsProperty()
    {
        return Product::with('category')
            ->whereIn('slug', session('wishlist', []))
            ->get();
    }

    public function getSuggestedItemsProperty()
    {
        return Product::with('category')
            ->whereNotIn('slug', session('wishlist', []))
            ->inRandomOrder()
            ->take(3)
            ->get();
    }

    /**
     * Pindahkan semua item wishlist ke keranjang, kosongkan wishlist,
     * lalu arahkan pembeli ke halaman keranjang.
     */
    public function addAllToCart()
    {
        $items = $this->wishlistItems;

        if ($items->isEmpty()) {
            return;
        }

        $cart = session('cart', []);

        foreach ($items as $item) {
            // Kalau produk yang sama (tanpa warna/ukuran) sudah ada di keranjang, cukup tambah jumlahnya.
            $existingKey = null;

            foreach ($cart as $key => $line) {
                if (($line['slug'] ?? null) === $item->slug
                    && ($line['color'] ?? '-') === '-'
                    && ($line['size'] ?? '-') === '-') {
                    $existingKey = $key;
                    break;
                }
            }

            if ($existingKey !== null) {
                $cart[$existingKey]['qty'] = ((int) ($cart[$existingKey]['qty'] ?? 1)) + 1;
                continue;
            }

            $cart[] = [
                'id' => uniqid(),
                'slug' => $item->slug,
                'name' => $item->name,
                'color' => '-',
                'size' => '-',
                'qty' => 1,
                'price' => $item->price,
                'image' => $item->image_url,
            ];
        }

        session(['cart' => $cart]);

        // Wishlist dikosongkan karena semua itemnya sudah pindah ke keranjang.
        session()->forget('wishlist');

        $this->dispatch('cart-updated', count: count($cart));

        return $this->redirect(route('cart'));
    }

    public function getEstimatedTotalProperty(): int
    {
        return (int) $this->wishlistItems->sum('price');
    }
};
?>

<div class="profile-wrap">
    <div class="profile-layout">

        {{-- SIDEBAR (sama seperti halaman Profile) --}}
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
                <a href="{{ route('my-orders') }}">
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
                <a href="{{ route('wishlist') }}" class="active">
                    <svg viewBox="0 0 24 24"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
                    {{ __('profile.wishlist') }}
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

        {{-- MAIN --}}
        <div class="wishlist-main">

            <div class="page-title-block">
                <div>
                    <h1>{{ __('wishlist.title') }}</h1>
                    <div class="count">{{ $this->wishlistItems->count() }} {{ __('wishlist.items_saved') }}</div>
                </div>
            </div>

            <div class="action-bar">
                <div class="left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20.8 8.6c0-3.1-2.5-5.4-5.4-5.4-1.7 0-3.3.9-4.3 2.3-1-1.4-2.6-2.3-4.3-2.3-2.9 0-5.4 2.3-5.4 5.4 0 6 9.7 11.4 9.7 11.4s9.7-5.4 9.7-11.4z"/></svg>
                    <span>{{ __('wishlist.estimated_total') }} <b>Rp {{ number_format($this->estimatedTotal, 0, ',', '.') }}</b></span>
                </div>
                <div class="right">
                    <button type="button" class="btn-solid" wire:click="addAllToCart" wire:loading.attr="disabled" wire:target="addAllToCart">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6L4.5 3H2"/></svg>
                        {{ __('wishlist.add_all') }}
                    </button>
                </div>
            </div>

            <div class="wishlist-section">

                @if($this->wishlistItems->count() > 0)
                    <div class="wishlist-grid">
                        @foreach($this->wishlistItems as $item)
                            <div class="product-card" wire:key="wish-{{ $item->id }}">
                                <div class="img-wrap">
                                    @if($item->badge)
                                        <span class="product-badge">{{ $item->badge }}</span>
                                    @endif
                                    <button
                                        type="button"
                                        class="product-fav active"
                                        wire:click="toggleWishlist('{{ $item->slug }}')"
                                        title="{{ __('wishlist.remove') }}"
                                    >
                                        <svg viewBox="0 0 24 24" fill="currentColor" stroke="none">
                                            <path d="M12 21s-6.7-4.35-9.3-8.1C.8 9.7 2 6 5.4 5 7.6 4.3 9.8 5.2 12 7.4 14.2 5.2 16.4 4.3 18.6 5c3.4 1 4.6 4.7 2.7 7.9C18.7 16.65 12 21 12 21z"/>
                                        </svg>
                                    </button>
                                    @if($item->image_url)
                                        <img src="{{ $item->image_url }}" alt="{{ $item->name }}">
                                    @endif
                                </div>
                                <div class="product-info">
                                    <span class="cat-label">{{ $item->category->name ?? '' }}</span>
                                    <h4>{{ $item->name }}</h4>
                                    <div class="price">Rp {{ number_format($item->price, 0, ',', '.') }}</div>
                                    <a href="/product/{{ $item->slug }}" class="product-view-btn">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
                                        {{ __('wishlist.view_product') }}
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="empty-wishlist {{ $this->wishlistItems->count() === 0 ? 'show' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M20.8 8.6c0-3.1-2.5-5.4-5.4-5.4-1.7 0-3.3.9-4.3 2.3-1-1.4-2.6-2.3-4.3-2.3-2.9 0-5.4 2.3-5.4 5.4 0 6 9.7 11.4 9.7 11.4s9.7-5.4 9.7-11.4z"/></svg>
                    <h3>{{ __('wishlist.empty_title') }}</h3>
                    <p>{{ __('wishlist.empty_desc') }}</p>
                    <a href="/category" class="btn-solid">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                        {{ __('wishlist.start_browsing') }}
                    </a>
                </div>
            </div>

            <div class="also-like">
                <div class="also-like-head">
                    <h2>{{ __('wishlist.you_might_also_like') }}</h2>
                    <a href="/category">
                        {{ __('wishlist.view_all') }}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                    </a>
                </div>
                <div class="product-grid">
                    @foreach($this->suggestedItems as $item)
                        <div class="product-card" wire:key="suggest-{{ $item->id }}">
                            <div class="img-wrap">
                                @if($item->badge)
                                    <span class="product-badge">{{ $item->badge }}</span>
                                @endif
                                <button
                                    type="button"
                                    wire:click="toggleWishlist('{{ $item->slug }}')"
                                    class="product-fav {{ $this->isWishlisted($item->slug) ? 'active' : '' }}"
                                    title="{{ __('wishlist.add_to_wishlist') }}"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M20.8 8.6c0-3.1-2.5-5.4-5.4-5.4-1.7 0-3.3.9-4.3 2.3-1-1.4-2.6-2.3-4.3-2.3-2.9 0-5.4 2.3-5.4 5.4 0 6 9.7 11.4 9.7 11.4s9.7-5.4 9.7-11.4z"/>
                                    </svg>
                                </button>
                                @if($item->image_url)
                                    <img src="{{ $item->image_url }}" alt="{{ $item->name }}">
                                @endif
                            </div>
                            <div class="product-info">
                                <span class="cat-label">{{ $item->category->name ?? '' }}</span>
                                <h4>{{ $item->name }}</h4>
                                <div class="price">Rp {{ number_format($item->price, 0, ',', '.') }}</div>
                                <a href="/product/{{ $item->slug }}" class="product-view-btn">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
                                    {{ __('wishlist.view_product') }}
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

        </div>

    </div>
</div>