<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'product_id', 'order_item_id', 'rating', 'comment', 'is_visible',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_visible' => 'boolean',
    ];

    /**
     * Penulis ulasan.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Produk yang diulas.
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Item pesanan yang diulas (dari sini varian warna/ukuran yang dibeli bisa ditampilkan).
     */
    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * Balasan terhadap ulasan ini.
     */
    public function replies()
    {
        return $this->hasMany(ReviewReply::class);
    }

    /**
     * Suka pada ulasan ini.
     */
    public function likes()
    {
        return $this->hasMany(ReviewLike::class);
    }

    /**
     * Hanya ulasan yang boleh tampil (admin bisa menyembunyikan ulasan nanti).
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }
}