<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Promo extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'description', 'type', 'value', 'min_purchase',
        'max_discount', 'usage_limit', 'used_count',
        'starts_at', 'ends_at', 'is_active',
    ];

    protected $casts = [
        'value' => 'integer',
        'min_purchase' => 'integer',
        'max_discount' => 'integer',
        'usage_limit' => 'integer',
        'used_count' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Kode selalu disimpan huruf besar tanpa spasi di pinggir,
     * supaya "zaki10" dan "ZAKI10" dianggap kode yang sama.
     */
    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = strtoupper(trim($value));
    }

    public static function findByCode(string $code): ?self
    {
        return static::where('code', strtoupper(trim($code)))->first();
    }

    /**
     * Cek apakah promo bisa dipakai untuk subtotal tertentu.
     * Mengembalikan null kalau valid, atau kode alasan penolakan:
     * inactive, not_started, expired, quota_full, min_purchase.
     */
    public function validationError(int $subtotal): ?string
    {
        if (!$this->is_active) {
            return 'inactive';
        }

        if ($this->starts_at && now()->lt($this->starts_at)) {
            return 'not_started';
        }

        if ($this->ends_at && now()->gt($this->ends_at)) {
            return 'expired';
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return 'quota_full';
        }

        if ($subtotal < $this->min_purchase) {
            return 'min_purchase';
        }

        return null;
    }

    /**
     * Hitung nilai potongan (dalam rupiah) untuk subtotal tertentu.
     * Potongan tidak pernah lebih besar dari subtotal.
     */
    public function discountFor(int $subtotal): int
    {
        if ($this->type === 'percent') {
            $discount = (int) floor($subtotal * $this->value / 100);

            if ($this->max_discount !== null) {
                $discount = min($discount, $this->max_discount);
            }
        } else {
            $discount = $this->value;
        }

        return min($discount, $subtotal);
    }
}