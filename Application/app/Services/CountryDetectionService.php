<?php

namespace App\Services;

use App\Models\Country;
use App\Models\User;

class CountryDetectionService
{
    /**
     * Detect the best matching country for the current request/user context.
     */
    public function detect(?User $user = null): ?Country
    {
        $country = $this->detectFromSavedAddress($user);
        if ($country) {
            return $country;
        }

        $country = $this->detectFromIp();
        if ($country) {
            return $country;
        }

        $country = $this->detectFromBrowserLocale();
        if ($country && $country->code !== 'US') {
            return $country;
        }

        $philippines = Country::where('name', 'Philippines')->orWhere('code', 'PH')->first();
        if ($philippines) {
            return $philippines;
        }

        return Country::first();
    }

    private function detectFromSavedAddress(?User $user = null): ?Country
    {
        $countryName = $user->address->country ?? null;

        if (!$countryName || $this->isPlaceholderValue($countryName)) {
            return null;
        }

        return Country::where('name', $countryName)->first();
    }

    private function detectFromIp(): ?Country
    {
        try {
            $ipInfo = ipInfo();
            $ip = $ipInfo->ip ?? null;

            if ($this->isLocalhostIp($ip)) {
                return null;
            }

            $countryName = $ipInfo->location->country ?? null;
            if ($countryName && !$this->isPlaceholderValue($countryName)) {
                $country = Country::where('name', $countryName)
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($countryName)])
                    ->first();

                if ($country) {
                    return $country;
                }
            }

            $countryCode = $ipInfo->location->country_code ?? null;
            if ($countryCode && !$this->isPlaceholderValue($countryCode)) {
                return Country::where('code', strtoupper($countryCode))->first();
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    private function detectFromBrowserLocale(): ?Country
    {
        $acceptLanguage = request()->header('Accept-Language');
        if (!$acceptLanguage) {
            return null;
        }

        foreach (explode(',', $acceptLanguage) as $language) {
            $lang = trim(explode(';', $language)[0]);
            if (strpos($lang, '-') === false) {
                continue;
            }

            $parts = explode('-', $lang);
            $countryCode = strtoupper($parts[1]);

            if (in_array($countryCode, ['PH', 'PHL'])) {
                $country = Country::where('code', 'PH')->orWhere('name', 'Philippines')->first();
                if ($country) {
                    return $country;
                }
            }

            $country = Country::where('code', $countryCode)->first();
            if ($country) {
                return $country;
            }
        }

        return null;
    }

    private function isLocalhostIp(?string $ip): bool
    {
        if (!$ip) {
            return false;
        }

        return $ip === '127.0.0.1'
            || $ip === '::1'
            || strpos($ip, '192.168.') === 0
            || strpos($ip, '10.') === 0;
    }

    private function isPlaceholderValue(string $value): bool
    {
        return in_array(strtolower($value), ['other', 'unknown', 'default']);
    }
}
