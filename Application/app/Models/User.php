<?php

namespace App\Models;

use App\Notifications\UserResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\ReferralCodeService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\TradingviewUsername;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted()
    {
        static::created(function (User $user) {
            app(ReferralCodeService::class)->ensureUserHasCode($user);
        });
    }

    public function isSubscribed()
    {
        return $this->subscription;
    }

    public function isDataCompleted()
    {
        if (!$this->email || !$this->password) {
            return false;
        }
        return true;
    }

    protected $fillable = [
        'firstname',
        'lastname',
        'email',
        'referral_code',
        'referrer_id',
        'referred_at',
        'affiliate_commission_percentage',
        'stripe_customer_id',
        'address',
        'timezone',
        'avatar',
        'password',
        'facebook_id',
        'google_id',
        'microsoft_id',
        'vkontakte_id',
        'google2fa_status',
        'google2fa_secret',
        'is_viewed',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'google2fa_secret',
    ];

    protected $casts = [
        'address' => 'object',
        'email_verified_at' => 'datetime',
        'referred_at' => 'datetime',
        'affiliate_commission_percentage' => 'decimal:2',
    ];

    protected $appends = [
        'name',
        'referral_url',
    ];

    public function getNameAttribute()
    {
        if ($this->firstname && $this->lastname) {
            return $this->firstname . ' ' . $this->lastname;
        } elseif ($this->email) {
            $emailUsername = explode('@', $this->email);
            return $emailUsername[0];
        }
    }

    public static function maskEmail(?string $email): string
    {
        if (!$email || !str_contains($email, '@')) {
            return $email ?? '--';
        }
        [$local, $domain] = explode('@', $email, 2);
        $first = mb_substr($local, 0, 1);
        return $first . '***@' . $domain;
    }

    public function getCountryNameAttribute()
    {
        if (is_object($this->address) && !empty($this->address->country)) {
            return $this->address->country;
        }

        if (is_array($this->address) && !empty($this->address['country'])) {
            return $this->address['country'];
        }

        return null;
    }

    public function getReferralUrlAttribute()
    {
        if (empty($this->referral_code)) {
            return null;
        }

        return url('/r/' . $this->referral_code);
    }

    public function deleteGeneratedImages()
    {
        foreach ($this->generated_images as $image) {
            $image->deleteResources();
        }
    }

    public function getGoogle2faSecretAttribute($value)
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return null;
        }
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new UserResetPasswordNotification($token));
    }

    public function sendEmailVerificationNotification()
    {
        if (settings('actions')->email_verification_status) {
            $this->notify(new VerifyEmailNotification());
        }
    }

    public function logs()
    {
        return $this->hasMany(UserLog::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function referrer()
    {
        return $this->belongsTo(self::class, 'referrer_id');
    }

    public function referredUsers()
    {
        return $this->hasMany(self::class, 'referrer_id');
    }

    public function affiliateCommissions()
    {
        return $this->hasMany(AffiliateCommission::class, 'affiliate_user_id');
    }

    public function referralCommissions()
    {
        return $this->hasMany(AffiliateCommission::class, 'referred_user_id');
    }

    public function affiliatePayoutDetail()
    {
        return $this->hasOne(AffiliatePayoutDetail::class);
    }

    public function affiliatePayoutRequests()
    {
        return $this->hasMany(AffiliatePayoutRequest::class, 'affiliate_user_id');
    }

    public function subscription()
    {
        return $this->hasOne(Subscription::class);
    }

    public function exchangeApiKeys()
    {
        return $this->hasMany(ExchangeApiKey::class);
    }

    public function bots()
    {
        return $this->hasMany(Bot::class);
    }

    public function botDashboardMetric()
    {
        return $this->hasOne(UserBotDashboardMetric::class);
    }

    public function telegramConnection()
    {
        return $this->hasOne(TelegramConnection::class);
    }

    public function telegramPairingToken()
    {
        return $this->hasOne(TelegramPairingToken::class);
    }

    public function hasStripeCustomer(): bool
    {
        return !empty($this->stripe_customer_id);
    }

    public function generated_images()
    {
        return $this->hasMany(GeneratedImage::class);
    }

    public function tradingview_usernames()
    {
        return $this->hasMany(TradingviewUsername::class);
    }

    public function hasTradingviewUsername()
    {
        return $this->tradingview_usernames()->exists();
    }

    public function hasApprovedTradingviewUsername()
    {
        return $this->tradingview_usernames()
            ->where('status', TradingviewUsername::STATUS_APPROVED)
            ->exists();
    }

    public function getApprovedTradingviewUsername()
    {
        return $this->tradingview_usernames()
            ->where('status', TradingviewUsername::STATUS_APPROVED)
            ->first();
    }

    /**
     * Get count of active TradingView usernames for this user
     * Active statuses: pending (1), approved (2), partial (5)
     * @return int
     */
    public function getActiveUsernameCount(): int
    {
        return TradingviewUsername::where('user_id', $this->id)
            ->whereIn('status', [
                TradingviewUsername::STATUS_PENDING,
                TradingviewUsername::STATUS_APPROVED,
                TradingviewUsername::STATUS_PARTIAL
            ])
            ->count();
    }

    /**
     * Check if user can add another TradingView username
     * @return bool
     */
    public function canAddUsername(): bool
    {
        if (!$this->isSubscribed() || !$this->subscription->isActive()) {
            return false;
        }
        
        $plan = $this->subscription->plan;
        
        // Unlimited plans always allow adding
        if ($plan->isUnlimitedUsernames()) {
            return true;
        }
        
        // Check if under limit
        return $this->getActiveUsernameCount() < $plan->getUsernameLimit();
    }

    /**
     * Check if user has reached their username limit
     * @return bool
     */
    public function hasReachedUsernameLimit(): bool
    {
        return !$this->canAddUsername();
    }
}
