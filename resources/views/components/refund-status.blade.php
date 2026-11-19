<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use App\Models\Order;
use App\Models\RefundRequest;

new class extends Component {
    public string $orderId = '';
    public string $submittedOn = '';

    public array $steps = [];
    public array $item = [];
    public array $refundDetails = [];
    public array $summary = [];
    public ?string $reasonLabel = null;
    public ?string $reasonDetail = null;
    public ?string $adminResponse = null;
    public int $photosCount = 0;

    public function mount(string $orderId): void
    {
        $order = Order::with('items')
            ->where('order_number', ltrim($orderId, '#'))
            ->first();

        abort_if(!$order, 404);
        abort_if($order->user_id !== Auth::id(), 403);

        $refund = RefundRequest::where('order_id', $order->id)->first();
        abort_if(!$refund, 404);

        $this->orderId = $order->order_number;

        $submittedAt = $refund->created_at;
        $this->submittedOn = $submittedAt->translatedFormat('j F Y');

        $this->reasonLabel = __('refund-request.reason_' . $refund->reason);
        $this->reasonDetail = $refund->detail ?: null;
        $this->adminResponse = $refund->admin_response ?: null;
        $this->photosCount = count($refund->photos ?? []);

        // ============================================================
        // Stepper dibangun dari kolom `status` di tabel refund_requests
        // (under_review | approved | rejected | refunded), jadi kalau admin
        // memutuskan di halaman Notifikasi Admin, halaman ini ikut berubah
        // saat di-reload.
        // ============================================================
        $status = $refund->status;

        if ($status === 'rejected') {
            $this->steps = [
                [
                    'key' => 'submitted',
                    'label' => __('refund-status.request_submitted'),
                    'time' => $submittedAt->format('j M, g:i A'),
                    'status' => 'done',
                ],
                [
                    'key' => 'review',
                    'label' => __('refund-status.under_review'),
                    'time' => $submittedAt->format('j M, g:i A'),
                    'status' => 'done',
                ],
                [
                    'key' => 'rejected',
                    'label' => __('refund-status.rejected'),
                    'time' => $refund->updated_at->format('j M, g:i A'),
                    'status' => 'done',
                ],
            ];
        } else {
            $this->steps = [
                [
                    'key' => 'submitted',
                    'label' => __('refund-status.request_submitted'),
                    'time' => $submittedAt->format('j M, g:i A'),
                    'status' => 'done',
                ],
                [
                    'key' => 'review',
                    'label' => __('refund-status.under_review'),
                    'time' => $submittedAt->format('j M, g:i A'),
                    'status' => $status === 'under_review' ? 'current' : 'done',
                ],
                [
                    'key' => 'approved',
                    'label' => __('refund-status.approved'),
                    'time' => $refund->approved_at
                        ? $refund->approved_at->format('j M, g:i A')
                        : __('refund-status.estimated') . ' ' . $submittedAt->copy()->addDays(4)->format('j M'),
                    'status' => in_array($status, ['approved', 'refunded']) ? 'done' : 'pending',
                ],
                [
                    'key' => 'refunded',
                    'label' => __('refund-status.refunded'),
                    'time' => $refund->refunded_at
                        ? $refund->refunded_at->format('j M, g:i A')
                        : __('refund-status.estimated') . ' ' . $submittedAt->copy()->addDays(7)->format('j M'),
                    'status' => $status === 'refunded' ? 'done' : ($status === 'approved' ? 'current' : 'pending'),
                ],
            ];
        }

        $firstItem = $order->items->first();
        $this->item = $firstItem ? [
            'name' => $firstItem->name,
            'color' => $firstItem->color,
            'size' => $firstItem->size,
            'qty' => $firstItem->qty,
            'price' => $firstItem->price * $firstItem->qty,
            'image' => $firstItem->image,
        ] : [
            'name' => '-', 'color' => '-', 'size' => '-', 'qty' => 1, 'price' => $refund->amount, 'image' => '',
        ];

        $this->refundDetails = [
            'method' => $refund->refund_method === 'store_credit'
                ? __('refund-status.store_credit')
                : __('refund-status.original_payment_method'),
            'submitted_on' => $submittedAt->format('j F Y, H:i'),
            'processing_time' => __('refund-status.processing_time_value'),
        ];

        $this->summary = [
            'item_price' => $refund->amount,
            'shipping' => 0,
            'total' => $refund->amount,
        ];
    }

    public function getDoneCountProperty(): int
    {
        return count(array_filter($this->steps, fn($s) => $s['status'] === 'done'));
    }

    /**
     * Lebar garis progres tracker, dibatasi maksimal 100%.
     * Kalau semua step sudah 'done', garis penuh pas 100%.
     */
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
};
?>

<div class="refund-status-wrap">

    <div class="refund-status-head">
        <h1>{{ __('refund-status.page_title') }}</h1>
        <div class="meta">
            {{ __('refund-status.order') }} <strong>#{{ $orderId }}</strong> · {{ __('refund-status.submitted_on') }} {{ $submittedOn }}
        </div>
    </div>

    {{-- STEPPER --}}
    <div class="rs-status-card">
        <div class="rs-stepper">
            <div class="rs-line">
                <div class="rs-line-fill" style="width: {{ $this->progressPercent }}%"></div>
            </div>

            @foreach($steps as $step)
                <div class="rs-step {{ $step['status'] }}">
                    <div class="dot">
                        @if($step['key'] === 'rejected')
                            <svg viewBox="0 0 24 24"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        @elseif($step['status'] === 'done')
                            <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                        @elseif($step['key'] === 'review')
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
                        @elseif($step['key'] === 'approved')
                            <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                        @else
                            <svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="14" rx="2"/><path d="M3 11h18M8 7V5a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                        @endif
                    </div>
                    <div class="label">{{ $step['label'] }}</div>
                    <div class="time">{{ $step['time'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="refund-status-layout">

        {{-- LEFT --}}
        <div>
            <div class="rs-card">
                <h3>{{ __('refund-status.item_under_refund') }}</h3>
                <div class="rs-item-row">
                    <div class="rs-item-thumb">
                        <img src="{{ $item['image'] }}" alt="{{ $item['name'] }}">
                    </div>
                    <div class="rs-item-body">
                        <div>
                            <h4>{{ $item['name'] }}</h4>
                            <div class="meta">{{ __('refund-status.color') }}: {{ $item['color'] }}</div>
                            <div class="meta">{{ __('refund-status.size') }}: {{ $item['size'] }}</div>
                        </div>
                        <div>
                            <div class="rs-item-qty">{{ __('refund-status.qty') }} {{ $item['qty'] }}</div>
                            <div class="rs-item-price">Rp {{ number_format($item['price'], 0, ',', '.') }}</div>
                        </div>
                    </div>
                </div>

                @if($reasonLabel)
                    <div class="rs-reason-box">
                        <div class="reason-title">{{ $reasonLabel }}</div>
                        @if($reasonDetail)
                            <div class="reason-detail">"{{ $reasonDetail }}"</div>
                        @endif
                    </div>
                @endif

                @if($photosCount > 0)
                    <div class="rs-photo-row">
                        @for($i = 0; $i < $photosCount; $i++)
                            <div class="rs-photo-placeholder">
                                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                            </div>
                        @endfor
                    </div>
                @endif
            </div>

            <div class="rs-card">
                <h3>{{ __('refund-status.refund_details') }}</h3>
                <div class="rs-detail-row">
                    <span class="label">{{ __('refund-status.refund_method') }}</span>
                    <span class="value">{{ $refundDetails['method'] }}</span>
                </div>
                <div class="rs-detail-row">
                    <span class="label">{{ __('refund-status.submitted_on') }}</span>
                    <span class="value">{{ $refundDetails['submitted_on'] }}</span>
                </div>
                <div class="rs-detail-row">
                    <span class="label">{{ __('refund-status.estimated_processing_time') }}</span>
                    <span class="value">{{ $refundDetails['processing_time'] }}</span>
                </div>
            </div>

            <div class="rs-card">
                <h3>{{ __('refund-status.response_from_team') }}</h3>
                <div class="rs-response-box">{{ $adminResponse ?: __('refund-status.no_response_yet') }}</div>
            </div>
        </div>

        {{-- RIGHT --}}
        <div>
            <div class="rs-card">
                <h3>{{ __('refund-status.refund_summary') }}</h3>
                <div class="rs-summary-row">
                    <span class="label">{{ __('refund-status.item_price') }}</span>
                    <span class="value">Rp {{ number_format($summary['item_price'], 0, ',', '.') }}</span>
                </div>
                <div class="rs-summary-row">
                    <span class="label">{{ __('refund-status.shipping') }}</span>
                    <span class="value">{{ __('refund-status.free') }}</span>
                </div>

                <hr class="rs-summary-divider">

                <div class="rs-summary-total-row">
                    <span class="label">{{ __('refund-status.total_paid') }}</span>
                    <span class="value">Rp {{ number_format($summary['total'], 0, ',', '.') }}</span>
                </div>
            </div>

            <div class="rs-help-card">
                <div class="chat-icon">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                </div>
                <h4>{{ __('refund-status.have_questions') }}</h4>
                <p>{{ __('refund-status.have_questions_desc') }}</p>
                <a href="{{ route('chat') }}" class="chat-btn">{{ __('refund-status.chat_with_us') }}</a>
            </div>
        </div>

    </div>
</div>