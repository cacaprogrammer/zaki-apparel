<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'name_en', 'slug', 'description'];

    // Penting: supaya localized_name ikut muncul kalau model ini
    // di-dump/di-return sebagai array/JSON (misal lewat API).
    protected $appends = ['localized_name'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Nama kategori sesuai locale aktif (ID/EN).
     * Fallback ke `name` kalau locale = 'en' tapi `name_en` belum diisi.
     */
    public function getLocalizedNameAttribute(): string
    {
        return app()->getLocale() === 'en' && $this->name_en
            ? $this->name_en
            : $this->name;
    }
}