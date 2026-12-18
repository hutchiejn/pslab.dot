<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesNotificationCustomer extends Model
{
    use HasFactory;

    public const DEFAULT_RATING = 5;

    protected $fillable = [
        'first_name',
        'last_name',
        'country_code',
        'plan_id',
        'subscribed_plan',
        'subscribed_price',
        'rating',
    ];

    protected $casts = [
        'plan_id' => 'integer',
        'subscribed_price' => 'decimal:2',
        'rating' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function formattedName(string $nameFormat): string
    {
        if ($nameFormat === SalesNotificationSetting::NAME_FORMAT_FULL) {
            return trim($this->first_name . ' ' . $this->last_name);
        }

        $lastInitial = mb_strtoupper(mb_substr((string) $this->last_name, 0, 1));

        return trim($this->first_name . ' ' . $lastInitial . '.');
    }

    public function avatarInitials(): string
    {
        $firstInitial = mb_strtoupper(mb_substr((string) $this->first_name, 0, 1));
        $lastInitial = mb_strtoupper(mb_substr((string) $this->last_name, 0, 1));

        return trim($firstInitial . $lastInitial);
    }

    public function formattedPrice(): string
    {
        return '$' . number_format((float) $this->subscribed_price, 2);
    }
}
