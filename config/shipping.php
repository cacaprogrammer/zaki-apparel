<?php

return [

    // Berat tetap per barang (kg). Dipakai karena produk belum punya data berat.
    'weight_per_item' => (float) env('SHIPPING_WEIGHT_PER_ITEM', 0.3),

    // Berat minimum yang dikirim ke API (kg). Kurir umumnya menagih minimal 1 kg.
    'min_weight' => (float) env('SHIPPING_MIN_WEIGHT', 1),

    // Kurir yang boleh dipilih pembeli (pisahkan dengan koma, mis. "JNE,SICEPAT").
    // Di sandbox, pickup (sumber nomor resi) hanya tersedia untuk JNE dan Ninja.
    // Kosongkan untuk menampilkan semua kurir (mis. saat pindah ke produksi).
    'allowed_couriers' => array_filter(array_map('trim', explode(',', (string) env('SHIPPING_ALLOWED_COURIERS', 'JNE')))),

    // Ukuran paket per barang (cm), dikirim saat membuat order pengiriman.
    'package' => [
        'width' => 20,
        'height' => 5,
        'length' => 25,
    ],

    // Kalau pickup di Komerce gagal (mis. sandbox tidak merespons), buatkan nomor resi uji coba
    // berawalan "DEMO-" supaya alur Kelola Pesanan tetap bisa dipakai. Matikan saat produksi
    // dengan SHIPPING_FALLBACK_DEMO_RESI=false.
    'fallback_demo_resi' => (bool) env('SHIPPING_FALLBACK_DEMO_RESI', true),

    // Jam kerja penjemputan (WIB) yang dipakai saat menjadwalkan pickup.
    'pickup_start_hour' => 9,
    'pickup_end_hour' => 16,

];