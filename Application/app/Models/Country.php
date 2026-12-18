<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'code',
        'name',
        'capital',
        'continent',
        'continent_code',
        'phone',
        'currency',
        'symbol',
        'alpha_3',
    ];

    public function flagEmoji(): string
    {
        return static::flagEmojiFromCode($this->code);
    }

    public function flagImageUrl(string $size = '20x15'): string
    {
        return static::flagImageUrlFromCode($this->code, $size);
    }

    public static function flagEmojiFromCode(?string $countryCode): string
    {
        $countryCode = strtoupper(trim((string) $countryCode));

        if (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
            return '';
        }

        return collect(str_split($countryCode))
            ->map(fn (string $character): string => mb_chr(127397 + ord($character), 'UTF-8'))
            ->implode('');
    }

    public static function flagImageUrlFromCode(?string $countryCode, string $size = '20x15'): string
    {
        $countryCode = strtolower(trim((string) $countryCode));

        if (!preg_match('/^[a-z]{2}$/', $countryCode)) {
            return '';
        }

        return sprintf('https://flagcdn.com/%s/%s.png', $size, $countryCode);
    }
}
