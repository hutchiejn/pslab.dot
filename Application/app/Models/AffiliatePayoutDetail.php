<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliatePayoutDetail extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'payout_method',
        'payout_details',
        'is_active',
    ];

    protected $casts = [
        'payout_details' => 'encrypted:array',
        'is_active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
