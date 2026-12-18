<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliatePayoutRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PAID = 'paid';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'affiliate_user_id',
        'payout_method',
        'payout_details_snapshot',
        'total_amount',
        'currency',
        'status',
        'admin_notes',
        'payout_reference',
        'requested_at',
        'processed_at',
        'paid_at',
    ];

    protected $casts = [
        'payout_details_snapshot' => 'encrypted:array',
        'total_amount' => 'decimal:2',
        'requested_at' => 'datetime',
        'processed_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function affiliateUser()
    {
        return $this->belongsTo(User::class, 'affiliate_user_id');
    }

    public function commissions()
    {
        return $this->hasMany(AffiliateCommission::class, 'affiliate_payout_request_id');
    }
}
