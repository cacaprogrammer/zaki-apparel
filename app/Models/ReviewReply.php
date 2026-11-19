<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReviewReply extends Model
{
    use HasFactory;

    protected $fillable = [
        'review_id', 'user_id', 'body',
    ];

    /**
     * Ulasan yang dibalas.
     */
    public function review()
    {
        return $this->belongsTo(Review::class);
    }

    /**
     * Penulis balasan.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}