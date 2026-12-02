<?php

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Product;
use App\Models\Category;
use App\Concerns\TogglesWishlist;

new class extends Component {
    use WithPagination, TogglesWishlist;

    public ?string $slug = null;
    public string $search = '';
    public ?string $selectedCategory = null;
    public array $selectedSizes = [];
    public ?float $priceMin = null;
    public ?float $priceMax = null;

    public function mount(?string $slug = null): void
    {
        $this->slug = $slug;

        if ($slug) {
            $category = Category::where('slug', $slug)->first();
            if ($category) {
                $this->selectedCategory = (string) $category->id;
            }
        }
    }

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingSelectedSizes(): void { $this->resetPage(); }
    public function updatingPriceMin(): void { $this->resetPage(); }
    public function updatingPriceMax(): void { $this->resetPage(); }

    /**
     * Kategori single-select: klik kategori yang sama = balik ke "All Products".
     * Klik kategori lain = pindah langsung ke kategori itu (bukan digabung).
     */
    public function selectCategory(?string $categoryId): void
    {
        $this->selectedCategory = ($this->selectedCategory === $categoryId) ? null : $categoryId;
        $this->resetPage();
    }

    public function toggleSize(string $size): void
    {
        if (in_array($size, $this->selectedSizes)) {
            $this->selectedSizes = array_values(array_diff($this->selectedSizes, [$size]));
        } else {
            $this->selectedSizes[] = $size;
        }
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->selectedCategory = null;
        $this->selectedSizes = [];
        $this->priceMin = null;
        $this->priceMax = null;
        $this->resetPage();
    }

    public function getCategoriesProperty()
    {
        return Category::withCount('products')->orderBy('name')->get();
    }

    public function getPageTitleProperty(): string
    {
        if ($this->selectedCategory) {
            $category = $this->categories->firstWhere('id', (int) $this->selectedCategory);
            if ($category) {
                return $category->localized_name;
            }
        }
        return __('category.all_products');
    }

    public function getFilteredProductsProperty()
    {
        return Product::with('category')
            ->when($this->selectedCategory, fn($q) => $q->where('category_id', $this->selectedCategory))
            ->when(!empty($this->selectedSizes), function ($q) {
                $q->where(function ($qq) {
                    foreach ($this->selectedSizes as $size) {
                        $qq->orWhereJsonContains('sizes', $size);
                    }
                });
            })
            ->when($this->priceMin !== null && $this->priceMin !== '', fn($q) => $q->where('price', '>=', (float) $this->priceMin))
            ->when($this->priceMax !== null && $this->priceMax !== '', fn($q) => $q->where('price', '<=', (float) $this->priceMax))
            ->when(!empty($this->search), function ($q) {
                $keyword = '%' . $this->search . '%';
                $q->where(function ($qq) use ($keyword) {
                    $qq->where('name', 'like', $keyword)
                       ->orWhere('name_en', 'like', $keyword);
                });
            })
            ->orderByDesc('id')
            ->paginate(6);
    }
};
?>

<div class="wrap">

    <div class="page-title-block">
        <h1>{{ $this->pageTitle }}</h1>
        <div class="count">{{ $this->filteredProducts->total() }} {{ __('category.products_found') }}</div>
    </div>

    <div class="search-bar">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('category.search_placeholder') }}">
    </div>

    <div class="catalog-layout">

        {{-- SIDEBAR --}}
        <aside class="filters">
            <div class="filter-group">
                <h4>{{ __('category.product') }}</h4>
                @foreach($this->categories as $category)
                    <label class="filter-option">
                        <input type="radio" name="category-filter"
                               wire:click="selectCategory('{{ $category->id }}')"
                               @checked($selectedCategory === (string) $category->id)>
                        {{ $category->localized_name }}
                        <span class="num">{{ $category->products_count }}</span>
                    </label>
                @endforeach
            </div>

            <div class="filter-group">
                <h4>{{ __('category.size') }}</h4>
                <div class="size-chips">
                    @foreach(['S','M','L','XL'] as $size)
                        <div class="size-chip {{ in_array($size, $selectedSizes) ? 'active' : '' }}" wire:click="toggleSize('{{ $size }}')">
                            {{ $size }}
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="filter-group">
                <h4>{{ __('category.price_range') }}</h4>
                <div class="price-range">
                    <input type="number" wire:model.live.debounce.500ms="priceMin" placeholder="{{ __('category.min') }}">
                    <span>—</span>
                    <input type="number" wire:model.live.debounce.500ms="priceMax" placeholder="{{ __('category.max') }}">
                </div>
            </div>

            <button class="clear-filters" wire:click="clearFilters">{{ __('category.clear_all_filters') }}</button>
        </aside>

        {{-- PRODUCT GRID --}}
        <div>
            <div class="category-grid">
                @forelse($this->filteredProducts as $item)
                    <div class="product-card" wire:key="prod-{{ $item->id }}">
                        <div class="img-wrap">
                            @if($item->badge)
                                <span class="product-badge">{{ $item->badge }}</span>
                            @endif
                            <button
                                type="button"
                                wire:click.prevent="toggleWishlist('{{ $item->slug }}')"
                                class="product-fav {{ $this->isWishlisted($item->slug) ? 'active' : '' }}"
                                title="{{ __('category.add_to_wishlist') }}"
                            >
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M20.8 8.6c0-3.1-2.5-5.4-5.4-5.4-1.7 0-3.3.9-4.3 2.3-1-1.4-2.6-2.3-4.3-2.3-2.9 0-5.4 2.3-5.4 5.4 0 6 9.7 11.4 9.7 11.4s9.7-5.4 9.7-11.4z"/>
                                </svg>
                            </button>
                            @if($item->image_url)
                                <img src="{{ $item->image_url }}" alt="{{ $item->localized_name }}">
                            @endif
                        </div>
                        <div class="product-info">
                            <span class="cat-label">{{ $item->category->localized_name ?? '' }}</span>
                            <h4>{{ $item->localized_name }}</h4>
                            <div class="price">Rp {{ number_format($item->price, 0, ',', '.') }}</div>
                            <a href="{{ route('product.detail', $item->slug) }}" class="product-view-btn">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                {{ __('category.view_product') }}
                            </a>
                        </div>
                    </div>
                @empty
                    <div class="no-results">{{ __('category.no_results') }}</div>
                @endforelse
            </div>

            @if($this->filteredProducts->lastPage() > 1)
                <div class="pagination-row">
                    <button class="page-btn" wire:click="previousPage" @if($this->filteredProducts->currentPage() <= 1) disabled @endif>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 6l-6 6 6 6"/></svg>
                    </button>

                    @for($i = 1; $i <= $this->filteredProducts->lastPage(); $i++)
                        <button class="page-btn {{ $this->filteredProducts->currentPage() == $i ? 'active' : '' }}" wire:click="gotoPage({{ $i }})">
                            {{ $i }}
                        </button>
                    @endfor

                    <button class="page-btn" wire:click="nextPage" @if($this->filteredProducts->currentPage() >= $this->filteredProducts->lastPage()) disabled @endif>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                    </button>
                </div>
            @endif
        </div>

    </div>
</div>