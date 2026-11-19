<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id', 'product_id', 'name', 'color', 'size', 'price', 'qty', 'image',
    ];

    protected $casts = [
        'price' => 'integer',
        'qty' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Ulasan untuk item pesanan ini (kosong kalau belum diulas).
     */
    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) {
            return null;
        }
        return str_starts_with($this->image, '/') ? $this->image : asset('storage/' . $this->image);
    }

    public function getSubtotalAttribute(): int
    {
        return $this->price * $this->qty;
    }
}