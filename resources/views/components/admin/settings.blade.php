<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

new class extends Component {
    public string $name = '';
    public string $email = '';
    public string $phone = '';

    public string $currentPassword = '';
    public string $newPassword = '';
    public string $newPasswordConfirmation = '';
    public bool $passwordChanged = false;

    public function mount(): void
    {
        abort_if(!auth()->user()->isAdmin(), 403);

        $user = Auth::user();

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->phone = (string) $user->phone_number;
    }

    public function saveAccount(): void
    {
        $this->name = trim($this->name);
        $this->email = strtolower(trim($this->email));
        $this->phone = trim($this->phone);

        $user = Auth::user();

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
        ], [
            'name.required' => __('admin-settings.err_name_required'),
            'name.max' => __('admin-settings.err_name_max'),
            'email.required' => __('admin-settings.err_email_required'),
            'email.email' => __('admin-settings.err_email_format'),
            'email.max' => __('admin-settings.err_email_max'),
            'email.unique' => __('admin-settings.err_email_taken'),
            'phone.max' => __('admin-settings.err_phone_max'),
            'phone.regex' => __('admin-settings.err_phone_format'),
        ]);

        $user->name = $this->name;
        $user->email = $this->email;
        $user->phone_number = $this->phone === '' ? null : $this->phone;
        $user->save();

        // Muat ulang halaman supaya nama di sidebar ikut berubah.
        session()->flash('settings_notice', __('admin-settings.notice_account_saved'));

        $this->redirect(route('admin.settings'), navigate: false);
    }

    public function changePassword(): void
    {
        $this->passwordChanged = false;

        $user = Auth::user();
        $key = 'admin-change-password|' . $user->id;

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

<div>
    <div class="admin-page-head">
        <div>
            <h1>{{ __('admin-settings.page_title') }}</h1>
            <p>{{ __('admin-settings.subtitle') }}</p>
        </div>
    </div>

    <div class="admin-settings-wrap">

        @if(session('settings_notice'))
            <div class="admin-notice">{{ session('settings_notice') }}</div>
        @endif

        {{-- INFORMASI AKUN --}}
        <div class="admin-card">
            <div class="head-row"><h2>{{ __('admin-settings.account_title') }}</h2></div>
            <p class="admin-card-desc">{{ __('admin-settings.account_desc') }}</p>

            <form wire:submit="saveAccount">
                <div class="admin-field">
                    <label for="admin-name">{{ __('admin-settings.field_name') }}</label>
                    <input id="admin-name" type="text" wire:model="name" autocomplete="name">
                    @error('name') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label for="admin-email">{{ __('admin-settings.field_email') }}</label>
                        <input id="admin-email" type="email" wire:model="email" autocomplete="email">
                        @error('email') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label for="admin-phone">{{ __('admin-settings.field_phone') }}</label>
                        <input id="admin-phone" type="text" wire:model="phone" autocomplete="tel" placeholder="{{ __('admin-settings.phone_placeholder') }}">
                        @error('phone') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="admin-modal-actions" style="margin-top:8px;">
                    <button type="submit" class="admin-btn-primary" wire:loading.attr="disabled" wire:target="saveAccount">
                        <span wire:loading.remove wire:target="saveAccount">{{ __('admin-settings.save_account') }}</span>
                        <span wire:loading wire:target="saveAccount">{{ __('settings.saving') }}</span>
                    </button>
                </div>
            </form>
        </div>

        {{-- KEAMANAN: GANTI PASSWORD --}}
        <div class="admin-card">
            <div class="head-row"><h2>{{ __('settings.security') }}</h2></div>
            <p class="admin-card-desc">{{ __('settings.change_password_desc') }}</p>

            <form wire:submit="changePassword">
                @if($passwordChanged)
                    <div class="admin-notice" role="status">{{ __('settings.password_updated') }}</div>
                @endif

                <div class="admin-field">
                    <label for="admin-current-password">{{ __('settings.current_password') }}</label>
                    <input id="admin-current-password" type="password" wire:model="currentPassword" autocomplete="current-password">
                    @error('currentPassword') <div class="admin-error-text">{{ $message }}</div> @enderror
                </div>

                <div class="admin-field-grid">
                    <div class="admin-field">
                        <label for="admin-new-password">{{ __('settings.new_password') }}</label>
                        <input id="admin-new-password" type="password" wire:model="newPassword" autocomplete="new-password">
                        @error('newPassword') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                    <div class="admin-field">
                        <label for="admin-confirm-password">{{ __('settings.confirm_password') }}</label>
                        <input id="admin-confirm-password" type="password" wire:model="newPasswordConfirmation" autocomplete="new-password">
                        @error('newPasswordConfirmation') <div class="admin-error-text">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div class="admin-modal-actions" style="margin-top:8px;">
                    <button type="submit" class="admin-btn-primary" wire:loading.attr="disabled" wire:target="changePassword">
                        <span wire:loading.remove wire:target="changePassword">{{ __('settings.save_password') }}</span>
                        <span wire:loading wire:target="changePassword">{{ __('settings.saving') }}</span>
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>