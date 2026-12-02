<?php

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\ReviewLike;
use App\Models\ReviewReply;
use App\Notifications\ReviewReplyNotification;

new class extends Component {
    #[Locked]
    public int $productId = 0;

    public string $sortBy = 'newest';
    public int $perPage = 5;

    public ?int $replyingTo = null;
    public string $replyText = '';

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    public function updatedSortBy(): void
    {
        if (!in_array($this->sortBy, ['newest', 'oldest', 'highest', 'lowest'], true)) {
            $this->sortBy = 'newest';
        }

        $this->perPage = 5;
    }

    public function loadMore(): void
    {
        $this->perPage += 5;
    }

    // Ulasan yang boleh tampil untuk produk ini.
    protected function baseQuery()
    {
        return Review::query()->visible()->where('product_id', $this->productId);
    }

    // Menyamarkan nama: huruf pertama, bintang di tengah, huruf terakhir.
    public function maskName(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return '***';
        }

        $length = mb_strlen($name);

        if ($length <= 2) {
            return mb_substr($name, 0, 1) . '*';
        }

        return mb_substr($name, 0, 1) . str_repeat('*', min($length - 2, 6)) . mb_substr($name, -1);
    }

    // Semua data yang dibutuhkan tampilan, diambil dari database.
    public function reviewData(): array
    {
        $total = $this->baseQuery()->count();

        $query = $this->baseQuery()
            ->with([
                'user:id,name',
                'orderItem:id,color,size',
                'replies' => fn ($q) => $q->with('user:id,name,role')->oldest(),
            ])
            ->withCount('likes');

        match ($this->sortBy) {
            'highest' => $query->orderByDesc('rating')->orderByDesc('created_at'),
            'lowest' => $query->orderBy('rating')->orderByDesc('created_at'),
            'oldest' => $query->orderBy('created_at'),
            default => $query->orderByDesc('created_at'),
        };

        $reviews = $query->limit($this->perPage)->get();

        // Ulasan mana saja yang sudah disukai pengguna yang sedang login.
        $likedIds = Auth::check() && $reviews->isNotEmpty()
            ? ReviewLike::where('user_id', Auth::id())
                ->whereIn('review_id', $reviews->pluck('id'))
                ->pluck('review_id')
                ->all()
            : [];

        // Kalau pengguna punya barang produk ini yang sudah diterima dan belum diulas,
        // beri tautan ke pesanan tempat ia bisa menulis ulasan.
        $reviewableOrder = null;

        if (Auth::check()) {
            $reviewableItem = OrderItem::query()
                ->where('product_id', $this->productId)
                ->whereDoesntHave('review')
                ->whereHas('order', fn ($q) => $q->where('user_id', Auth::id())->where('status', 'delivered'))
                ->with('order:id,order_number')
                ->first();

            $reviewableOrder = $reviewableItem?->order?->order_number;
        }

        return [
            'total' => $total,
            'reviews' => $reviews,
            'liked_ids' => $likedIds,
            'reviewable_order' => $reviewableOrder,
        ];
    }

    public function toggleLike(int $reviewId): void
    {
        if (!Auth::check()) {
            $this->redirect(route('login'));
            return;
        }

        $key = 'review-like|' . Auth::id();

        if (RateLimiter::tooManyAttempts($key, 30)) {
            return;
        }

        RateLimiter::hit($key, 60);

        $review = $this->baseQuery()->find($reviewId);

        if (!$review) {
            return;
        }

        $existing = ReviewLike::where('review_id', $review->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($existing) {
            $existing->delete();
            return;
        }

        ReviewLike::firstOrCreate([
            'review_id' => $review->id,
            'user_id' => Auth::id(),
        ]);
    }

    public function openReply(int $reviewId): void
    {
        if (!Auth::check()) {
            $this->redirect(route('login'));
            return;
        }

        // Klik lagi pada ulasan yang sama menutup form balasan.
        $this->replyingTo = $this->replyingTo === $reviewId ? null : $reviewId;
        $this->replyText = '';
        $this->resetErrorBag();
    }

    public function submitReply(int $reviewId): void
    {
        if (!Auth::check()) {
            $this->redirect(route('login'));
            return;
        }

        $this->validate([
            'replyText' => 'required|string|max:300',
        ], [
            'replyText.required' => __('product.reply_required'),
            'replyText.max' => __('product.reply_max'),
        ]);

        $review = $this->baseQuery()->find($reviewId);

        if (!$review) {
            $this->replyingTo = null;
            return;
        }

        $key = 'review-reply|' . Auth::id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('replyText', __('product.reply_too_many', [
                'seconds' => RateLimiter::availableIn($key),
            ]));
            return;
        }

        RateLimiter::hit($key, 60);

        $reply = ReviewReply::create([
            'review_id' => $review->id,
            'user_id' => Auth::id(),
            'body' => trim($this->replyText),
        ]);

        // Beri tahu pemilik ulasan, kecuali kalau yang membalas adalah dirinya sendiri.
        // Kegagalan mengirim notifikasi tidak boleh menggagalkan balasan.
        if ((int) $review->user_id !== (int) Auth::id()) {
            try {
                $reply->setRelation('review', $review);
                $reply->setRelation('user', Auth::user());
                $review->user?->notify(new ReviewReplyNotification($reply));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->replyText = '';
        $this->replyingTo = null;
    }

    // Penulis hanya bisa menghapus balasannya sendiri.
    public function deleteReply(int $replyId): void
    {
        if (!Auth::check()) {
            return;
        }

        ReviewReply::where('id', $replyId)
            ->where('user_id', Auth::id())
            ->whereHas('review', fn ($q) => $q->where('product_id', $this->productId))
            ->delete();
    }
};
?>

@php
    $data = $this->reviewData();
    $reviews = $data['reviews'];
    $likedIds = $data['liked_ids'];

    $sortLabels = [
        'newest' => __('product.sort_newest'),
        'oldest' => __('product.sort_oldest'),
        'highest' => __('product.sort_highest'),
        'lowest' => __('product.sort_lowest'),
    ];
@endphp

<div class="reviews-wrap">
    <div class="reviews-tabs">
        <button class="tab-btn active">
            {{ __('product.tab_reviews') }} ({{ $data['total'] }})
        </button>
    </div>

    <div class="reviews-body">
        <div class="reviews-list-col">

            {{-- Catatan: ulasan hanya dari pembeli --}}
            <div class="review-note">
                @if($data['reviewable_order'])
                    {{ __('product.review_now_note') }}
                    <a href="{{ route('order.detail', ['orderId' => $data['reviewable_order']]) }}">{{ __('product.review_now_link') }}</a>
                @else
                    {{ __('product.reviews_note') }}
                @endif
            </div>

            @if($data['total'] > 0)
                <div class="reviews-sort-row">
                    {{-- Dropdown urutan buatan sendiri (Alpine.js + Livewire) --}}
                    <div class="sort-dropdown"
                         x-data="{ open: false }"
                         @click.outside="open = false"
                         @keydown.escape.window="open = false">
                        <button type="button"
                                class="sort-trigger"
                                :class="{ 'open': open }"
                                @click="open = !open"
                                aria-haspopup="listbox"
                                :aria-expanded="open.toString()">
                            <span>{{ $sortLabels[$sortBy] ?? $sortLabels['newest'] }}</span>
                            <svg class="sort-chevron" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                        </button>

                        <div class="sort-menu"
                             x-show="open"
                             x-cloak
                             x-transition.origin.top.right.duration.150ms
                             role="listbox">
                            @foreach($sortLabels as $value => $label)
                                <button type="button"
                                        class="sort-option {{ $sortBy === $value ? 'active' : '' }}"
                                        role="option"
                                        aria-selected="{{ $sortBy === $value ? 'true' : 'false' }}"
                                        @click="$wire.set('sortBy', '{{ $value }}'); open = false">
                                    <span>{{ $label }}</span>
                                    @if($sortBy === $value)
                                        <svg viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            @else
                <div class="reviews-empty">{{ __('product.no_reviews') }}</div>
            @endif

            @foreach($reviews as $review)
                <div class="review-card" wire:key="review-{{ $review->id }}">
                    <div class="review-avatar">{{ mb_strtoupper(mb_substr(trim($review->user->name ?? '?'), 0, 1)) }}</div>
                    <div class="review-content">
                        <div class="review-top-row">
                            <span class="review-name">{{ $this->maskName($review->user->name ?? null) }}</span>
                            <span class="review-date">{{ $review->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                        </div>
                        <div class="review-stars">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</div>

                        @if($review->orderItem && ($review->orderItem->color || $review->orderItem->size))
                            <div class="review-variant">
                                {{ __('order-detail.color') }}: {{ \App\Support\ColorName::translate($review->orderItem->color) }} · {{ __('order-detail.size') }}: {{ $review->orderItem->size }}
                            </div>
                        @endif

                        @if($review->comment)
                            <p class="review-text">{{ $review->comment }}</p>
                        @endif

                        <div class="review-actions">
                            <button
                                type="button"
                                class="review-like {{ in_array($review->id, $likedIds, true) ? 'active' : '' }}"
                                wire:click="toggleLike({{ $review->id }})"
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M7 10v12"/>
                                    <path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/>
                                </svg>
                                {{ $review->likes_count }}
                            </button>
                            <button type="button" class="review-reply" wire:click="openReply({{ $review->id }})">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>
                                </svg>
                                {{ __('product.reply') }}@if($review->replies->count() > 0) ({{ $review->replies->count() }})@endif
                            </button>
                        </div>

                        {{-- FORM BALAS ULASAN --}}
                        @if($replyingTo === $review->id)
                            <div class="reply-form">
                                <textarea
                                    wire:model="replyText"
                                    rows="2"
                                    maxlength="300"
                                    placeholder="{{ __('product.reply_placeholder') }}"
                                ></textarea>
                                @error('replyText') <div class="reply-error">{{ $message }}</div> @enderror
                                <div class="reply-form-actions">
                                    <button type="button" class="btn-cancel-reply" wire:click="openReply({{ $review->id }})">
                                        {{ __('product.cancel') }}
                                    </button>
                                    <button type="button" class="btn-submit-reply" wire:click="submitReply({{ $review->id }})">
                                        {{ __('product.send') }}
                                    </button>
                                </div>
                            </div>
                        @endif

                        {{-- DAFTAR BALASAN --}}
                        @if($review->replies->isNotEmpty())
                            <div class="review-replies">
                                @foreach($review->replies as $reply)
                                    @php $isSeller = $reply->user?->isAdmin(); @endphp
                                    <div class="reply-item" wire:key="reply-{{ $reply->id }}">
                                        <div class="reply-top-row">
                                            <span class="reply-name">
                                                {{ $isSeller ? 'Zaki Apparel' : $this->maskName($reply->user->name ?? null) }}
                                                @if($isSeller)
                                                    <span class="reply-badge">{{ __('product.seller') }}</span>
                                                @endif
                                            </span>
                                            <span class="reply-date">{{ $reply->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                                        </div>
                                        <p class="reply-text">{{ $reply->body }}</p>
                                        @if(auth()->id() === $reply->user_id)
                                            <button type="button" class="reply-delete"
                                                    wire:click="deleteReply({{ $reply->id }})"
                                                    wire:confirm="{{ __('product.delete_reply_confirm') }}">
                                                {{ __('product.delete') }}
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach

            @if($data['total'] > $perPage)
                <button type="button" class="btn-load-more" wire:click="loadMore">{{ __('product.load_more') }}</button>
            @endif
        </div>
    </div>
</div>