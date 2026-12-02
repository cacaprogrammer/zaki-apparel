<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

new class extends Component {
    public int $perPage = 20;

    // Data tampilan: notifikasi milik pengguna ini, dikelompokkan per hari.
    public function notificationData(): array
    {
        $user = Auth::user();

        $total = $user->notifications()->count();
        $items = $user->notifications()->latest()->limit($this->perPage)->get();

        $groups = [];

        foreach ($items as $n) {
            $date = $n->created_at;

            if ($date->isToday()) {
                $label = 'today';
            } elseif ($date->isYesterday()) {
                $label = 'yesterday';
            } elseif ($date->greaterThanOrEqualTo(now()->subDays(7)->startOfDay())) {
                $label = 'this_week';
            } else {
                $label = 'earlier';
            }

            $groups[$label][] = $n;
        }

        // Urutan kelompok dibuat tetap.
        $ordered = [];
        foreach (['today', 'yesterday', 'this_week', 'earlier'] as $label) {
            if (!empty($groups[$label])) {
                $ordered[$label] = $groups[$label];
            }
        }

        return [
            'groups' => $ordered,
            'unread' => $user->unreadNotifications()->count(),
            'has_more' => $total > $this->perPage,
        ];
    }

    // URL tujuan dibentuk saat ditampilkan dari nama route + parameter yang tersimpan.
    // Kalau route/parameternya tidak lengkap (mis. produk sudah dihapus), tidak ada tautan.
    public function notificationUrl(array $data): ?string
    {
        $route = $data['route'] ?? null;
        $params = $data['route_params'] ?? [];

        if (!$route || !Route::has($route)) {
            return null;
        }

        foreach ($params as $value) {
            if ($value === null || $value === '') {
                return null;
            }
        }

        try {
            return route($route, $params);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function loadMore(): void
    {
        $this->perPage += 20;
    }

    // Tandai satu notifikasi sudah dibaca lalu buka tujuannya.
    // Hanya notifikasi milik pengguna yang sedang login yang bisa dibuka.
    public function openNotification(string $id): void
    {
        $notification = Auth::user()->notifications()->where('id', $id)->first();

        if (!$notification) {
            return;
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $url = $this->notificationUrl($notification->data);

        if ($url) {
            $this->redirect($url);
        }
    }

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);

        // Memberi tahu penanda di navbar supaya angkanya langsung diperbarui.
        $this->dispatch('notifications-read');
    }
};
?>

@php
    $data = $this->notificationData();
    $unread = $data['unread'];
@endphp

<div class="notif-page" wire:poll.60s>

    <div class="notif-main-head">
        <div>
            <h2>{{ __('notifications.page_title') }}</h2>
            <div class="sub">{{ __('notifications.unread_count', ['count' => $unread]) }}</div>
        </div>
        @if($unread > 0)
            <button type="button" class="mark-all-read-btn" wire:click="markAllRead">{{ __('notifications.mark_all_read') }}</button>
        @endif
    </div>

    <div class="notif-scroll-area">
        @forelse($data['groups'] as $label => $items)
            <div class="notif-section">
                <div class="notif-date-label">{{ __('notifications.' . $label) }}</div>

                @foreach($items as $n)
                    @php
                        $d = $n->data;
                        $key = $d['key'] ?? '';
                        $params = $d['params'] ?? [];
                        $kind = $d['kind'] ?? 'order';
                        $known = Lang::has('notifications.items.' . $key . '.title');
                        $url = $this->notificationUrl($d);
                        $isUnread = $n->read_at === null;

                        if (!$url) {
                            $ctaLabel = null;
                        } elseif ($key === 'order_delivered') {
                            $ctaLabel = __('notifications.write_review');
                        } elseif ($kind === 'review') {
                            $ctaLabel = __('notifications.view_product');
                        } else {
                            $ctaLabel = __('notifications.view_order');
                        }
                    @endphp

                    <div class="notif-item {{ $isUnread ? 'unread' : '' }}"
                         role="button" tabindex="0"
                         wire:key="notif-{{ $n->id }}"
                         wire:click="openNotification('{{ $n->id }}')"
                         wire:keydown.enter="openNotification('{{ $n->id }}')">
                        @if($isUnread)
                            <div class="notif-unread-dot"></div>
                        @else
                            <div class="notif-spacer-dot"></div>
                        @endif

                        <div class="notif-icon-box {{ $kind === 'review' ? 'review' : 'order' }}">
                            @if($kind === 'review')
                                <svg viewBox="0 0 24 24"><path d="M12 2l2.4 7.2H22l-6 4.6 2.3 7.2L12 16.6l-6.3 4.4 2.3-7.2-6-4.6h7.6z"/></svg>
                            @elseif($kind === 'promo')
                                <svg viewBox="0 0 24 24"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.3"/></svg>
                            @else
                                <svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1.5"/><path d="M16 10h4l3 3v4h-7z"/><circle cx="6" cy="19" r="1.6"/><circle cx="18.5" cy="19" r="1.6"/></svg>
                            @endif
                        </div>

                        <div class="notif-body">
                            <div class="top-line">
                                <h4>{{ $known ? __('notifications.items.' . $key . '.title', $params) : __('notifications.generic_title') }}</h4>
                                <span class="time">{{ $n->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                            </div>
                            @if($known)
                                <p>{{ __('notifications.items.' . $key . '.desc', $params) }}</p>
                            @endif
                            @if($ctaLabel)
                                <span class="cta">{{ $ctaLabel }} <span class="cta-arrow">›</span></span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @empty
            <div class="notif-empty">{{ __('notifications.no_notifications') }}</div>
        @endforelse

        @if($data['has_more'])
            <button type="button" class="notif-load-more" wire:click="loadMore">{{ __('notifications.load_more') }}</button>
        @endif
    </div>

</div>