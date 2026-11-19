<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminNotification extends Model
{
    protected $fillable = ['type', 'title', 'message', 'refund_request_id', 'read_at'];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function refundRequest()
    {
        return $this->belongsTo(RefundRequest::class);
    }
}