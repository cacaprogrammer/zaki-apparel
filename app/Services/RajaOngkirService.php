<?php

namespace App\Services;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RajaOngkirService
{
    protected function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.rajaongkir.base_url'), '/'))
            ->withHeaders(['x-api-key' => (string) config('services.rajaongkir.api_key')])
            ->acceptJson()
            ->timeout(20);
    }

    /**
     * ID alamat asal toko (Jodipan, Blimbing, Malang).
     */
    public function originId(): int
    {
        return (int) config('services.rajaongkir.origin_id');
    }

    /**
     * Cari alamat tujuan (kelurahan/kecamatan/kode pos).
     * Hasil: [['id' => 46724, 'label' => 'JODIPAN, BLIMBING, MALANG, 65137', 'city' => 'MALANG', 'zip' => '65137'], ...]
     */
    public function searchDestination(string $keyword, int $limit = 10): array
    {
        $keyword = trim($keyword);

        if (mb_strlen($keyword) < 3) {
            return [];
        }

        try {
            $response = $this->client()->get('/tariff/api/v1/destination/search', [
                'keyword' => $keyword,
            ]);
        } catch (\Throwable $e) {
            report($e);
            return [];
        }

        if (!$response->successful()) {
            Log::warning('RajaOngkir searchDestination gagal', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return [];
        }

        return collect($response->json('data', []))
            ->filter(fn ($row) => isset($row['id'], $row['label']))
            ->take($limit)
            ->map(fn ($row) => [
                'id' => (int) $row['id'],
                'label' => (string) $row['label'],
                'city' => (string) ($row['city_name'] ?? ''),
                'zip' => (string) ($row['zip_code'] ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * Hitung tarif dari toko ke alamat tujuan.
     * Mengembalikan isi "data" dari API apa adanya (mentah), atau null kalau gagal.
     */
    public function calculate(int $destinationId, float $weightKg, int $itemValue): ?array
    {
        try {
            $response = $this->client()->get('/tariff/api/v1/calculate', [
                'shipper_destination_id' => $this->originId(),
                'receiver_destination_id' => $destinationId,
                'weight' => $weightKg,
                'item_value' => $itemValue,
                'cod' => 'no',
            ]);
        } catch (\Throwable $e) {
            report($e);
            return null;
        }

        if (!$response->successful()) {
            Log::warning('RajaOngkir calculate gagal', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        return $response->json('data');
    }

    /**
     * Pilihan kurir yang sudah dirapikan untuk Checkout, diurutkan dari ongkir termurah.
     * Ongkir yang dipakai pembeli adalah "shipping_cost" (harga sebelum cashback penjual).
     * Kurir yang tampil dibatasi oleh config shipping.allowed_couriers (kosong = semua kurir).
     *
     * Hasil: [['key' => 'JNE|JNEFlat', 'courier' => 'JNE', 'service' => 'JNEFlat', 'cost' => 10900, 'etd' => '1-2'], ...]
     * Mengembalikan null kalau pemanggilan API gagal, dan array kosong kalau tidak ada layanan.
     */
    public function shippingOptions(int $destinationId, float $weightKg, int $itemValue): ?array
    {
        $data = $this->calculate($destinationId, $weightKg, $itemValue);

        if ($data === null) {
            return null;
        }

        $allowed = array_map('strtoupper', (array) config('shipping.allowed_couriers', []));

        return collect($data['calculate_reguler'] ?? [])
            ->filter(fn ($row) => isset($row['shipping_name'], $row['service_name'], $row['shipping_cost'])
                && (int) $row['shipping_cost'] > 0)
            ->filter(fn ($row) => empty($allowed) || in_array(strtoupper((string) $row['shipping_name']), $allowed, true))
            ->map(function ($row) {
                // Estimasi dari API berbentuk "2-4 day", kadang "-" atau kosong.
                $etd = trim((string) ($row['etd'] ?? ''));
                $etd = preg_replace('/\s*days?$/i', '', $etd);
                $etd = ($etd === '' || $etd === '-') ? null : $etd;

                return [
                    'key' => $row['shipping_name'] . '|' . $row['service_name'],
                    'courier' => (string) $row['shipping_name'],
                    'service' => (string) $row['service_name'],
                    'cost' => (int) $row['shipping_cost'],
                    'etd' => $etd,
                ];
            })
            ->sortBy('cost')
            ->values()
            ->all();
    }

    // ------------------------------------------------------------------
    // ORDER PENGIRIMAN & RESI
    // ------------------------------------------------------------------

    /**
     * Nomor HP harus diawali 0 atau 62 (bukan +62).
     */
    protected function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '62') || str_starts_with($digits, '0')) {
            return $digits;
        }

        return '0' . $digits;
    }

    /**
     * Pesan dari API (meta.message, ditambah rincian "data" kalau ada) untuk ditampilkan/di-log.
     */
    protected function apiMessage(Response $response): string
    {
        $message = (string) ($response->json('meta.message') ?? ('HTTP ' . $response->status()));
        $detail = $response->json('data');

        if (is_string($detail) && $detail !== '') {
            $message .= ' (' . $detail . ')';
        } elseif (is_array($detail) && !empty($detail)) {
            $message .= ' ' . json_encode($detail, JSON_UNESCAPED_UNICODE);
        }

        return $message;
    }

    /**
     * Buat order pengiriman di Komerce (Store Order). Hasilnya nomor order Komerce (order_no),
     * BUKAN nomor resi. Pembayaran memakai BANK TRANSFER: ongkir dipotong dari saldo dashboard.
     *
     * Hasil: ['ok' => true, 'order_no' => 'KOM...'] atau ['ok' => false, 'message' => '...'].
     */
    public function createOrder(Order $order): array
    {
        $order->loadMissing('items');

        if (empty($order->shipping_destination_id) || empty($order->shipping_courier) || empty($order->shipping_service)) {
            return ['ok' => false, 'message' => 'Data pengiriman order ini belum lengkap (lokasi tujuan atau kurir).'];
        }

        $shipper = (array) config('services.rajaongkir.shipper', []);
        $shipperPhone = $this->normalizePhone($shipper['phone'] ?? null);

        if ($shipperPhone === '' || empty($shipper['email'])) {
            return ['ok' => false, 'message' => 'SHIPPER_PHONE dan SHIPPER_EMAIL belum diisi di file .env.'];
        }

        $receiverPhone = $this->normalizePhone($order->shipping_phone);

        if ($receiverPhone === '') {
            return ['ok' => false, 'message' => 'Nomor HP penerima kosong.'];
        }

        // Ambil ulang tarif untuk kurir yang dipilih, supaya ongkir dan cashback yang
        // dikirim persis sama dengan yang dihitung API saat ini.
        $data = $this->calculate(
            (int) $order->shipping_destination_id,
            (float) $order->shipping_weight,
            (int) $order->subtotal
        );

        if ($data === null) {
            return ['ok' => false, 'message' => 'Gagal mengambil tarif dari API.'];
        }

        $row = collect($data['calculate_reguler'] ?? [])->first(
            fn ($r) => strtoupper((string) ($r['shipping_name'] ?? '')) === strtoupper((string) $order->shipping_courier)
                && (string) ($r['service_name'] ?? '') === (string) $order->shipping_service
        );

        if (!$row) {
            return ['ok' => false, 'message' => 'Layanan kurir yang dipilih sudah tidak tersedia untuk rute ini.'];
        }

        $shippingCost = (int) $row['shipping_cost'];
        $cashback = (int) ($row['shipping_cashback'] ?? 0);

        // Berat total dibagi rata per barang, supaya jumlahnya sama dengan berat yang dihitung di Checkout.
        $totalQty = max(1, (int) $order->items->sum('qty'));
        $totalGrams = max(1, (int) round(((float) $order->shipping_weight) * 1000));
        $unitGrams = (int) ceil($totalGrams / $totalQty);

        $details = $order->items->map(fn ($item) => [
            'product_name' => (string) $item->name,
            'product_variant_name' => trim(($item->color ?? '') . ' ' . ($item->size ?? '')) ?: '-',
            'product_price' => (int) $item->price,
            'product_weight' => $unitGrams,
            'product_width' => (int) config('shipping.package.width', 20),
            'product_height' => (int) config('shipping.package.height', 5),
            'product_length' => (int) config('shipping.package.length', 25),
            'qty' => (int) $item->qty,
            'subtotal' => (int) $item->price * (int) $item->qty,
        ])->values()->all();

        $payload = [
            'order_date' => now('Asia/Jakarta')->format('Y-m-d'),
            'brand_name' => (string) ($shipper['brand'] ?? 'ZAKI APPAREL'),
            'shipper_name' => (string) ($shipper['name'] ?? 'ZAKI APPAREL'),
            'shipper_phone' => $shipperPhone,
            'shipper_destination_id' => $this->originId(),
            'shipper_address' => (string) ($shipper['address'] ?? ''),
            'shipper_email' => (string) $shipper['email'],
            'receiver_name' => (string) $order->shipping_name,
            'receiver_phone' => $receiverPhone,
            'receiver_destination_id' => (int) $order->shipping_destination_id,
            'receiver_address' => (string) $order->shipping_address,
            'shipping' => (string) $row['shipping_name'],
            'shipping_type' => (string) $row['service_name'],
            'payment_method' => 'BANK TRANSFER',
            'shipping_cost' => $shippingCost,
            'shipping_cashback' => $cashback,
            'service_fee' => 0,
            'additional_cost' => 0,
            'grand_total' => (int) $order->subtotal + $shippingCost,
            'cod_value' => 0,
            'insurance_value' => 0,
            'notes' => 'Order ' . $order->order_number,
            'order_details' => $details,
        ];

        try {
            $response = $this->client()->asJson()->post('/order/api/v1/orders/store', $payload);
        } catch (\Throwable $e) {
            report($e);
            return ['ok' => false, 'message' => 'Tidak bisa terhubung ke API: ' . $e->getMessage()];
        }

        $orderNo = $response->json('data.order_no');

        if ($response->successful() && $orderNo) {
            return ['ok' => true, 'order_no' => (string) $orderNo];
        }

        Log::warning('RajaOngkir createOrder gagal', [
            'order' => $order->order_number,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return ['ok' => false, 'message' => $this->apiMessage($response)];
    }

    /**
     * Jadwal jemput paling awal yang masuk akal (waktu WIB): minimal 2 jam dari sekarang
     * (batas API: 90 menit), dan jatuh di jam kerja. Kalau lewat dari jam kerja, dimajukan
     * ke jam buka hari berikutnya. Jam kerja bisa diatur lewat config shipping.pickup_start_hour
     * dan shipping.pickup_end_hour (default 9 dan 16).
     */
    public function nextPickupSlot(): CarbonInterface
    {
        $startHour = (int) config('shipping.pickup_start_hour', 9);
        $endHour = (int) config('shipping.pickup_end_hour', 16);

        $slot = now('Asia/Jakarta')->addMinutes(120);

        if ($slot->hour < $startHour) {
            return $slot->copy()->setTime($startHour, 0);
        }

        if ($slot->hour >= $endHour) {
            return $slot->copy()->addDay()->setTime($startHour, 0);
        }

        return $slot;
    }

    /**
     * Jadwalkan penjemputan paket. Nomor resi (awb) didapat dari sini.
     * Kalau $at tidak diisi, dipakai jadwal dari nextPickupSlot().
     *
     * Hasil: ['ok' => true, 'awb' => '...'] atau ['ok' => false, 'message' => '...'].
     */
    public function requestPickup(string $komerceOrderNo, float $weightKg, ?CarbonInterface $at = null): array
    {
        $pickupAt = $at ?? $this->nextPickupSlot();
        $vehicle = $weightKg >= 10 ? 'Truk' : ($weightKg > 5 ? 'Mobil' : 'Motor');

        $payload = [
            'pickup_date' => $pickupAt->format('Y-m-d'),
            'pickup_time' => $pickupAt->format('H:i'),
            'pickup_vehicle' => $vehicle,
            'orders' => [['order_no' => $komerceOrderNo]],
        ];

        try {
            $response = $this->client()->asJson()->post('/order/api/v1/pickup/request', $payload);
        } catch (\Throwable $e) {
            report($e);
            return ['ok' => false, 'message' => 'Tidak bisa terhubung ke API: ' . $e->getMessage()];
        }

        $row = $response->json('data.0');
        $awb = is_array($row) ? trim((string) ($row['awb'] ?? '')) : '';

        if ($response->successful() && is_array($row) && ($row['status'] ?? null) === 'success' && $awb !== '') {
            return ['ok' => true, 'awb' => $awb];
        }

        Log::warning('RajaOngkir requestPickup gagal', [
            'order_no' => $komerceOrderNo,
            'payload' => $payload,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        return [
            'ok' => false,
            'message' => $this->apiMessage($response)
                . ' [jadwal dikirim: ' . $payload['pickup_date'] . ' ' . $payload['pickup_time'] . ', kendaraan: ' . $vehicle . ']',
        ];
    }

    /**
     * Detail order di Komerce (status, dll). Mengembalikan isi "data" apa adanya, atau null kalau gagal.
     */
    public function orderDetail(string $komerceOrderNo): ?array
    {
        try {
            $response = $this->client()->get('/order/api/v1/orders/detail', [
                'order_no' => $komerceOrderNo,
            ]);
        } catch (\Throwable $e) {
            report($e);
            return null;
        }

        if (!$response->successful()) {
            Log::warning('RajaOngkir orderDetail gagal', [
                'order_no' => $komerceOrderNo,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        return $response->json('data');
    }

    /**
     * Alur lengkap: buat order pengiriman, lalu minta pickup untuk mendapat nomor resi.
     * Hasilnya langsung disimpan di order (komerce_order_no dan tracking_number).
     * Aman dijalankan ulang: order Komerce yang sudah dibuat tidak dibuat dua kali,
     * dan resi yang sudah ada tidak diminta lagi.
     *
     * Hasil: ['ok' => true, 'awb' => '...'] atau ['ok' => false, 'message' => '...'].
     */
    public function createShipment(Order $order): array
    {
        if (!empty($order->tracking_number)) {
            return ['ok' => true, 'awb' => (string) $order->tracking_number, 'message' => 'Resi sudah ada.'];
        }

        if (empty($order->komerce_order_no)) {
            $created = $this->createOrder($order);

            if (!$created['ok']) {
                return $created;
            }

            $order->update(['komerce_order_no' => $created['order_no']]);
        }

        $pickup = $this->requestPickup((string) $order->komerce_order_no, (float) $order->shipping_weight);

        if (!$pickup['ok']) {
            return $pickup;
        }

        $order->update(['tracking_number' => $pickup['awb']]);

        return ['ok' => true, 'awb' => $pickup['awb'], 'order_no' => (string) $order->komerce_order_no];
    }
}