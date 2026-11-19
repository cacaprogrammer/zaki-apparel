<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RefundRequest extends Model
{
    use HasFactory;

    public const REASON_LABELS_ID = [
        'damaged' => 'Barang rusak atau cacat',
        'not_as_described' => 'Barang tidak sesuai deskripsi',
        'wrong_item' => 'Barang yang diterima salah',
        'changed_mind' => 'Berubah pikiran',
        'wrong_size' => 'Ukuran tidak sesuai',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'order_id', 'user_id', 'reason', 'detail', 'refund_method', 'photos',
        'amount', 'status', 'admin_response', 'approved_at', 'refunded_at',
    ];

    protected $casts = [
        'photos' => 'array',
        'approved_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Setiap pengajuan refund baru otomatis masuk ke notifikasi admin.
        // Dibungkus try/catch supaya kalau notifikasi gagal dibuat,
        // pengajuan refund milik user tetap tersimpan.
        static::created(function (RefundRequest $refund) {
            try {
                $refund->loadMissing(['order', 'user']);

                AdminNotification::create([
                    'type' => 'refund',
                    'title' => 'Pengajuan refund baru #' . ($refund->order->order_number ?? '-'),
                    'message' => ($refund->user->name ?? 'Pelanggan')
                        . ' mengajukan refund senilai Rp ' . number_format($refund->amount, 0, ',', '.')
                        . '. Alasan: ' . (self::REASON_LABELS_ID[$refund->reason] ?? $refund->reason) . '.',
                    'refund_request_id' => $refund->id,
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}