<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;

new class extends Component {
    public string $orderId = '';
    public string $placedOn = '';

    public array $steps = [];

    public array $shippingInfo = [];
    public array $items = [];
    public array $paymentSummary = [];
    public array $address = [];
    public array $payment = [];
    public bool $isCompleted = false;
    public bool $isPending = false;
    public bool $canConfirmReceived = false;

    // Ulasan (pop-up "Beri Ulasan")
    public bool $showReviewModal = false;
    public ?int $reviewingItemId = null;
    public int $reviewRating = 0;
    public string $reviewComment = '';
    public array $reviewTarget = [];
    public ?string $reviewError = null;

    public function mount(string $orderId): void
    {
        // Terima orderId dengan atau tanpa '#' / prefix 'ZA-' di URL
        $orderId = ltrim($orderId, '#');

        // Relasi product ikut dimuat supaya nama barang bisa mengikuti bahasa yang aktif.
        $order = Order::with(['items.review', 'items.product'])
            ->where('order_number', $orderId)
            ->orWhere('order_number', 'ZA-' . ltrim($orderId, 'ZA-'))
            ->first();

        abort_if(!$order, 404);
        abort_if($order->user_id !== Auth::id(), 403);

        $this->orderId = $order->order_number;
        $this->placedOn = $order->created_at->translatedFormat('j F Y');

        // Nama barang mengikuti bahasa aktif lewat produk aslinya. Kalau produknya
        // sudah dihapus dari database, otomatis memakai nama salinan yang tersimpan
        // di pesanan, jadi riwayat pesanan lama tetap utuh.
        $this->items = $order->items->map(fn($item) => [
            'id' => $item->product_id,
            'order_item_id' => $item->id,
            'name' => $item->product?->localized_name ?? $item->name,
            'color' => $item->color,
            'size' => $item->size,
            'qty' => $item->qty,
            'price' => $item->price,
            'image' => $item->image,
            'reviewable' => $item->product_id !== null,
            'review_rating' => $item->review?->rating,
        ])->toArray();

        $this->paymentSummary = [
            'subtotal' => $order->subtotal,
            'shipping' => $order->shipping_cost,
            'tax' => $order->tax,
            'discount' => $order->discount ?? 0,
            'promo_code' => $order->promo_code,
            'total_paid' => $order->total,
        ];

        // Pesanan baru menyimpan kurir asli (mis. "JNE · JNEFlat") dan berat paket.
        // Pesanan lama tanpa data kurir tetap memakai teks reguler/express seperti sebelumnya.
        $hasCourier = !empty($order->shipping_courier);

        $legacyMethod = $order->shipping_method === 'express'
            ? __('order-detail.express_shipping')
            : __('order-detail.regular_shipping');

        $legacyDesc = $order->shipping_method === 'express'
            ? __('order-detail.express_shipping_desc')
            : __('order-detail.regular_shipping_desc');

        $courierName = $hasCourier
            ? trim($order->shipping_courier . ' · ' . $order->shipping_service, ' ·')
            : null;

        $this->address = [
            'name' => $order->shipping_name ?? '-',
            'full_address' => $order->shipping_address ?? '-',
            'phone' => $order->shipping_phone ?? '-',
            'shipping_method' => $courierName ?? $legacyMethod,
            'shipping_desc' => $hasCourier && $order->shipping_weight
                ? __('shipping.package_weight', ['weight' => number_format((float) $order->shipping_weight, 2, ',', '.')])
                : $legacyDesc,
        ];

        $paymentLabels = [
            'card' => __('order-detail.credit_debit_card'),
            'bank_transfer' => __('order-detail.bank_transfer'),
            'qris' => __('order-detail.qris'),
            'gopay' => __('order-detail.gopay'),
            'ovo' => __('order-detail.ovo'),
            'shopeepay' => __('order-detail.shopeepay'),
        ];

        $this->payment = [
            'method' => $order->payment_method
                ? ($paymentLabels[$order->payment_method] ?? $order->payment_method)
                : __('order-detail.payment_method_not_selected'),
            'note' => $order->payment_status === 'paid'
                ? __('order-detail.paid_via_midtrans')
                : __('order-detail.payment_pending_note'),
        ];

        // Keterangan status pengiriman sesuai status asli pesanan (bukan teks contoh).
        $statusText = match ($order->status) {
            'processing' => __('shipping.status_processing'),
            'shipped' => __('shipping.status_shipped', [
                'time' => $order->shipped_at?->translatedFormat('j M Y, H:i') ?? '-',
            ]),
            'delivered' => __('shipping.status_delivered', [
                'time' => $order->delivered_at?->translatedFormat('j M Y, H:i') ?? '-',
            ]),
            'cancelled' => __('shipping.status_cancelled'),
            default => '',
        };

        $this->shippingInfo = [
            'courier' => $courierName ?? $legacyMethod,
            'status_text' => $statusText,
            'tracking_number' => $order->tracking_number,
            'is_demo_tracking' => str_starts_with((string) $order->tracking_number, 'DEMO-'),
        ];

        if ($order->status === 'pending') {
            $this->steps = [
                [
                    'key' => 'placed',
                    'label' => __('order-detail.order_placed'),
                    'time' => $order->created_at->format('j M, g:i A'),
                    'status' => 'done',
                ],
                [
                    'key' => 'awaiting_payment',
                    'label' => __('order-detail.awaiting_payment'),
                    'time' => __('order-detail.awaiting_payment_time'),
                    'status' => 'current',
                ],
            ];
        } elseif ($order->status === 'cancelled') {
            $this->steps = [
                [
                    'key' => 'placed',
                    'label' => __('order-detail.order_placed'),
                    'time' => $order->created_at->format('j M, g:i A'),
                    'status' => 'done',
                ],
                [
                    'key' => 'cancelled',
                    'label' => __('order-detail.cancelled'),
                    'time' => $order->cancelled_at?->format('j M, g:i A') ?? '-',
                    'status' => 'done',
                ],
            ];
        } else {
            $statusOrder = ['processing', 'shipped', 'delivered'];
            $currentIndex = array_search($order->status, $statusOrder);

            $stepStatus = function (int $idx) use ($currentIndex) {
                if ($currentIndex === false) {
                    return 'pending';
                }
                if ($currentIndex > $idx) {
                    return 'done';
                }
                if ($currentIndex === $idx) {
                    return $idx === 2 ? 'done' : 'current';
                }
                return 'pending';
            };

            $this->steps = [
                [
                    'key' => 'placed',
                    'label' => __('order-detail.order_placed'),
                    'time' => $order->created_at->format('j M, g:i A'),
                    'status' => 'done',
                ],
                [
                    'key' => 'processing',
                    'label' => __('order-detail.processing'),
                    'time' => $order->processing_at?->format('j M, g:i A') ?? __('order-detail.processing'),
                    'status' => $stepStatus(0),
                ],
                [
                    'key' => 'shipped',
                    'label' => __('order-detail.shipped'),
                    'time' => $order->shipped_at?->format('j M, g:i A') ?? '-',
                    'status' => $stepStatus(1),
                ],
                [
                    'key' => 'delivered',
                    'label' => __('order-detail.delivered'),
                    'time' => $order->delivered_at?->format('j M, g:i A') ?? '-',
                    'status' => $stepStatus(2),
                ],
            ];
        }

        $this->isCompleted = $order->status === 'delivered';
        $this->isPending = $order->status === 'pending';
        $this->canConfirmReceived = $order->status === 'shipped';
    }

    public function getDoneCountProperty(): int
    {
        return count(array_filter($this->steps, fn($s) => $s['status'] === 'done'));
    }

    public function getProgressPercentProperty(): float
    {
        $total = count($this->steps);
        if ($total <= 1) {
            return 0;
        }

        $doneCount = $this->doneCount;

        if ($doneCount >= $total) {
            return 100;
        }

        return max(0, (($doneCount - 0.5) / ($total - 1)) * 100);
    }

    // [FIX] Method baru: melanjutkan pembayaran order yang masih pending,
    // dipanggil dari tombol "Pay Now". Pakai ulang snap_token yang sudah
    // tersimpan; kalau kosong (kasus langka), minta token baru ke Midtrans.
    public function payNow(): void
    {
        $order = Order::where('order_number', $this->orderId)
            ->where('user_id', Auth::id())
            ->where('status', 'pending')
            ->first();

        if (!$order) {
            return;
        }

        if ($order->snap_token) {
            $this->dispatch('snap-pay', token: $order->snap_token, orderNumber: $order->order_number);
            return;
        }

        try {
            \Midtrans\Config::$serverKey = config('midtrans.server_key');
            \Midtrans\Config::$isProduction = (bool) config('midtrans.is_production');
            \Midtrans\Config::$isSanitized = (bool) config('midtrans.is_sanitized');
            \Midtrans\Config::$is3ds = (bool) config('midtrans.is_3ds');

            $newToken = \Midtrans\Snap::getSnapToken([
                'transaction_details' => [
                    'order_id' => $order->order_number,
                    'gross_amount' => (int) $order->total,
                ],
                'customer_details' => [
                    'first_name' => $order->shipping_name,
                    'phone' => $order->shipping_phone,
                ],
            ]);

            $order->update(['snap_token' => $newToken]);
            $this->dispatch('snap-pay', token: $newToken, orderNumber: $order->order_number);
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', __('order-detail.payment_init_failed'));
        }
    }

    // Pembeli menandai pesanan sudah diterima. Hanya pemilik pesanan, dan hanya
    // saat status masih "shipped". Kalau syarat itu tidak terpenuhi (mis. sudah
    // diubah admin, atau tombol ditekan dua kali), tidak ada yang diubah.
    public function confirmReceived(): void
    {
        $order = Order::where('order_number', $this->orderId)
            ->where('user_id', Auth::id())
            ->where('status', 'shipped')
            ->first();

        if (!$order) {
            return;
        }

        $order->update([
            'status' => 'delivered',
            'delivered_at' => $order->delivered_at ?? now(),
        ]);

        session()->flash('order_notice', __('order-detail.received_success'));

        $this->redirect(route('order.detail', ['orderId' => $order->order_number]), navigate: false);
    }

    // Pemeriksaan keamanan ulasan: barang harus milik pesanan yang sedang dibuka,
    // pesanan harus milik pengguna yang login dan berstatus "delivered", dan produk
    // barang itu harus masih ada. Kalau salah satu tidak terpenuhi, hasilnya null.
    protected function findOwnItem(int $itemId): ?OrderItem
    {
        $item = OrderItem::with(['order', 'review', 'product'])->find($itemId);

        if (!$item || !$item->order) {
            return null;
        }

        if ((int) $item->order->user_id !== (int) Auth::id()) {
            return null;
        }

        if ($item->order->order_number !== $this->orderId) {
            return null;
        }

        if ($item->order->status !== 'delivered') {
            return null;
        }

        if (!$item->product_id) {
            return null;
        }

        return $item;
    }

    public function openReview(int $itemId): void
    {
        $item = $this->findOwnItem($itemId);

        if (!$item) {
            return;
        }

        $this->reviewingItemId = $item->id;
        $this->reviewRating = $item->review?->rating ?? 0;
        $this->reviewComment = $item->review?->comment ?? '';
        $this->reviewTarget = [
            'name' => $item->product?->localized_name ?? $item->name,
            'color' => $item->color,
            'size' => $item->size,
            'image' => $item->image,
            'is_edit' => $item->review !== null,
        ];
        $this->reviewError = null;
        $this->resetErrorBag();
        $this->showReviewModal = true;
    }

    public function closeReview(): void
    {
        $this->showReviewModal = false;
        $this->reviewingItemId = null;
        $this->reviewRating = 0;
        $this->reviewComment = '';
        $this->reviewTarget = [];
        $this->reviewError = null;
        $this->resetErrorBag();
    }

    public function setRating(int $value): void
    {
        $this->reviewRating = max(1, min(5, $value));
    }

    public function saveReview(): void
    {
        $this->reviewError = null;

        $item = $this->reviewingItemId ? $this->findOwnItem($this->reviewingItemId) : null;

        if (!$item) {
            $this->closeReview();
            return;
        }

        $this->validate([
            'reviewRating' => 'required|integer|between:1,5',
            'reviewComment' => 'nullable|string|max:500',
        ], [
            'reviewRating.required' => __('order-detail.review_rating_required'),
            'reviewRating.integer' => __('order-detail.review_rating_required'),
            'reviewRating.between' => __('order-detail.review_rating_required'),
            'reviewComment.max' => __('order-detail.review_comment_max'),
        ]);

        $key = 'review|' . Auth::id();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->reviewError = __('order-detail.review_too_many', [
                'seconds' => RateLimiter::availableIn($key),
            ]);
            return;
        }

        RateLimiter::hit($key, 60);

        $comment = trim($this->reviewComment);
        $comment = $comment === '' ? null : $comment;

        if ($item->review) {
            $item->review->update([
                'rating' => $this->reviewRating,
                'comment' => $comment,
            ]);

            $message = __('order-detail.review_updated');
        } else {
            $review = Review::firstOrCreate(
                ['order_item_id' => $item->id],
                [
                    'user_id' => Auth::id(),
                    'product_id' => $item->product_id,
                    'rating' => $this->reviewRating,
                    'comment' => $comment,
                ]
            );

            if (!$review->wasRecentlyCreated) {
                $this->reviewError = __('order-detail.review_already');
                return;
            }

            $message = __('order-detail.review_thanks');
        }

        session()->flash('order_notice', $message);

        $this->redirect(route('order.detail', ['orderId' => $this->orderId]), navigate: false);
    }
};
?>

<div class="order-detail-wrap">

    <div class="order-detail-head">
        <h1>{{ __('order-detail.page_title') }}</h1>
        <div class="meta">
            {{ __('order-detail.order') }} <strong>#{{ $orderId }}</strong> · {{ __('order-detail.placed_on') }} {{ $placedOn }}
        </div>
    </div>

    @if(session('order_notice'))
        <div class="form-success">{{ session('order_notice') }}</div>
    @endif

    {{-- STATUS STEPPER --}}
    <div class="status-card">
        <div class="status-stepper">
            <div class="status-line">
                <div class="status-line-fill" style="width: {{ $this->progressPercent }}%"></div>
            </div>

            @foreach($steps as $step)
                <div class="status-step {{ $step['status'] }}">
                    <div class="dot">
                        @if($step['status'] === 'done')
                            <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                        @elseif($step['key'] === 'shipped')
                            <svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1"/><path d="M16 10h3l3 3v4h-6z"/><circle cx="6" cy="19" r="1.5"/><circle cx="18" cy="19" r="1.5"/></svg>
                        @else
                            <svg viewBox="0 0 24 24"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>
                        @endif
                    </div>
                    <div class="label">{{ $step['label'] }}</div>
                    <div class="time">{{ $step['time'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- [FIX] Kartu "Pay Now" — hanya tampil untuk order berstatus pending.
         Ditaruh di posisi paling atas (setelah stepper) supaya langsung
         terlihat, karena inilah aksi paling penting untuk order ini. --}}
    @if($isPending)
        @if(session('error'))
            <div class="form-error" style="margin-bottom:16px;">{{ session('error') }}</div>
        @endif
        <div class="pay-now-card">
            <div class="pay-now-text">
                <h3>{{ __('order-detail.complete_your_payment') }}</h3>
                <p>{{ __('order-detail.complete_your_payment_desc') }}</p>
            </div>
            <button type="button" class="btn-solid" wire:click="payNow">
                {{ __('order-detail.pay_now') }}
            </button>
        </div>
    @endif

    {{-- Kartu konfirmasi "Pesanan Diterima" — hanya tampil saat status Dikirim. --}}
    @if($canConfirmReceived)
        <div class="receive-card">
            <div class="receive-text">
                <h3>{{ __('order-detail.received_title') }}</h3>
                <p>{{ __('order-detail.received_desc') }}</p>
            </div>
            <button type="button" class="btn-solid" wire:click="confirmReceived" wire:confirm="{{ __('order-detail.received_confirm') }}">
                {{ __('order-detail.received_button') }}
            </button>
        </div>
    @endif

    {{-- SHIPPING INFO --}}
    @unless($isPending)
        <div class="shipping-info-card">
            <div class="shipping-info-icon">
                <svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1"/><path d="M16 10h3l3 3v4h-6z"/><circle cx="6" cy="19" r="1.5"/><circle cx="18" cy="19" r="1.5"/></svg>
            </div>
            <div class="shipping-info-body">
                <div class="courier">{{ $shippingInfo['courier'] }}</div>

                @if(!empty($shippingInfo['status_text']))
                    <div class="status-line-text">
                        <span class="green-dot"></span>
                        {{ $shippingInfo['status_text'] }}
                    </div>
                @endif

                {{-- Nomor resi: tampil kalau admin sudah mengisinya --}}
                @if(!empty($shippingInfo['tracking_number']))
                    <div style="margin-top:8px; font-size:12.5px; color:var(--muted);">
                        {{ __('shipping.tracking_number_label') }}:
                        <strong style="color:var(--ink); letter-spacing:0.3px;">{{ $shippingInfo['tracking_number'] }}</strong>
                        @if($shippingInfo['is_demo_tracking'])
                            <span style="display:inline-block; margin-left:6px; padding:2px 8px; border-radius:20px; font-size:10px; font-weight:700; letter-spacing:0.4px; text-transform:uppercase; background:rgba(201,152,46,0.14); color:#9a7220;">{{ __('shipping.demo_badge') }}</span>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endunless

    <div class="order-detail-layout">

        {{-- LEFT --}}
        <div>
            <div class="order-card">
                <h3>{{ __('order-detail.items_ordered') }}</h3>
                @foreach($items as $item)
                    <div class="order-item-row" wire:key="order-item-{{ $item['order_item_id'] }}">
                        <input type="checkbox" checked style="pointer-events:none;">
                        <div class="order-item-thumb">
                            <img src="{{ $item['image'] }}" alt="{{ $item['name'] }}">
                        </div>
                        <div class="order-item-body">
                            <div>
                                <h4>{{ $item['name'] }}</h4>
                                <div class="meta">{{ __('order-detail.color') }}: {{ \App\Support\ColorName::translate($item['color']) }}</div>
                                <div class="meta">{{ __('order-detail.size') }}: {{ $item['size'] }}</div>
                            </div>
                            <div>
                                <div class="order-item-qty">{{ __('order-detail.qty') }} {{ $item['qty'] }}</div>
                                <div class="order-item-price">Rp {{ number_format($item['price'], 0, ',', '.') }}</div>

                                {{-- Ulasan: hanya untuk pesanan yang sudah diterima --}}
                                @if($isCompleted && $item['reviewable'])
                                    <div class="rv-area">
                                        @if($item['review_rating'])
                                            <span class="rv-done-label">{{ __('order-detail.review_yours') }}</span>
                                            <span class="rv-stars">
                                                @for($i = 1; $i <= 5; $i++)
                                                    <svg viewBox="0 0 24 24" class="{{ $i <= $item['review_rating'] ? 'on' : '' }}"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                                @endfor
                                            </span>
                                            <button type="button" class="rv-edit-link" wire:click="openReview({{ $item['order_item_id'] }})">
                                                {{ __('order-detail.review_edit') }}
                                            </button>
                                        @else
                                            <button type="button" class="rv-btn" wire:click="openReview({{ $item['order_item_id'] }})">
                                                {{ __('order-detail.review_button') }}
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- SHOPPING ADDRESS --}}
            <div class="order-card">
                <h3>{{ __('order-detail.shopping_address') }}</h3>
                <div class="info-row">
                    <div class="info-icon">
                        <svg viewBox="0 0 24 24"><path d="M12 21s-7-6.5-7-11a7 7 0 0114 0c0 4.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    </div>
                    <div>
                        <div class="title">{{ $address['name'] }}</div>
                        <div class="desc">{{ $address['full_address'] }} · {{ $address['phone'] }}</div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-icon">
                        <svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1"/><path d="M16 10h3l3 3v4h-6z"/><circle cx="6" cy="19" r="1.5"/><circle cx="18" cy="19" r="1.5"/></svg>
                    </div>
                    <div>
                        <div class="title">{{ $address['shipping_method'] }}</div>
                        <div class="desc">{{ $address['shipping_desc'] }}</div>
                    </div>
                </div>
            </div>

            {{-- PAYMENT --}}
            <div class="order-card">
                <h3>{{ __('order-detail.payment') }}</h3>
                <div class="info-row">
                    <div class="info-icon">
                        <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </div>
                    <div>
                        <div class="title">{{ $payment['method'] }}</div>
                        <div class="desc">{{ $payment['note'] }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- RIGHT --}}
        <div>
            <div class="order-card payment-summary-card">
                <h3>{{ __('order-detail.payment_summary') }}</h3>
                <div class="summary-row">
                    <span class="label">{{ __('order-detail.subtotal') }}</span>
                    <span class="value">Rp {{ number_format($paymentSummary['subtotal'], 0, ',', '.') }}</span>
                </div>
                <div class="summary-row">
                    <span class="label">{{ __('order-detail.shipping') }}</span>
                    <span class="value">{{ $paymentSummary['shipping'] > 0 ? 'Rp ' . number_format($paymentSummary['shipping'], 0, ',', '.') : __('order-detail.free') }}</span>
                </div>

                {{-- Baris Pajak: hanya tampil untuk pesanan lama yang masih punya pajak --}}
                @if(($paymentSummary['tax'] ?? 0) > 0)
                    <div class="summary-row">
                        <span class="label">{{ __('order-detail.estimated_taxes') }}</span>
                        <span class="value">Rp {{ number_format($paymentSummary['tax'], 0, ',', '.') }}</span>
                    </div>
                @endif

                {{-- Baris Diskon: hanya tampil kalau order ini memakai promo --}}
                @if(($paymentSummary['discount'] ?? 0) > 0)
                    <div class="summary-row">
                        <span class="label">
                            {{ __('checkout-promo.discount') }}@if($paymentSummary['promo_code']) ({{ $paymentSummary['promo_code'] }})@endif
                        </span>
                        <span class="value">- Rp {{ number_format($paymentSummary['discount'], 0, ',', '.') }}</span>
                    </div>
                @endif

                <hr class="summary-divider">

                <div class="summary-total-row">
                    <span class="label">{{ $isPending ? __('order-detail.total_due') : __('order-detail.total_paid') }}</span>
                    <span class="value">Rp {{ number_format($paymentSummary['total_paid'], 0, ',', '.') }}</span>
                </div>
            </div>

            <div class="help-card">
                <div class="chat-icon">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                </div>
                <h4>{{ __('order-detail.trouble_heading') }}</h4>
                <p>{{ __('order-detail.trouble_desc') }}</p>
                {{-- [FIX] Tombol sekarang menuju halaman Chat (route 'chat'), sebelumnya href="#" --}}
                <a href="{{ route('chat') }}" class="chat-btn">{{ __('order-detail.chat_with_us') }}</a>
            </div>

            @if($isCompleted)
                <div class="order-card">
                    <h3>{{ __('order-detail.refund_heading') }}</h3>
                    <p class="refund-desc">{{ __('order-detail.refund_desc') }}</p>
                    <a href="{{ route('refund.request', $orderId) }}" class="refund-btn">{{ __('order-detail.request_refund') }}</a>
                </div>
            @endif
        </div>

    </div>

    {{-- POP-UP ULASAN --}}
    @if($showReviewModal)
        <div class="rv-overlay" wire:click.self="closeReview" x-data x-on:keydown.escape.window="$wire.closeReview()">
            <div class="rv-modal">
                <h3>{{ $reviewTarget['is_edit'] ? __('order-detail.review_modal_title_edit') : __('order-detail.review_modal_title') }}</h3>

                <div class="rv-target">
                    <div class="thumb">
                        <img src="{{ $reviewTarget['image'] }}" alt="{{ $reviewTarget['name'] }}">
                    </div>
                    <div>
                        <div class="name">{{ $reviewTarget['name'] }}</div>
                        <div class="meta">{{ __('order-detail.color') }}: {{ \App\Support\ColorName::translate($reviewTarget['color']) }} · {{ __('order-detail.size') }}: {{ $reviewTarget['size'] }}</div>
                    </div>
                </div>

                <span class="rv-label">{{ __('order-detail.review_rating_label') }}</span>
                <div class="rv-picker">
                    @for($i = 1; $i <= 5; $i++)
                        <button type="button" wire:click="setRating({{ $i }})" aria-label="{{ __('order-detail.review_star_label', ['count' => $i]) }}">
                            <svg viewBox="0 0 24 24" class="{{ $i <= $reviewRating ? 'on' : '' }}"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        </button>
                    @endfor
                </div>
                @error('reviewRating') <div class="rv-error">{{ $message }}</div> @enderror

                <div class="rv-field" x-data="{ len: {{ mb_strlen($reviewComment) }} }">
                    <label class="rv-label" for="review-comment">{{ __('order-detail.review_comment_label') }}</label>
                    <textarea id="review-comment" wire:model="reviewComment" maxlength="500"
                              placeholder="{{ __('order-detail.review_comment_placeholder') }}"
                              x-on:input="len = $event.target.value.length"></textarea>
                    <div class="rv-counter"><span x-text="len"></span>/500</div>
                    @error('reviewComment') <div class="rv-error">{{ $message }}</div> @enderror
                </div>

                @if($reviewError)
                    <div class="rv-error">{{ $reviewError }}</div>
                @endif

                <div class="rv-actions">
                    <button type="button" class="rv-btn-cancel" wire:click="closeReview">{{ __('order-detail.review_cancel') }}</button>
                    <button type="button" class="rv-btn-save" wire:click="saveReview">
                        {{ $reviewTarget['is_edit'] ? __('order-detail.review_save') : __('order-detail.review_submit') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- [FIX] Listener event snap-pay, sama polanya dengan Checkout, tapi
         setelah selesai cukup reload halaman ini (bukan redirect ke beranda)
         supaya pelanggan langsung melihat status terbaru order ini. --}}
    <script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('snap-pay', ({ token, orderNumber }) => {
            window.snap.pay(token, {
                onSuccess: function (result) {
                    window.location.reload();
                },
                onPending: function (result) {
                    window.location.reload();
                },
                onError: function (result) {
                    window.location.reload();
                },
                onClose: function () {
                    // User menutup popup lagi, order tetap pending.
                }
            });
        });
    });
    </script>
</div>