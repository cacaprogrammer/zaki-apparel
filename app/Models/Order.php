<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'order_number', 'status', 'payment_status',
        'subtotal', 'shipping_cost', 'tax', 'discount', 'promo_id', 'promo_code', 'total',
        'shipping_method', 'payment_method', 'snap_token', 'tracking_number',
        'shipping_courier', 'shipping_service', 'shipping_destination_id',
        'shipping_destination_label', 'shipping_weight', 'komerce_order_no',
        'shipping_name', 'shipping_phone', 'shipping_address',
        'processing_at', 'shipped_at', 'delivered_at', 'cancelled_at', 'paid_at',
    ];

    protected $casts = [
        'processing_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'paid_at' => 'datetime',
        'subtotal' => 'integer',
        'shipping_cost' => 'integer',
        'tax' => 'integer',
        'discount' => 'integer',
        'total' => 'integer',
        'shipping_destination_id' => 'integer',
        'shipping_weight' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function promo()
    {
        return $this->belongsTo(Promo::class);
    }

    public function getItemsCountAttribute(): int
    {
        return $this->items->sum('qty');
    }

    /**
     * Label status yang dipakai buat tampilan (Admin & User pakai sumber yang sama).
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'processing' => 'Processing',
            'shipped' => 'Shipped',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            default => ucfirst($this->status),
        };
    }

    /**
     * Kuota promo dipakai begitu order dibuat. Kalau order dibatalkan,
     * panggil ini sekali supaya kuotanya kembali.
     */
    public function releasePromoQuota(): void
    {
        if ($this->promo_id) {
            Promo::where('id', $this->promo_id)
                ->where('used_count', '>', 0)
                ->decrement('used_count');
        }
    }

    /**
     * Kebalikan releasePromoQuota(): dipakai kalau order yang tadinya
     * dibatalkan dibuka lagi oleh admin, sehingga kuotanya terpakai lagi.
     */
    public function reservePromoQuota(): void
    {
        if ($this->promo_id) {
            Promo::where('id', $this->promo_id)->increment('used_count');
        }
    }
}