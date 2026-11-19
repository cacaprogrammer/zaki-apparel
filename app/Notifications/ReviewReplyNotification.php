<?php

namespace App\Notifications;

use App\Models\ReviewReply;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ReviewReplyNotification extends Notification
{
    public function __construct(
        public ReviewReply $reply,
    ) {
    }

    /**
     * Notifikasi disimpan ke database (tabel notifications), kecuali pengguna
     * mematikan "Notifikasi Balasan Ulasan" di halaman Settings.
     */
    public function via(object $notifiable): array
    {
        return $notifiable->wantsNotification('review_replies') ? ['database'] : [];
    }

    public function toArray(object $notifiable): array
    {
        $product = $this->reply->review->product;
        $fromSeller = (bool) $this->reply->user?->isAdmin();

        return [
            'kind' => 'review',
            'key' => $fromSeller ? 'review_reply_seller' : 'review_reply_user',
            'params' => [
                'product' => $product?->name ?? '',
                'preview' => Str::limit($this->reply->body, 80),
            ],
            'route' => 'product.detail',
            'route_params' => [
                'slug' => $product?->slug,
            ],
        ];
    }
}