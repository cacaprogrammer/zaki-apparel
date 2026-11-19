<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

new class extends Component {
    public bool $showLogoutModal = false;

    public string $name = '';
    public string $email = '';
    public string $avatarInitial = '';

    public int $perPage = 20;

    public function mount(): void
    {
        $user = Auth::user();

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->avatarInitial = mb_strtoupper(mb_substr(trim($this->name), 0, 1)) ?: 'U';
    }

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

<div class="profile-wrap" wire:poll.60s>
    <div class="profile-layout">

        {{-- SIDEBAR (sama seperti Profile) --}}
        <div class="profile-sidebar">
            <div class="profile-sidebar-head">
                <div class="profile-avatar profile-avatar-initial">{{ $avatarInitial }}</div>
                <div>
                    <div class="name">{{ $name }}</div>
                    <div class="email">{{ $email }}</div>
                </div>
            </div>

            <div class="profile-nav">
                <a href="{{ route('profile') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 000 18z" fill="currentColor" stroke="none"/></svg>
                    {{ __('profile.personal_information') }}
                </a>
                <a href="{{ route('my-orders') }}">
                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v2M16 4v2"/></svg>
                    {{ __('profile.my_orders') }}
                </a>
                <a href="{{ route('address') }}">
                    <svg viewBox="0 0 24 24"><path d="M12 21s-7-6.5-7-11a7 7 0 0114 0c0 4.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    {{ __('profile.address') }}
                </a>
                <a href="{{ route('settings') }}">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 01-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 010-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 014 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 010 4h-.09a1.7 1.7 0 00-1.55 1z"/></svg>
                    {{ __('profile.settings') }}
                </a>
                <a href="{{ route('chat') }}">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    {{ __('profile.chat') }}
                    <livewire:chat-unread />
                </a>
                <a href="{{ route('notifications') }}" class="active">
                    <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>
                    {{ __('profile.notifications') }}
                    @if($unread > 0)
                        <span class="nav-badge-count">{{ $unread }}</span>
                    @endif
                </a>

                <button type="button" class="logout" wire:click="$set('showLogoutModal', true)">
                    <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    {{ __('profile.logout') }}
                </button>
            </div>
        </div>

        @if($showLogoutModal)
            <div class="logout-modal-overlay">
                <div class="logout-modal-box">
                    <div class="logout-modal-icon">
                        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    </div>
                    <h3>{{ __('profile.logout_confirm_title') }}</h3>
                    <p>{{ __('profile.logout_confirm_desc') }}</p>
                    <div class="logout-modal-actions">
                        <button type="button" class="logout-cancel-btn" wire:click="$set('showLogoutModal', false)">{{ __('profile.cancel') }}</button>
                        <form method="POST" action="{{ route('logout') }}" style="flex:1;">
                            @csrf
                            <button type="submit" class="logout-confirm-btn" style="width:100%;">{{ __('profile.confirm_logout') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- MAIN --}}
        <div>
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

    </div>
</div>