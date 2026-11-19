<?php

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;
use App\Models\Review;

new class extends Component {
    use WithPagination;

    public string $search = '';
    public string $filterRating = 'all';
    public string $filterStatus = 'all';
    public ?string $notice = null;

    // ---- Delete confirm ----
    public bool $showDeleteConfirm = false;
    public ?int $deleteReviewId = null;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->notice = null;
    }

    public function updatingFilterRating(): void
    {
        $this->resetPage();
        $this->notice = null;
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
        $this->notice = null;
    }

    public function getStatsProperty(): array
    {
        return [
            'total' => Review::count(),
            // Rata-rata dihitung dari ulasan yang tampil, sama seperti yang dilihat pembeli.
            'average' => round((float) Review::visible()->avg('rating'), 1),
            'low' => Review::visible()->where('rating', '<=', 2)->count(),
            'hidden' => Review::where('is_visible', false)->count(),
        ];
    }

    public function getReviewsProperty()
    {
        return Review::query()
            ->with(['user', 'product', 'orderItem'])
            ->withCount(['likes', 'replies'])
            ->when(
                in_array($this->filterRating, ['1', '2', '3', '4', '5'], true),
                fn($q) => $q->where('rating', (int) $this->filterRating)
            )
            ->when($this->filterStatus === 'visible', fn($q) => $q->where('is_visible', true))
            ->when($this->filterStatus === 'hidden', fn($q) => $q->where('is_visible', false))
            ->when(trim($this->search) !== '', function ($q) {
                $term = '%' . trim($this->search) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('comment', 'like', $term)
                        ->orWhereHas('user', fn($u) => $u->where('name', 'like', $term))
                        ->orWhereHas('product', fn($p) => $p->where('name', 'like', $term));
                });
            })
            ->orderByDesc('id')
            ->paginate(8);
    }

    /**
     * Sembunyikan / tampilkan ulasan. Ulasan yang disembunyikan hilang dari halaman
     * produk dan dari hitungan rating, tapi tetap tersimpan dan bisa ditampilkan lagi.
     */
    public function toggleVisibility(int $id): void
    {
        $review = Review::findOrFail($id);
        $review->update(['is_visible' => !$review->is_visible]);

        $this->notice = $review->is_visible
            ? __('admin-reviews.notice_shown')
            : __('admin-reviews.notice_hidden');
    }

    // ---- DELETE ----

    public function confirmDelete(int $id): void
    {
        $this->notice = null;
        $this->deleteReviewId = Review::findOrFail($id)->id;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteConfirm = false;
        $this->deleteReviewId = null;
    }

    public function deleteConfirmed(): void
    {
        $review = $this->deleteReviewId ? Review::find($this->deleteReviewId) : null;

        if ($review) {
            // Balasan dan suka dihapus lebih dulu supaya tidak ada data yatim.
            DB::transaction(function () use ($review) {
                $review->replies()->delete();
                $review->likes()->delete();
                $review->delete();
            });

            $this->notice = __('admin-reviews.notice_deleted');
        }

        $this->cancelDelete();
    }
};
?>

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-reviews.page_title') }}</h1>
            <p>{{ __('admin-reviews.subtitle', ['total' => $this->stats['total'], 'hidden' => $this->stats['hidden']]) }}</p>
        </div>
    </div>

    @if($notice)
        <div class="admin-notice">{{ $notice }}</div>
    @endif

    <div class="admin-stat-grid">
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></div>
            <div><div class="value">{{ $this->stats['total'] }}</div><div class="label">{{ __('admin-reviews.stat_total') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg></div>
            <div><div class="value">{{ number_format($this->stats['average'], 1) }}</div><div class="label">{{ __('admin-reviews.stat_average') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg></div>
            <div><div class="value">{{ $this->stats['low'] }}</div><div class="label">{{ __('admin-reviews.stat_low') }}</div></div>
        </div>
        <div class="admin-stat-card">
            <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></div>
            <div><div class="value">{{ $this->stats['hidden'] }}</div><div class="label">{{ __('admin-reviews.stat_hidden') }}</div></div>
        </div>
    </div>

    <div class="admin-filter-row">
        <div class="admin-filter-left">
            <select class="admin-mini-select" wire:model.live="filterRating">
                <option value="all">{{ __('admin-reviews.filter_all_rating') }}</option>
                @foreach([5, 4, 3, 2, 1] as $star)
                    <option value="{{ $star }}">{{ __('admin-reviews.filter_star', ['count' => $star]) }}</option>
                @endforeach
            </select>
            <select class="admin-mini-select" wire:model.live="filterStatus">
                <option value="all">{{ __('admin-reviews.filter_all_status') }}</option>
                <option value="visible">{{ __('admin-reviews.filter_visible') }}</option>
                <option value="hidden">{{ __('admin-reviews.filter_hidden') }}</option>
            </select>
        </div>
        <div class="admin-search-box" style="width:320px;">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="text" wire:model.live.debounce.400ms="search" placeholder="{{ __('admin-reviews.search_placeholder') }}">
        </div>
    </div>

    @if($this->reviews->isEmpty())
        <div class="admin-empty">{{ __('admin-reviews.no_reviews') }}</div>
    @else
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>{{ __('admin-reviews.col_product') }}</th>
                        <th>{{ __('admin-reviews.col_buyer') }}</th>
                        <th>{{ __('admin-reviews.col_review') }}</th>
                        <th>{{ __('admin-reviews.col_activity') }}</th>
                        <th>{{ __('admin-reviews.col_date') }}</th>
                        <th>{{ __('admin-reviews.col_status') }}</th>
                        <th>{{ __('admin-reviews.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($this->reviews as $review)
                        <tr wire:key="review-{{ $review->id }}" class="{{ $review->is_visible ? '' : 'admin-row-muted' }}">
                            <td>
                                <div class="admin-review-product">
                                    <div class="name">{{ $review->product?->name ?? __('admin-reviews.product_deleted') }}</div>
                                </div>
                            </td>
                            <td>
                                <div class="admin-cust-cell">
                                    <div class="avatar">{{ mb_strtoupper(mb_substr(trim($review->user->name ?? '?'), 0, 1)) }}</div>
                                    <div class="name">{{ $review->user->name ?? '-' }}</div>
                                </div>
                            </td>
                            <td>
                                <div class="admin-review-stars">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</div>
                                <div class="admin-review-text">
                                    @if($review->comment)
                                        {{ $review->comment }}
                                    @else
                                        <span style="color:var(--muted);">{{ __('admin-reviews.no_comment') }}</span>
                                    @endif
                                </div>
                                @if($review->orderItem && ($review->orderItem->color || $review->orderItem->size))
                                    <div class="admin-review-variant">
                                        {{ __('order-detail.color') }}: {{ $review->orderItem->color }} · {{ __('order-detail.size') }}: {{ $review->orderItem->size }}
                                    </div>
                                @endif
                            </td>
                            <td class="admin-review-meta">
                                <div>{{ __('admin-reviews.likes_count', ['count' => $review->likes_count]) }}</div>
                                <div>{{ __('admin-reviews.replies_count', ['count' => $review->replies_count]) }}</div>
                            </td>
                            <td class="admin-review-meta">{{ $review->created_at->translatedFormat('j M Y') }}</td>
                            <td>
                                <span class="admin-status-pill {{ $review->is_visible ? 'is-visible' : 'is-hidden' }}">
                                    {{ $review->is_visible ? __('admin-reviews.status_visible') : __('admin-reviews.status_hidden') }}
                                </span>
                            </td>
                            <td>
                                <div class="admin-review-actions">
                                    @if($review->product)
                                        <a class="admin-row-action" href="{{ route('product.detail', $review->product->slug) }}" target="_blank" title="{{ __('admin-reviews.view_product') }}">
                                            <svg viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/></svg>
                                        </a>
                                    @endif
                                    <button type="button" class="admin-row-action" wire:click="toggleVisibility({{ $review->id }})" title="{{ $review->is_visible ? __('admin-reviews.hide') : __('admin-reviews.show') }}">
                                        @if($review->is_visible)
                                            <svg viewBox="0 0 24 24"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                        @else
                                            <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                        @endif
                                    </button>
                                    <button type="button" class="admin-row-action danger" wire:click="confirmDelete({{ $review->id }})" title="{{ __('admin-reviews.delete') }}">
                                        <svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0-1 14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2L4 6"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($this->reviews->hasPages())
            <div class="admin-pagination">
                <div class="info">{{ __('admin-reviews.pagination_info', ['from' => $this->reviews->firstItem(), 'to' => $this->reviews->lastItem(), 'total' => $this->reviews->total()]) }}</div>
                {{ $this->reviews->links('vendor.pagination.admin') }}
            </div>
        @endif
    @endif

    {{-- MODAL: DELETE CONFIRM --}}
    @if($showDeleteConfirm)
        <div class="admin-modal-overlay">
            <div class="admin-modal-box" style="max-width:420px; text-align:center;">
                <h3 style="margin-bottom:12px;">{{ __('admin-reviews.confirm_delete_title') }}</h3>
                <p style="font-size:13px; color:var(--muted); line-height:1.6; margin-bottom:6px;">{{ __('admin-reviews.confirm_delete_desc') }}</p>
                <div class="admin-modal-actions" style="justify-content:center;">
                    <button type="button" class="admin-btn-secondary" wire:click="cancelDelete">{{ __('admin-reviews.cancel') }}</button>
                    <button type="button" class="admin-btn-primary" style="background:#E5636B; color:#fff;" wire:click="deleteConfirmed">{{ __('admin-reviews.confirm_delete') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>