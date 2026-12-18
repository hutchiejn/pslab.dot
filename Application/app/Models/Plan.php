<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasFactory;

    public const INTERVAL_MONTHLY = 1;
    public const INTERVAL_YEARLY = 2;
    public const INTERVAL_DAILY = 3;
    public const MAX_TRIAL_DAYS = 730;

    public function scopeVisible($query)
    {
        return $query->where('is_visible', true);
    }

    public function scopeMonthly($query)
    {
        $query->where('interval', self::INTERVAL_MONTHLY);
    }

    public function scopeYearly($query)
    {
        $query->where('interval', self::INTERVAL_YEARLY);
    }

    public function scopeDaily($query)
    {
        $query->where('interval', self::INTERVAL_DAILY);
    }

    public function scopeFree($query)
    {
        $query->where('is_free', 1);
    }

    public function scopeNotFree($query)
    {
        $query->where('is_free', 0);
    }

    public function isFree()
    {
        return $this->is_free;
    }

    public function isFeatured()
    {
        return $this->is_featured;
    }

    public function scopeForGuests($query)
    {
        $query->where('is_free', 1);
    }

    public function isForGuests()
    {
        return $this->is_free && !$this->login_require;
    }

    public function supportsStripeBilling(): bool
    {
        return !$this->isFree() && !empty($this->stripe_price_id);
    }

    public function stripeTrialDays(): int
    {
        return $this->supportsStripeBilling() ? (int) $this->trial_days : 0;
    }

    public function isDaily(): bool
    {
        return (int) $this->interval === self::INTERVAL_DAILY;
    }

    public function isMonthly(): bool
    {
        return (int) $this->interval === self::INTERVAL_MONTHLY;
    }

    public function isYearly(): bool
    {
        return (int) $this->interval === self::INTERVAL_YEARLY;
    }

    public function getIntervalLabelAttribute(): string
    {
        return formatInterval((int) $this->interval);
    }

    public function getIntervalUnitAttribute(): string
    {
        return match ((int) $this->interval) {
            self::INTERVAL_DAILY => 'day',
            self::INTERVAL_YEARLY => 'year',
            default => 'month',
        };
    }

    protected $fillable = [
        'name',
        'short_description',
        'interval',
        'price',
        'stripe_product_id',
        'stripe_price_id',
        'trial_days',
        'scripts',
        'advertisements',
        'custom_features',
        'max_tradingview_usernames',
        'max_active_bots',
        'max_margin_per_bot',
        'allow_bot_sharing',
        'multi_exchange_enabled',
        'max_exchanges_per_bot',
        'allowed_exchange_ids',
        'is_free',
        'is_featured',
        'is_visible',
    ];

    protected $casts = [
        'is_visible' => 'boolean',
        'scripts' => 'array',
        'trial_days' => 'integer',
        'custom_features' => 'object',
        'allowed_exchange_ids' => 'array',
        'max_margin_per_bot' => 'decimal:8',
        'allow_bot_sharing' => 'boolean',
        'multi_exchange_enabled' => 'boolean',
        'max_exchanges_per_bot' => 'integer',
    ];

    public function getScripts()
    {
        if ($this->scripts) {
            $scripts = Script::whereIn('id', $this->scripts)
                ->enabled()
                ->get();
            if ($scripts->count() > 0) {
                return $scripts;
            }
        }
        return null;
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function transactions()
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Get the username limit for this plan
     * @return int|null Returns null for unlimited, integer for limited
     */
    public function getUsernameLimit(): ?int
    {
        return $this->max_tradingview_usernames;
    }

    /**
     * Check if plan has unlimited usernames
     * @return bool
     */
    public function isUnlimitedUsernames(): bool
    {
        return is_null($this->max_tradingview_usernames) || 
               $this->max_tradingview_usernames === 0;
    }

    /**
     * Get formatted username limit for display
     * @return string
     */
    public function getFormattedUsernameLimit(): string
    {
        if ($this->isUnlimitedUsernames()) {
            return lang('Unlimited TradingView Usernames', 'plans');
        }
        
        return $this->max_tradingview_usernames . ' ' . 
               lang('TradingView Usernames', 'plans');
    }

    public function getBotLimit(): ?int
    {
        return $this->max_active_bots;
    }

    public function isUnlimitedBots(): bool
    {
        return is_null($this->max_active_bots) || $this->max_active_bots === 0;
    }

    public function getAllowedExchangeIds(): array
    {
        return array_values(array_map('intval', $this->allowed_exchange_ids ?? []));
    }

    public function allowsExchange(int $exchangeId): bool
    {
        $allowedExchangeIds = $this->getAllowedExchangeIds();

        if (empty($allowedExchangeIds)) {
            return true;
        }

        return in_array($exchangeId, $allowedExchangeIds, true);
    }

    public function getFormattedBotLimit(): string
    {
        if ($this->isUnlimitedBots()) {
            return 'Unlimited Active Bots';
        }

        $count = (int) $this->max_active_bots;
        $label = $count === 1 ? 'Active Bot' : 'Active Bots';

        return $count . ' ' . $label;
    }

    public function getAllowedExchangeLabels(): array
    {
        $allowedExchangeIds = $this->getAllowedExchangeIds();

        if (empty($allowedExchangeIds)) {
            return ['All Exchanges'];
        }

        $exchanges = Exchange::query()
            ->whereIn('id', $allowedExchangeIds)
            ->get()
            ->keyBy('id');

        $labels = collect($allowedExchangeIds)
            ->map(function (int $exchangeId) use ($exchanges) {
                $exchange = $exchanges->get($exchangeId);

                return $exchange ? $exchange->displayLabel() : null;
            })
            ->filter()
            ->values()
            ->all();

        return !empty($labels) ? $labels : ['Selected Exchanges'];
    }

    public function getAllowedExchangeDisplayItems(): array
    {
        return Exchange::displayItems($this->getAllowedExchangeIds());
    }

    public function getBotMarginLimit(): ?float
    {
        if (is_null($this->max_margin_per_bot)) {
            return null;
        }

        $limit = (float) $this->max_margin_per_bot;

        return $limit > 0 ? $limit : null;
    }

    public function isUnlimitedBotMargin(): bool
    {
        return $this->getBotMarginLimit() === null;
    }

    public function getFormattedBotMarginLimit(): string
    {
        $limit = $this->getBotMarginLimit();

        if ($limit === null) {
            return 'Unlimited Margin Per Bot';
        }

        return number_format($limit, 2, '.', ',') . ' USDT Max Margin Per Bot';
    }

    public function allowsBotSharing(): bool
    {
        return (bool) $this->allow_bot_sharing;
    }

    public function maxExchangeTargetsPerBot(): int
    {
        return $this->multi_exchange_enabled
            ? max(1, (int) $this->max_exchanges_per_bot)
            : 1;
    }
}
