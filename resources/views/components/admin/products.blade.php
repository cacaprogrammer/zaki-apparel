<?php

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\Product;
use App\Models\Category;
use Illuminate\Support\Str;

new class extends Component {
    use WithPagination, WithFileUploads;

    public string $activeTab = 'products';
    public string $filterCategory = 'all';
    public string $filterStock = 'all';

    // ---- Product modal ----
    public bool $showProductModal = false;
    public ?int $editingProductId = null;
    public string $productName = '';
    public string $productNameEn = '';
    public string $productCategoryId = '';
    public string $productPrice = '';
    public string $productStock = '';
    public string $productDescription = '';
    public string $productDescriptionEn = '';

    // Gambar: bisa lebih dari satu. $newImages = file yang baru diupload (belum disimpan),
    // $existingImages = path gambar yang sudah tersimpan di storage (bisa dihapus satu-satu).
    public array $newImages = [];
    public array $existingImages = [];

    // Warna: list of ['label' => ..., 'image' => ...]  (hanya teks nama warna, tanpa kotak warna/hex)
    public array $productColors = [];

    // Ukuran: list string bebas, misal ['S','M','L','XL']
    public array $productSizes = [];

    // ---- Category modal ----
    public bool $showCategoryModal = false;
    public ?int $editingCategoryId = null;
    public string $categoryName = '';
    public string $categoryNameEn = '';
    public string $categoryDescription = '';
    public string $categoryDescriptionEn = '';

    // ---- Delete confirm ----
    public bool $showDeleteConfirm = false;
    public ?int $deleteProductId = null;
    public ?int $deleteCategoryId = null;
    public ?string $deleteError = null;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function updatingFilterCategory(): void { $this->resetPage(); }
    public function updatingFilterStock(): void { $this->resetPage(); }

    public function getStatsProperty(): array
    {
        return [
            'total' => Product::count(),
            'active' => Product::where('stock', '>', 0)->count(),
            'low_stock' => Product::where('stock', '<', 10)->count(),
            'categories' => Category::count(),
        ];
    }

    public function getCategoriesListProperty()
    {
        return Category::withCount('products')->orderBy('name')->get();
    }

    public function getProductsProperty()
    {
        return Product::with('category')
            ->when($this->filterCategory !== 'all', fn($q) => $q->where('category_id', $this->filterCategory))
            ->when($this->filterStock === 'low', fn($q) => $q->where('stock', '<', 10))
            ->orderByDesc('id')
            ->paginate(10);
    }

    // ---- PRODUCT CRUD ----

    public function openAddProductModal(): void
    {
        $this->resetProductForm();
        $this->showProductModal = true;
    }

    public function openEditProductModal(int $id): void
    {
        $product = Product::findOrFail($id);
        $this->editingProductId = $product->id;
        $this->productName = $product->name;
        $this->productNameEn = (string) $product->name_en;
        $this->productCategoryId = (string) $product->category_id;
        $this->productPrice = (string) $product->price;
        $this->productStock = (string) $product->stock;
        $this->productDescription = (string) $product->description;
        $this->productDescriptionEn = (string) $product->description_en;
        $this->existingImages = $product->images ?? [];
        $this->newImages = [];
        $this->productColors = $product->colors ?? [];
        $this->productSizes = $product->sizes ?? [];
        $this->showProductModal = true;
    }

    public function closeProductModal(): void
    {
        $this->showProductModal = false;
        $this->resetProductForm();
    }

    protected function resetProductForm(): void
    {
        $this->editingProductId = null;
        $this->productName = '';
        $this->productNameEn = '';
        $this->productCategoryId = '';
        $this->productPrice = '';
        $this->productStock = '';
        $this->productDescription = '';
        $this->productDescriptionEn = '';
        $this->newImages = [];
        $this->existingImages = [];
        $this->productColors = [];
        $this->productSizes = [];
        $this->resetErrorBag();
    }

    /**
     * Hapus 1 gambar yang SUDAH tersimpan (dari daftar existingImages).
     * Baru beneran kehapus dari storage & database pas "Save Product" diklik.
     */
    public function removeExistingImage(int $index): void
    {
        unset($this->existingImages[$index]);
        $this->existingImages = array_values($this->existingImages);
    }

    /**
     * Batalkan 1 gambar baru yang barusan dipilih (sebelum di-save).
     */
    public function removeNewImage(int $index): void
    {
        unset($this->newImages[$index]);
        $this->newImages = array_values($this->newImages);
    }

    public function addColorRow(): void
    {
        $this->productColors[] = ['label' => '', 'image' => null];
    }

    public function removeColorRow(int $index): void
    {
        unset($this->productColors[$index]);
        $this->productColors = array_values($this->productColors);
    }

    public function addSizeRow(): void
    {
        $this->productSizes[] = '';
    }

    public function removeSizeRow(int $index): void
    {
        unset($this->productSizes[$index]);
        $this->productSizes = array_values($this->productSizes);
    }

    public function saveProduct(): void
    {
        $this->validate([
            'productName' => 'required|string|max:255',
            'productNameEn' => 'nullable|string|max:255',
            'productCategoryId' => 'required|exists:categories,id',
            'productPrice' => 'required|numeric|min:0',
            'productStock' => 'required|integer|min:0',
            'productDescription' => 'nullable|string',
            'productDescriptionEn' => 'nullable|string',
            'newImages' => 'nullable|array|max:10',
            'newImages.*' => 'image|max:4096',
        ]);

        // Gabungkan gambar lama yang masih disimpan + gambar baru yang diupload.
        // Sekalian catat path final tiap gambar baru, buat dipakai resolve
        // referensi "new:index" di kolom warna (kalau ada warna yang dikaitkan ke gambar baru).
        $images = $this->existingImages;
        $newImagePaths = [];
        foreach ($this->newImages as $i => $file) {
            $path = $file->store('products', 'public');
            $images[] = $path;
            $newImagePaths['new:' . $i] = $path;
        }

        // Buang baris warna yang namanya kosong, dan resolve referensi gambarnya
        $colors = [];
        foreach ($this->productColors as $c) {
            if (trim($c['label'] ?? '') === '') {
                continue;
            }
            $imageRef = $c['image'] ?? null;
            if ($imageRef && str_starts_with($imageRef, 'new:')) {
                $imageRef = $newImagePaths[$imageRef] ?? null;
            }
            $colors[] = [
                'label' => $c['label'],
                'image' => $imageRef,
            ];
        }

        // Buang baris ukuran yang kosong
        $sizes = array_values(array_filter(
            array_map('trim', $this->productSizes),
            fn($s) => $s !== ''
        ));

        $data = [
            'category_id' => $this->productCategoryId,
            'name' => $this->productName,
            'name_en' => trim($this->productNameEn) !== '' ? trim($this->productNameEn) : null,
            'description' => $this->productDescription,
            'description_en' => trim($this->productDescriptionEn) !== '' ? trim($this->productDescriptionEn) : null,
            'price' => $this->productPrice,
            'stock' => $this->productStock,
            'images' => array_values($images),
            'colors' => $colors,
            'sizes' => $sizes,
        ];

        if ($this->editingProductId) {
            // Slug sengaja tidak diubah saat edit, supaya link produk dan wishlist tetap valid.
            Product::findOrFail($this->editingProductId)->update($data);
        } else {
            $data['slug'] = $this->uniqueSlug(Product::class, $this->productName);
            $data['reviews_count'] = 0;
            Product::create($data);
        }

        $this->closeProductModal();
    }

    public function confirmDeleteProduct(int $id): void
    {
        $this->deleteProductId = $id;
        $this->deleteCategoryId = null;
        $this->deleteError = null;
        $this->showDeleteConfirm = true;
    }

    // ---- CATEGORY CRUD ----

    public function openAddCategoryModal(): void
    {
        $this->resetCategoryForm();
        $this->showCategoryModal = true;
    }

    public function openEditCategoryModal(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->editingCategoryId = $category->id;
        $this->categoryName = $category->name;
        $this->categoryNameEn = (string) $category->name_en;
        $this->categoryDescription = (string) $category->description;
        $this->categoryDescriptionEn = (string) $category->description_en;
        $this->showCategoryModal = true;
    }

    public function closeCategoryModal(): void
    {
        $this->showCategoryModal = false;
        $this->resetCategoryForm();
    }

    protected function resetCategoryForm(): void
    {
        $this->editingCategoryId = null;
        $this->categoryName = '';
        $this->categoryNameEn = '';
        $this->categoryDescription = '';
        $this->categoryDescriptionEn = '';
        $this->resetErrorBag();
    }

    public function saveCategory(): void
    {
        $this->validate([
            'categoryName' => 'required|string|max:255',
            'categoryNameEn' => 'nullable|string|max:255',
            'categoryDescription' => 'nullable|string',
            'categoryDescriptionEn' => 'nullable|string',
        ]);

        $data = [
            'name' => $this->categoryName,
            'name_en' => trim($this->categoryNameEn) !== '' ? trim($this->categoryNameEn) : null,
            'description' => $this->categoryDescription,
            'description_en' => trim($this->categoryDescriptionEn) !== '' ? trim($this->categoryDescriptionEn) : null,
        ];

        if ($this->editingCategoryId) {
            // Slug sengaja tidak diubah saat edit, supaya URL /category/{slug} tetap valid.
            Category::findOrFail($this->editingCategoryId)->update($data);
        } else {
            $data['slug'] = $this->uniqueSlug(Category::class, $this->categoryName);
            Category::create($data);
        }

        $this->closeCategoryModal();
    }

    public function confirmDeleteCategory(int $id): void
    {
        $this->deleteCategoryId = $id;
        $this->deleteProductId = null;
        $this->deleteError = null;
        $this->showDeleteConfirm = true;
    }

    // ---- DELETE (shared) ----

    public function cancelDelete(): void
    {
        $this->showDeleteConfirm = false;
        $this->deleteProductId = null;
        $this->deleteCategoryId = null;
        $this->deleteError = null;
    }

    public function deleteConfirmed(): void
    {
        if ($this->deleteProductId) {
            Product::destroy($this->deleteProductId);
            $this->cancelDelete();
            return;
        }

        if ($this->deleteCategoryId) {
            $category = Category::withCount('products')->findOrFail($this->deleteCategoryId);
            if ($category->products_count > 0) {
                $this->deleteError = __('admin-products.category_has_products');
                return;
            }
            $category->delete();
            $this->cancelDelete();
        }
    }

    protected function uniqueSlug(string $modelClass, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while ($modelClass::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }
};
?>

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-products.page_title') }}</h1>
            <p>{{ __('admin-products.subtitle', ['total' => $this->stats['total'], 'categories' => $this->stats['categories'], 'low_stock' => $this->stats['low_stock']]) }}</p>
        </div>
        <div style="display:flex; gap:10px;">
            <button type="button" class="admin-btn-secondary" wire:click="openAddCategoryModal">+ {{ __('admin-products.add_category') }}</button>
            <button type="button" class="admin-btn-primary" wire:click="openAddProductModal">
                <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                {{ __('admin-products.add_product') }}
            </button>
        </div>
    </div>

    <div class="admin-tab-row">
        <button type="button" class="admin-tab-btn {{ $activeTab === 'products' ? 'active' : '' }}" wire:click="setTab('products')">{{ __('admin-products.tab_all_products') }}</button>
        <button type="button" class="admin-tab-btn {{ $activeTab === 'categories' ? 'active' : '' }}" wire:click="setTab('categories')">{{ __('admin-products.tab_categories') }}</button>
    </div>

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M20 7 12 3 4 7v10l8 4 8-4z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/></svg></div>
            <div><div class="value">{{ $this->stats['total'] }}</div><div class="label">{{ __('admin-products.stat_total') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/></svg></div>
            <div><div class="value">{{ $this->stats['active'] }}</div><div class="label">{{ __('admin-products.stat_active') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg></div>
            <div><div class="value">{{ $this->stats['low_stock'] }}</div><div class="label">{{ __('admin-products.stat_low_stock') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="4"/><path d="M4 8v11a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V8"/><path d="M10 12h4"/></svg></div>
            <div><div class="value">{{ $this->stats['categories'] }}</div><div class="label">{{ __('admin-products.stat_categories') }}</div></div>
        </div>
    </div>

    @if($activeTab === 'products')
        <div class="admin-filter-row">
            <div class="admin-filter-left">
                <select class="admin-mini-select" wire:model.live="filterCategory">
                    <option value="all">{{ __('admin-products.all_categories') }}</option>
                    @foreach($this->categoriesList as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->localized_name }}</option>
                    @endforeach
                </select>
                <select class="admin-mini-select" wire:model.live="filterStock">
                    <option value="all">{{ __('admin-products.all_status') }}</option>
                    <option value="low">{{ __('admin-products.low_stock_only') }}</option>
                </select>
            </div>
        </div>

        {{-- DAFTAR PRODUK: tabel tanpa gambar (sesuai revisi dosen) --}}
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('admin-products.col_product') }}</th>
                        <th>{{ __('admin-products.col_category') }}</th>
                        <th>{{ __('admin-products.col_price') }}</th>
                        <th>{{ __('admin-products.col_stock') }}</th>
                        <th>{{ __('admin-products.col_label') }}</th>
                        <th>{{ __('admin-products.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->products as $product)
                        <tr wire:key="prod-{{ $product->id }}">
                            <td>
                                <div class="admin-item-cell">
                                    <div>
                                        <div class="name">{{ $product->localized_name }}</div>
                                        @if(!empty($product->sizes))
                                            <div class="variant">{{ __('admin-products.sizes') }}: {{ Str::limit(implode(', ', $product->sizes), 40) }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>{{ $product->category->localized_name ?? '-' }}</td>
                            <td>Rp {{ number_format($product->price, 0, ',', '.') }}</td>
                            <td>
                                <div>{{ $product->stock }} {{ __('admin-products.stock_unit') }}</div>
                                @if($product->stock <= 0)
                                    <span class="admin-status-pill expired" style="margin-top:4px;">{{ __('admin-products.out_of_stock_badge') }}</span>
                                @elseif($product->stock < 10)
                                    <span class="admin-status-pill full" style="margin-top:4px;">{{ __('admin-products.low_stock_badge') }}</span>
                                @endif
                            </td>
                            <td>
                                @if($product->badge)
                                    <span class="admin-status-pill-lg shipped">{{ $product->badge }}</span>
                                @else
                                    <span style="color:var(--muted);">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="admin-promo-actions">
                                    <button type="button" class="admin-row-action"
                                            wire:click="openEditProductModal({{ $product->id }})"
                                            title="{{ __('admin-products.edit') }}" aria-label="{{ __('admin-products.edit') }}">
                                        <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                                    </button>
                                    <button type="button" class="admin-row-action danger"
                                            wire:click="confirmDeleteProduct({{ $product->id }})"
                                            title="{{ __('admin-products.delete') }}" aria-label="{{ __('admin-products.delete') }}">
                                        <svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0-1 14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2L4 6"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="admin-empty">{{ __('admin-products.no_products') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($this->products->hasPages())
            <div class="admin-pagination">
                <div class="info">{{ __('admin-products.pagination_info', ['from' => $this->products->firstItem(), 'to' => $this->products->lastItem(), 'total' => $this->products->total()]) }}</div>
                {{ $this->products->links('vendor.pagination.admin') }}
            </div>
        @endif
    @else
        <div class="admin-category-grid">
            @forelse($this->categoriesList as $cat)
                <div class="admin-category-card" wire:key="cat-{{ $cat->id }}">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M20 7 12 3 4 7v10l8 4 8-4z"/></svg></div>
                    <div class="txt">
                        <div class="name">{{ $cat->localized_name }}</div>
                        <div class="count">{{ $cat->products_count }} {{ __('admin-products.products_unit') }}</div>
                    </div>
                    <div class="cat-actions">
                        <button type="button" wire:click="openEditCategoryModal({{ $cat->id }})">
                            <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                        </button>
                        <button type="button" wire:click="confirmDeleteCategory({{ $cat->id }})">
                            <svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0-1 14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2L4 6"/></svg>
                        </button>
                    </div>
                </div>
            @empty
                <div class="admin-empty">{{ __('admin-products.no_categories') }}</div>
            @endforelse
        </div>
    @endif

    {{-- MODAL: PRODUCT --}}
    @if($showProductModal)
        <div class="admin-modal-overlay">
            <div class="admin-modal-box">
                <div class="modal-head">
                    <h3>{{ $editingProductId ? __('admin-products.edit_product') : __('admin-products.add_product') }}</h3>
                    <button type="button" class="admin-modal-close" wire:click="closeProductModal">
                        <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- GAMBAR: bisa lebih dari satu --}}
                <div class="admin-field">
                    <label>{{ __('admin-products.product_images') }}</label>

                    <div class="admin-image-grid">
                        @foreach($existingImages as $index => $img)
                            <div class="admin-image-thumb">
                                <img src="{{ str_starts_with($img, '/') ? $img : asset('storage/' . $img) }}" alt="">
                                <button type="button" wire:click="removeExistingImage({{ $index }})">&times;</button>
                            </div>
                        @endforeach

                        @foreach($newImages as $index => $file)
                            <div class="admin-image-thumb">
                                <img src="{{ $file->temporaryUrl() }}" alt="">
                                <button type="button" wire:click="removeNewImage({{ $index }})">&times;</button>
                            </div>
                        @endforeach

                        <label class="admin-image-add-tile">
                            <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                            {{ __('admin-products.add_images') }}
                            <input type="file" wire:model="newImages" multiple accept="image/*">
                        </label>
                    </div>
                    <p class="admin-field-hint">{{ __('admin-products.images_hint') }}</p>
                    @error('newImages') <div class="admin-error-text">{{ $message }}</div> @enderror
                    @error('newImages.*') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label>{{ __('admin-products.product_name') }} (ID)</label>
                        <input type="text" wire:model="productName" placeholder="{{ __('admin-products.product_name_placeholder') }}">
                        @error('productName') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label>{{ __('admin-products.product_name') }} (EN)</label>
                        <input type="text" wire:model="productNameEn" placeholder="{{ __('admin-products.product_name_placeholder') }}">
                        @error('productNameEn') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label>{{ __('admin-products.category') }}</label>
                        <select wire:model="productCategoryId">
                            <option value="">—</option>
                            @foreach($this->categoriesList as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->localized_name }}</option>
                            @endforeach
                        </select>
                        @error('productCategoryId') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label>{{ __('admin-products.sell_price') }}</label>
                        <div class="admin-prefix-wrap">
                            <span>Rp</span>
                            <input type="number" wire:model="productPrice" placeholder="249000">
                        </div>
                        @error('productPrice') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-products.stock') }}</label>
                    <input type="number" wire:model="productStock" placeholder="100">
                    @error('productStock') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                {{-- WARNA (hanya teks nama warna, tanpa kotak warna) --}}
                <div class="admin-field">
                    <label>{{ __('admin-products.colors') }}</label>
                    <p class="admin-field-hint" style="margin-bottom:10px;">{{ __('admin-products.colors_hint') }}</p>

                    @foreach($productColors as $index => $color)
                        <div class="admin-color-row" wire:key="color-row-{{ $index }}">
                            <input type="text" wire:model="productColors.{{ $index }}.label" placeholder="{{ __('admin-products.color_name_placeholder') }}">
                            <button type="button" class="admin-color-remove" wire:click="removeColorRow({{ $index }})">
                                <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
                            </button>
                            <select wire:model="productColors.{{ $index }}.image" class="admin-color-image-select">
                                <option value="">{{ __('admin-products.no_image_link') }}</option>
                                @foreach($existingImages as $i => $img)
                                    <option value="{{ $img }}">{{ __('admin-products.image_option') }} #{{ $i + 1 }}</option>
                                @endforeach
                                @foreach($newImages as $i => $file)
                                    <option value="new:{{ $i }}">{{ __('admin-products.image_option') }} #{{ count($existingImages) + $i + 1 }} ({{ __('admin-products.new_upload') }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach

                    <button type="button" class="admin-btn-secondary" style="margin-top:6px;" wire:click="addColorRow">+ {{ __('admin-products.add_color') }}</button>
                </div>

                {{-- UKURAN --}}
                <div class="admin-field">
                    <label>{{ __('admin-products.sizes') }}</label>

                    <div class="admin-size-row-wrap">
                        @foreach($productSizes as $index => $size)
                            <div class="admin-size-row">
                                <input type="text" wire:model="productSizes.{{ $index }}" placeholder="{{ __('admin-products.size_placeholder') }}">
                                <button type="button" class="admin-color-remove" wire:click="removeSizeRow({{ $index }})">
                                    <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                </button>
                            </div>
                        @endforeach
                    </div>

                    <button type="button" class="admin-btn-secondary" style="margin-top:6px;" wire:click="addSizeRow">+ {{ __('admin-products.add_size') }}</button>
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-products.description') }} (ID)</label>
                    <textarea wire:model="productDescription" placeholder="{{ __('admin-products.description_placeholder') }}"></textarea>
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-products.description') }} (EN)</label>
                    <textarea wire:model="productDescriptionEn" placeholder="{{ __('admin-products.description_placeholder') }}"></textarea>
                </div>

                <div class="admin-modal-actions">
                    <button type="button" class="admin-btn-secondary" wire:click="closeProductModal">{{ __('admin-products.cancel') }}</button>
                    <button type="button" class="admin-btn-primary" wire:click="saveProduct">{{ __('admin-products.save_product') }}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL: CATEGORY --}}
    @if($showCategoryModal)
        <div class="admin-modal-overlay">
            <div class="admin-modal-box">
                <div class="modal-head">
                    <h3>{{ $editingCategoryId ? __('admin-products.edit_category') : __('admin-products.add_category') }}</h3>
                    <button type="button" class="admin-modal-close" wire:click="closeCategoryModal">
                        <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label>{{ __('admin-products.category_name') }} (ID)</label>
                        <input type="text" wire:model="categoryName" placeholder="{{ __('admin-products.category_name_placeholder') }}">
                        @error('categoryName') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label>{{ __('admin-products.category_name') }} (EN)</label>
                        <input type="text" wire:model="categoryNameEn" placeholder="{{ __('admin-products.category_name_placeholder') }}">
                        @error('categoryNameEn') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-products.short_description') }} (ID)</label>
                    <textarea wire:model="categoryDescription" placeholder="{{ __('admin-products.short_description_placeholder') }}"></textarea>
                </div>

                <div class="admin-field">
                    <label>{{ __('admin-products.short_description') }} (EN)</label>
                    <textarea wire:model="categoryDescriptionEn" placeholder="{{ __('admin-products.short_description_placeholder') }}"></textarea>
                    @error('categoryDescriptionEn') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                <div class="admin-modal-actions">
                    <button type="button" class="admin-btn-secondary" wire:click="closeCategoryModal">{{ __('admin-products.cancel') }}</button>
                    <button type="button" class="admin-btn-primary" wire:click="saveCategory">{{ __('admin-products.save_category') }}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL: DELETE CONFIRM --}}
    @if($showDeleteConfirm)
        <div class="admin-modal-overlay">
            <div class="admin-modal-box" style="max-width:400px; text-align:center;">
                <h3 style="margin-bottom:12px;">{{ __('admin-products.confirm_delete_title') }}</h3>
                <p style="font-size:13px; color:var(--muted); margin-bottom:6px;">{{ __('admin-products.confirm_delete_desc') }}</p>
                @if($deleteError)
                    <div class="admin-error-text" style="margin-bottom:10px;">{{ $deleteError }}</div>
                @endif
                <div class="admin-modal-actions" style="justify-content:center;">
                    <button type="button" class="admin-btn-secondary" wire:click="cancelDelete">{{ __('admin-products.cancel') }}</button>
                    <button type="button" class="admin-btn-primary" style="background:#E5636B; color:#fff;" wire:click="deleteConfirmed">{{ __('admin-products.confirm_delete') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>