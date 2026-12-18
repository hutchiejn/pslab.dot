<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPlanPinescriptAccess extends Model
{
    use HasFactory;

    const STATUS_PENDING = 1;
    const STATUS_GRANTED = 2;
    const STATUS_DECLINED = 3;
    const STATUS_REMOVED = 4;

    protected $table = 'user_plan_pinescript_access';

    protected $fillable = [
        'user_id',
        'tradingview_username_id',
        'script_id',
        'status'
    ];

    protected $casts = [
        'status' => 'integer'
    ];

    /**
     * Relationships
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tradingviewUsername()
    {
        return $this->belongsTo(TradingviewUsername::class);
    }

    public function script()
    {
        return $this->belongsTo(Script::class);
    }

    /**
     * Scopes
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeGranted($query)
    {
        return $query->where('status', self::STATUS_GRANTED);
    }

    public function scopeDeclined($query)
    {
        return $query->where('status', self::STATUS_DECLINED);
    }

    public function scopeRemoved($query)
    {
        return $query->where('status', self::STATUS_REMOVED);
    }

    /**
     * Status check methods
     */
    public function isPending()
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isGranted()
    {
        return $this->status === self::STATUS_GRANTED;
    }

    public function isDeclined()
    {
        return $this->status === self::STATUS_DECLINED;
    }

    public function isRemoved()
    {
        return $this->status === self::STATUS_REMOVED;
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute()
    {
        $labels = [
            self::STATUS_PENDING => 'Pending',
            self::STATUS_GRANTED => 'Granted',
            self::STATUS_DECLINED => 'Declined',
            self::STATUS_REMOVED => 'Removed'
        ];

        return $labels[$this->status] ?? 'Unknown';
    }

    /**
     * Get status badge class
     */
    public function getStatusBadgeClassAttribute()
    {
        $classes = [
            self::STATUS_PENDING => 'bg-warning',
            self::STATUS_GRANTED => 'bg-success',
            self::STATUS_DECLINED => 'bg-danger',
            self::STATUS_REMOVED => 'bg-secondary'
        ];

        return $classes[$this->status] ?? 'bg-secondary';
    }
}