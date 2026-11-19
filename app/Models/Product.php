<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id', 'name', 'name_en', 'slug', 'description', 'description_en',
        'price', 'stock', 'images', 'colors', 'sizes', 'badge', 'rating',
        'reviews_count', 'size_fit_text', 'shipping_text',
    ];

    protected $casts = [
        'images' => 'array',
        'colors' => 'array',
        'sizes' => 'array',
        'price' => 'integer',
        'stock' => 'integer',
        'rating' => 'float',
        'reviews_count' => 'integer',
    ];

    // Penting: supaya localized_name & localized_description ikut muncul
    // kalau model ini di-dump/di-return sebagai array/JSON (misal lewat API).
    protected $appends = ['localized_name', 'localized_description'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Semua ulasan untuk produk ini.
     */
    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Ringkasan ulasan yang dihitung dari data asli (hanya ulasan yang tampil):
     * jumlah, rata-rata (1 desimal), dan rincian jumlah per bintang 5 sampai 1.
     */
    public function reviewSummary(): array
    {
        $counts = $this->reviews()
            ->visible()
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $breakdown = [];
        $count = 0;
        $sum = 0;

        foreach ([5, 4, 3, 2, 1] as $star) {
            $n = (int) ($counts[$star] ?? 0);
            $breakdown[$star] = $n;
            $count += $n;
            $sum += $star * $n;
        }

        return [
            'count' => $count,
            'average' => $count > 0 ? round($sum / $count, 1) : 0.0,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Gambar utama produk (dipakai di grid/kartu produk).
     */
    public function getMainImageAttribute(): ?string
    {
        return $this->images[0] ?? null;
    }

    /**
     * URL gambar yang siap dipakai di <img src>.
     * Menangani 2 kemungkinan: path lama dari seeder ("/images/products/x.jpg")
     * dan path baru dari upload Admin (disimpan di storage/app/public, misal "products/x.jpg").
     */
    public function getImageUrlAttribute(): ?string
    {
        $img = $this->main_image;

        if (!$img) {
            return null;
        }

        return str_starts_with($img, '/') ? $img : asset('storage/' . $img);
    }

    /**
     * Nama produk sesuai locale aktif (ID/EN).
     * Fallback ke `name` kalau locale = 'en' tapi `name_en` belum diisi.
     */
    public function getLocalizedNameAttribute(): string
    {
        return app()->getLocale() === 'en' && $this->name_en
            ? $this->name_en
            : $this->name;
    }

    /**
     * Deskripsi produk sesuai locale aktif (ID/EN).
     * Fallback ke `description` kalau locale = 'en' tapi `description_en` belum diisi.
     */
    public function getLocalizedDescriptionAttribute(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en
            ? $this->description_en
            : $this->description;
    }
}