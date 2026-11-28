<?php

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Models\Address;
use App\Services\RajaOngkirService;

new class extends Component {
    public bool $showLogoutModal = false;

    public string $name = '';
    public string $email = '';
    public string $avatarInitial = '';

    public array $addresses = [];

    public bool $showForm = false;
    public ?int $editingId = null;

    public string $formLabel = 'Home';
    public string $formName = '';
    public string $formPhone = '';
    public string $formFullAddress = '';
    public string $formCity = '';
    public string $formPostalCode = '';

    // Lokasi tujuan (untuk hitung ongkir). [Locked] supaya tidak bisa diubah dari browser;
    // satu-satunya jalan mengisinya adalah memilih hasil pencarian lewat chooseDestination().
    public string $destQuery = '';
    #[Locked]
    public array $destResults = [];
    #[Locked]
    public ?int $formDestinationId = null;
    #[Locked]
    public ?string $formDestinationLabel = null;
    public ?string $destError = null;
    public bool $destSearched = false;

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name ?? 'User';
        $this->email = $user->email ?? '';
        $this->avatarInitial = strtoupper(substr(trim($this->name), 0, 1)) ?: 'U';

        // Migrasi ringan sekali jalan: kalau user belum pernah punya baris di
        // tabel `addresses` sama sekali, tapi dulu sempat isi alamat tunggal
        // di kolom `users.address` (dipakai fallback lama Checkout), jadikan
        // itu alamat pertama & default-nya — biar data lama tidak hilang.
        if ($user->addresses()->doesntExist() && !empty($user->address)) {
            Address::create([
                'user_id' => $user->id,
                'label' => 'Home',
                'name' => $user->name,
                'phone' => $user->phone_number ?? '-',
                'full_address' => $user->address,
                'city' => '',
                'postal_code' => '',
                'is_default' => true,
            ]);
        }

        $this->loadAddresses();
    }

    protected function loadAddresses(): void
    {
        $this->addresses = Auth::user()
            ->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->toArray();
    }

    /**
     * Jumlah notifikasi belum dibaca milik pengguna yang login (untuk lencana di sidebar).
     */
    public function getUnreadNotificationCountProperty(): int
    {
        return Auth::check() ? Auth::user()->unreadNotifications()->count() : 0;
    }

    protected function resetDestinationState(): void
    {
        $this->destQuery = '';
        $this->destResults = [];
        $this->formDestinationId = null;
        $this->formDestinationLabel = null;
        $this->destError = null;
        $this->destSearched = false;
    }

    public function openAddForm(): void
    {
        $this->editingId = null;
        $this->formLabel = 'Home';
        $this->formName = '';
        $this->formPhone = '';
        $this->formFullAddress = '';
        $this->formCity = '';
        $this->formPostalCode = '';
        $this->resetDestinationState();
        $this->showForm = true;
    }

    public function editAddress(int $id): void
    {
        $address = collect($this->addresses)->firstWhere('id', $id);
        if (!$address) {
            return;
        }

        $this->editingId = $id;
        $this->formLabel = $address['label'];
        $this->formName = $address['name'];
        $this->formPhone = $address['phone'];
        $this->formFullAddress = $address['full_address'];
        $this->formCity = $address['city'];
        $this->formPostalCode = $address['postal_code'];

        $this->resetDestinationState();
        $this->formDestinationId = !empty($address['destination_id']) ? (int) $address['destination_id'] : null;
        $this->formDestinationLabel = $address['destination_label'] ?? null;

        $this->showForm = true;
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetDestinationState();
    }

    /**
     * Dipanggil otomatis setiap kali kolom pencarian lokasi berubah.
     */
    public function updatedDestQuery(): void
    {
        $this->destError = null;
        $this->destResults = [];
        $this->destSearched = false;

        $keyword = trim($this->destQuery);

        if (mb_strlen($keyword) < 3) {
            return;
        }

        // Batasi pencarian supaya API tidak dibanjiri.
        $key = 'dest-search|' . Auth::id();

        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->destError = __('shipping.too_many', [
                'seconds' => RateLimiter::availableIn($key),
            ]);
            return;
        }

        RateLimiter::hit($key, 60);

        $this->destResults = app(RajaOngkirService::class)->searchDestination($keyword);
        $this->destSearched = true;
    }

    public function chooseDestination(int $id): void
    {
        $row = collect($this->destResults)->firstWhere('id', $id);

        if (!$row) {
            return;
        }

        $this->formDestinationId = (int) $row['id'];
        $this->formDestinationLabel = (string) $row['label'];

        // Kota dan kode pos ikut terisi otomatis dari lokasi yang dipilih.
        $this->formCity = Str::title(Str::lower((string) ($row['city'] ?? '')));
        $this->formPostalCode = (string) ($row['zip'] ?? '');

        $this->destQuery = '';
        $this->destResults = [];
        $this->destSearched = false;
        $this->destError = null;
    }

    public function clearDestination(): void
    {
        $this->formDestinationId = null;
        $this->formDestinationLabel = null;
        $this->destQuery = '';
        $this->destResults = [];
        $this->destSearched = false;
        $this->destError = null;
    }

    public function saveAddress(): void
    {
        $this->destError = null;

        if (trim($this->formName) === '' || trim($this->formPhone) === '' || trim($this->formFullAddress) === '') {
            return;
        }

        // Lokasi harus dipilih dari hasil pencarian (kota & kode pos terisi otomatis darinya).
        if (!$this->formDestinationId || trim($this->formCity) === '' || trim($this->formPostalCode) === '') {
            $this->destError = __('shipping.destination_required');
            return;
        }

        $data = [
            'label' => $this->formLabel,
            'name' => $this->formName,
            'phone' => $this->formPhone,
            'full_address' => $this->formFullAddress,
            'city' => $this->formCity,
            'postal_code' => $this->formPostalCode,
            'destination_id' => $this->formDestinationId,
            'destination_label' => $this->formDestinationLabel,
        ];

        if ($this->editingId !== null) {
            Address::where('id', $this->editingId)
                ->where('user_id', Auth::id())
                ->update($data);
        } else {
            // Alamat pertama yang pernah ditambahkan otomatis jadi default,
            // supaya user selalu punya 1 default address begitu nambah alamat.
            $isFirstAddress = Auth::user()->addresses()->doesntExist();

            Address::create([
                ...$data,
                'user_id' => Auth::id(),
                'is_default' => $isFirstAddress,
            ]);
        }

        $this->showForm = false;
        $this->editingId = null;
        $this->resetDestinationState();

        $this->loadAddresses();
    }

    public function deleteAddress(int $id): void
    {
        $address = Address::where('id', $id)->where('user_id', Auth::id())->first();
        if (!$address) {
            return;
        }

        $wasDefault = $address->is_default;
        $address->delete();

        // Kalau yang dihapus itu default, otomatis lempar status default
        // ke alamat lain yang tersisa (paling baru), biar user tetap
        // selalu punya default address selama masih ada alamat tersimpan.
        if ($wasDefault) {
            $next = Auth::user()->addresses()->orderByDesc('id')->first();
            $next?->update(['is_default' => true]);
        }

        $this->loadAddresses();
    }

    /**
     * INI FITUR BARU: "Use This Address" -> jadikan alamat ini default.
     * Alamat default inilah yang otomatis kepilih di halaman Checkout.
     */
    public function setDefault(int $id): void
    {
        Auth::user()->addresses()->update(['is_default' => false]);
        Address::where('id', $id)->where('user_id', Auth::id())->update(['is_default' => true]);

        $this->loadAddresses();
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
                <a href="{{ route('address') }}" class="active">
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
        <div class="address-main">
            <div class="address-main-head">
                <h2>{{ __('address.page_title') }}</h2>
                <div class="sub">{{ __('address.subtitle') }}</div>
            </div>

            <div class="address-list-scroll">
                @forelse($addresses as $address)
                    <div class="address-card {{ $address['is_default'] ? 'is-default' : '' }}">
                        <span class="address-tag">{{ $address['label'] }}</span>
                        @if($address['is_default'])
                            <span class="address-default-badge">
                                <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"/></svg>
                                {{ __('address.default') }}
                            </span>
                        @endif

                        <div class="name">{{ $address['name'] }}</div>
                        <div class="text">{{ $address['full_address'] }}, {{ $address['city'] }} {{ $address['postal_code'] }} · {{ $address['phone'] }}</div>

                        @if(empty($address['destination_id']))
                            <div class="address-dest-warning">{{ __('shipping.address_needs_destination') }}</div>
                        @endif

                        <div class="address-card-actions">
                            @if(!$address['is_default'])
                                <button type="button" class="address-use-btn" wire:click="setDefault({{ $address['id'] }})">
                                    {{ __('address.use_this_address') }}
                                </button>
                            @endif
                            <button type="button" class="address-edit-btn-inline" wire:click="editAddress({{ $address['id'] }})">{{ __('address.edit') }}</button>
                            <button type="button" class="address-delete-btn-inline" wire:click="deleteAddress({{ $address['id'] }})">{{ __('address.delete') }}</button>
                        </div>
                    </div>
                @empty
                    <div class="address-empty">{{ __('address.no_addresses') }}</div>
                @endforelse
            </div>

            @if($showForm)
                <div class="address-form">
                    <div class="address-field-row">
                        <div class="address-field">
                            <label>{{ __('address.label') }}</label>
                            <select wire:model="formLabel">
                                <option value="Home">{{ __('address.home') }}</option>
                                <option value="Office">{{ __('address.office') }}</option>
                                <option value="Other">{{ __('address.other') }}</option>
                            </select>
                        </div>
                        <div class="address-field">
                            <label>{{ __('address.full_name') }}</label>
                            <input type="text" wire:model="formName" placeholder="{{ __('address.full_name_placeholder') }}">
                        </div>
                    </div>
                    <div class="address-field-row" style="grid-template-columns: 1fr;">
                        <div class="address-field">
                            <label>{{ __('address.phone_number') }}</label>
                            <input type="text" wire:model="formPhone" placeholder="+62 xxx xxxx xxxx">
                        </div>
                    </div>
                    <div class="address-field-row" style="grid-template-columns: 1fr;">
                        <div class="address-field">
                            <label>{{ __('address.full_address') }}</label>
                            <textarea wire:model="formFullAddress" placeholder="{{ __('address.full_address_placeholder') }}"></textarea>
                        </div>
                    </div>

                    {{-- LOKASI TUJUAN: dipilih dari hasil pencarian, kota & kode pos ikut terisi otomatis --}}
                    <div class="address-field-row" style="grid-template-columns: 1fr;">
                        <div class="address-field">
                            <label>{{ __('shipping.destination_label') }}</label>

                            @if($formDestinationId)
                                <div class="dest-selected">
                                    <span>{{ $formDestinationLabel }}</span>
                                    <button type="button" class="dest-change-btn" wire:click="clearDestination">{{ __('shipping.change') }}</button>
                                </div>
                            @else
                                <input type="text" wire:model.live.debounce.500ms="destQuery" placeholder="{{ __('shipping.search_placeholder') }}" autocomplete="off">
                                <div class="dest-hint">{{ __('shipping.search_hint') }}</div>

                                @if(!empty($destResults))
                                    <div class="dest-results">
                                        @foreach($destResults as $row)
                                            <button type="button" class="dest-result" wire:key="dest-{{ $row['id'] }}" wire:click="chooseDestination({{ $row['id'] }})">{{ $row['label'] }}</button>
                                        @endforeach
                                    </div>
                                @elseif($destSearched)
                                    <div class="dest-empty">{{ __('shipping.no_results') }}</div>
                                @endif
                            @endif

                            @if($destError)
                                <div class="dest-error">{{ $destError }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="address-form-actions">
                        <button type="button" class="address-save-btn" wire:click="saveAddress">
                            {{ $editingId ? __('address.update_address') : __('address.save_address') }}
                        </button>
                        <button type="button" class="address-cancel-btn" wire:click="cancelForm">{{ __('address.cancel') }}</button>
                    </div>
                </div>
            @else
                <button type="button" class="add-address-btn" wire:click="openAddForm">
                    <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                    {{ __('address.add_new_address') }}
                </button>
            @endif
        </div>

    </div>
</div>