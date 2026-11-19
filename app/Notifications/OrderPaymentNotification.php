<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Notification;

class OrderPaymentNotification extends Notification
{
    /**
     * @param  string  $result  paid | failed | expired
     */
    public function __construct(
        public Order $order,
        public string $result,
    ) {
    }

    /**
     * Notifikasi disimpan ke database (tabel notifications), kecuali pengguna
     * mematikan "Notifikasi Pesanan" di halaman Settings.
     */
    public function via(object $notifiable): array
    {
        return $notifiable->wantsNotification('order_notifications') ? ['database'] : [];
    }

    /**
     * Data yang disimpan. Teks dan URL dibentuk saat notifikasi ditampilkan,
     * jadi ikut bahasa yang sedang dipakai dan tetap benar kalau domain berubah.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'order',
            'key' => 'payment_' . $this->result,
            'params' => [
                'order' => $this->order->order_number,
            ],
            'route' => 'order.detail',
            'route_params' => [
                'orderId' => $this->order->order_number,
            ],
        ];
    }
}