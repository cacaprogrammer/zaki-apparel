<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
        'stock_deducted',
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
        'stock_deducted' => 'boolean',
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

    /**
     * Kurangi stok produk sebesar qty tiap item, dipanggil saat pembayaran
     * berhasil (paid). Aman dipanggil berkali-kali: kalau stok order ini
     * sudah pernah dikurangi (stock_deducted = true), tidak terjadi apa-apa.
     * Stok tidak akan turun di bawah 0.
     */
    public function deductStock(): void
    {
        DB::transaction(function () {
            // Kunci baris order supaya dua notifikasi yang datang bersamaan
            // tidak sama-sama mengurangi stok.
            $fresh = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$fresh || $fresh->stock_deducted) {
                return;
            }

            foreach ($this->items()->get() as $item) {
                if (!$item->product_id) {
                    continue;
                }

                $affected = Product::where('id', $item->product_id)
                    ->where('stock', '>=', $item->qty)
                    ->decrement('stock', $item->qty);

                if ($affected === 0) {
                    // Stok tidak cukup (mis. dua pembeli membayar stok terakhir
                    // bersamaan). Pembayaran sudah berhasil, jadi stok diset 0
                    // dan dicatat di log supaya admin bisa menindaklanjuti.
                    Product::where('id', $item->product_id)->update(['stock' => 0]);

                    Log::warning("Stok produk #{$item->product_id} tidak cukup untuk order {$this->order_number} (qty {$item->qty}). Stok diset 0.");
                }
            }

            $fresh->update(['stock_deducted' => true]);
        });

        $this->setAttribute('stock_deducted', true);
        $this->syncOriginalAttribute('stock_deducted');
    }

    /**
     * Kembalikan stok produk kalau stok order ini sebelumnya sudah dikurangi
     * (mis. pesanan yang sudah dibayar lalu dibatalkan atau di-refund).
     * Kalau stok belum pernah dikurangi, tidak terjadi apa-apa.
     */
    public function restoreStock(): void
    {
        DB::transaction(function () {
            $fresh = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$fresh || !$fresh->stock_deducted) {
                return;
            }

            foreach ($this->items()->get() as $item) {
                if (!$item->product_id) {
                    continue;
                }

                Product::where('id', $item->product_id)->increment('stock', $item->qty);
            }

            $fresh->update(['stock_deducted' => false]);
        });

        $this->setAttribute('stock_deducted', false);
        $this->syncOriginalAttribute('stock_deducted');
    }
}