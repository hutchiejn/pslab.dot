<?php

namespace App\Services;

use App\Models\Country;
use App\Models\User;
use Carbon\Carbon;
use DateTimeZone;

class UserTimezoneService
{
    public const STORAGE_TIMEZONE = 'UTC';

    private const COUNTRY_TIMEZONE_DEFAULTS = [
        'AU' => 'Australia/Sydney',
        'BR' => 'America/Sao_Paulo',
        'CA' => 'America/Toronto',
        'CL' => 'America/Santiago',
        'ES' => 'Europe/Madrid',
        'ID' => 'Asia/Jakarta',
        'KZ' => 'Asia/Almaty',
        'MX' => 'America/Mexico_City',
        'NZ' => 'Pacific/Auckland',
        'PT' => 'Europe/Lisbon',
        'RU' => 'Europe/Moscow',
        'US' => 'America/New_York',
    ];

    public function resolveForUser(?User $user = null): string
    {
        $timezone = $this->sanitizeTimezone($user?->timezone);
        if ($timezone) {
            return $timezone;
        }

        return $this->resolveForCountryName($user?->country_name);
    }

    public function resolveForCountry(?Country $country = null, ?string $timezone = null): string
    {
        $timezone = $this->sanitizeTimezone($timezone);
        if ($timezone) {
            return $timezone;
        }

        return $this->resolveForCountryCode($country?->code);
    }

    public function formatDateForUser($date, ?User $user = null): ?string
    {
        return $this->formatDateForTimezone($date, $this->resolveForUser($user));
    }

    public function formatDateForTimezone($date, ?string $timezone = null): ?string
    {
        if (empty($date)) {
            return null;
        }

        $locale = getLang();

        $dateValue = $date instanceof \DateTimeInterface
            ? $date->format('Y-m-d H:i:s')
            : $date;

        $dateFormats = dateFormatsArray();
        $dateFormatKey = settings('general')->date_format ?? 0;

        $date = is_string($dateValue)
            ? Carbon::parseFromLocale($dateValue, $locale, self::STORAGE_TIMEZONE)
            : Carbon::parse($dateValue, self::STORAGE_TIMEZONE);

        return $date
            ->setTimezone($timezone ?: $this->fallbackTimezone())
            ->locale($locale)
            ->translatedFormat($dateFormats[$dateFormatKey] ?? $dateFormats[0]);
    }

    public function countryTimezoneMap(): array
    {
        return Country::query()
            ->pluck('code', 'id')
            ->map(fn ($code) => $this->resolveForCountryCode($code))
            ->all();
    }

    public function resolveForCountryName(?string $countryName): string
    {
        $countryName = trim((string) $countryName);
        if ($countryName !== '') {
            $country = Country::where('name', $countryName)->first();
            if ($country) {
                return $this->resolveForCountryCode($country->code);
            }
        }

        return $this->fallbackTimezone();
    }

    private function resolveForCountryCode(?string $countryCode): string
    {
        $countryCode = strtoupper(trim((string) $countryCode));
        if ($countryCode !== '' && preg_match('/^[A-Z]{2}$/', $countryCode)) {
            if (isset(self::COUNTRY_TIMEZONE_DEFAULTS[$countryCode])) {
                return self::COUNTRY_TIMEZONE_DEFAULTS[$countryCode];
            }

            $timezones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $countryCode);
            if (!empty($timezones)) {
                // Multi-timezone countries use the first IANA timezone as the default suggestion.
                return $timezones[0];
            }
        }

        return $this->fallbackTimezone();
    }

    private function sanitizeTimezone(?string $timezone): ?string
    {
        $timezone = trim((string) $timezone);
        if ($timezone === '') {
            return null;
        }

        return in_array($timezone, DateTimeZone::listIdentifiers(), true) ? $timezone : null;
    }

    private function fallbackTimezone(): string
    {
        return self::STORAGE_TIMEZONE;
    }
}
