<?php

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\User;

new class extends Component {
    public bool $showLogoutModal = false;

    public string $name = '';
    public string $email = '';
    public string $avatarInitial = '';

    // Tidak bisa diubah dari browser; hanya diubah lewat method toggle().
    #[Locked]
    public array $preferences = [];

    public string $currentPassword = '';
    public string $newPassword = '';
    public string $newPasswordConfirmation = '';
    public bool $passwordChanged = false;

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name ?? 'Queenza';
        $this->email = $user->email ?? 'quincaa@email.com';
        $this->avatarInitial = strtoupper(substr(trim($this->name), 0, 1)) ?: 'U';
        $this->preferences = $this->readPreferences($user);
    }

    /**
     * Pilihan notifikasi pengguna dari database, selalu lengkap untuk ketiga jenis.
     */
    protected function readPreferences(User $user): array
    {
        $result = [];

        foreach (User::NOTIFICATION_TYPES as $type) {
            $result[$type] = $user->wantsNotification($type);
        }

        return $result;
    }

    /**
     * Jumlah notifikasi belum dibaca milik pengguna yang login (untuk lencana di sidebar).
     */
    public function getUnreadNotificationCountProperty(): int
    {
        return Auth::check() ? Auth::user()->unreadNotifications()->count() : 0;
    }

    /**
     * Ubah satu pilihan notifikasi dan langsung simpan ke database.
     * Hanya jenis yang dikenal sistem yang diterima.
     */
    public function toggle(string $key): void
    {
        if (!in_array($key, User::NOTIFICATION_TYPES, true)) {
            return;
        }

        $user = Auth::user();

        $current = $this->readPreferences($user);
        $current[$key] = !$current[$key];

        $user->notification_preferences = $current;
        $user->save();

        $this->preferences = $current;
    }

    public function changePassword(): void
    {
        $this->passwordChanged = false;

        $user = Auth::user();
        $key = 'change-password|' . $user->id;

        // Batasi percobaan supaya password lama tidak bisa ditebak berulang-ulang.
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('currentPassword', __('settings.too_many_attempts', [
                'seconds' => RateLimiter::availableIn($key),
            ]));
            return;
        }

        RateLimiter::hit($key, 60);

        $this->validate([
            'currentPassword' => ['required', 'current_password'],
            'newPassword' => ['required', 'min:8', 'max:72', 'different:currentPassword'],
            'newPasswordConfirmation' => ['required', 'same:newPassword'],
        ], [
            'currentPassword.required' => __('settings.err_current_required'),
            'currentPassword.current_password' => __('settings.err_current_wrong'),
            'newPassword.required' => __('settings.err_new_required'),
            'newPassword.min' => __('settings.err_new_min'),
            'newPassword.max' => __('settings.err_new_max'),
            'newPassword.different' => __('settings.err_new_same'),
            'newPasswordConfirmation.required' => __('settings.err_confirm_required'),
            'newPasswordConfirmation.same' => __('settings.err_confirm_same'),
        ]);

        // Kolom password sudah di-cast 'hashed', jadi otomatis di-hash saat disimpan.
        $user->password = $this->newPassword;
        $user->save();

        RateLimiter::clear($key);

        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);
        $this->passwordChanged = true;
    }
};
?>

<div class="profile-wrap">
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
                <a href="{{ route('settings') }}" class="active">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 01-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 010-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 014 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 010 4h-.09a1.7 1.7 0 00-1.55 1z"/></svg>
                    {{ __('profile.settings') }}
                </a>
                <a href="{{ route('chat') }}">
                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
                    {{ __('profile.chat') }}
                    <livewire:chat-unread />
                </a>
                <a href="{{ route('notifications') }}">
                    <svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>
                    {{ __('profile.notifications') }}
                    @if($this->unreadNotificationCount > 0)
                        <span class="nav-badge-count">{{ $this->unreadNotificationCount }}</span>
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
        <div class="settings-main">
            <div class="settings-main-head">
                <h2>{{ __('settings.page_title') }}</h2>
                <div class="sub">{{ __('settings.subtitle') }}</div>
            </div>

            {{-- PILIHAN NOTIFIKASI (tersimpan di database) --}}
            <div class="settings-list">
                @foreach(['order_notifications', 'review_replies', 'promotions'] as $key)
                    <div class="settings-row" wire:key="pref-{{ $key }}">
                        <div class="settings-row-text">
                            <div class="title">{{ __('settings.' . $key) }}</div>
                            <div class="desc">{{ __('settings.' . $key . '_desc') }}</div>
                        </div>
                        <button type="button"
                                class="toggle-switch {{ $preferences[$key] ? 'on' : '' }}"
                                role="switch"
                                aria-checked="{{ $preferences[$key] ? 'true' : 'false' }}"
                                aria-label="{{ __('settings.' . $key) }}"
                                wire:click="toggle('{{ $key }}')"></button>
                    </div>
                @endforeach
            </div>

            {{-- GANTI PASSWORD --}}
            <div class="settings-section-title">{{ __('settings.security') }}</div>
            <div class="settings-section-desc">{{ __('settings.change_password_desc') }}</div>

            <form class="password-form" wire:submit="changePassword">
                @if($passwordChanged)
                    <div class="settings-success" role="status">{{ __('settings.password_updated') }}</div>
                @endif

                <div class="settings-field">
                    <label for="current-password">{{ __('settings.current_password') }}</label>
                    <input id="current-password" type="password" wire:model="currentPassword" autocomplete="current-password">
                    @error('currentPassword') <div class="settings-error">{{ $message }}</div> @enderror
                </div>

                <div class="settings-field">
                    <label for="new-password">{{ __('settings.new_password') }}</label>
                    <input id="new-password" type="password" wire:model="newPassword" autocomplete="new-password">
                    @error('newPassword') <div class="settings-error">{{ $message }}</div> @enderror
                </div>

                <div class="settings-field">
                    <label for="confirm-password">{{ __('settings.confirm_password') }}</label>
                    <input id="confirm-password" type="password" wire:model="newPasswordConfirmation" autocomplete="new-password">
                    @error('newPasswordConfirmation') <div class="settings-error">{{ $message }}</div> @enderror
                </div>

                <button type="submit" class="settings-save-btn" wire:loading.attr="disabled" wire:target="changePassword">
                    <span wire:loading.remove wire:target="changePassword">{{ __('settings.save_password') }}</span>
                    <span wire:loading wire:target="changePassword">{{ __('settings.saving') }}</span>
                </button>
            </form>
        </div>

    </div>
</div>