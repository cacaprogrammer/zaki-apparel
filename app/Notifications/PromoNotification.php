<?php

namespace App\Notifications;

use App\Models\Promo;
use Illuminate\Notifications\Notification;

class PromoNotification extends Notification
{
    public function __construct(
        public Promo $promo,
    ) {
    }

    /**
     * Notifikasi disimpan ke database (tabel notifications), kecuali pengguna
     * mematikan "Promotions & Discounts" di halaman Settings.
     */
    public function via(object $notifiable): array
    {
        return $notifiable->wantsNotification('promotions') ? ['database'] : [];
    }

    public function toArray(object $notifiable): array
    {
        $discount = $this->promo->type === 'percent'
            ? $this->promo->value . '%'
            : 'Rp ' . number_format($this->promo->value, 0, ',', '.');

        return [
            'kind' => 'promo',
            'key' => 'promo_new',
            'params' => [
                'code' => $this->promo->code,
                'discount' => $discount,
            ],
            // Belum ada tautan tujuan (nama route Checkout belum saya ketahui).
            'route' => null,
            'route_params' => [],
        ];
    }
}