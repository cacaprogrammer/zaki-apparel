<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Notification;

class OrderStatusNotification extends Notification
{
    /**
     * @param  string  $status  processing | shipped | delivered | cancelled
     */
    public function __construct(
        public Order $order,
        public string $status,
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

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'order',
            'key' => 'order_' . $this->status,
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