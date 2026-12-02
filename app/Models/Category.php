<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'name_en', 'slug', 'description', 'description_en'];

    // Penting: supaya localized_name & localized_description ikut muncul kalau model ini
    // di-dump/di-return sebagai array/JSON (misal lewat API).
    protected $appends = ['localized_name', 'localized_description'];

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

    /**
     * Deskripsi kategori sesuai locale aktif (ID/EN).
     * Fallback ke `description` kalau locale = 'en' tapi `description_en` belum diisi.
     */
    public function getLocalizedDescriptionAttribute(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en
            ? $this->description_en
            : $this->description;
    }
}