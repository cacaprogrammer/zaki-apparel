<?php

use Livewire\Component;
use App\Models\Product;
use App\Concerns\TogglesWishlist;

new class extends Component {
    use TogglesWishlist;

    public function getProductsProperty()
    {
        // 1) Produk yang sudah punya ulasan (yang tampil), diurutkan dari jumlah
        //    ulasan terbanyak, lalu rata-rata rating tertinggi. Maksimal 4.
        $reviewed = Product::with('category')
            ->whereHas('reviews', fn ($q) => $q->where('is_visible', true))
            ->withCount(['reviews as reviews_total' => fn ($q) => $q->where('is_visible', true)])
            ->withAvg(['reviews as reviews_avg' => fn ($q) => $q->where('is_visible', true)], 'rating')
            ->orderByDesc('reviews_total')
            ->orderByDesc('reviews_avg')
            ->take(4)
            ->get();

        $remaining = 4 - $reviewed->count();

        if ($remaining <= 0) {
            return $reviewed;
        }

        // 2) Sisa slot diisi dengan aturan lama: produk berbadge "Best Seller".
        $fallback = Product::with('category')
            ->where('badge', 'Best Seller')
            ->whereNotIn('id', $reviewed->pluck('id'))
            ->take($remaining)
            ->get();

        return $reviewed->concat($fallback)->values();
    }
};
?>

<section class="bestseller-section" id="best-seller">
    <div class="bestseller-inner">
        <div class="bestseller-eyebrow">{{ __('landing.bestseller_eyebrow') }}</div>
        <h2 class="bestseller-heading">{{ __('landing.bestseller_heading') }}</h2>

        <div class="product-grid">
            @foreach ($this->products as $product)
                <div class="product-card">
                    <div class="img-wrap">
                        @if ($product->image_url)
                            <img src="{{ $product->image_url }}" alt="{{ $product->localized_name }}">
                        @endif
                        <button
                            type="button"
                            wire:click.prevent="toggleWishlist('{{ $product->slug }}')"
                            class="product-fav {{ $this->isWishlisted($product->slug) ? 'active' : '' }}"
                        >
                            <svg viewBox="0 0 24 24"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>
                        </button>
                    </div>
                    <div class="product-info">
                        <div class="cat-label">{{ $product->category->localized_name ?? '' }}</div>
                        <h4>{{ $product->localized_name }}</h4>
                        <div class="price">Rp {{ number_format($product->price, 0, ',', '.') }}</div>
                        <a href="{{ route('product.detail', ['slug' => $product->slug]) }}" class="product-view-btn">
                            <svg viewBox="0 0 24 24"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
                            {{ __('landing.view_product') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <a href="{{ route('category') }}" class="view-all-btn">{{ __('landing.view_all_product') }}</a>
    </div>
</section>