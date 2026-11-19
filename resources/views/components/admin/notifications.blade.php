<?php

use Livewire\Component;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\Auth;
use App\Models\AdminNotification;
use App\Models\RefundRequest;

new class extends Component {
    public int $limit = 30;

    // State panel konfirmasi Setujui / Tolak
    public ?int $actionId = null;
    public string $actionType = ''; // approve | reject
    public string $adminNote = '';

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    protected function authorizeAdmin(): void
    {
        abort_unless(Auth::check() && Auth::user()->isAdmin(), 403);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return AdminNotification::whereNull('read_at')->count();
    }

    #[Computed]
    public function totalCount(): int
    {
        return AdminNotification::count();
    }

    #[Computed]
    public function groups()
    {
        return AdminNotification::with('refundRequest.order')
            ->latest()
            ->orderByDesc('id')
            ->limit(min($this->limit, 200))
            ->get()
            ->each(function ($n) {
                $n->setAttribute('time_label', $this->timeLabel($n->created_at));
                $n->setAttribute('display_title', $this->displayTitle($n));
                $n->setAttribute('display_message', $this->displayMessage($n));
            })
            ->groupBy(fn ($n) => $this->groupLabel($n->created_at));
    }

    /**
     * Judul & isi notifikasi refund disimpan di database sebagai teks jadi
     * (bahasa Indonesia). Supaya ikut berganti bahasa, untuk notifikasi refund
     * teksnya disusun ulang dari data yang ada; kalau formatnya tidak dikenali,
     * teks asli dari database dipakai apa adanya.
     */
    protected function displayTitle($n): string
    {
        $order = $n->refundRequest?->order;

        if ($n->type === 'refund' && $order) {
            return __('admin-notifications.refund_new_title', ['order' => $order->order_number]);
        }

        return $n->title;
    }

    protected function displayMessage($n): string
    {
        if ($n->type === 'refund'
            && preg_match('/^(.+) mengajukan refund senilai (Rp [\d\.,]+)\. Alasan: (.+?)\.?$/u', $n->message, $m)) {
            $reason = trim($m[3]);
            $key = 'admin-notifications.refund_reasons.' . $reason;
            $translated = __($key);

            return __('admin-notifications.refund_new_message', [
                'name' => $m[1],
                'amount' => $m[2],
                'reason' => $translated === $key ? $reason : $translated,
            ]);
        }

        return $n->message;
    }

    protected function groupLabel($date): string
    {
        if ($date->isToday()) {
            return __('admin-notifications.group_today');
        }
        if ($date->isYesterday()) {
            return __('admin-notifications.group_yesterday');
        }
        if ($date->greaterThanOrEqualTo(now()->startOfWeek())) {
            return __('admin-notifications.group_this_week');
        }

        return __('admin-notifications.group_older');
    }

    protected function timeLabel($date): string
    {
        $t = $date->copy()->locale(app()->getLocale());

        if ($t->isToday()) {
            return $t->diffForHumans();
        }
        if ($t->isYesterday()) {
            return __('admin-notifications.time_yesterday', ['time' => $t->format('H:i')]);
        }
        if ($t->greaterThanOrEqualTo(now()->startOfWeek())) {
            return ucfirst($t->translatedFormat('l, H:i'));
        }

        return $t->translatedFormat('j M Y, H:i');
    }

    public function loadMore(): void
    {
        $this->authorizeAdmin();
        $this->limit += 30;
    }

    public function markRead(int $id): void
    {
        $this->authorizeAdmin();
        AdminNotification::where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);

        $this->dispatch('notifications-updated');
    }

    public function markAllRead(): void
    {
        $this->authorizeAdmin();
        AdminNotification::whereNull('read_at')->update(['read_at' => now()]);

        $this->dispatch('notifications-updated');
    }

    public function openAction(int $id, string $type): void
    {
        $this->authorizeAdmin();
        abort_unless(in_array($type, ['approve', 'reject'], true), 422);

        $this->actionId = $id;
        $this->actionType = $type;
        $this->adminNote = '';
        $this->resetErrorBag();

        AdminNotification::where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);

        $this->dispatch('notifications-updated');
    }

    public function cancelAction(): void
    {
        $this->actionId = null;
        $this->actionType = '';
        $this->adminNote = '';
        $this->resetErrorBag();
    }

    public function confirmAction(): void
    {
        $this->authorizeAdmin();

        if ($this->actionId === null || !in_array($this->actionType, ['approve', 'reject'], true)) {
            return;
        }

        $this->validate(
            ['adminNote' => $this->actionType === 'reject' ? 'required|string|max:1000' : 'nullable|string|max:1000'],
            [
                'adminNote.required' => __('admin-notifications.reject_required'),
                'adminNote.max' => __('admin-notifications.note_max'),
            ]
        );

        $notification = AdminNotification::findOrFail($this->actionId);
        abort_if(!$notification->refund_request_id, 404);

        $note = trim($this->adminNote) !== '' ? trim($this->adminNote) : null;
        $approve = $this->actionType === 'approve';

        // Hanya pengajuan yang masih 'under_review' yang bisa diputuskan,
        // jadi kalau admin lain sudah memutuskan lebih dulu, tidak tertimpa.
        RefundRequest::where('id', $notification->refund_request_id)
            ->where('status', 'under_review')
            ->update([
                'status' => $approve ? 'approved' : 'rejected',
                'admin_response' => $note,
                'approved_at' => $approve ? now() : null,
            ]);

        $notification->update(['read_at' => $notification->read_at ?? now()]);

        $this->cancelAction();

        $this->dispatch('notifications-updated');
    }
};
?>

<div class="notif-page">
    @php
        $icons = [
            'order' => '<path d="M20 7 12 3 4 7v10l8 4 8-4z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/>',
            'stock' => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
            'payment' => '<circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/>',
            'customer' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.9 3.1-7 7-7s7 3.1 7 7"/><circle cx="17.5" cy="8.5" r="2.6"/><path d="M15.5 13.2c2.7.5 4.9 2.9 4.9 6.8"/>',
            'system' => '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>',
            'refund' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        ];
        $statusLabels = [
            'under_review' => __('admin-notifications.status_under_review'),
            'approved' => __('admin-notifications.status_approved'),
            'rejected' => __('admin-notifications.status_rejected'),
            'refunded' => __('admin-notifications.status_refunded'),
        ];
        $statusClasses = [
            'under_review' => 'pending',
            'approved' => 'approved',
            'rejected' => 'rejected',
            'refunded' => 'approved',
        ];
    @endphp

    <div class="page-head">
        <div>
            <h1>{{ __('admin-notifications.page_title') }}</h1>
            <p>{{ __('admin-notifications.subtitle', ['unread' => $this->unreadCount, 'total' => $this->totalCount]) }}</p>
        </div>
        @if($this->unreadCount > 0)
            <button type="button" class="btn-secondary" wire:click="markAllRead">
                <svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>
                {{ __('admin-notifications.mark_all_read') }}
            </button>
        @endif
    </div>

    @forelse($this->groups as $label => $items)
        <div class="section-card" wire:key="group-{{ $loop->index }}">
            <div class="date-label">{{ $label }}</div>

            @foreach($items as $n)
                @php $r = $n->refundRequest; @endphp

                <div class="notif-item {{ $n->read_at ? '' : 'unread' }}" wire:key="notif-{{ $n->id }}"
                     @if(!$n->read_at) wire:click="markRead({{ $n->id }})" @endif>

                    @if(!$n->read_at)
                        <div class="unread-dot"></div>
                    @else
                        <div class="spacer-dot"></div>
                    @endif

                    <div class="icon-box {{ isset($icons[$n->type]) ? $n->type : 'system' }}">
                        <svg viewBox="0 0 24 24">{!! $icons[$n->type] ?? $icons['system'] !!}</svg>
                    </div>

                    <div class="body">
                        <div class="top-line">
                            <h3>{{ $n->display_title }}</h3>
                            <span class="time">{{ $n->time_label }}</span>
                        </div>
                        <p>{{ $n->display_message }}</p>

                        @if($r)
                            @if($r->detail)
                                <div class="quote-note">{{ __('admin-notifications.customer_note', ['note' => $r->detail]) }}</div>
                            @endif

                            @if(!empty($r->photos))
                                <div class="photo-row" x-on:click.stop>
                                    @foreach($r->photos as $photo)
                                        <a href="{{ asset('storage/' . $photo) }}" target="_blank" rel="noopener" class="photo-thumb" title="{{ __('admin-notifications.photo_title') }}">
                                            <img src="{{ asset('storage/' . $photo) }}" alt="{{ __('admin-notifications.photo_alt') }}" loading="lazy">
                                        </a>
                                    @endforeach
                                </div>
                            @endif

                            @if($r->status === 'under_review')
                                @if($actionId === $n->id)
                                    <div class="action-panel" x-on:click.stop>
                                        <div class="action-title">
                                            {{ $actionType === 'approve' ? __('admin-notifications.confirm_approve_title') : __('admin-notifications.confirm_reject_title') }}
                                        </div>
                                        <textarea wire:model="adminNote" rows="3"
                                                  placeholder="{{ $actionType === 'approve' ? __('admin-notifications.note_placeholder_approve') : __('admin-notifications.note_placeholder_reject') }}"></textarea>
                                        @error('adminNote') <div class="field-error">{{ $message }}</div> @enderror

                                        <div class="notif-actions">
                                            <button type="button" class="{{ $actionType === 'approve' ? 'btn-approve' : 'btn-reject-solid' }}" wire:click="confirmAction">
                                                {{ $actionType === 'approve' ? __('admin-notifications.yes_approve') : __('admin-notifications.yes_reject') }}
                                            </button>
                                            <button type="button" class="btn-ghost" wire:click="cancelAction">{{ __('admin-notifications.cancel') }}</button>
                                        </div>
                                    </div>
                                @else
                                    <div class="notif-actions" x-on:click.stop>
                                        <button type="button" class="btn-approve" wire:click="openAction({{ $n->id }}, 'approve')">{{ __('admin-notifications.approve') }}</button>
                                        <button type="button" class="btn-reject" wire:click="openAction({{ $n->id }}, 'reject')">{{ __('admin-notifications.reject') }}</button>
                                        @if($r->order)
                                            <a class="btn-ghost" href="{{ route('admin.orders.show', $r->order->order_number) }}">{{ __('admin-notifications.view_order') }}</a>
                                        @endif
                                    </div>
                                @endif
                            @else
                                <div class="notif-actions" x-on:click.stop>
                                    <span class="status-badge {{ $statusClasses[$r->status] ?? 'pending' }}">{{ $statusLabels[$r->status] ?? $r->status }}</span>
                                    @if($r->order)
                                        <a class="btn-ghost" href="{{ route('admin.orders.show', $r->order->order_number) }}">{{ __('admin-notifications.view_order') }}</a>
                                    @endif
                                </div>
                                @if($r->admin_response)
                                    <div class="quote-note">{{ __('admin-notifications.admin_note', ['note' => $r->admin_response]) }}</div>
                                @endif
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @empty
        <div class="section-card">
            <div class="empty-note">{{ __('admin-notifications.empty') }}</div>
        </div>
    @endforelse

    @if($this->totalCount > $limit)
        <div class="load-more">
            <button type="button" class="btn-secondary" wire:click="loadMore">{{ __('admin-notifications.load_more') }}</button>
        </div>
    @endif
</div>