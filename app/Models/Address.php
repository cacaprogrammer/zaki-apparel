<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'label', 'name', 'phone', 'full_address', 'city', 'postal_code', 'is_default',
        'destination_id', 'destination_label',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'destination_id' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getFullTextAttribute(): string
    {
        return trim($this->full_address . ', ' . $this->city . ' ' . $this->postal_code);
    }
}