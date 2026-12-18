<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateCommission extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PAID = 'paid';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'affiliate_user_id',
        'referred_user_id',
        'subscription_id',
        'transaction_id',
        'payment_id',
        'amount_paid',
        'commission_percentage',
        'commission_amount',
        'currency',
        'status',
        'eligible_period',
        'source_type',
        'affiliate_payout_request_id',
    ];

    protected $casts = [
        'amount_paid' => 'decimal:2',
        'commission_percentage' => 'decimal:2',
        'commission_amount' => 'decimal:2',
    ];

    public function affiliateUser()
    {
        return $this->belongsTo(User::class, 'affiliate_user_id');
    }

    public function referredUser()
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function payoutRequest()
    {
        return $this->belongsTo(AffiliatePayoutRequest::class, 'affiliate_payout_request_id');
    }
}
