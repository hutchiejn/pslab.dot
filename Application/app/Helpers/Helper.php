<?php

use App\Methods\SubscriptionManager;
use App\Models\AdminNotification;
use App\Models\Advertisement;
use App\Models\CaptchaProvider;
use App\Methods\Dotenv;
use App\Models\Country;
use App\Models\Engine;
use App\Models\Extension;
use App\Models\Language;
use App\Models\MailTemplate;
use App\Models\PaymentGateway;
use App\Models\Settings;
use App\Models\StorageProvider;
use App\Models\Tax;
use App\Models\User;
use Carbon\Carbon;
use Hashids\Hashids;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Vironeer\BrowserDetector;
use Vironeer\IpInfo;
use Vironeer\OSDetector;
use Intervention\Image\ImageManager;

function demoMode()
{
    return config('system.demo_mode');
}

function demo($content = null)
{
    if ($content && config('system.demo_mode')) {
        return null;
    }
    return $content;
}

function assetWithVersion($path)
{
    return asset($path . '?v=' . config('system.item.version'));
}

function tradingviewAffiliateUrl($url, $affiliateId = '164521')
{
    if (!is_string($url)) {
        return $url;
    }

    $url = trim($url);
    if ($url === '') {
        return $url;
    }

    $affiliateId = trim((string) $affiliateId);
    if ($affiliateId === '') {
        return $url;
    }

    $parsed = parse_url($url);
    if ($parsed === false) {
        return $url;
    }

    // Handle scheme-less TradingView URLs like "www.tradingview.com/chart/...".
    if (empty($parsed['host']) && preg_match('/^(?:www\.)?tradingview\.com(?:\/|$)/i', $url)) {
        $parsed = parse_url('https://' . $url);
        if ($parsed === false) {
            return $url;
        }
    }

    $host = strtolower($parsed['host'] ?? '');
    $isTradingView = $host === 'tradingview.com'
        || $host === 'www.tradingview.com'
        || str_ends_with($host, '.tradingview.com');

    if (!$isTradingView) {
        return $url;
    }

    $query = [];
    if (!empty($parsed['query'])) {
        parse_str($parsed['query'], $query);
    }

    // TradingView redirects "/chart/{symbol}/" to another route and drops query params.
    // Convert to "/chart/?symbol={symbol}" when the chart segment is clearly a symbol
    // so the affiliate id stays in the final URL.
    // For real chart-share URLs (e.g. /chart/QvjUq8St/), keep the chart id path and
    // remove any existing "symbol" query parameter.
    $path = $parsed['path'] ?? '';
    if (preg_match('~^/chart/([^/?#]+)/?$~', $path, $matches)) {
        $chartSegment = $matches[1];
        $looksLikeChartId = preg_match('/[a-z]/', $chartSegment) === 1;

        if ($looksLikeChartId) {
            unset($query['symbol']);
        } elseif (!isset($query['symbol']) && preg_match('/^[A-Z0-9:._-]{2,40}$/', $chartSegment)) {
            $parsed['path'] = '/chart/';
            $query['symbol'] = $chartSegment;
        }
    }

    // Keep a trailing slash on chart paths so affiliate params are appended as "/?aff_id=..."
    // (TradingView routes can behave inconsistently when the slash is missing).
    $path = $parsed['path'] ?? '';
    if (preg_match('~^/chart(?:/[^/?#]+)?$~', $path) && !str_ends_with($path, '/')) {
        $parsed['path'] = $path . '/';
    }

    $query['aff_id'] = $affiliateId;
    $parsed['query'] = http_build_query($query);

    $scheme = isset($parsed['scheme']) ? $parsed['scheme'] . '://' : '';
    $user = $parsed['user'] ?? '';
    $pass = isset($parsed['pass']) ? ':' . $parsed['pass'] : '';
    $auth = $user !== '' ? $user . $pass . '@' : '';
    $host = $parsed['host'] ?? '';
    $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
    $path = $parsed['path'] ?? '';
    $queryString = $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
    $fragment = isset($parsed['fragment']) ? '#' . $parsed['fragment'] : '';

    return $scheme . $auth . $host . $port . $path . $queryString . $fragment;
}

function authAdmin()
{
    return Auth::guard('admin')->user();
}

function authUser()
{
    return Auth::user();
}

function adminPath()
{
    return env('APP_ADMIN') ?? 'admin';
}

function isAdminPath()
{
    if (str_contains(request()->path(), adminPath() . '/')) {
        return true;
    }
    return false;
}

function settings($key = null)
{
    try {
        if (!Settings::tableExists()) {
            return $key ? false : (object)[];
        }

        if (!empty($key)) {
            return Settings::selectSettings($key);
        }

        return Settings::allAsObject();
    } catch (\Throwable $e) {
        return $key ? false : (object)[];
    }
}

function emailVerificationEnabled(): bool
{
    $actions = settings('actions');

    return (bool) ($actions
        && is_object($actions)
        && isset($actions->email_verification_status)
        && $actions->email_verification_status);
}

function ads($alias)
{
    $ad = Advertisement::where([['alias', $alias], ['status', 1]])->first();
    if (subscription() && subscription()->is_subscribed) {
        if (subscription()->plan->advertisements) {
            return $ad;
        } else {
            return null;
        }
    }
    return $ad;
}

function extension($alias)
{
    return Extension::where('alias', $alias)->first();
}

function captchaProvider($alias)
{
    return CaptchaProvider::where('alias', $alias)->first();
}

function countries()
{
    $countries = Country::all();
    return $countries;
}

function dateFormatsArray()
{
    $today = Carbon::now();
    $dateFormatsArray = [
        '0' => 'm-d-Y',
        '1' => 'd-m-Y',
        '2' => 'm/d/Y',
        '3' => 'd/m/Y',
        '4' => 'm-d-Y h:i A',
        '5' => 'd-m-Y h:i A',
        '6' => 'm/d/Y h:i A',
        '7' => 'd/m/Y h:i A',
        '8' => 'M d, Y',
        '9' => 'F d, Y',
        '10' => 'M d, Y h:i A',
        '11' => 'F d, Y h:i A',
        '12' => 'd M, Y',
        '13' => 'd F, Y',
        '14' => 'd M, Y h:i A',
        '15' => 'd F, Y h:i A',
    ];
    return $dateFormatsArray;
}

function dateFormat($date, ?User $user = null)
{
    if (empty($date)) {
        return null;
    }

    $timezoneService = app(\App\Services\UserTimezoneService::class);

    if ($user instanceof User) {
        return $timezoneService->formatDateForUser($date, $user);
    }

    if (!isAdminPath() && authUser()) {
        return $timezoneService->formatDateForUser($date, authUser());
    }

    return $timezoneService->formatDateForTimezone($date, config('app.timezone', 'UTC'));
}

function carbon()
{
    return new Carbon();
}

function timezonesArray()
{
    $timezonesArr = [
        'America/Adak' => '(GMT-10:00) America/Adak (Hawaii-Aleutian Standard Time)',
        'America/Atka' => '(GMT-10:00) America/Atka (Hawaii-Aleutian Standard Time)',
        'America/Anchorage' => '(GMT-9:00) America/Anchorage (Alaska Standard Time)',
        'America/Juneau' => '(GMT-9:00) America/Juneau (Alaska Standard Time)',
        'America/Nome' => '(GMT-9:00) America/Nome (Alaska Standard Time)',
        'America/Yakutat' => '(GMT-9:00) America/Yakutat (Alaska Standard Time)',
        'America/Dawson' => '(GMT-8:00) America/Dawson (Pacific Standard Time)',
        'America/Ensenada' => '(GMT-8:00) America/Ensenada (Pacific Standard Time)',
        'America/Los_Angeles' => '(GMT-8:00) America/Los_Angeles (Pacific Standard Time)',
        'America/Tijuana' => '(GMT-8:00) America/Tijuana (Pacific Standard Time)',
        'America/Vancouver' => '(GMT-8:00) America/Vancouver (Pacific Standard Time)',
        'America/Whitehorse' => '(GMT-8:00) America/Whitehorse (Pacific Standard Time)',
        'Canada/Pacific' => '(GMT-8:00) Canada/Pacific (Pacific Standard Time)',
        'Canada/Yukon' => '(GMT-8:00) Canada/Yukon (Pacific Standard Time)',
        'Mexico/BajaNorte' => '(GMT-8:00) Mexico/BajaNorte (Pacific Standard Time)',
        'America/Boise' => '(GMT-7:00) America/Boise (Mountain Standard Time)',
        'America/Cambridge_Bay' => '(GMT-7:00) America/Cambridge_Bay (Mountain Standard Time)',
        'America/Chihuahua' => '(GMT-7:00) America/Chihuahua (Mountain Standard Time)',
        'America/Dawson_Creek' => '(GMT-7:00) America/Dawson_Creek (Mountain Standard Time)',
        'America/Denver' => '(GMT-7:00) America/Denver (Mountain Standard Time)',
        'America/Edmonton' => '(GMT-7:00) America/Edmonton (Mountain Standard Time)',
        'America/Hermosillo' => '(GMT-7:00) America/Hermosillo (Mountain Standard Time)',
        'America/Inuvik' => '(GMT-7:00) America/Inuvik (Mountain Standard Time)',
        'America/Mazatlan' => '(GMT-7:00) America/Mazatlan (Mountain Standard Time)',
        'America/Phoenix' => '(GMT-7:00) America/Phoenix (Mountain Standard Time)',
        'America/Shiprock' => '(GMT-7:00) America/Shiprock (Mountain Standard Time)',
        'America/Yellowknife' => '(GMT-7:00) America/Yellowknife (Mountain Standard Time)',
        'Canada/Mountain' => '(GMT-7:00) Canada/Mountain (Mountain Standard Time)',
        'Mexico/BajaSur' => '(GMT-7:00) Mexico/BajaSur (Mountain Standard Time)',
        'America/Belize' => '(GMT-6:00) America/Belize (Central Standard Time)',
        'America/Cancun' => '(GMT-6:00) America/Cancun (Central Standard Time)',
        'America/Chicago' => '(GMT-6:00) America/Chicago (Central Standard Time)',
        'America/Costa_Rica' => '(GMT-6:00) America/Costa_Rica (Central Standard Time)',
        'America/El_Salvador' => '(GMT-6:00) America/El_Salvador (Central Standard Time)',
        'America/Guatemala' => '(GMT-6:00) America/Guatemala (Central Standard Time)',
        'America/Knox_IN' => '(GMT-6:00) America/Knox_IN (Central Standard Time)',
        'America/Managua' => '(GMT-6:00) America/Managua (Central Standard Time)',
        'America/Menominee' => '(GMT-6:00) America/Menominee (Central Standard Time)',
        'America/Merida' => '(GMT-6:00) America/Merida (Central Standard Time)',
        'America/Mexico_City' => '(GMT-6:00) America/Mexico_City (Central Standard Time)',
        'America/Monterrey' => '(GMT-6:00) America/Monterrey (Central Standard Time)',
        'America/Rainy_River' => '(GMT-6:00) America/Rainy_River (Central Standard Time)',
        'America/Rankin_Inlet' => '(GMT-6:00) America/Rankin_Inlet (Central Standard Time)',
        'America/Regina' => '(GMT-6:00) America/Regina (Central Standard Time)',
        'America/Swift_Current' => '(GMT-6:00) America/Swift_Current (Central Standard Time)',
        'America/Tegucigalpa' => '(GMT-6:00) America/Tegucigalpa (Central Standard Time)',
        'America/Winnipeg' => '(GMT-6:00) America/Winnipeg (Central Standard Time)',
        'Canada/Central' => '(GMT-6:00) Canada/Central (Central Standard Time)',
        'Canada/East-Saskatchewan' => '(GMT-6:00) Canada/East-Saskatchewan (Central Standard Time)',
        'Canada/Saskatchewan' => '(GMT-6:00) Canada/Saskatchewan (Central Standard Time)',
        'Chile/EasterIsland' => '(GMT-6:00) Chile/EasterIsland (Easter Is. Time)',
        'Mexico/General' => '(GMT-6:00) Mexico/General (Central Standard Time)',
        'America/Atikokan' => '(GMT-5:00) America/Atikokan (Eastern Standard Time)',
        'America/Bogota' => '(GMT-5:00) America/Bogota (Colombia Time)',
        'America/Cayman' => '(GMT-5:00) America/Cayman (Eastern Standard Time)',
        'America/Coral_Harbour' => '(GMT-5:00) America/Coral_Harbour (Eastern Standard Time)',
        'America/Detroit' => '(GMT-5:00) America/Detroit (Eastern Standard Time)',
        'America/Fort_Wayne' => '(GMT-5:00) America/Fort_Wayne (Eastern Standard Time)',
        'America/Grand_Turk' => '(GMT-5:00) America/Grand_Turk (Eastern Standard Time)',
        'America/Guayaquil' => '(GMT-5:00) America/Guayaquil (Ecuador Time)',
        'America/Havana' => '(GMT-5:00) America/Havana (Cuba Standard Time)',
        'America/Indianapolis' => '(GMT-5:00) America/Indianapolis (Eastern Standard Time)',
        'America/Iqaluit' => '(GMT-5:00) America/Iqaluit (Eastern Standard Time)',
        'America/Jamaica' => '(GMT-5:00) America/Jamaica (Eastern Standard Time)',
        'America/Lima' => '(GMT-5:00) America/Lima (Peru Time)',
        'America/Louisville' => '(GMT-5:00) America/Louisville (Eastern Standard Time)',
        'America/Montreal' => '(GMT-5:00) America/Montreal (Eastern Standard Time)',
        'America/Nassau' => '(GMT-5:00) America/Nassau (Eastern Standard Time)',
        'America/New_York' => '(GMT-5:00) America/New_York (Eastern Standard Time)',
        'America/Nipigon' => '(GMT-5:00) America/Nipigon (Eastern Standard Time)',
        'America/Panama' => '(GMT-5:00) America/Panama (Eastern Standard Time)',
        'America/Pangnirtung' => '(GMT-5:00) America/Pangnirtung (Eastern Standard Time)',
        'America/Port-au-Prince' => '(GMT-5:00) America/Port-au-Prince (Eastern Standard Time)',
        'America/Resolute' => '(GMT-5:00) America/Resolute (Eastern Standard Time)',
        'America/Thunder_Bay' => '(GMT-5:00) America/Thunder_Bay (Eastern Standard Time)',
        'America/Toronto' => '(GMT-5:00) America/Toronto (Eastern Standard Time)',
        'Canada/Eastern' => '(GMT-5:00) Canada/Eastern (Eastern Standard Time)',
        'America/Caracas' => '(GMT-4:-30) America/Caracas (Venezuela Time)',
        'America/Anguilla' => '(GMT-4:00) America/Anguilla (Atlantic Standard Time)',
        'America/Antigua' => '(GMT-4:00) America/Antigua (Atlantic Standard Time)',
        'America/Aruba' => '(GMT-4:00) America/Aruba (Atlantic Standard Time)',
        'America/Asuncion' => '(GMT-4:00) America/Asuncion (Paraguay Time)',
        'America/Barbados' => '(GMT-4:00) America/Barbados (Atlantic Standard Time)',
        'America/Blanc-Sablon' => '(GMT-4:00) America/Blanc-Sablon (Atlantic Standard Time)',
        'America/Boa_Vista' => '(GMT-4:00) America/Boa_Vista (Amazon Time)',
        'America/Campo_Grande' => '(GMT-4:00) America/Campo_Grande (Amazon Time)',
        'America/Cuiaba' => '(GMT-4:00) America/Cuiaba (Amazon Time)',
        'America/Curacao' => '(GMT-4:00) America/Curacao (Atlantic Standard Time)',
        'America/Dominica' => '(GMT-4:00) America/Dominica (Atlantic Standard Time)',
        'America/Eirunepe' => '(GMT-4:00) America/Eirunepe (Amazon Time)',
        'America/Glace_Bay' => '(GMT-4:00) America/Glace_Bay (Atlantic Standard Time)',
        'America/Goose_Bay' => '(GMT-4:00) America/Goose_Bay (Atlantic Standard Time)',
        'America/Grenada' => '(GMT-4:00) America/Grenada (Atlantic Standard Time)',
        'America/Guadeloupe' => '(GMT-4:00) America/Guadeloupe (Atlantic Standard Time)',
        'America/Guyana' => '(GMT-4:00) America/Guyana (Guyana Time)',
        'America/Halifax' => '(GMT-4:00) America/Halifax (Atlantic Standard Time)',
        'America/La_Paz' => '(GMT-4:00) America/La_Paz (Bolivia Time)',
        'America/Manaus' => '(GMT-4:00) America/Manaus (Amazon Time)',
        'America/Marigot' => '(GMT-4:00) America/Marigot (Atlantic Standard Time)',
        'America/Martinique' => '(GMT-4:00) America/Martinique (Atlantic Standard Time)',
        'America/Moncton' => '(GMT-4:00) America/Moncton (Atlantic Standard Time)',
        'America/Montserrat' => '(GMT-4:00) America/Montserrat (Atlantic Standard Time)',
        'America/Port_of_Spain' => '(GMT-4:00) America/Port_of_Spain (Atlantic Standard Time)',
        'America/Porto_Acre' => '(GMT-4:00) America/Porto_Acre (Amazon Time)',
        'America/Porto_Velho' => '(GMT-4:00) America/Porto_Velho (Amazon Time)',
        'America/Puerto_Rico' => '(GMT-4:00) America/Puerto_Rico (Atlantic Standard Time)',
        'America/Rio_Branco' => '(GMT-4:00) America/Rio_Branco (Amazon Time)',
        'America/Santiago' => '(GMT-4:00) America/Santiago (Chile Time)',
        'America/Santo_Domingo' => '(GMT-4:00) America/Santo_Domingo (Atlantic Standard Time)',
        'America/St_Barthelemy' => '(GMT-4:00) America/St_Barthelemy (Atlantic Standard Time)',
        'America/St_Kitts' => '(GMT-4:00) America/St_Kitts (Atlantic Standard Time)',
        'America/St_Lucia' => '(GMT-4:00) America/St_Lucia (Atlantic Standard Time)',
        'America/St_Thomas' => '(GMT-4:00) America/St_Thomas (Atlantic Standard Time)',
        'America/St_Vincent' => '(GMT-4:00) America/St_Vincent (Atlantic Standard Time)',
        'America/Thule' => '(GMT-4:00) America/Thule (Atlantic Standard Time)',
        'America/Tortola' => '(GMT-4:00) America/Tortola (Atlantic Standard Time)',
        'America/Virgin' => '(GMT-4:00) America/Virgin (Atlantic Standard Time)',
        'Antarctica/Palmer' => '(GMT-4:00) Antarctica/Palmer (Chile Time)',
        'Atlantic/Bermuda' => '(GMT-4:00) Atlantic/Bermuda (Atlantic Standard Time)',
        'Atlantic/Stanley' => '(GMT-4:00) Atlantic/Stanley (Falkland Is. Time)',
        'Brazil/Acre' => '(GMT-4:00) Brazil/Acre (Amazon Time)',
        'Brazil/West' => '(GMT-4:00) Brazil/West (Amazon Time)',
        'Canada/Atlantic' => '(GMT-4:00) Canada/Atlantic (Atlantic Standard Time)',
        'Chile/Continental' => '(GMT-4:00) Chile/Continental (Chile Time)',
        'America/St_Johns' => '(GMT-3:-30) America/St_Johns (Newfoundland Standard Time)',
        'Canada/Newfoundland' => '(GMT-3:-30) Canada/Newfoundland (Newfoundland Standard Time)',
        'America/Araguaina' => '(GMT-3:00) America/Araguaina (Brasilia Time)',
        'America/Bahia' => '(GMT-3:00) America/Bahia (Brasilia Time)',
        'America/Belem' => '(GMT-3:00) America/Belem (Brasilia Time)',
        'America/Buenos_Aires' => '(GMT-3:00) America/Buenos_Aires (Argentine Time)',
        'America/Catamarca' => '(GMT-3:00) America/Catamarca (Argentine Time)',
        'America/Cayenne' => '(GMT-3:00) America/Cayenne (French Guiana Time)',
        'America/Cordoba' => '(GMT-3:00) America/Cordoba (Argentine Time)',
        'America/Fortaleza' => '(GMT-3:00) America/Fortaleza (Brasilia Time)',
        'America/Godthab' => '(GMT-3:00) America/Godthab (Western Greenland Time)',
        'America/Jujuy' => '(GMT-3:00) America/Jujuy (Argentine Time)',
        'America/Maceio' => '(GMT-3:00) America/Maceio (Brasilia Time)',
        'America/Mendoza' => '(GMT-3:00) America/Mendoza (Argentine Time)',
        'America/Miquelon' => '(GMT-3:00) America/Miquelon (Pierre & Miquelon Standard Time)',
        'America/Montevideo' => '(GMT-3:00) America/Montevideo (Uruguay Time)',
        'America/Paramaribo' => '(GMT-3:00) America/Paramaribo (Suriname Time)',
        'America/Recife' => '(GMT-3:00) America/Recife (Brasilia Time)',
        'America/Rosario' => '(GMT-3:00) America/Rosario (Argentine Time)',
        'America/Santarem' => '(GMT-3:00) America/Santarem (Brasilia Time)',
        'America/Sao_Paulo' => '(GMT-3:00) America/Sao_Paulo (Brasilia Time)',
        'Antarctica/Rothera' => '(GMT-3:00) Antarctica/Rothera (Rothera Time)',
        'Brazil/East' => '(GMT-3:00) Brazil/East (Brasilia Time)',
        'America/Noronha' => '(GMT-2:00) America/Noronha (Fernando de Noronha Time)',
        'Atlantic/South_Georgia' => '(GMT-2:00) Atlantic/South_Georgia (South Georgia Standard Time)',
        'Brazil/DeNoronha' => '(GMT-2:00) Brazil/DeNoronha (Fernando de Noronha Time)',
        'America/Scoresbysund' => '(GMT-1:00) America/Scoresbysund (Eastern Greenland Time)',
        'Atlantic/Azores' => '(GMT-1:00) Atlantic/Azores (Azores Time)',
        'Atlantic/Cape_Verde' => '(GMT-1:00) Atlantic/Cape_Verde (Cape Verde Time)',
        'Africa/Abidjan' => '(GMT+0:00) Africa/Abidjan (Greenwich Mean Time)',
        'Africa/Accra' => '(GMT+0:00) Africa/Accra (Ghana Mean Time)',
        'Africa/Bamako' => '(GMT+0:00) Africa/Bamako (Greenwich Mean Time)',
        'Africa/Banjul' => '(GMT+0:00) Africa/Banjul (Greenwich Mean Time)',
        'Africa/Bissau' => '(GMT+0:00) Africa/Bissau (Greenwich Mean Time)',
        'Africa/Casablanca' => '(GMT+0:00) Africa/Casablanca (Western European Time)',
        'Africa/Conakry' => '(GMT+0:00) Africa/Conakry (Greenwich Mean Time)',
        'Africa/Dakar' => '(GMT+0:00) Africa/Dakar (Greenwich Mean Time)',
        'Africa/El_Aaiun' => '(GMT+0:00) Africa/El_Aaiun (Western European Time)',
        'Africa/Freetown' => '(GMT+0:00) Africa/Freetown (Greenwich Mean Time)',
        'Africa/Lome' => '(GMT+0:00) Africa/Lome (Greenwich Mean Time)',
        'Africa/Monrovia' => '(GMT+0:00) Africa/Monrovia (Greenwich Mean Time)',
        'Africa/Nouakchott' => '(GMT+0:00) Africa/Nouakchott (Greenwich Mean Time)',
        'Africa/Ouagadougou' => '(GMT+0:00) Africa/Ouagadougou (Greenwich Mean Time)',
        'Africa/Sao_Tome' => '(GMT+0:00) Africa/Sao_Tome (Greenwich Mean Time)',
        'Africa/Timbuktu' => '(GMT+0:00) Africa/Timbuktu (Greenwich Mean Time)',
        'America/Danmarkshavn' => '(GMT+0:00) America/Danmarkshavn (Greenwich Mean Time)',
        'Atlantic/Canary' => '(GMT+0:00) Atlantic/Canary (Western European Time)',
        'Atlantic/Faeroe' => '(GMT+0:00) Atlantic/Faeroe (Western European Time)',
        'Atlantic/Faroe' => '(GMT+0:00) Atlantic/Faroe (Western European Time)',
        'Atlantic/Madeira' => '(GMT+0:00) Atlantic/Madeira (Western European Time)',
        'Atlantic/Reykjavik' => '(GMT+0:00) Atlantic/Reykjavik (Greenwich Mean Time)',
        'Atlantic/St_Helena' => '(GMT+0:00) Atlantic/St_Helena (Greenwich Mean Time)',
        'Europe/Belfast' => '(GMT+0:00) Europe/Belfast (Greenwich Mean Time)',
        'Europe/Dublin' => '(GMT+0:00) Europe/Dublin (Greenwich Mean Time)',
        'Europe/Guernsey' => '(GMT+0:00) Europe/Guernsey (Greenwich Mean Time)',
        'Europe/Isle_of_Man' => '(GMT+0:00) Europe/Isle_of_Man (Greenwich Mean Time)',
        'Europe/Jersey' => '(GMT+0:00) Europe/Jersey (Greenwich Mean Time)',
        'Europe/Lisbon' => '(GMT+0:00) Europe/Lisbon (Western European Time)',
        'Europe/London' => '(GMT+0:00) Europe/London (Greenwich Mean Time)',
        'Africa/Algiers' => '(GMT+1:00) Africa/Algiers (Central European Time)',
        'Africa/Bangui' => '(GMT+1:00) Africa/Bangui (Western African Time)',
        'Africa/Brazzaville' => '(GMT+1:00) Africa/Brazzaville (Western African Time)',
        'Africa/Ceuta' => '(GMT+1:00) Africa/Ceuta (Central European Time)',
        'Africa/Douala' => '(GMT+1:00) Africa/Douala (Western African Time)',
        'Africa/Kinshasa' => '(GMT+1:00) Africa/Kinshasa (Western African Time)',
        'Africa/Lagos' => '(GMT+1:00) Africa/Lagos (Western African Time)',
        'Africa/Libreville' => '(GMT+1:00) Africa/Libreville (Western African Time)',
        'Africa/Luanda' => '(GMT+1:00) Africa/Luanda (Western African Time)',
        'Africa/Malabo' => '(GMT+1:00) Africa/Malabo (Western African Time)',
        'Africa/Ndjamena' => '(GMT+1:00) Africa/Ndjamena (Western African Time)',
        'Africa/Niamey' => '(GMT+1:00) Africa/Niamey (Western African Time)',
        'Africa/Porto-Novo' => '(GMT+1:00) Africa/Porto-Novo (Western African Time)',
        'Africa/Tunis' => '(GMT+1:00) Africa/Tunis (Central European Time)',
        'Africa/Windhoek' => '(GMT+1:00) Africa/Windhoek (Western African Time)',
        'Arctic/Longyearbyen' => '(GMT+1:00) Arctic/Longyearbyen (Central European Time)',
        'Atlantic/Jan_Mayen' => '(GMT+1:00) Atlantic/Jan_Mayen (Central European Time)',
        'Europe/Amsterdam' => '(GMT+1:00) Europe/Amsterdam (Central European Time)',
        'Europe/Andorra' => '(GMT+1:00) Europe/Andorra (Central European Time)',
        'Europe/Belgrade' => '(GMT+1:00) Europe/Belgrade (Central European Time)',
        'Europe/Berlin' => '(GMT+1:00) Europe/Berlin (Central European Time)',
        'Europe/Bratislava' => '(GMT+1:00) Europe/Bratislava (Central European Time)',
        'Europe/Brussels' => '(GMT+1:00) Europe/Brussels (Central European Time)',
        'Europe/Budapest' => '(GMT+1:00) Europe/Budapest (Central European Time)',
        'Europe/Copenhagen' => '(GMT+1:00) Europe/Copenhagen (Central European Time)',
        'Europe/Gibraltar' => '(GMT+1:00) Europe/Gibraltar (Central European Time)',
        'Europe/Ljubljana' => '(GMT+1:00) Europe/Ljubljana (Central European Time)',
        'Europe/Luxembourg' => '(GMT+1:00) Europe/Luxembourg (Central European Time)',
        'Europe/Madrid' => '(GMT+1:00) Europe/Madrid (Central European Time)',
        'Europe/Malta' => '(GMT+1:00) Europe/Malta (Central European Time)',
        'Europe/Monaco' => '(GMT+1:00) Europe/Monaco (Central European Time)',
        'Europe/Oslo' => '(GMT+1:00) Europe/Oslo (Central European Time)',
        'Europe/Paris' => '(GMT+1:00) Europe/Paris (Central European Time)',
        'Europe/Podgorica' => '(GMT+1:00) Europe/Podgorica (Central European Time)',
        'Europe/Prague' => '(GMT+1:00) Europe/Prague (Central European Time)',
        'Europe/Rome' => '(GMT+1:00) Europe/Rome (Central European Time)',
        'Europe/San_Marino' => '(GMT+1:00) Europe/San_Marino (Central European Time)',
        'Europe/Sarajevo' => '(GMT+1:00) Europe/Sarajevo (Central European Time)',
        'Europe/Skopje' => '(GMT+1:00) Europe/Skopje (Central European Time)',
        'Europe/Stockholm' => '(GMT+1:00) Europe/Stockholm (Central European Time)',
        'Europe/Tirane' => '(GMT+1:00) Europe/Tirane (Central European Time)',
        'Europe/Vaduz' => '(GMT+1:00) Europe/Vaduz (Central European Time)',
        'Europe/Vatican' => '(GMT+1:00) Europe/Vatican (Central European Time)',
        'Europe/Vienna' => '(GMT+1:00) Europe/Vienna (Central European Time)',
        'Europe/Warsaw' => '(GMT+1:00) Europe/Warsaw (Central European Time)',
        'Europe/Zagreb' => '(GMT+1:00) Europe/Zagreb (Central European Time)',
        'Europe/Zurich' => '(GMT+1:00) Europe/Zurich (Central European Time)',
        'Africa/Blantyre' => '(GMT+2:00) Africa/Blantyre (Central African Time)',
        'Africa/Bujumbura' => '(GMT+2:00) Africa/Bujumbura (Central African Time)',
        'Africa/Cairo' => '(GMT+2:00) Africa/Cairo (Eastern European Time)',
        'Africa/Gaborone' => '(GMT+2:00) Africa/Gaborone (Central African Time)',
        'Africa/Harare' => '(GMT+2:00) Africa/Harare (Central African Time)',
        'Africa/Johannesburg' => '(GMT+2:00) Africa/Johannesburg (South Africa Standard Time)',
        'Africa/Kigali' => '(GMT+2:00) Africa/Kigali (Central African Time)',
        'Africa/Lubumbashi' => '(GMT+2:00) Africa/Lubumbashi (Central African Time)',
        'Africa/Lusaka' => '(GMT+2:00) Africa/Lusaka (Central African Time)',
        'Africa/Maputo' => '(GMT+2:00) Africa/Maputo (Central African Time)',
        'Africa/Maseru' => '(GMT+2:00) Africa/Maseru (South Africa Standard Time)',
        'Africa/Mbabane' => '(GMT+2:00) Africa/Mbabane (South Africa Standard Time)',
        'Africa/Tripoli' => '(GMT+2:00) Africa/Tripoli (Eastern European Time)',
        'Asia/Amman' => '(GMT+2:00) Asia/Amman (Eastern European Time)',
        'Asia/Beirut' => '(GMT+2:00) Asia/Beirut (Eastern European Time)',
        'Asia/Damascus' => '(GMT+2:00) Asia/Damascus (Eastern European Time)',
        'Asia/Gaza' => '(GMT+2:00) Asia/Gaza (Eastern European Time)',
        'Asia/Istanbul' => '(GMT+2:00) Asia/Istanbul (Eastern European Time)',
        'Asia/Jerusalem' => '(GMT+2:00) Asia/Jerusalem (Israel Standard Time)',
        'Asia/Nicosia' => '(GMT+2:00) Asia/Nicosia (Eastern European Time)',
        'Asia/Tel_Aviv' => '(GMT+2:00) Asia/Tel_Aviv (Israel Standard Time)',
        'Europe/Athens' => '(GMT+2:00) Europe/Athens (Eastern European Time)',
        'Europe/Bucharest' => '(GMT+2:00) Europe/Bucharest (Eastern European Time)',
        'Europe/Chisinau' => '(GMT+2:00) Europe/Chisinau (Eastern European Time)',
        'Europe/Helsinki' => '(GMT+2:00) Europe/Helsinki (Eastern European Time)',
        'Europe/Istanbul' => '(GMT+2:00) Europe/Istanbul (Eastern European Time)',
        'Europe/Kaliningrad' => '(GMT+2:00) Europe/Kaliningrad (Eastern European Time)',
        'Europe/Kiev' => '(GMT+2:00) Europe/Kiev (Eastern European Time)',
        'Europe/Mariehamn' => '(GMT+2:00) Europe/Mariehamn (Eastern European Time)',
        'Europe/Minsk' => '(GMT+2:00) Europe/Minsk (Eastern European Time)',
        'Europe/Nicosia' => '(GMT+2:00) Europe/Nicosia (Eastern European Time)',
        'Europe/Riga' => '(GMT+2:00) Europe/Riga (Eastern European Time)',
        'Europe/Simferopol' => '(GMT+2:00) Europe/Simferopol (Eastern European Time)',
        'Europe/Sofia' => '(GMT+2:00) Europe/Sofia (Eastern European Time)',
        'Europe/Tallinn' => '(GMT+2:00) Europe/Tallinn (Eastern European Time)',
        'Europe/Tiraspol' => '(GMT+2:00) Europe/Tiraspol (Eastern European Time)',
        'Europe/Uzhgorod' => '(GMT+2:00) Europe/Uzhgorod (Eastern European Time)',
        'Europe/Vilnius' => '(GMT+2:00) Europe/Vilnius (Eastern European Time)',
        'Europe/Zaporozhye' => '(GMT+2:00) Europe/Zaporozhye (Eastern European Time)',
        'Africa/Addis_Ababa' => '(GMT+3:00) Africa/Addis_Ababa (Eastern African Time)',
        'Africa/Asmara' => '(GMT+3:00) Africa/Asmara (Eastern African Time)',
        'Africa/Asmera' => '(GMT+3:00) Africa/Asmera (Eastern African Time)',
        'Africa/Dar_es_Salaam' => '(GMT+3:00) Africa/Dar_es_Salaam (Eastern African Time)',
        'Africa/Djibouti' => '(GMT+3:00) Africa/Djibouti (Eastern African Time)',
        'Africa/Kampala' => '(GMT+3:00) Africa/Kampala (Eastern African Time)',
        'Africa/Khartoum' => '(GMT+3:00) Africa/Khartoum (Eastern African Time)',
        'Africa/Mogadishu' => '(GMT+3:00) Africa/Mogadishu (Eastern African Time)',
        'Africa/Nairobi' => '(GMT+3:00) Africa/Nairobi (Eastern African Time)',
        'Antarctica/Syowa' => '(GMT+3:00) Antarctica/Syowa (Syowa Time)',
        'Asia/Aden' => '(GMT+3:00) Asia/Aden (Arabia Standard Time)',
        'Asia/Baghdad' => '(GMT+3:00) Asia/Baghdad (Arabia Standard Time)',
        'Asia/Bahrain' => '(GMT+3:00) Asia/Bahrain (Arabia Standard Time)',
        'Asia/Kuwait' => '(GMT+3:00) Asia/Kuwait (Arabia Standard Time)',
        'Asia/Qatar' => '(GMT+3:00) Asia/Qatar (Arabia Standard Time)',
        'Europe/Moscow' => '(GMT+3:00) Europe/Moscow (Moscow Standard Time)',
        'Europe/Volgograd' => '(GMT+3:00) Europe/Volgograd (Volgograd Time)',
        'Indian/Antananarivo' => '(GMT+3:00) Indian/Antananarivo (Eastern African Time)',
        'Indian/Comoro' => '(GMT+3:00) Indian/Comoro (Eastern African Time)',
        'Indian/Mayotte' => '(GMT+3:00) Indian/Mayotte (Eastern African Time)',
        'Asia/Tehran' => '(GMT+3:30) Asia/Tehran (Iran Standard Time)',
        'Asia/Baku' => '(GMT+4:00) Asia/Baku (Azerbaijan Time)',
        'Asia/Dubai' => '(GMT+4:00) Asia/Dubai (Gulf Standard Time)',
        'Asia/Muscat' => '(GMT+4:00) Asia/Muscat (Gulf Standard Time)',
        'Asia/Tbilisi' => '(GMT+4:00) Asia/Tbilisi (Georgia Time)',
        'Asia/Yerevan' => '(GMT+4:00) Asia/Yerevan (Armenia Time)',
        'Europe/Samara' => '(GMT+4:00) Europe/Samara (Samara Time)',
        'Indian/Mahe' => '(GMT+4:00) Indian/Mahe (Seychelles Time)',
        'Indian/Mauritius' => '(GMT+4:00) Indian/Mauritius (Mauritius Time)',
        'Indian/Reunion' => '(GMT+4:00) Indian/Reunion (Reunion Time)',
        'Asia/Kabul' => '(GMT+4:30) Asia/Kabul (Afghanistan Time)',
        'Asia/Aqtau' => '(GMT+5:00) Asia/Aqtau (Aqtau Time)',
        'Asia/Aqtobe' => '(GMT+5:00) Asia/Aqtobe (Aqtobe Time)',
        'Asia/Ashgabat' => '(GMT+5:00) Asia/Ashgabat (Turkmenistan Time)',
        'Asia/Ashkhabad' => '(GMT+5:00) Asia/Ashkhabad (Turkmenistan Time)',
        'Asia/Dushanbe' => '(GMT+5:00) Asia/Dushanbe (Tajikistan Time)',
        'Asia/Karachi' => '(GMT+5:00) Asia/Karachi (Pakistan Time)',
        'Asia/Oral' => '(GMT+5:00) Asia/Oral (Oral Time)',
        'Asia/Samarkand' => '(GMT+5:00) Asia/Samarkand (Uzbekistan Time)',
        'Asia/Tashkent' => '(GMT+5:00) Asia/Tashkent (Uzbekistan Time)',
        'Asia/Yekaterinburg' => '(GMT+5:00) Asia/Yekaterinburg (Yekaterinburg Time)',
        'Indian/Kerguelen' => '(GMT+5:00) Indian/Kerguelen (French Southern & Antarctic Lands Time)',
        'Indian/Maldives' => '(GMT+5:00) Indian/Maldives (Maldives Time)',
        'Asia/Calcutta' => '(GMT+5:30) Asia/Calcutta (India Standard Time)',
        'Asia/Colombo' => '(GMT+5:30) Asia/Colombo (India Standard Time)',
        'Asia/Kolkata' => '(GMT+5:30) Asia/Kolkata (India Standard Time)',
        'Asia/Katmandu' => '(GMT+5:45) Asia/Katmandu (Nepal Time)',
        'Antarctica/Mawson' => '(GMT+6:00) Antarctica/Mawson (Mawson Time)',
        'Antarctica/Vostok' => '(GMT+6:00) Antarctica/Vostok (Vostok Time)',
        'Asia/Almaty' => '(GMT+6:00) Asia/Almaty (Alma-Ata Time)',
        'Asia/Bishkek' => '(GMT+6:00) Asia/Bishkek (Kirgizstan Time)',
        'Asia/Dacca' => '(GMT+6:00) Asia/Dacca (Bangladesh Time)',
        'Asia/Dhaka' => '(GMT+6:00) Asia/Dhaka (Bangladesh Time)',
        'Asia/Novosibirsk' => '(GMT+6:00) Asia/Novosibirsk (Novosibirsk Time)',
        'Asia/Omsk' => '(GMT+6:00) Asia/Omsk (Omsk Time)',
        'Asia/Qyzylorda' => '(GMT+6:00) Asia/Qyzylorda (Qyzylorda Time)',
        'Asia/Thimbu' => '(GMT+6:00) Asia/Thimbu (Bhutan Time)',
        'Asia/Thimphu' => '(GMT+6:00) Asia/Thimphu (Bhutan Time)',
        'Indian/Chagos' => '(GMT+6:00) Indian/Chagos (Indian Ocean Territory Time)',
        'Asia/Rangoon' => '(GMT+6:30) Asia/Rangoon (Myanmar Time)',
        'Indian/Cocos' => '(GMT+6:30) Indian/Cocos (Cocos Islands Time)',
        'Antarctica/Davis' => '(GMT+7:00) Antarctica/Davis (Davis Time)',
        'Asia/Bangkok' => '(GMT+7:00) Asia/Bangkok (Indochina Time)',
        'Asia/Ho_Chi_Minh' => '(GMT+7:00) Asia/Ho_Chi_Minh (Indochina Time)',
        'Asia/Hovd' => '(GMT+7:00) Asia/Hovd (Hovd Time)',
        'Asia/Jakarta' => '(GMT+7:00) Asia/Jakarta (West Indonesia Time)',
        'Asia/Krasnoyarsk' => '(GMT+7:00) Asia/Krasnoyarsk (Krasnoyarsk Time)',
        'Asia/Phnom_Penh' => '(GMT+7:00) Asia/Phnom_Penh (Indochina Time)',
        'Asia/Pontianak' => '(GMT+7:00) Asia/Pontianak (West Indonesia Time)',
        'Asia/Saigon' => '(GMT+7:00) Asia/Saigon (Indochina Time)',
        'Asia/Vientiane' => '(GMT+7:00) Asia/Vientiane (Indochina Time)',
        'Indian/Christmas' => '(GMT+7:00) Indian/Christmas (Christmas Island Time)',
        'Antarctica/Casey' => '(GMT+8:00) Antarctica/Casey (Western Standard Time (Australia))',
        'Asia/Brunei' => '(GMT+8:00) Asia/Brunei (Brunei Time)',
        'Asia/Choibalsan' => '(GMT+8:00) Asia/Choibalsan (Choibalsan Time)',
        'Asia/Chongqing' => '(GMT+8:00) Asia/Chongqing (China Standard Time)',
        'Asia/Chungking' => '(GMT+8:00) Asia/Chungking (China Standard Time)',
        'Asia/Harbin' => '(GMT+8:00) Asia/Harbin (China Standard Time)',
        'Asia/Hong_Kong' => '(GMT+8:00) Asia/Hong_Kong (Hong Kong Time)',
        'Asia/Irkutsk' => '(GMT+8:00) Asia/Irkutsk (Irkutsk Time)',
        'Asia/Kashgar' => '(GMT+8:00) Asia/Kashgar (China Standard Time)',
        'Asia/Kuala_Lumpur' => '(GMT+8:00) Asia/Kuala_Lumpur (Malaysia Time)',
        'Asia/Kuching' => '(GMT+8:00) Asia/Kuching (Malaysia Time)',
        'Asia/Macao' => '(GMT+8:00) Asia/Macao (China Standard Time)',
        'Asia/Macau' => '(GMT+8:00) Asia/Macau (China Standard Time)',
        'Asia/Makassar' => '(GMT+8:00) Asia/Makassar (Central Indonesia Time)',
        'Asia/Manila' => '(GMT+8:00) Asia/Manila (Philippines Time)',
        'Asia/Shanghai' => '(GMT+8:00) Asia/Shanghai (China Standard Time)',
        'Asia/Singapore' => '(GMT+8:00) Asia/Singapore (Singapore Time)',
        'Asia/Taipei' => '(GMT+8:00) Asia/Taipei (China Standard Time)',
        'Asia/Ujung_Pandang' => '(GMT+8:00) Asia/Ujung_Pandang (Central Indonesia Time)',
        'Asia/Ulaanbaatar' => '(GMT+8:00) Asia/Ulaanbaatar (Ulaanbaatar Time)',
        'Asia/Ulan_Bator' => '(GMT+8:00) Asia/Ulan_Bator (Ulaanbaatar Time)',
        'Asia/Urumqi' => '(GMT+8:00) Asia/Urumqi (China Standard Time)',
        'Australia/Perth' => '(GMT+8:00) Australia/Perth (Western Standard Time (Australia))',
        'Australia/West' => '(GMT+8:00) Australia/West (Western Standard Time (Australia))',
        'Australia/Eucla' => '(GMT+8:45) Australia/Eucla (Central Western Standard Time (Australia))',
        'Asia/Dili' => '(GMT+9:00) Asia/Dili (Timor-Leste Time)',
        'Asia/Jayapura' => '(GMT+9:00) Asia/Jayapura (East Indonesia Time)',
        'Asia/Pyongyang' => '(GMT+9:00) Asia/Pyongyang (Korea Standard Time)',
        'Asia/Seoul' => '(GMT+9:00) Asia/Seoul (Korea Standard Time)',
        'Asia/Tokyo' => '(GMT+9:00) Asia/Tokyo (Japan Standard Time)',
        'Asia/Yakutsk' => '(GMT+9:00) Asia/Yakutsk (Yakutsk Time)',
        'Australia/Adelaide' => '(GMT+9:30) Australia/Adelaide (Central Standard Time (South Australia))',
        'Australia/Broken_Hill' => '(GMT+9:30) Australia/Broken_Hill (Central Standard Time (South Australia/New South Wales))',
        'Australia/Darwin' => '(GMT+9:30) Australia/Darwin (Central Standard Time (Northern Territory))',
        'Australia/North' => '(GMT+9:30) Australia/North (Central Standard Time (Northern Territory))',
        'Australia/South' => '(GMT+9:30) Australia/South (Central Standard Time (South Australia))',
        'Australia/Yancowinna' => '(GMT+9:30) Australia/Yancowinna (Central Standard Time (South Australia/New South Wales))',
        'Antarctica/DumontDUrville' => '(GMT+10:00) Antarctica/DumontDUrville (Dumont-d\'Urville Time)',
        'Asia/Sakhalin' => '(GMT+10:00) Asia/Sakhalin (Sakhalin Time)',
        'Asia/Vladivostok' => '(GMT+10:00) Asia/Vladivostok (Vladivostok Time)',
        'Australia/ACT' => '(GMT+10:00) Australia/ACT (Eastern Standard Time (New South Wales))',
        'Australia/Brisbane' => '(GMT+10:00) Australia/Brisbane (Eastern Standard Time (Queensland))',
        'Australia/Canberra' => '(GMT+10:00) Australia/Canberra (Eastern Standard Time (New South Wales))',
        'Australia/Currie' => '(GMT+10:00) Australia/Currie (Eastern Standard Time (New South Wales))',
        'Australia/Hobart' => '(GMT+10:00) Australia/Hobart (Eastern Standard Time (Tasmania))',
        'Australia/Lindeman' => '(GMT+10:00) Australia/Lindeman (Eastern Standard Time (Queensland))',
        'Australia/Melbourne' => '(GMT+10:00) Australia/Melbourne (Eastern Standard Time (Victoria))',
        'Australia/NSW' => '(GMT+10:00) Australia/NSW (Eastern Standard Time (New South Wales))',
        'Australia/Queensland' => '(GMT+10:00) Australia/Queensland (Eastern Standard Time (Queensland))',
        'Australia/Sydney' => '(GMT+10:00) Australia/Sydney (Eastern Standard Time (New South Wales))',
        'Australia/Tasmania' => '(GMT+10:00) Australia/Tasmania (Eastern Standard Time (Tasmania))',
        'Australia/Victoria' => '(GMT+10:00) Australia/Victoria (Eastern Standard Time (Victoria))',
        'Australia/LHI' => '(GMT+10:30) Australia/LHI (Lord Howe Standard Time)',
        'Australia/Lord_Howe' => '(GMT+10:30) Australia/Lord_Howe (Lord Howe Standard Time)',
        'Asia/Magadan' => '(GMT+11:00) Asia/Magadan (Magadan Time)',
        'Antarctica/McMurdo' => '(GMT+12:00) Antarctica/McMurdo (New Zealand Standard Time)',
        'Antarctica/South_Pole' => '(GMT+12:00) Antarctica/South_Pole (New Zealand Standard Time)',
        'Asia/Anadyr' => '(GMT+12:00) Asia/Anadyr (Anadyr Time)',
        'Asia/Kamchatka' => '(GMT+12:00) Asia/Kamchatka (Petropavlovsk-Kamchatski Time)',
    ];
    return $timezonesArr;
}

function imageUpload($file, $location, $size = null, $specificName = null, $old = null)
{
    makeDirectory($location);
    if (!empty($old)) {
        removeFile($old);
    }
    if (!empty($specificName)) {
        $filename = $specificName . '.' . $file->getClientOriginalExtension();
    } else {
        $filename = Str::random(15) . '_' . time() . '.' . $file->getClientOriginalExtension();
    }
    $image = app(ImageManager::class)->decode($file);
    $width = $image->width();
    $height = $image->height();
    if (!empty($size)) {
        $newSize = explode('x', strtolower($size));
        if ($newSize[0] != $width || $newSize[1] != $height) {
            $image->resize((int) $newSize[0], (int) $newSize[1]);
        }
    }
    $image->save($location . $filename);
    return $location . $filename;
}

function fileUpload($file, $location, $specificName = null, $old = null)
{
    makeDirectory($location);
    if (!empty($old)) {
        removeFile($old);
    }
    if (!empty($specificName)) {
        $filename = $specificName . '.' . $file->getClientOriginalExtension();
    } else {
        $filename = Str::random(15) . '_' . time() . '.' . $file->getClientOriginalExtension();
    }
    $file->move($location, $filename);
    return $location . $filename;
}

function removeFile($path)
{
    if (!file_exists($path)) {
        return true;
    }
    return File::delete($path);
}

function removeDirectory($path)
{
    if (!file_exists($path)) {
        return true;
    }
    return File::deleteDirectory($path);
}

function makeDirectory($path)
{
    if (File::exists($path)) {
        return true;
    }
    return File::makeDirectory($path, 0775, true);
}

function shortertext($text, $chars_limit)
{
    return Str::limit($text, $chars_limit, $end = '...');
}

function formatNumber($number)
{
    $abbrevs = [12 => 'T', 9 => 'B', 6 => 'M', 3 => 'K', 0 => ''];
    foreach ($abbrevs as $exponent => $abbrev) {
        if (abs($number) >= pow(10, $exponent)) {
            $display = $number / pow(10, $exponent);
            $decimals = ($exponent >= 3 && round($display) < 100) ? 1 : 0;
            $number = number_format($display, $decimals) . $abbrev;
            break;
        }
    }
    return $number;
}

function setEnv($key, $value, $quote = false)
{
    $env = new Dotenv();
    return $env->setKey($key, $value, $quote);
}

function removeSpaces($string)
{
    return preg_replace('/\s+/', '', $string);
}

function languages()
{
    $codes = [
        'aa' => 'Afar',
        'ab' => 'Abkhazian',
        'ae' => 'Avestan',
        'af' => 'Afrikaans',
        'ak' => 'Akan',
        'am' => 'Amharic',
        'an' => 'Aragonese',
        'ar' => 'Arabic',
        'as' => 'Assamese',
        'av' => 'Avaric',
        'ay' => 'Aymara',
        'az' => 'Azerbaijani',
        'ba' => 'Bashkir',
        'be' => 'Belarusian',
        'bg' => 'Bulgarian',
        'bh' => 'Bihari languages',
        'bi' => 'Bislama',
        'bm' => 'Bambara',
        'bn' => 'Bengali',
        'bo' => 'Tibetan',
        'br' => 'Breton',
        'bs' => 'Bosnian',
        'ca' => 'Catalan, Valencian',
        'ce' => 'Chechen',
        'ch' => 'Chamorro',
        'co' => 'Corsican',
        'cr' => 'Cree',
        'cs' => 'Czech',
        'cu' => 'Church Slavonic, Old Bulgarian, Old Church Slavonic',
        'cv' => 'Chuvash',
        'cy' => 'Welsh',
        'da' => 'Danish',
        'de' => 'German',
        'dv' => 'Divehi, Dhivehi, Maldivian',
        'dz' => 'Dzongkha',
        'ee' => 'Ewe',
        'el' => 'Greek (Modern)',
        'en' => 'English',
        'eo' => 'Esperanto',
        'es' => 'Spanish, Castilian',
        'et' => 'Estonian',
        'eu' => 'Basque',
        'fa' => 'Persian',
        'ff' => 'Fulah',
        'fi' => 'Finnish',
        'fj' => 'Fijian',
        'fo' => 'Faroese',
        'fr' => 'French',
        'fy' => 'Western Frisian',
        'ga' => 'Irish',
        'gd' => 'Gaelic, Scottish Gaelic',
        'gl' => 'Galician',
        'gn' => 'Guarani',
        'gu' => 'Gujarati',
        'gv' => 'Manx',
        'ha' => 'Hausa',
        'he' => 'Hebrew',
        'hi' => 'Hindi',
        'ho' => 'Hiri Motu',
        'hr' => 'Croatian',
        'ht' => 'Haitian, Haitian Creole',
        'hu' => 'Hungarian',
        'hy' => 'Armenian',
        'hz' => 'Herero',
        'ia' => 'Interlingua (International Auxiliary Language Association)',
        'id' => 'Indonesian',
        'ie' => 'Interlingue',
        'ig' => 'Igbo',
        'ii' => 'Nuosu, Sichuan Yi',
        'ik' => 'Inupiaq',
        'io' => 'Ido',
        'is' => 'Icelandic',
        'it' => 'Italian',
        'iu' => 'Inuktitut',
        'ja' => 'Japanese',
        'jv' => 'Javanese',
        'ka' => 'Georgian',
        'kg' => 'Kongo',
        'ki' => 'Gikuyu, Kikuyu',
        'kj' => 'Kwanyama, Kuanyama',
        'kk' => 'Kazakh',
        'kl' => 'Greenlandic, Kalaallisut',
        'km' => 'Central Khmer',
        'kn' => 'Kannada',
        'ko' => 'Korean',
        'kr' => 'Kanuri',
        'ks' => 'Kashmiri',
        'ku' => 'Kurdish',
        'kv' => 'Komi',
        'kw' => 'Cornish',
        'ky' => 'Kyrgyz',
        'la' => 'Latin',
        'lb' => 'Letzeburgesch, Luxembourgish',
        'lg' => 'Ganda',
        'li' => 'Limburgish, Limburgan, Limburger',
        'ln' => 'Lingala',
        'lo' => 'Lao',
        'lt' => 'Lithuanian',
        'lu' => 'Luba-Katanga',
        'lv' => 'Latvian',
        'mg' => 'Malagasy',
        'mh' => 'Marshallese',
        'mi' => 'Maori',
        'mk' => 'Macedonian',
        'ml' => 'Malayalam',
        'mn' => 'Mongolian',
        'mr' => 'Marathi',
        'ms' => 'Malay',
        'mt' => 'Maltese',
        'my' => 'Burmese',
        'na' => 'Nauru',
        'nb' => 'Norwegian Bokmål',
        'nd' => 'Northern Ndebele',
        'ne' => 'Nepali',
        'ng' => 'Ndonga',
        'nl' => 'Dutch, Flemish',
        'nn' => 'Norwegian Nynorsk',
        'no' => 'Norwegian',
        'nr' => 'South Ndebele',
        'nv' => 'Navajo, Navaho',
        'ny' => 'Chichewa, Chewa, Nyanja',
        'oc' => 'Occitan (post 1500)',
        'oj' => 'Ojibwa',
        'om' => 'Oromo',
        'or' => 'Oriya',
        'os' => 'Ossetian, Ossetic',
        'pa' => 'Panjabi, Punjabi',
        'pi' => 'Pali',
        'pl' => 'Polish',
        'ps' => 'Pashto, Pushto',
        'pt' => 'Portuguese',
        'qu' => 'Quechua',
        'rm' => 'Romansh',
        'rn' => 'Rundi',
        'ro' => 'Moldovan, Moldavian, Romanian',
        'ru' => 'Russian',
        'rw' => 'Kinyarwanda',
        'sa' => 'Sanskrit',
        'sc' => 'Sardinian',
        'sd' => 'Sindhi',
        'se' => 'Northern Sami',
        'sg' => 'Sango',
        'si' => 'Sinhala, Sinhalese',
        'sk' => 'Slovak',
        'sl' => 'Slovenian',
        'sm' => 'Samoan',
        'sn' => 'Shona',
        'so' => 'Somali',
        'sq' => 'Albanian',
        'sr' => 'Serbian',
        'ss' => 'Swati',
        'st' => 'Sotho, Southern',
        'su' => 'Sundanese',
        'sv' => 'Swedish',
        'sw' => 'Swahili',
        'ta' => 'Tamil',
        'te' => 'Telugu',
        'tg' => 'Tajik',
        'th' => 'Thai',
        'ti' => 'Tigrinya',
        'tk' => 'Turkmen',
        'tl' => 'Tagalog',
        'tn' => 'Tswana',
        'to' => 'Tonga (Tonga Islands)',
        'tr' => 'Turkish',
        'ts' => 'Tsonga',
        'tt' => 'Tatar',
        'tw' => 'Twi',
        'ty' => 'Tahitian',
        'ug' => 'Uighur, Uyghur',
        'uk' => 'Ukrainian',
        'ur' => 'Urdu',
        'uz' => 'Uzbek',
        've' => 'Venda',
        'vi' => 'Vietnamese',
        'vo' => 'Volap_k',
        'wa' => 'Walloon',
        'wo' => 'Wolof',
        'xh' => 'Xhosa',
        'yi' => 'Yiddish',
        'yo' => 'Yoruba',
        'za' => 'Zhuang, Chuang',
        'zh' => 'Chinese',
        'zu' => 'Zulu',
    ];
    return $codes;
}

function localizeOptions()
{
    if (config('system.install.complete')) {
        $actions = settings('actions');
        if ($actions && is_object($actions) && isset($actions->language_type) && $actions->language_type) {
            return [
                'prefix' => LaravelLocalization::setLocale(),
                'middleware' => ['localize', 'localizationRedirect', 'localeSessionRedirect', 'UserStatusCheck', 'notInstalled'],
            ];
        } else {
            return [
                'middleware' => ['vironeer.localize', 'UserStatusCheck', 'notInstalled'],
            ];
        }
    } else {
        return [
            'middleware' => ['notInstalled'],
        ];
    }
}

function langURL($lang)
{
    $actions = settings('actions');
    if ($actions && is_object($actions) && isset($actions->language_type) && $actions->language_type) {
        return LaravelLocalization::getLocalizedURL($lang, null, [], true);
    } else {
        return route('localize', $lang);
    }
}

function getLang()
{
    return App::getLocale();
}

function currentLanguage()
{
    $language = Language::where('code', getLang())->first();
    return $language;
}

function getLangFlag()
{
    return asset(currentLanguage()->flag);
}

function getLangName()
{
    return currentLanguage()->name;
}

function getSupportedLocales()
{
    $locales = [];
    foreach (Language::all() as $language) {
        $locales[$language->code] = [
            'name' => $language->name,
        ];
    }
    return $locales;
}

function admin_lang($key)
{
    return $key;
}

if (!function_exists('translate')) {
    function translate($key, array $replace = [], $locale = null)
    {
        return __($key, $replace, $locale);
    }
}

function lang($key, $file = null, $lang = null)
{
    $lang = $lang ?? getLang();
    $file = $file ? Str::slug($file) : 'general';
    $allLanguages = File::directories(base_path('lang'));
    foreach ($allLanguages as $language) {
        $filePath = $language . '/' . $file . '.php';
        if (!File::exists($filePath)) {
            File::put($filePath, "<?php\n\nreturn [];\n");
        }
        $trans = include $filePath;
        if (!array_key_exists(Str::slug($key, '_'), $trans)) {
            $trans[Str::slug($key, '_')] = $key;
            File::put($filePath, "<?php\n\nreturn " . var_export($trans, true) . ";\n");
        }
    }
    return trans($file . '.' . Str::slug($key, '_'), [], $lang);
}

function mailTemplate($alias)
{
    $mailTemplate = MailTemplate::where([['lang', getLang()], ['alias', $alias]])->first();
    return $mailTemplate;
}

function allowBr($string)
{
   
    return nl2br(e((string) $string));
}

function pageTitle($env)
{
    $general = settings('general');
    $name = $general && isset($general->site_name) ? $general->site_name : config('app.name', 'Laravel');
    $title = null;
    $section = null;
    if ($env->yieldContent('section')) {
        $section = ' — ' . $env->yieldContent('section');
    }
    if ($env->yieldContent('title')) {
        $title = ' — ' . $env->yieldContent('title');
    }
    return $name . $section . $title;
}

function chartDates(Carbon $startDate, Carbon $endDate, $format = 'Y-m-d')
{
    $dates = collect();
    $startDate = $startDate->copy();
    for ($date = $startDate; $date->lte($endDate); $date->addDay()) {
        $dates->put($date->format($format), 0);
    }
    return $dates;
}

function ipInfo()
{
    $lookupData = IpInfo::lookup();
    $lookupData['system']['os'] = OSDetector::os();
    $lookupData['system']['browser'] = BrowserDetector::browser();
    return array_to_object($lookupData);
}

function adminNotify($title, $image, $link = null)
{
    $notify = new AdminNotification();
    $notify->name = $title;
    $notify->title = $title;
    $notify->image = $image;
    $notify->link = $link;
    $notify->save();
}

function deleteAdminNotification($link)
{
    $notifications = AdminNotification::where('link', $link)->get();
    if ($notifications->count() > 0) {
        foreach ($notifications as $notification) {
            $notification->delete();
        }
    }
}

function hashid($id, $length = 12)
{
    $hashids = new Hashids('', $length);
    return $hashids->encode($id);
}

function unhashid($id, $length = 12)
{
    $hashids = new Hashids('', $length);
    return $hashids->decode($id);
}

function countryTax($countryName)
{
    $country = Country::where('name', $countryName)->first();
    if (is_null($country)) {
        $country = Country::where('code', ipInfo()->location->country_code)->first();
    }
    if (!is_null($country)) {
        $tax = Tax::where('country_id', $country->id)->first();
        if (is_null($tax)) {
            $tax = Tax::whereNull('country_id')->first();
            $tax = (is_null($tax)) ? 0 : $tax->percentage;
        } else {
            $tax = $tax->percentage;
        }
    } else {
        $tax = Tax::whereNull('country_id')->first();
        $tax = (is_null($tax)) ? 0 : $tax->percentage;
    }
    return $tax;
}

function paymentGateway($alias)
{
    $paymentGateway = PaymentGateway::where('alias', $alias)->first();
    return $paymentGateway;
}

function curl_get_file_contents($URL)
{
    $c = curl_init();
    curl_setopt($c, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($c, CURLOPT_URL, $URL);
    $contents = curl_exec($c);
    curl_close($c);
    if ($contents) {
        return $contents;
    } else {
        return false;
    }
}

function array_to_object($array)
{
    return json_decode(json_encode($array), false);
}

function array_diff_key_objects($obj1, $obj2)
{
    return array_diff_key((array) $obj1, (array) $obj2);
}

function subscription()
{
    return SubscriptionManager::subscription();
}

function price($price)
{
    return number_format($price, 2);
}

function priceFormat($price)
{
    return number_format((float) $price, 2, '.', '');
}

function priceSymbol($price)
{
    if (settings('currency')->position == 1) {
        return settings('currency')->symbol . price($price);
    } else {
        return price($price) . settings('currency')->symbol;
    }
}

function priceCode($price)
{
    if (settings('currency')->position == 1) {
        return settings('currency')->code . ' ' . price($price);
    } else {
        return price($price) . ' ' . settings('currency')->code;
    }
}

function priceSymbolCode($price)
{
    if (settings('currency')->position == 1) {
        return settings('currency')->code . ' ' . settings('currency')->symbol . price($price);
    } else {
        return price($price) . settings('currency')->symbol . ' ' . settings('currency')->code;
    }
}

function formatInterval($interval)
{
    if ($interval == \App\Models\Plan::INTERVAL_DAILY) {
        return lang('daily', 'plans');
    } elseif ($interval == \App\Models\Plan::INTERVAL_MONTHLY) {
        return lang('monthly', 'plans');
    } elseif ($interval == \App\Models\Plan::INTERVAL_YEARLY) {
        return lang('yearly', 'plans');
    }
    return '';
}

function addPlanInterval($date, int $interval, int $cycles = 1)
{
    $baseDate = $date instanceof \Carbon\Carbon
        ? $date->copy()
        : \Carbon\Carbon::parse($date);

    return match ($interval) {
        \App\Models\Plan::INTERVAL_DAILY => $baseDate->addDays($cycles),
        \App\Models\Plan::INTERVAL_YEARLY => $baseDate->addYears($cycles),
        default => $baseDate->addMonths($cycles),
    };
}

function planButton($plan, ?int $trialDays = null)
{
    $button = "";
    $buttonText = lang($trialDays !== null && !$plan->isFree() ? 'Subscribe Now' : 'Subscribe', 'plans');
    $trialCtaText = $trialDays > 0 && !$plan->isFree() ? "Start {$trialDays}-Day Free Trial" : null;
    $buttonClass = $plan->isFeatured() ? 'ldp-btn-gradient' : 'ldp-btn-gradient-secondary';
    $planName = htmlspecialchars((string) $plan->name, ENT_QUOTES, 'UTF-8');
    if (!$plan->isForGuests()) {
        $loginUrl = route('login', $trialCtaText ? ['return_to' => route('pricing')] : []);
        $button = '<a href="' . e($loginUrl) . '"
        class="btn ' . $buttonClass . ' w-100">' . e($trialCtaText ?? $buttonText) . '</a>';
    }
    if (auth()->user()) {
        $user = authUser();
        $subscription = $user->subscription;
        $currentPlanButtonText = lang('Current Plan', 'plans');
        $hasInactiveSubscription = $user->isSubscribed()
            && ($subscription->isExpired() || $subscription->isCancelled());
        $hasResumeableSubscription = $user->isSubscribed()
            && $plan->id == $subscription->plan->id
            && $subscription->isCancelScheduled();
        if ($user->isSubscribed() && $plan->id == $subscription->plan->id && $subscription->isFree()) {
            $button = '<button type="button" class="btn ' . $buttonClass . ' w-100 disabled" disabled>' . $currentPlanButtonText . '</button>';
        } elseif ($hasResumeableSubscription) {
            $buttonText = lang('Resume Plan', 'account');
            $button = '<a href="' . route('user.settings.billing') . '"
        class="btn ' . $buttonClass . ' w-100">' . $buttonText . '</a>';
        } elseif ($hasInactiveSubscription && $plan->id == $subscription->plan->id) {
            $buttonText = lang('Resubscribe', 'plans');
            $type = "subscribe";
            $action = route('subscribe', [$plan->id, $type]);
            $metaPixelPayload = htmlspecialchars(json_encode([
                'content_ids' => [$plan->id],
                'content_name' => $plan->name,
                'content_type' => 'product',
                'currency' => 'USD',
                'value' => (float) $plan->price,
            ]), ENT_QUOTES, 'UTF-8');
            $token = csrf_token();
            $button = '<form action="' . $action . '" method="POST"><input type="hidden" name="_token" value="' . $token . '">
            <button type="button" class="btn ' . $buttonClass . ' w-100 plan-action-confirm" data-bs-toggle="modal" data-bs-target="#planActionConfirmModal" data-plan-action="' . htmlspecialchars($buttonText, ENT_QUOTES, 'UTF-8') . '" data-plan-name="' . $planName . '" data-meta-pixel-event="AddToCart" data-meta-pixel-payload="' . $metaPixelPayload . '">' . $buttonText . '</button>
            </form>';
        } elseif (
            $user->isSubscribed()
            && $plan->id == $subscription->plan->id
            && !$subscription->isCancelScheduled()
            && !$subscription->isAboutToExpire()
        ) {
            $button = '<button type="button" class="btn ' . $buttonClass . ' w-100 disabled" disabled>' . $currentPlanButtonText . '</button>';
        } else {
            $type = "subscribe";
            if ($user->isSubscribed() && !$hasInactiveSubscription) {
                if ($plan->id == $subscription->plan->id && $subscription->isAboutToExpire()) {
                    $buttonText = lang('Renew', 'plans');
                    $type = "renew";
                } elseif ($plan->id != $subscription->plan->id && $plan->price < $subscription->plan->price &&
                    $plan->interval <= $subscription->plan->interval) {
                    $buttonText = lang('Downgrade', 'plans');
                    $type = "downgrade";
                } elseif ($plan->id != $subscription->plan->id) {
                    $buttonText = lang('Upgrade', 'plans');
                    $type = "upgrade";
                }
            }
            $showTrial = $trialCtaText !== null && in_array($type, ['subscribe', 'upgrade'], true);
            $ctaText = $showTrial ? $trialCtaText
                : ($trialDays !== null && $type === 'upgrade' ? lang('Upgrade Plan', 'plans') : $buttonText);
            $action = route('subscribe', [$plan->id, $type]);
            $metaPixelPayload = htmlspecialchars(json_encode([
                'content_ids' => [$plan->id],
                'content_name' => $plan->name,
                'content_type' => 'product',
                'currency' => 'USD',
                'value' => (float) $plan->price,
            ]), ENT_QUOTES, 'UTF-8');
            $token = csrf_token();
            $button = '<form action="' . $action . '" method="POST"><input type="hidden" name="_token" value="' . $token . '">
            <button type="button" class="btn ' . $buttonClass . ' w-100 plan-action-confirm" data-bs-toggle="modal" data-bs-target="#planActionConfirmModal" data-plan-action="' . htmlspecialchars($buttonText, ENT_QUOTES, 'UTF-8') . '" data-plan-trial-days="' . ($showTrial ? $trialDays : 0) . '" data-plan-name="' . $planName . '" data-meta-pixel-event="AddToCart" data-meta-pixel-payload="' . $metaPixelPayload . '">' . htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8') . '</button>
            </form>';
        }
    }
    return $button;
}

function engine($alias)
{
    return Engine::where('alias', $alias)
        ->active()->first();
}

function jsonError($error)
{
    return response()->json(['error' => $error]);
}

function getLocale()
{
    return App::getLocale();
}

function storageProvider($alias = null)
{
    if ($alias) {
        $storageProvider = StorageProvider::where('alias', $alias)->first();
        if ($storageProvider) {
            return $storageProvider;
        }
    }
    $storageProvider = StorageProvider::default()->first();
    return $storageProvider;
}

function getLinkFromStorageProvider($filePath)
{
    $storageProvider = storageProvider();
    
    // If no storage provider is configured, return local asset path
    if (!$storageProvider) {
        return asset($filePath);
    }
    
    if ($storageProvider->isLocal()) {
        return asset($filePath);
    } elseif ($storageProvider->isStorj()) {
        $filePath = $filePath . '?wrap=0';
    }
    return $storageProvider->credentials->url . '/' . $filePath;
}

function formatBytes($bytes, $precision = 2)
{
    if ($bytes) {
        $units = [admin_lang('B'), admin_lang('KB'), admin_lang('MB'),
            admin_lang('GB'), admin_lang('TB'), admin_lang('PB')];
        $index = floor(log($bytes, 1024));
        $size = round($bytes / pow(1024, $index), $precision);
        return sprintf('%s %s', $size, $units[$index]);

    }
    return $bytes;
}

/**
 * Upload a file to the configured storage provider
 * 
 * @param \Illuminate\Http\UploadedFile $file The uploaded file
 * @param string $location The directory path (e.g., 'scripts/excel')
 * @param string|null $disk The disk to use (optional, will use storage provider if null)
 * @param string|null $specificName Custom filename (optional)
 * @param string|null $old Old file path to delete (optional)
 * @return string The stored file path
 * @throws \Exception
 */
function storageFileUpload($file, $location, $disk = null, $specificName = null, $old = null)
{
    $storageProvider = storageProvider();
    
    if (!$storageProvider) {
        throw new \Exception(translate('Unavailable storage provider'));
    }
    
    if (!empty($old)) {
        removeFileFromStorage($old);
    }
    
    $filename = generateUniqueFileName($file, $specificName);
    $filePath = $location . '/' . $filename;
    
    Storage::disk($storageProvider->alias)->put($filePath, fopen($file, 'r+'), 'public');
    
    return $filePath;
}

/**
 * Get the full URL for a file stored in the storage provider
 * 
 * @param string $path The file path
 * @return string The full URL
 * @throws \Exception
 */
function storageAsset($path)
{
    $storageProvider = storageProvider();
    
    if (!$storageProvider) {
        throw new \Exception(translate('Unavailable storage provider'));
    }
    
    $path = ltrim($path, '/'); // avoid leading slash issues
    
    return Storage::disk($storageProvider->alias)->url($path);
}

/**
 * Remove a file from the storage provider
 * 
 * @param string $path The file path to delete
 * @return bool True if successful
 */
function removeFileFromStorage($path)
{
    $storageProvider = storageProvider();
    
    $disk = Storage::disk($storageProvider->alias);
    if ($disk->has($path)) {
        $disk->delete($path);
    }
    
    return true;
}

/**
 * Generate a unique filename for uploaded files
 * 
 * @param \Illuminate\Http\UploadedFile $file The uploaded file
 * @param string|null $specificName Custom filename (optional)
 * @return string The generated filename
 */
function generateUniqueFileName($file, $specificName = null)
{
    if ($specificName) {
        return $specificName;
    }
    
    $extension = $file->getClientOriginalExtension();
    return date('YmdHis') . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
}

/**
 * Check if the current user can access restricted features
 * 
 * @return bool True if user can access, false otherwise
 */
function canAccessFeature(): bool
{
    $allowedEmails = env('FEATURE_ACCESS_EMAILS');
    
    // If no restriction is set, allow all users
    if (empty($allowedEmails)) {
        return true;
    }
    
    // Get the authenticated user
    $user = authUser();
    if (!$user) {
        return false;
    }
    
    // Parse comma-separated email list
    $emailList = array_map('trim', explode(',', $allowedEmails));
    
    // Check if user's email is in the allowed list
    return in_array($user->email, $emailList, true);
}

/**
 * Check if the current user can access the Strategy Performance Table tool
 * 
 * @return bool True if user can access, false otherwise
 */
function canAccessStrategyPerformanceTable(): bool
{
    return (bool) authAdmin();
}
