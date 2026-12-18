<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TradingviewUsername extends Model
{
    use HasFactory;

    const STATUS_PENDING = 1;
    const STATUS_APPROVED = 2;
    const STATUS_DECLINED = 3;
    const STATUS_REMOVED = 4;
    const STATUS_PARTIAL = 5;
    const STATUS_EXPIRED = 6;

    protected $fillable = [
        'user_id',
        'username',
        'status'
    ];

    /**
     * Relationships
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scriptAccess()
    {
        return $this->hasMany(UserPlanPinescriptAccess::class);
    }

    public function grantedScripts()
    {
        return $this->scriptAccess()->granted()->with('script');
    }

    public function declinedScripts()
    {
        return $this->scriptAccess()->declined()->with('script');
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending()
    {
        return $this->status == self::STATUS_PENDING;
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function isApproved()
    {
        return $this->status == self::STATUS_APPROVED;
    }

    public function scopeDeclined($query)
    {
        return $query->where('status', self::STATUS_DECLINED);
    }

    public function isDeclined()
    {
        return $this->status == self::STATUS_DECLINED;
    }

    public function scopeRemoved($query)
    {
        return $query->where('status', self::STATUS_REMOVED);
    }

    public function isRemoved()
    {
        return $this->status == self::STATUS_REMOVED;
    }

    public function scopePartial($query)
    {
        return $query->where('status', self::STATUS_PARTIAL);
    }

    public function isPartial()
    {
        return $this->status == self::STATUS_PARTIAL;
    }

    public function scopeExpired($query)
    {
        return $query->where('status', self::STATUS_EXPIRED);
    }

    public function isExpired()
    {
        return $this->status == self::STATUS_EXPIRED;
    }

    /**
     * Get status label
     */
    public function getStatusLabelAttribute()
    {
        $labels = [
            self::STATUS_PENDING => 'Pending',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_DECLINED => 'Declined',
            self::STATUS_REMOVED => 'Removed',
            self::STATUS_PARTIAL => 'Partial',
            self::STATUS_EXPIRED => 'Expired',
        ];

        return $labels[$this->status] ?? 'Unknown';
    }

    /**
     * Validate if status transition is allowed
     */
    public function canTransitionTo($newStatus)
    {
        $allowedTransitions = [
            self::STATUS_PENDING => [self::STATUS_APPROVED, self::STATUS_DECLINED, self::STATUS_PARTIAL],
            self::STATUS_APPROVED => [self::STATUS_REMOVED, self::STATUS_PARTIAL, self::STATUS_EXPIRED],
            self::STATUS_DECLINED => [self::STATUS_PENDING], // Can be restored
            self::STATUS_REMOVED => [self::STATUS_PENDING], // Can be restored
            self::STATUS_PARTIAL => [self::STATUS_APPROVED, self::STATUS_REMOVED, self::STATUS_EXPIRED],
            self::STATUS_EXPIRED => [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_PARTIAL, self::STATUS_REMOVED],
        ];

        return in_array($newStatus, $allowedTransitions[$this->status] ?? []);
    }

    /**
     * Ensure status persistence - TradingView username remains pending until explicit approval
     */
    public function maintainPendingStatus()
    {
        // This method ensures that the status remains pending until explicit approval
        // It's called to validate that no automatic status changes occur
        if ($this->status === self::STATUS_PENDING) {
            return true; // Status is correctly maintained as pending
        }
        
        return false; // Status has been changed from pending
    }
}
