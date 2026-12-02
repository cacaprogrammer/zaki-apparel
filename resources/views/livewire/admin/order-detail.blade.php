<?php

use Livewire\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\Order;
use App\Notifications\OrderStatusNotification;

new class extends Component {
    public Order $order;
    public string $status = '';
    public bool $justSaved = false;

    // Nomor resi yang diketik admin.
    public string $trackingInput = '';
    public bool $trackingSaved = false;
    public ?string $trackingError = null;

    public function mount(string $orderNumber): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);

        $this->order = Order::with(['user', 'items'])
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $this->status = $this->order->status;
        $this->trackingInput = (string) $this->order->tracking_number;
    }

    /**
     * Admin memasukkan nomor resi dari kurir. Hanya untuk pesanan yang sudah dibayar dan
     * belum selesai: tidak untuk pending, dibatalkan, atau sudah diterima. Dikunci di server.
     */
    public function saveTracking(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);
        abort_if($this->order->status === 'pending', 403);

        $this->trackingSaved = false;
        $this->trackingError = null;
        $this->justSaved = false;

        $this->order->refresh();

        if ($this->order->status === 'cancelled') {
            $this->trackingError = __('admin-shipping.cannot_edit_cancelled');
            return;
        }

        if ($this->order->status === 'delivered') {
            $this->trackingError = __('admin-shipping.cannot_edit_delivered');
            return;
        }

        // Rapikan dulu: tanpa spasi di pinggir, huruf besar semua.
        $this->trackingInput = strtoupper(trim($this->trackingInput));

        $this->validate([
            'trackingInput' => [
                'required',
                'string',
                'min:5',
                'max:40',
                'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('orders', 'tracking_number')->ignore($this->order->id),
            ],
        ], [
            'trackingInput.required' => __('admin-shipping.tracking_required'),
            'trackingInput.min' => __('admin-shipping.tracking_min'),
            'trackingInput.max' => __('admin-shipping.tracking_max'),
            'trackingInput.regex' => __('admin-shipping.tracking_format'),
            'trackingInput.unique' => __('admin-shipping.tracking_taken'),
        ]);

        $this->order->update(['tracking_number' => $this->trackingInput]);
        $this->order->refresh();

        $this->trackingSaved = true;
    }

    /**
     * INI BAGIAN KUNCI: begitu Admin klik "Save Changes", kita update
     * langsung baris `orders` yang sama yang dibaca halaman Order Detail
     * milik User. Tidak ada langkah sinkronisasi tambahan yang diperlukan
     * — status baru langsung kelihatan buat User saat dia reload halaman.
     *
     * abort_if di baris pertama mengunci di sisi server: kalaupun
     * dropdown/tombol berhasil dimunculkan lewat cara lain (mis. request
     * Livewire dipalsukan), order yang masih pending tetap tidak bisa
     * diubah statusnya.
     *
     * Status Dikirim/Diterima juga dikunci di server: nomor resi wajib sudah tersimpan.
     */
    public function saveStatus(): void
    {
        abort_if($this->order->status === 'pending', 403);

        $this->trackingSaved = false;
        $this->trackingError = null;

        $this->validate([
            'status' => 'required|in:processing,shipped,delivered,cancelled',
        ]);

        // Resi wajib sebelum status berubah ke Dikirim atau Diterima.
        $this->order->refresh();

        if (in_array($this->status, ['shipped', 'delivered'], true) && empty($this->order->tracking_number)) {
            $this->addError('status', __('admin-shipping.resi_required'));
            return;
        }

        $previousStatus = $this->order->status;

        $timestampField = match ($this->status) {
            'processing' => 'processing_at',
            'shipped' => 'shipped_at',
            'delivered' => 'delivered_at',
            'cancelled' => 'cancelled_at',
        };

        $updateData = [
            'status' => $this->status,
        ];

        // Isi timestamp tahap ini cuma kalau belum pernah diisi sebelumnya,
        // supaya kalau Admin bolak-balik ganti status, waktu asli tiap
        // tahap tidak tertimpa terus-menerus.
        if (is_null($this->order->{$timestampField})) {
            $updateData[$timestampField] = now();
        }

        DB::transaction(function () use ($updateData, $previousStatus) {
            $this->order->update($updateData);

            // Kuota promo mengikuti status order: dibatalkan = kuota kembali,
            // dibuka lagi dari status batal = kuota terpakai lagi.
            if ($previousStatus !== 'cancelled' && $this->status === 'cancelled') {
                $this->order->releasePromoQuota();
            } elseif ($previousStatus === 'cancelled' && $this->status !== 'cancelled') {
                $this->order->reservePromoQuota();
            }

            // Stok produk mengikuti status order: dibatalkan = stok yang tadinya
            // sudah dikurangi dikembalikan (restoreStock tidak melakukan apa-apa
            // kalau stok order ini belum pernah dikurangi). Dibuka lagi dari status
            // batal dan pesanan sudah dibayar = stok dikurangi lagi.
            if ($previousStatus !== 'cancelled' && $this->status === 'cancelled') {
                $this->order->restoreStock();
            } elseif (
                $previousStatus === 'cancelled'
                && $this->status !== 'cancelled'
                && $this->order->payment_status === 'paid'
            ) {
                $this->order->deductStock();
            }
        });

        $this->order->refresh();

        // Beri tahu pelanggan hanya kalau status benar-benar berubah.
        // Kegagalan mengirim notifikasi tidak boleh menggagalkan penyimpanan status.
        if ($previousStatus !== $this->order->status) {
            try {
                $this->order->user?->notify(new OrderStatusNotification($this->order, $this->order->status));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->justSaved = true;
    }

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

    /**
     * Tracker visual (read-only) berdasarkan status TERSIMPAN di database
     * saat ini — sama persis logikanya dengan yang dipakai di Order Detail
     * milik User, biar dua halaman selalu konsisten.
     */
    public function getStepsProperty(): array
    {
        $order = $this->order;

        if ($order->status === 'pending') {
            return [
                ['key' => 'placed', 'label' => __('order-detail.order_placed'), 'time' => $order->created_at->format('j M, H:i'), 'status' => 'done'],
                ['key' => 'awaiting_payment', 'label' => __('order-detail.awaiting_payment'), 'time' => __('order-detail.awaiting_payment_time'), 'status' => 'current'],
            ];
        }

        if ($order->status === 'cancelled') {
            return [
                ['key' => 'placed', 'label' => __('order-detail.order_placed'), 'time' => $order->created_at->format('j M, H:i'), 'status' => 'done'],
                ['key' => 'cancelled', 'label' => __('order-detail.cancelled'), 'time' => $order->cancelled_at?->format('j M, H:i') ?? '-', 'status' => 'done'],
            ];
        }

        $statusOrder = ['processing', 'shipped', 'delivered'];
        $currentIndex = array_search($order->status, $statusOrder);

        $stepStatus = function (int $idx) use ($currentIndex) {
            if ($currentIndex === false) return 'pending';
            if ($currentIndex > $idx) return 'done';
            if ($currentIndex === $idx) return $idx === 2 ? 'done' : 'current';
            return 'pending';
        };

        return [
            ['key' => 'placed', 'label' => __('order-detail.order_placed'), 'time' => $order->created_at->format('j M, H:i'), 'status' => 'done'],
            ['key' => 'processing', 'label' => __('order-detail.processing'), 'time' => $order->processing_at?->format('j M, H:i') ?? '-', 'status' => $stepStatus(0)],
            ['key' => 'shipped', 'label' => __('order-detail.shipped'), 'time' => $order->shipped_at?->format('j M, H:i') ?? '-', 'status' => $stepStatus(1)],
            ['key' => 'delivered', 'label' => __('order-detail.delivered'), 'time' => $order->delivered_at?->format('j M, H:i') ?? '-', 'status' => $stepStatus(2)],
        ];
    }
};
?>

<div>
    <div class="admin-breadcrumb">
        <a href="{{ route('admin.orders') }}">{{ __('admin-orders.page_title') }}</a>
        <svg viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg>
        <span>#{{ $order->order_number }}</span>
    </div>

    <div class="admin-page-head">
        <div>
            <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                <h1 style="margin:0;">{{ __('admin-orders.order_number_title', ['number' => $order->order_number]) }}</h1>
                <span class="admin-status-pill-lg {{ $order->status }}">{{ __('admin-orders.status_' . $order->status) }}</span>
            </div>
            <p style="margin-top:6px;">{{ __('admin-orders.created_at_label', ['date' => $order->created_at->translatedFormat('j F Y, H:i')]) }}</p>
        </div>
        @if($justSaved)
            <div style="align-self:center; font-size:12.5px; font-weight:600; color:var(--green);">
                {{ __('admin-orders.status_updated') }}
            </div>
        @endif
    </div>

    <div class="admin-grid-layout">
        {{-- LEFT --}}
        <div>
            <div class="admin-card">
                <div class="head-row"><h2>{{ __('admin-orders.shipping_status') }}</h2></div>
                <div class="admin-tracker">
                    @foreach($this->steps as $step)
                        <div class="step {{ $step['status'] }}">
                            <div class="node">
                                @if($step['status'] === 'done')
                                    <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                                @elseif($step['status'] === 'current')
                                    <span></span>
                                @endif
                            </div>
                            <div class="lbl">{{ $step['label'] }}</div>
                            <div class="date">{{ $step['time'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="admin-card">
                <div class="head-row"><h2>{{ __('admin-orders.order_items') }}</h2></div>
                <table class="admin-table" style="border:none;">
                    <thead>
                        <tr>
                            <th>{{ __('admin-orders.col_product') }}</th>
                            <th>{{ __('admin-orders.item_price') }}</th>
                            <th>{{ __('admin-orders.item_qty') }}</th>
                            <th>{{ __('admin-orders.item_subtotal') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($order->items as $item)
                            <tr>
                                <td>
                                    <div class="admin-item-cell">
                                        <div class="thumb">
                                            @if($item->image)
                                                <img src="{{ $item->image }}" alt="{{ $item->name }}">
                                            @endif
                                        </div>
                                        <div>
                                            <div class="name">{{ $item->name }}</div>
                                            <div class="variant">{{ $item->color }} · {{ __('order-detail.size') }} {{ $item->size }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>Rp {{ number_format($item->price, 0, ',', '.') }}</td>
                                <td>{{ $item->qty }}</td>
                                <td>Rp {{ number_format($item->price * $item->qty, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div style="margin-top:8px;">
                    <div class="admin-summary-row"><span class="lbl">{{ __('order-detail.subtotal') }}</span><span>Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span></div>
                    <div class="admin-summary-row"><span class="lbl">{{ __('order-detail.shipping') }}</span><span>{{ $order->shipping_cost > 0 ? 'Rp ' . number_format($order->shipping_cost, 0, ',', '.') : __('order-detail.free') }}</span></div>

                    {{-- Baris Pajak: hanya tampil untuk pesanan lama yang masih punya pajak --}}
                    @if($order->tax > 0)
                        <div class="admin-summary-row"><span class="lbl">{{ __('order-detail.estimated_taxes') }}</span><span>Rp {{ number_format($order->tax, 0, ',', '.') }}</span></div>
                    @endif

                    {{-- Baris Diskon: hanya tampil kalau order ini memakai promo --}}
                    @if($order->discount > 0)
                        <div class="admin-summary-row">
                            <span class="lbl">{{ __('admin-orders.discount') }}@if($order->promo_code) ({{ $order->promo_code }})@endif</span>
                            <span>- Rp {{ number_format($order->discount, 0, ',', '.') }}</span>
                        </div>
                    @endif

                    <div class="admin-summary-row total"><span class="lbl">{{ __('order-detail.total_paid') }}</span><span>Rp {{ number_format($order->total, 0, ',', '.') }}</span></div>
                </div>
            </div>
        </div>

        {{-- RIGHT --}}
        <div>
            <div class="admin-card">
                <div class="head-row"><h2>{{ __('admin-orders.customer') }}</h2></div>
                <div class="admin-cust-header">
                    <div class="avatar">{{ $this->initials($order->user->name ?? null) }}</div>
                    <div>
                        <div class="name">{{ $order->user->name ?? '-' }}</div>
                        @if($order->user)
                            <div class="since">{{ __('admin-orders.customer_since', ['date' => $order->user->created_at->translatedFormat('M Y')]) }}</div>
                        @endif
                    </div>
                </div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 7l10 6 10-6"/></svg></div>
                    <div class="txt"><div class="lbl">{{ __('admin-orders.email') }}</div><div class="val">{{ $order->user->email ?? '-' }}</div></div>
                </div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3.1-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.4 2.1L8.1 9.7a16 16 0 0 0 6.2 6.2l1.2-1.2a2 2 0 0 1 2.1-.4c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.7 2z"/></svg></div>
                    <div class="txt"><div class="lbl">{{ __('admin-orders.phone') }}</div><div class="val">{{ $order->shipping_phone ?? '-' }}</div></div>
                </div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M21 10c0 6-9 12-9 12s-9-6-9-12a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></div>
                    <div class="txt"><div class="lbl">{{ __('admin-orders.shipping_address') }}</div><div class="val">{{ $order->shipping_address ?? '-' }}</div></div>
                </div>
            </div>

            <div class="admin-card">
                <div class="head-row"><h2>{{ __('order-detail.payment') }}</h2></div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></div>
                    <div class="txt"><div class="lbl">{{ __('admin-orders.method') }}</div><div class="val">{{ $this->paymentMethodLabel($order->payment_method) }}</div></div>
                </div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/></svg></div>
                    <div class="txt">
                        <div class="lbl">{{ __('admin-orders.payment_status_label') }}</div>
                        <div class="val" style="color:{{ $order->payment_status === 'paid' ? 'var(--green)' : 'var(--red)' }};">
                            {{ $order->payment_status === 'paid' ? __('admin-orders.paid') : __('admin-orders.unpaid') }}
                        </div>
                    </div>
                </div>
            </div>

            {{-- KARTU PENGIRIMAN: kurir pilihan pembeli, lokasi tujuan, berat, dan nomor resi yang diisi admin --}}
            <div class="admin-card">
                <div class="head-row"><h2>{{ __('admin-shipping.card_title') }}</h2></div>

                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1"/><path d="M16 10h3l3 3v4h-6z"/><circle cx="6" cy="19" r="1.5"/><circle cx="18" cy="19" r="1.5"/></svg></div>
                    <div class="txt">
                        <div class="lbl">{{ __('admin-shipping.courier') }}</div>
                        <div class="val">{{ $order->shipping_courier ? $order->shipping_courier . ' · ' . $order->shipping_service : '-' }}</div>
                    </div>
                </div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M21 10c0 6-9 12-9 12s-9-6-9-12a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg></div>
                    <div class="txt">
                        <div class="lbl">{{ __('admin-shipping.destination') }}</div>
                        <div class="val">{{ $order->shipping_destination_label ?: '-' }}</div>
                    </div>
                </div>
                <div class="admin-info-row">
                    <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg></div>
                    <div class="txt">
                        <div class="lbl">{{ __('admin-shipping.weight') }}</div>
                        <div class="val">{{ $order->shipping_weight ? number_format($order->shipping_weight, 2, ',', '.') . ' kg' : '-' }}</div>
                    </div>
                </div>

                @if(in_array($order->status, ['processing', 'shipped'], true))
                    {{-- Admin mengetik nomor resi dari kurir, lalu menyimpannya --}}
                    <div class="admin-field" style="margin-top:14px;">
                        <label>{{ __('admin-shipping.tracking_number') }}</label>
                        <input type="text" wire:model="trackingInput" maxlength="40" autocomplete="off"
                               placeholder="{{ __('admin-shipping.tracking_placeholder') }}"
                               style="width:100%; padding:10px 12px; border:1.5px solid var(--line, #e5dfd3); border-radius:8px; font-size:13px; font-family:inherit; background:#fff;">
                        @error('trackingInput') <div class="admin-error-text">{{ $message }}</div> @enderror
                        @if($trackingError)
                            <div class="admin-error-text">{{ $trackingError }}</div>
                        @endif
                        <div style="font-size:11.5px; color:var(--muted); line-height:1.5; margin-top:6px;">{{ __('admin-shipping.tracking_help') }}</div>
                    </div>

                    <button type="button" class="admin-btn-primary" style="width:100%; justify-content:center; margin-top:10px;" wire:click="saveTracking">
                        <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                        {{ __('admin-shipping.save_tracking') }}
                    </button>

                    @if($trackingSaved)
                        <div style="font-size:12.5px; font-weight:600; color:var(--green); margin-top:10px;">{{ __('admin-shipping.tracking_saved') }}</div>
                    @endif
                @else
                    {{-- Pending, dibatalkan, atau sudah diterima: nomor resi hanya ditampilkan --}}
                    <div class="admin-info-row">
                        <div class="icon-box"><svg viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h10"/></svg></div>
                        <div class="txt">
                            <div class="lbl">{{ __('admin-shipping.tracking_number') }}</div>
                            <div class="val">
                                @if($order->tracking_number)
                                    {{ $order->tracking_number }}
                                @else
                                    <span style="color:var(--muted);">{{ __('admin-shipping.no_tracking') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{--
                KARTU "UPDATE STATUS" — INI BAGIAN YANG DIPERBAIKI.
                Selama order masih pending (belum dibayar), admin tidak
                boleh mengubah status secara manual. Dropdown & tombol
                Save Changes disembunyikan dan diganti kalimat penjelasan.
                Server-side sudah dikunci juga lewat abort_if() di saveStatus().
            --}}
            <div class="admin-card">
                <div class="head-row"><h2>{{ __('admin-orders.update_status') }}</h2></div>

                @if($order->status === 'pending')
                    <p style="font-size:12.5px; color:var(--muted); line-height:1.6; margin:0;">
                        {{ __('admin-orders.pending_locked') }}
                    </p>
                @else
                    <div class="admin-field">
                        <label>{{ __('admin-orders.col_status') }}</label>
                        <select wire:model="status">
                            <option value="processing">{{ __('admin-orders.status_processing') }}</option>
                            <option value="shipped">{{ __('admin-orders.status_shipped') }}</option>
                            <option value="delivered">{{ __('admin-orders.status_delivered') }}</option>
                            <option value="cancelled">{{ __('admin-orders.status_cancelled') }}</option>
                        </select>
                        <div style="font-size:11.5px; color:var(--muted); line-height:1.5; margin-top:6px;">{{ __('admin-shipping.status_hint') }}</div>
                        @error('status') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>

                    <button type="button" class="admin-btn-primary" style="width:100%; justify-content:center;" wire:click="saveStatus">
                        <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                        {{ __('admin-orders.save_changes') }}
                    </button>
                @endif
            </div>
        </div>
    </div>
</div>