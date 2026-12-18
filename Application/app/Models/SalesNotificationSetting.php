<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalesNotificationSetting extends Model
{
    use HasFactory;

    public const DEFAULT_RECENT_SUBSCRIPTIONS_BASE = 14;
    public const MODE_MANUAL = 'manual';
    public const MODE_REAL = 'real';
    public const NAME_FORMAT_FULL = 'full';
    public const NAME_FORMAT_INITIAL = 'initial';
    public const POSITION_TOP = 'top';
    public const POSITION_BOTTOM = 'bottom';
    public const POSITION_LEFT = 'left';
    public const POSITION_RIGHT = 'right';

    protected $fillable = [
        'name_format',
        'position_vertical',
        'position_horizontal',
        'delay_seconds',
        'display_seconds',
        'limit_once_per_ip',
        'recent_subscriptions_base',
        'sound_path',
        'is_enabled',
        'mode',
    ];

    protected $casts = [
        'delay_seconds' => 'integer',
        'display_seconds' => 'integer',
        'limit_once_per_ip' => 'boolean',
        'recent_subscriptions_base' => 'integer',
        'is_enabled' => 'boolean',
    ];

    public static function defaultAttributes(): array
    {
        return [
            'name_format' => self::NAME_FORMAT_INITIAL,
            'position_vertical' => self::POSITION_BOTTOM,
            'position_horizontal' => self::POSITION_LEFT,
            'delay_seconds' => 8,
            'display_seconds' => 3,
            'limit_once_per_ip' => true,
            'recent_subscriptions_base' => self::DEFAULT_RECENT_SUBSCRIPTIONS_BASE,
            'sound_path' => null,
            'is_enabled' => true,
            'mode' => self::MODE_MANUAL,
        ];
    }
}
