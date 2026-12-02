<?php

namespace App\Support;

use Illuminate\Support\Str;

class ColorName
{
    /**
     * Terjemahkan nama warna sesuai bahasa yang sedang aktif.
     * Nama warna di database dicocokkan lewat versi "slug"-nya
     * (contoh: "Navy Blue" menjadi "navy-blue"). Kalau tidak ada di daftar
     * terjemahan, nama aslinya yang ditampilkan.
     */
    public static function translate(?string $label): string
    {
        $label = trim((string) $label);

        if ($label === '') {
            return '';
        }

        $key = 'colors.' . Str::slug($label);
        $translated = __($key);

        return $translated === $key ? $label : $translated;
    }
}