<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReviewLike extends Model
{
    use HasFactory;

    protected $fillable = [
        'review_id', 'user_id',
    ];

    /**
     * Ulasan yang disukai.
     */
    public function review()
    {
        return $this->belongsTo(Review::class);
    }

    /**
     * Pengguna yang menyukai.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}