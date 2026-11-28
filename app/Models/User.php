<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'google_id', 'email_verified_at', 'phone_number', 'address', 'role', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Jenis notifikasi yang bisa diatur pengguna di halaman Settings.
     */
    public const NOTIFICATION_TYPES = ['order_notifications', 'review_replies', 'promotions'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Apakah pengguna ini mau menerima notifikasi jenis tertentu?
     * Pengguna yang belum pernah mengatur (kolom kosong) dianggap menerima semua.
     */
    public function wantsNotification(string $type): bool
    {
        $preferences = $this->notification_preferences;

        if (!is_array($preferences) || !array_key_exists($type, $preferences)) {
            return true;
        }

        return (bool) $preferences[$type];
    }

    /**
     * Cek apakah user ini seorang admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Cek apakah user ini customer biasa.
     */
    public function isCustomer(): bool
    {
        return $this->role === 'customer';
    }

    /**
     * Semua alamat pengiriman milik user ini (tabel `addresses`).
     */
    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    /**
     * Alamat default user ini — inilah yang otomatis dipakai di Checkout
     * dan ditampilkan di kartu "Default Address" pada halaman Profile.
     */
    public function defaultAddress()
    {
        return $this->hasOne(Address::class)->where('is_default', true);
    }

    /**
     * Semua order milik user ini — dipakai di Admin Manage Customers
     * untuk hitung jumlah pesanan, total belanja, dan status aktif/tidak aktif.
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}