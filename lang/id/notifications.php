<?php

return [
    'page_title' => 'Notifikasi Saya',
    'unread_count' => ':count notifikasi belum dibaca',
    'mark_all_read' => 'Tandai semua dibaca',
    'today' => 'Hari Ini',
    'yesterday' => 'Kemarin',
    'this_week' => 'Minggu Ini',
    'earlier' => 'Sebelumnya',
    'no_notifications' => 'Belum ada notifikasi.',
    'view_order' => 'Lihat detail pesanan',
    'view_product' => 'Lihat produk',
    'write_review' => 'Tulis ulasan',
    'load_more' => 'Muat lebih banyak',
    'generic_title' => 'Notifikasi baru',

    'items' => [
        'payment_paid' => [
            'title' => 'Pembayaran diterima',
            'desc' => 'Pembayaran pesanan #:order sudah dikonfirmasi. Pesananmu sedang disiapkan.',
        ],
        'payment_failed' => [
            'title' => 'Pembayaran gagal',
            'desc' => 'Pembayaran pesanan #:order gagal, sehingga pesanan dibatalkan.',
        ],
        'payment_expired' => [
            'title' => 'Waktu pembayaran habis',
            'desc' => 'Batas waktu pembayaran pesanan #:order sudah lewat, sehingga pesanan dibatalkan.',
        ],
        'order_processing' => [
            'title' => 'Pesananmu sedang diproses',
            'desc' => 'Pesanan #:order sedang disiapkan oleh tim kami.',
        ],
        'order_shipped' => [
            'title' => 'Pesananmu sudah dikirim',
            'desc' => 'Pesanan #:order sedang dalam perjalanan ke alamatmu.',
        ],
        'order_delivered' => [
            'title' => 'Pesanan ditandai sudah diterima',
            'desc' => 'Pesanan #:order ditandai sudah diterima. Kamu sekarang bisa memberi ulasan untuk barangnya.',
        ],
        'order_cancelled' => [
            'title' => 'Pesanan dibatalkan',
            'desc' => 'Pesanan #:order dibatalkan.',
        ],
        'review_reply_seller' => [
            'title' => 'Penjual membalas ulasanmu',
            'desc' => 'Pada :product: “:preview”',
        ],
        'review_reply_user' => [
            'title' => 'Ada balasan baru untuk ulasanmu',
            'desc' => 'Pada :product: “:preview”',
        ],
        'promo_new' => [
            'title' => 'Promo baru untukmu',
            'desc' => 'Pakai kode :code di Checkout dan dapatkan diskon :discount.',
        ],
    ],
];