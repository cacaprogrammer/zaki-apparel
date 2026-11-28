<?php

use Livewire\Component;
use Livewire\Attributes\Locked;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Address;
use App\Models\Promo;
use App\Services\RajaOngkirService;

new class extends Component {
    public array $checkoutItems = [];
    public int $cartTotalCount = 0;

    public string $email = '';
    public string $phone = '';

    public array $addresses = [];
    public $selectedAddressId = null;
    public bool $showAddressForm = false;
    public ?int $editingAddressId = null;

    public string $newName = '';
    public string $newPhone = '';
    public string $newFullAddress = '';
    public string $newCity = '';
    public string $newPostalCode = '';

    // Lokasi tujuan untuk form alamat. [Locked] supaya tidak bisa diubah dari browser;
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

    // Pilihan kurir. Datanya dari server (API), dikunci supaya ongkir tidak bisa diubah dari browser.
    #[Locked]
    public array $shippingOptions = [];
    #[Locked]
    public ?string $selectedShippingKey = null;
    public ?string $shippingError = null;

    public string $promoCode = '';

    // Promo yang sedang dipakai. [Locked] supaya tidak bisa diubah dari browser;
    // satu-satunya jalan memasang promo adalah lewat applyPromo() yang divalidasi server.
    #[Locked]
    public ?int $appliedPromoId = null;
    #[Locked]
    public ?string $appliedPromoCode = null;
    public ?string $promoMessage = null;
    public ?string $promoError = null;

    public bool $showSuccessModal = false;
    public string $orderId = '';
    public ?int $pendingOrderId = null;
    public ?string $formError = null;

    public function mount(): void
    {
        $cart = session('cart', []);
        $this->cartTotalCount = count($cart);

        $selectedIds = session('checkout_selected', array_column($cart, 'id'));
        $this->checkoutItems = array_values(array_filter($cart, fn($item) => in_array($item['id'], $selectedIds)));

        if (empty($this->checkoutItems)) {
            $this->redirect(route('cart'));
            return;
        }

        $user = Auth::user();

        // Auto-isi Email & Phone dari akun yang lagi login
        $this->email = $user->email ?? '';
        $this->phone = $user->phone_number ?? '';

        // Ambil alamat dari tabel `addresses` (yang sama dipakai halaman Address),
        // urutkan supaya alamat default (kalau ada) muncul dulu & langsung terpilih.
        $this->addresses = $this->fetchAddresses();

        if (count($this->addresses) > 0) {
            // Baris pertama sudah pasti alamat default (karena orderByDesc('is_default') di atas),
            // atau alamat terbaru kalau belum ada satupun yang di-set default.
            $this->selectedAddressId = $this->addresses[0]['id'];
            $this->loadShippingOptions();
        } else {
            // Belum ada alamat tersimpan sama sekali — user wajib isi lewat "Add New Address".
            $this->showAddressForm = true;
        }
    }

    protected function fetchAddresses(): array
    {
        return Auth::user()->addresses()
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->map(fn($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'phone' => $a->phone,
                'full_address' => $a->full_address,
                'city' => $a->city,
                'postal_code' => $a->postal_code,
                'destination_id' => $a->destination_id,
                'destination_label' => $a->destination_label,
            ])
            ->toArray();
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

    public function selectAddress(int $id): void
    {
        $this->selectedAddressId = $id;
        $this->loadShippingOptions();
    }

    public function openAddForm(): void
    {
        $this->editingAddressId = null;
        $this->newName = '';
        $this->newPhone = '';
        $this->newFullAddress = '';
        $this->newCity = '';
        $this->newPostalCode = '';
        $this->resetDestinationState();
        $this->showAddressForm = true;
    }

    public function editAddress(int $id): void
    {
        $address = collect($this->addresses)->firstWhere('id', $id);

        if (!$address) {
            return;
        }

        $this->editingAddressId = $id;
        $this->newName = $address['name'];
        $this->newPhone = $address['phone'];
        $this->newFullAddress = $address['full_address'];
        $this->newCity = $address['city'];
        $this->newPostalCode = $address['postal_code'];

        $this->resetDestinationState();
        $this->formDestinationId = !empty($address['destination_id']) ? (int) $address['destination_id'] : null;
        $this->formDestinationLabel = $address['destination_label'] ?? null;

        $this->showAddressForm = true;
    }

    public function cancelForm(): void
    {
        $this->showAddressForm = false;
        $this->editingAddressId = null;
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
        $this->newCity = Str::title(Str::lower((string) ($row['city'] ?? '')));
        $this->newPostalCode = (string) ($row['zip'] ?? '');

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

        if (trim($this->newName) === '' || trim($this->newPhone) === '' || trim($this->newFullAddress) === '') {
            return;
        }

        // Lokasi harus dipilih dari hasil pencarian (kota & kode pos terisi otomatis darinya).
        if (!$this->formDestinationId || trim($this->newCity) === '' || trim($this->newPostalCode) === '') {
            $this->destError = __('shipping.destination_required');
            return;
        }

        $data = [
            'name' => $this->newName,
            'phone' => $this->newPhone,
            'full_address' => $this->newFullAddress,
            'city' => $this->newCity,
            'postal_code' => $this->newPostalCode,
            'destination_id' => $this->formDestinationId,
            'destination_label' => $this->formDestinationLabel,
        ];

        if ($this->editingAddressId !== null) {
            Address::where('id', $this->editingAddressId)
                ->where('user_id', Auth::id())
                ->update($data);

            $this->selectedAddressId = $this->editingAddressId;
        } else {
            // Kalau ini alamat pertama user, otomatis jadi default.
            $isFirstAddress = Auth::user()->addresses()->doesntExist();

            $newAddress = Address::create([
                ...$data,
                'user_id' => Auth::id(),
                'label' => 'Home',
                'is_default' => $isFirstAddress,
            ]);

            $this->selectedAddressId = $newAddress->id;
        }

        // Refresh daftar alamat dari database (bukan cuma push ke array lokal),
        // biar konsisten dengan yang tersimpan & kelihatan juga di halaman Address.
        $this->addresses = $this->fetchAddresses();

        $this->showAddressForm = false;
        $this->editingAddressId = null;

        $this->newName = '';
        $this->newPhone = '';
        $this->newFullAddress = '';
        $this->newCity = '';
        $this->newPostalCode = '';
        $this->resetDestinationState();

        // Alamat berubah, jadi pilihan kurir dan ongkir dihitung ulang.
        $this->loadShippingOptions();
    }

    // ---- ONGKIR ----

    /**
     * Ambil pilihan kurir dari API untuk alamat yang sedang dipilih.
     * Kurir yang sebelumnya dipilih tetap dipertahankan kalau masih tersedia;
     * kalau tidak, otomatis memilih yang termurah.
     */
    protected function loadShippingOptions(): void
    {
        $this->shippingError = null;
        $previousKey = $this->selectedShippingKey;
        $this->shippingOptions = [];
        $this->selectedShippingKey = null;

        $address = collect($this->addresses)->firstWhere('id', $this->selectedAddressId);

        if (!$address || empty($address['destination_id'])) {
            return;
        }

        // Batasi perhitungan supaya API tidak dibanjiri.
        $key = 'ship-calc|' . Auth::id();

        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->shippingError = __('shipping.too_many', [
                'seconds' => RateLimiter::availableIn($key),
            ]);
            return;
        }

        RateLimiter::hit($key, 60);

        $options = app(RajaOngkirService::class)->shippingOptions(
            (int) $address['destination_id'],
            $this->totalWeight,
            $this->subtotal
        );

        if ($options === null) {
            $this->shippingError = __('shipping.calc_failed');
            return;
        }

        if (empty($options)) {
            $this->shippingError = __('shipping.no_options');
            return;
        }

        $this->shippingOptions = $options;

        $keys = array_column($options, 'key');
        $this->selectedShippingKey = in_array($previousKey, $keys, true) ? $previousKey : $options[0]['key'];
    }

    public function selectShipping(int $index): void
    {
        $option = $this->shippingOptions[$index] ?? null;

        if ($option) {
            $this->selectedShippingKey = $option['key'];
        }
    }

    // ---- PROMO ----

    /**
     * Daftar promo yang ditampilkan ke pembeli: hanya yang sedang bisa dipakai
     * (aktif, sudah mulai, belum berakhir, kuota masih ada). Promo baru dari
     * admin otomatis muncul di sini. Maksimal 5 yang terbaru.
     */
    public function getAvailablePromosProperty()
    {
        return Promo::query()
            ->where('is_active', true)
            ->where(fn($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->orderByDesc('id')
            ->limit(5)
            ->get();
    }

    /**
     * Tombol "Pakai" di daftar promo: isi kodenya lalu lewat jalur validasi
     * yang sama dengan tombol Apply, jadi aturannya tidak bisa dilewati.
     */
    public function usePromo(int $promoId): void
    {
        $promo = Promo::find($promoId);

        if (!$promo) {
            return;
        }

        $this->promoCode = $promo->code;
        $this->applyPromo();
    }

    public function applyPromo(): void
    {
        $this->promoError = null;
        $this->promoMessage = null;

        $code = strtoupper(trim($this->promoCode));

        if ($code === '') {
            $this->promoError = __('checkout-promo.err_empty');
            return;
        }

        // Batasi percobaan supaya kode tidak bisa ditebak dengan coba-coba.
        $key = 'promo|' . Auth::id();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->promoError = __('checkout-promo.err_too_many', [
                'seconds' => RateLimiter::availableIn($key),
            ]);
            return;
        }

        RateLimiter::hit($key, 60);

        $promo = Promo::findByCode($code);

        if (!$promo) {
            $this->clearPromo();
            $this->promoError = __('checkout-promo.err_not_found');
            return;
        }

        $error = $promo->validationError($this->subtotal);

        if ($error !== null) {
            $this->clearPromo();
            $this->promoError = __('checkout-promo.err_' . $error, [
                'min' => number_format($promo->min_purchase, 0, ',', '.'),
            ]);
            return;
        }

        $this->appliedPromoId = $promo->id;
        $this->appliedPromoCode = $promo->code;
        $this->promoCode = $promo->code;
        $this->promoMessage = __('checkout-promo.applied', ['code' => $promo->code]);
    }

    public function removePromo(): void
    {
        $this->clearPromo();
        $this->promoCode = '';
        $this->promoError = null;
        $this->promoMessage = null;
    }

    protected function clearPromo(): void
    {
        $this->appliedPromoId = null;
        $this->appliedPromoCode = null;
    }

    /**
     * Kuota yang terlihat "habis" hanya karena dipegang order pending milik
     * pembeli ini sendiri (mis. popup Snap sempat ditutup) tidak boleh
     * membuat promonya dianggap tidak berlaku.
     */
    protected function holdsPromoQuota(Promo $promo): bool
    {
        return $this->pendingOrderId
            && Order::where('id', $this->pendingOrderId)
                ->where('user_id', Auth::id())
                ->where('status', 'pending')
                ->where('promo_id', $promo->id)
                ->exists();
    }

    /**
     * Promo yang sedang terpasang, hanya kalau masih berlaku untuk subtotal saat ini.
     */
    protected function currentPromo(): ?Promo
    {
        if (!$this->appliedPromoId) {
            return null;
        }

        $promo = Promo::find($this->appliedPromoId);

        if (!$promo) {
            return null;
        }

        $error = $promo->validationError($this->subtotal);

        if ($error === 'quota_full' && $this->holdsPromoQuota($promo)) {
            $error = null;
        }

        return $error === null ? $promo : null;
    }

    // ---- ORDER ----

    public function placeOrder(): void
    {
        $this->formError = null;
        $this->promoError = null;

        if (trim($this->email) === '' || trim($this->phone) === '' || $this->selectedAddressId === null) {
            return;
        }

        // Kurir harus sudah dipilih (ongkir berasal dari pilihan kurir, bukan input pembeli).
        if (!$this->selectedShipping) {
            $this->formError = __('shipping.shipping_required');
            return;
        }

        // Promo sudah terpasang tapi tidak berlaku lagi (mis. dinonaktifkan admin
        // atau kuotanya habis): lepas promonya dan beri tahu pembeli, jangan diam-diam
        // membuat order dengan total yang berbeda dari yang terlihat di layar.
        if ($this->appliedPromoId && !$this->currentPromo()) {
            $this->clearPromo();
            $this->promoMessage = null;
            $this->promoError = __('checkout-promo.err_no_longer_valid');
            return;
        }

        // Kalau tombol Checkout diklik lagi (mis. popup Snap sempat ditutup),
        // pakai ulang order pending yang sama supaya tidak terbentuk order ganda.
        if ($this->pendingOrderId) {
            $pending = Order::where('id', $this->pendingOrderId)
                ->where('user_id', Auth::id())
                ->where('status', 'pending')
                ->where('payment_status', 'unpaid')
                ->first();

            if (
                $pending
                && $pending->snap_token
                && (int) $pending->total === $this->total
                && (int) $pending->promo_id === (int) $this->appliedPromoId
                && ($pending->shipping_courier . '|' . $pending->shipping_service) === $this->selectedShippingKey
            ) {
                $this->dispatch('snap-pay', token: $pending->snap_token, orderNumber: $pending->order_number);
                return;
            }

            // Total/promo/kurir berubah: order lama dibatalkan
            // (kuota promonya dikembalikan), lalu buat yang baru.
            if ($pending) {
                $pending->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                $pending->releasePromoQuota();
            }
        }

        $selectedAddress = collect($this->addresses)->firstWhere('id', $this->selectedAddressId);
        $shipping = $this->selectedShipping;
        $weight = $this->totalWeight;

        $order = DB::transaction(function () use ($selectedAddress, $shipping, $weight) {
            $promo = null;
            $discount = 0;

            if ($this->appliedPromoId) {
                // Kunci baris promo supaya dua pembeli tidak bisa memakai kuota terakhir bersamaan.
                $promo = Promo::whereKey($this->appliedPromoId)->lockForUpdate()->first();

                if (!$promo || $promo->validationError($this->subtotal) !== null) {
                    return null;
                }

                $discount = $promo->discountFor($this->subtotal);
                $promo->increment('used_count');
            }

            $total = $this->subtotal + $this->shippingCost - $discount;

            do {
                $orderNumber = 'ZA-' . random_int(10000, 99999);
            } while (Order::where('order_number', $orderNumber)->exists());

            $order = Order::create([
                'user_id' => Auth::id(),
                'order_number' => $orderNumber,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => $this->subtotal,
                'shipping_cost' => $this->shippingCost,
                'tax' => 0,
                'discount' => $discount,
                'promo_id' => $promo?->id,
                'promo_code' => $promo?->code,
                'total' => $total,
                'shipping_method' => 'regular',
                'shipping_courier' => $shipping['courier'],
                'shipping_service' => $shipping['service'],
                'shipping_destination_id' => $selectedAddress['destination_id'] ?? null,
                'shipping_destination_label' => $selectedAddress['destination_label'] ?? null,
                'shipping_weight' => $weight,
                'payment_method' => null, // diisi webhook setelah user memilih metode di Snap
                'shipping_name' => $selectedAddress['name'] ?? null,
                'shipping_phone' => $selectedAddress['phone'] ?? null,
                'shipping_address' => trim(
                    ($selectedAddress['full_address'] ?? '') . ', ' .
                    trim(($selectedAddress['city'] ?? '') . ' ' . ($selectedAddress['postal_code'] ?? ''))
                ),
            ]);

            // Ambil semua product_id asli sekaligus lewat slug (satu query,
            // bukan query per item), lalu petakan slug => id.
            $slugs = array_column($this->checkoutItems, 'slug');
            $productIdsBySlug = Product::whereIn('slug', $slugs)
                ->pluck('id', 'slug');

            foreach ($this->checkoutItems as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    // 'id' di cart cuma uniqid() (ID unik baris cart), BUKAN id
                    // produk asli — jadi product_id yang benar dicari lewat slug.
                    // Kalau produknya sudah dihapus dari database, null di sini
                    // aman: nama/warna/ukuran/harga/gambar tetap tersimpan penuh
                    // sebagai snapshot di kolom lain, jadi order lama tidak rusak.
                    'product_id' => $productIdsBySlug[$item['slug']] ?? null,
                    'name' => $item['name'],
                    'color' => $item['color'] ?? null,
                    'size' => $item['size'] ?? null,
                    'price' => $item['price'],
                    'qty' => $item['qty'],
                    'image' => $item['image'] ?? null,
                ]);
            }

            return $order;
        });

        // Promo ternyata sudah tidak berlaku tepat saat checkout: tidak ada order yang dibuat.
        if (!$order) {
            $this->clearPromo();
            $this->promoMessage = null;
            $this->promoError = __('checkout-promo.err_no_longer_valid');
            return;
        }

        try {
            $snapToken = $this->createSnapToken($order);
        } catch (\Throwable $e) {
            report($e);
            $order->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $order->releasePromoQuota();
            $this->formError = __('checkout.payment_init_failed');
            return;
        }

        $order->update(['snap_token' => $snapToken]);
        $this->pendingOrderId = $order->id;

        // [FIX] Keranjang dikosongkan begitu order berhasil dibuat & token siap —
        // bukan menunggu redirect balik dari Snap, karena popup Snap sekarang
        // langsung mengarahkan ke beranda setelah bayar (lihat script snap-pay
        // di bawah), sehingga logic lama di sini tidak akan pernah tereksekusi.
        $checkoutIds = array_column($this->checkoutItems, 'id');
        $cart = session('cart', []);
        $cart = array_values(array_filter($cart, fn($item) => !in_array($item['id'], $checkoutIds)));
        session(['cart' => $cart]);
        session()->forget('checkout_selected');
        $this->dispatch('cart-updated', count: count($cart));

        $this->dispatch('snap-pay', token: $snapToken, orderNumber: $order->order_number);
    }

    private function createSnapToken(Order $order): string
    {
        \Midtrans\Config::$serverKey = config('midtrans.server_key');
        \Midtrans\Config::$isProduction = (bool) config('midtrans.is_production');
        \Midtrans\Config::$isSanitized = (bool) config('midtrans.is_sanitized');
        \Midtrans\Config::$is3ds = (bool) config('midtrans.is_3ds');

        $items = array_map(fn ($item) => [
            'id' => Str::limit($item['slug'], 50, ''),
            'price' => (int) $item['price'],
            'quantity' => (int) $item['qty'],
            'name' => Str::limit($item['name'], 50, ''),
        ], $this->checkoutItems);

        if ($order->shipping_cost > 0) {
            $items[] = [
                'id' => 'SHIPPING',
                'price' => (int) $order->shipping_cost,
                'quantity' => 1,
                'name' => Str::limit(trim(__('checkout.shipping') . ' ' . $order->shipping_courier), 50, ''),
            ];
        }

        // Midtrans mewajibkan jumlah item_details sama dengan gross_amount,
        // jadi potongan promo dikirim sebagai item berharga negatif.
        if ($order->discount > 0) {
            $items[] = [
                'id' => 'DISCOUNT',
                'price' => -((int) $order->discount),
                'quantity' => 1,
                'name' => Str::limit(__('checkout-promo.promo_item', ['code' => $order->promo_code]), 50, ''),
            ];
        }

        return \Midtrans\Snap::getSnapToken([
            'transaction_details' => [
                'order_id' => $order->order_number,
                'gross_amount' => (int) $order->total,
            ],
            'item_details' => $items,
            'customer_details' => [
                'first_name' => $order->shipping_name,
                'email' => $this->email,
                'phone' => $order->shipping_phone,
            ],
        ]);
    }

    public function backToHome(): void
    {
        $this->redirect('/');
    }

    public function trackOrder(): void
    {
        $this->redirect(route('order.detail', ltrim($this->orderId, '#')));
    }

    public function getSubtotalProperty(): int
    {
        return array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $this->checkoutItems));
    }

    /**
     * Berat paket (kg): berat tetap per barang dikali jumlah barang, dengan batas minimum.
     * Angkanya diatur di config/shipping.php.
     */
    public function getTotalWeightProperty(): float
    {
        $qty = array_sum(array_column($this->checkoutItems, 'qty'));
        $perItem = (float) config('shipping.weight_per_item', 0.3);
        $min = (float) config('shipping.min_weight', 1);

        return max($min, round($qty * $perItem, 2));
    }

    /**
     * Pilihan kurir yang sedang terpilih (atau null kalau belum ada).
     */
    public function getSelectedShippingProperty(): ?array
    {
        if ($this->selectedShippingKey === null) {
            return null;
        }

        return collect($this->shippingOptions)->firstWhere('key', $this->selectedShippingKey);
    }

    public function getShippingCostProperty(): int
    {
        $option = $this->selectedShipping;

        return $option ? (int) $option['cost'] : 0;
    }

    public function getDiscountProperty(): int
    {
        $promo = $this->currentPromo();

        return $promo ? $promo->discountFor($this->subtotal) : 0;
    }

    public function getTotalProperty(): int
    {
        return $this->subtotal + $this->shippingCost - $this->discount;
    }
};
?>

<div class="checkout-wrap">
    <div class="checkout-layout">

        {{-- LEFT COLUMN --}}
        <div class="checkout-col-left">

            {{-- CONTACT INFORMATION --}}
            <div class="checkout-card">
                <h3>{{ __('checkout.contact_information') }}</h3>
                <div class="field-row">
                    <div class="field">
                        <label>{{ __('checkout.email') }}</label>
                        <input type="email" wire:model="email" placeholder="you@email.com">
                    </div>
                    <div class="field">
                        <label>{{ __('checkout.phone_number') }}</label>
                        <input type="text" wire:model="phone" placeholder="+62 xxx xxxx xxxx">
                    </div>
                </div>
            </div>

            {{-- SHOPPING ADDRESS --}}
            <div class="checkout-card">
                <h3>{{ __('checkout.shopping_address') }}</h3>

                @foreach($addresses as $address)
                    <div class="address-card {{ $selectedAddressId === $address['id'] ? 'active' : '' }}" wire:click="selectAddress({{ $address['id'] }})">
                        <input type="radio" @checked($selectedAddressId === $address['id'])>
                        <div>
                            <div class="name">{{ $address['name'] }}</div>
                            <div class="addr-text">{{ trim($address['full_address'] . (($address['city'] || $address['postal_code']) ? ', ' . trim($address['city'] . ' ' . $address['postal_code']) : '')) }} · {{ $address['phone'] }}</div>
                            @if(empty($address['destination_id']))
                                <div class="address-dest-warning">{{ __('shipping.address_needs_destination') }}</div>
                            @endif
                            <button type="button" class="edit-link" wire:click.stop="editAddress({{ $address['id'] }})">{{ __('checkout.edit_address') }}</button>
                        </div>
                    </div>
                @endforeach

                <button type="button" class="add-address-btn" wire:click="openAddForm">
                    <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                    {{ __('checkout.add_new_address') }}
                </button>

                @if($showAddressForm)
                    <div class="field-row">
                        <div class="field">
                            <label>{{ __('checkout.full_name') }}</label>
                            <input type="text" wire:model="newName" placeholder="{{ __('checkout.full_name_placeholder') }}">
                        </div>
                        <div class="field">
                            <label>{{ __('checkout.phone_number') }}</label>
                            <input type="text" wire:model="newPhone" placeholder="+62 xxx xxxx xxxx">
                        </div>
                    </div>
                    <div class="field-row" style="grid-template-columns: 1fr;">
                        <div class="field">
                            <label>{{ __('checkout.full_address') }}</label>
                            <textarea wire:model="newFullAddress" placeholder="{{ __('checkout.full_address_placeholder') }}"></textarea>
                        </div>
                    </div>

                    {{-- LOKASI TUJUAN: dipilih dari hasil pencarian, kota & kode pos ikut terisi otomatis --}}
                    <div class="field-row" style="grid-template-columns: 1fr;">
                        <div class="field">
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

                    <div style="display:flex; gap:10px; align-items:center;">
                        <button type="button" class="save-address-btn" wire:click="saveAddress">
                            {{ $editingAddressId ? __('checkout.update_address') : __('checkout.save_address') }}
                        </button>
                        <button type="button" class="cancel-address-btn" wire:click="cancelForm">{{ __('checkout.cancel') }}</button>
                    </div>
                @endif
            </div>

            {{-- PENGIRIMAN: dropdown pilihan kurir dan ongkir dari API, sesuai alamat yang dipilih --}}
            <div class="checkout-card">
                <h3>{{ __('shipping.courier_title') }}</h3>

                @php $selectedAddr = collect($addresses)->firstWhere('id', $selectedAddressId); @endphp

                @if(!$selectedAddr)
                    <div class="shipping-note">{{ __('shipping.choose_address_first') }}</div>
                @elseif(empty($selectedAddr['destination_id']))
                    <div class="shipping-warning">
                        {{ __('shipping.missing_destination') }}
                        <a href="{{ route('address') }}">{{ __('shipping.complete_address') }}</a>
                    </div>
                @elseif($shippingError)
                    <div class="shipping-warning">{{ $shippingError }}</div>
                @else
                    @php $selShip = $this->selectedShipping; @endphp

                    @if($selShip)
                        <div class="ship-dropdown" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                            <button type="button" class="ship-dropdown-trigger" x-bind:class="{ 'open': open }" x-bind:aria-expanded="open" x-on:click="open = !open">
                                <div class="shipping-icon">
                                    <svg viewBox="0 0 24 24"><rect x="1" y="7" width="15" height="10" rx="1"/><path d="M16 10h3l3 3v4h-6z"/><circle cx="6" cy="19" r="1.5"/><circle cx="18" cy="19" r="1.5"/></svg>
                                </div>
                                <div class="shipping-text">
                                    <div class="title">{{ $selShip['courier'] }} · {{ $selShip['service'] }}</div>
                                    <div class="desc">{{ $selShip['etd'] ? __('shipping.etd_days', ['days' => $selShip['etd']]) : __('shipping.etd_unknown') }}</div>
                                </div>
                                <div class="shipping-price">Rp {{ number_format($selShip['cost'], 0, ',', '.') }}</div>
                                <svg class="ship-dropdown-chevron" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
                            </button>

                            <div class="ship-dropdown-list" x-show="open" x-cloak>
                                @foreach($shippingOptions as $i => $opt)
                                    <button type="button" class="ship-dropdown-item {{ $selectedShippingKey === $opt['key'] ? 'active' : '' }}" wire:key="ship-opt-{{ $i }}" wire:click="selectShipping({{ $i }})" x-on:click="open = false">
                                        <div class="shipping-text">
                                            <div class="title">{{ $opt['courier'] }} · {{ $opt['service'] }}</div>
                                            <div class="desc">{{ $opt['etd'] ? __('shipping.etd_days', ['days' => $opt['etd']]) : __('shipping.etd_unknown') }}</div>
                                        </div>
                                        <div class="shipping-price">Rp {{ number_format($opt['cost'], 0, ',', '.') }}</div>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="shipping-note">{{ __('shipping.sandbox_note') }}</div>
                @endif
            </div>

            {{-- PAYMENT --}}
            {{-- [FIX] Grid pilihan metode pembayaran lama dihapus — Midtrans Snap
                 sudah menyediakan semua pilihan metode (kartu, VA, e-wallet,
                 QRIS, dll) di popup-nya sendiri. Kartu ini sekarang hanya
                 menampilkan info singkat, bukan pilihan yang bisa diklik. --}}
            <div class="checkout-card">
                <h3>{{ __('checkout.payment') }}</h3>
                <div class="payment-note">
                    <svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>
                    {{ __('checkout.payment_methods_note') }}
                </div>

                <div class="payment-icons-preview">
                    <span>{{ __('checkout.credit_debit_card') }}</span>
                    <span>{{ __('checkout.bank_transfer') }}</span>
                    <span>{{ __('checkout.qris') }}</span>
                    <span>{{ __('checkout.gopay') }}</span>
                    <span>{{ __('checkout.shopeepay') }}</span>
                    <span>{{ __('checkout.and_more') }}</span>
                </div>
            </div>

        </div>

        {{-- ORDER SUMMARY --}}
        <div class="order-summary">
            <h3>{{ __('checkout.order_summary') }}</h3>
            <div class="sub">{{ __('checkout.items_selected', ['selected' => count($checkoutItems), 'total' => $cartTotalCount]) }}</div>

            <hr class="summary-divider">

            <div class="summary-row">
                <span class="label">{{ __('checkout.subtotal') }}</span>
                <span class="value">Rp {{ number_format($this->subtotal, 0, ',', '.') }}</span>
            </div>
            <div class="summary-row">
                <span class="label">{{ __('checkout.shipping') }}</span>
                <span class="value">{{ $this->shippingCost > 0 ? 'Rp ' . number_format($this->shippingCost, 0, ',', '.') : __('shipping.not_selected') }}</span>
            </div>

            {{-- Baris Diskon: hanya tampil kalau ada promo yang berlaku --}}
            @if($this->discount > 0)
                <div class="summary-row">
                    <span class="label">{{ __('checkout-promo.discount') }} ({{ $appliedPromoCode }})</span>
                    <span class="value">- Rp {{ number_format($this->discount, 0, ',', '.') }}</span>
                </div>
            @endif

            <div class="promo-row">
                <input type="text" wire:model="promoCode" wire:keydown.enter="applyPromo" placeholder="{{ __('checkout.promo_placeholder') }}" @disabled($appliedPromoId)>
                @if($appliedPromoId)
                    <button type="button" wire:click="removePromo">{{ __('checkout-promo.remove') }}</button>
                @else
                    <button type="button" wire:click="applyPromo">{{ __('checkout.apply') }}</button>
                @endif
            </div>

            @if($promoError)
                <div class="form-error" style="margin:8px 0 4px;">{{ $promoError }}</div>
            @endif
            @if($promoMessage && $appliedPromoId)
                <div style="font-size:11.5px; font-weight:600; color:#2F6B3E; margin:8px 0 4px;">{{ $promoMessage }}</div>
            @endif

            {{-- DAFTAR PROMO: setiap promo aktif dari admin otomatis tampil di sini --}}
            @php $availablePromos = $this->availablePromos; @endphp
            @if($availablePromos->isNotEmpty())
                <div class="promo-list">
                    <div class="promo-list-title">{{ __('checkout-promo.available_title') }}</div>

                    @foreach($availablePromos as $p)
                        @php
                            $eligible = $this->subtotal >= $p->min_purchase;
                            $isApplied = $appliedPromoId === $p->id;
                            $valueLabel = $p->type === 'percent'
                                ? $p->value . '%'
                                : 'Rp ' . number_format($p->value, 0, ',', '.');
                        @endphp
                        <div class="promo-item {{ $isApplied ? 'applied' : '' }} {{ $eligible ? '' : 'locked' }}" wire:key="promo-opt-{{ $p->id }}">
                            <div class="promo-item-body">
                                <div class="promo-item-code">{{ $p->code }}</div>
                                <div class="promo-item-desc">
                                    {{ __('checkout-promo.discount_label', ['value' => $valueLabel]) }}@if($p->type === 'percent' && $p->max_discount) ({{ __('checkout-promo.max_note', ['amount' => number_format($p->max_discount, 0, ',', '.')]) }})@endif
                                </div>
                                @if($p->description)
                                    <div class="promo-item-meta">{{ $p->description }}</div>
                                @endif
                                <div class="promo-item-meta">
                                    @if($p->min_purchase > 0){{ __('checkout-promo.min_note', ['min' => number_format($p->min_purchase, 0, ',', '.')]) }}@endif
                                    @if($p->min_purchase > 0 && $p->ends_at) · @endif
                                    @if($p->ends_at){{ __('checkout-promo.valid_until', ['date' => $p->ends_at->translatedFormat('j M Y')]) }}@endif
                                </div>
                                @unless($eligible)
                                    <div class="promo-item-note">{{ __('checkout-promo.spend_more', ['amount' => number_format($p->min_purchase - $this->subtotal, 0, ',', '.')]) }}</div>
                                @endunless
                            </div>

                            @if($isApplied)
                                <span class="promo-item-badge">{{ __('checkout-promo.in_use') }}</span>
                            @else
                                <button type="button" wire:click="usePromo({{ $p->id }})" @disabled(!$eligible)>{{ __('checkout-promo.use') }}</button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <hr class="summary-divider">

            <div class="summary-total-row">
                <span class="label">{{ __('checkout.total') }}</span>
                <span class="value">Rp {{ number_format($this->total, 0, ',', '.') }}</span>
            </div>

            @if($formError)
                <div class="form-error">{{ $formError }}</div>
            @endif

            <button class="checkout-btn" wire:click="placeOrder" @disabled(!$this->selectedShipping)>
                {{ __('checkout.checkout') }} ({{ count($checkoutItems) }})
            </button>

            <div class="secure-note">
                <svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>
                {{ __('checkout.secure_payment') }}
            </div>
        </div>

    </div>

    {{-- PAYMENT SUCCESS MODAL --}}
    {{-- Dibiarkan ada di markup untuk kompatibilitas, tapi $showSuccessModal
         tidak lagi diset true di manapun karena alur sekarang langsung
         redirect ke beranda setelah bayar (lihat script snap-pay di bawah). --}}
    @if($showSuccessModal)
        <div class="success-modal-overlay">
            <div class="success-modal-box">
                <div class="success-illustration">
                    <svg viewBox="0 0 120 100" width="120" height="100">
                        <rect x="30" y="10" width="46" height="72" rx="10" fill="var(--ink)"/>
                        <rect x="37" y="18" width="32" height="48" rx="3" fill="#fff" opacity="0.15"/>
                        <circle cx="53" cy="70" r="3" fill="#fff" opacity="0.4"/>
                        <rect x="50" y="24" width="52" height="36" rx="8" fill="#fff" stroke="var(--line)" stroke-width="1.5"/>
                        <line x1="58" y1="34" x2="86" y2="34" stroke="var(--line)" stroke-width="2"/>
                        <line x1="58" y1="42" x2="78" y2="42" stroke="var(--line)" stroke-width="2"/>
                        <circle cx="90" cy="50" r="11" fill="var(--gold)"/>
                        <path d="M85 50l3.2 3.5L96 45" stroke="#fff" stroke-width="2.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M14 24l2 5 5 2-5 2-2 5-2-5-5-2 5-2z" fill="var(--gold)"/>
                        <path d="M104 70l1.4 3.4 3.4 1.4-3.4 1.4-1.4 3.4-1.4-3.4-3.4-1.4 3.4-1.4z" fill="var(--gold)"/>
                    </svg>
                </div>

                <h2>{{ __('checkout.payment_successful') }}</h2>
                <p class="success-desc">{{ __('checkout.payment_success_desc') }}</p>

                <div class="order-id-box">
                    <span class="order-id-label">{{ __('checkout.your_order_id') }}</span>
                    <div class="order-id-row">
                        <span class="order-id-value">{{ $orderId }}</span>
                        <button type="button" class="copy-btn" onclick="navigator.clipboard.writeText('{{ $orderId }}')" title="{{ __('checkout.copy') }}">
                            <svg viewBox="0 0 24 24"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/></svg>
                        </button>
                    </div>
                </div>

                <div class="success-actions">
                    <button type="button" class="btn-back-home" wire:click="backToHome">{{ __('checkout.back_main_page') }}</button>
                    <button type="button" class="btn-track-order" wire:click="trackOrder">{{ __('checkout.track_your_order') }}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- [FIX] onSuccess & onPending sekarang redirect ke beranda, bukan balik
         ke Checkout — keranjang sudah dikosongkan di placeOrder(), dan status
         order bisa dicek lewat Profile -> My Orders kapan saja. --}}
    <script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('snap-pay', ({ token, orderNumber }) => {
            window.snap.pay(token, {
                onSuccess: function (result) {
                    window.location.href = '{{ url('/') }}';
                },
                onPending: function (result) {
                    window.location.href = '{{ url('/') }}';
                },
                onError: function (result) {
                    window.location.href = '{{ route('checkout') }}?order=' + orderNumber + '&status=error';
                },
                onClose: function () {
                    // User menutup popup tanpa membayar, order tetap pending.
                }
            });
        });
    });
</script>

</div>