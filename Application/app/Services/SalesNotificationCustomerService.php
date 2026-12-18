<?php

namespace App\Services;

use App\Models\Country;
use App\Models\Plan;
use App\Models\SalesNotificationCustomer;
use App\Models\SalesNotificationSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SalesNotificationCustomerService
{
    private const LOCAL_SOUND_DIRECTORY = 'sales-notifications/sounds';

    private ?Collection $recentSubscriptionsCountByPlan = null;

    private ?int $recentSubscriptionsBase = null;

    public function customers(): Collection
    {
        return SalesNotificationCustomer::query()
            ->with('plan:id,name,price,interval,is_visible')
            ->latest()
            ->get();
    }

    public function countries(): Collection
    {
        return Country::query()
            ->orderBy('name')
            ->get(['code', 'name']);
    }

    public function countryNamesForCustomers(Collection $customers): Collection
    {
        $countryCodes = $customers
            ->pluck('country_code')
            ->filter()
            ->map(fn ($countryCode) => strtoupper((string) $countryCode))
            ->unique()
            ->values()
            ->all();

        if ($countryCodes === []) {
            return collect();
        }

        return Country::query()
            ->whereIn('code', $countryCodes)
            ->pluck('name', 'code')
            ->mapWithKeys(fn ($name, $code) => [strtoupper((string) $code) => $name]);
    }

    public function plans(): Collection
    {
        return Plan::query()
            ->orderBy('price')
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'interval']);
    }

    public function settings(): SalesNotificationSetting
    {
        return SalesNotificationSetting::query()->first()
            ?? SalesNotificationSetting::query()->create(SalesNotificationSetting::defaultAttributes());
    }

    public function customerPayload(array $validated): array
    {
        $selectedPlan = $this->selectedPlanFromValidated($validated);

        return [
            'first_name' => trim((string) ($validated['first_name'] ?? '')),
            'last_name' => trim((string) ($validated['last_name'] ?? '')),
            'country_code' => strtoupper(trim((string) ($validated['country_code'] ?? ''))),
            'plan_id' => $selectedPlan?->id,
            'subscribed_plan' => trim((string) ($selectedPlan?->name ?? ($validated['subscribed_plan'] ?? ''))),
            'subscribed_price' => number_format(
                (float) ($selectedPlan?->price ?? ($validated['subscribed_price'] ?? 0)),
                2,
                '.',
                ''
            ),
            'rating' => max(1, min(5, (int) ($validated['rating'] ?? SalesNotificationCustomer::DEFAULT_RATING))),
        ];
    }

    public function transformSettings(SalesNotificationSetting $settings): array
    {
        $nameFormat = in_array(
            $settings->name_format,
            [SalesNotificationSetting::NAME_FORMAT_FULL, SalesNotificationSetting::NAME_FORMAT_INITIAL],
            true
        ) ? $settings->name_format : SalesNotificationSetting::NAME_FORMAT_INITIAL;

        $positionVertical = in_array(
            $settings->position_vertical,
            [SalesNotificationSetting::POSITION_TOP, SalesNotificationSetting::POSITION_BOTTOM],
            true
        ) ? $settings->position_vertical : SalesNotificationSetting::POSITION_BOTTOM;

        $positionHorizontal = in_array(
            $settings->position_horizontal,
            [SalesNotificationSetting::POSITION_LEFT, SalesNotificationSetting::POSITION_RIGHT],
            true
        ) ? $settings->position_horizontal : SalesNotificationSetting::POSITION_LEFT;

        $mode = in_array(
            $settings->mode,
            [SalesNotificationSetting::MODE_MANUAL, SalesNotificationSetting::MODE_REAL],
            true
        ) ? $settings->mode : SalesNotificationSetting::MODE_MANUAL;

        return [
            'name_format' => $nameFormat,
            'position_vertical' => $positionVertical,
            'position_horizontal' => $positionHorizontal,
            'delay_seconds' => max(1, (int) $settings->delay_seconds),
            'display_seconds' => max(
                1,
                (int) ($settings->display_seconds ?? SalesNotificationSetting::defaultAttributes()['display_seconds'])
            ),
            'limit_once_per_ip' => (bool) ($settings->limit_once_per_ip
                ?? SalesNotificationSetting::defaultAttributes()['limit_once_per_ip']),
            'recent_subscriptions_base' => max(
                1,
                (int) ($settings->recent_subscriptions_base ?? SalesNotificationSetting::DEFAULT_RECENT_SUBSCRIPTIONS_BASE)
            ),
            'sound_url' => $this->soundUrl($settings->sound_path),
            'is_enabled' => (bool) $settings->is_enabled,
            'mode' => $mode,
            'position' => $positionVertical . '-' . $positionHorizontal,
        ];
    }

    public function updateSettings(
        array $validated,
        ?UploadedFile $soundFile = null,
        bool $removeSound = false
    ): bool {
        $settings = $this->settings();
        $soundPath = $settings->sound_path;

        if ($soundFile) {
            $soundPath = $this->storeSoundFile($soundFile, $soundPath);
        } elseif ($removeSound && !empty($soundPath)) {
            $this->deleteSoundFile($soundPath);
            $soundPath = null;
        }

        return $settings->update([
            'name_format' => $validated['name_format'],
            'position_vertical' => $validated['position_vertical'],
            'position_horizontal' => $validated['position_horizontal'],
            'delay_seconds' => (int) $validated['delay_seconds'],
            'display_seconds' => (int) $validated['display_seconds'],
            'limit_once_per_ip' => (bool) (int) $validated['limit_once_per_ip'],
            'recent_subscriptions_base' => (int) $validated['recent_subscriptions_base'],
            'sound_path' => $soundPath,
            'is_enabled' => (bool) (int) $validated['is_enabled'],
            'mode' => $validated['mode'],
        ]);
    }

    public function popupNotifications(
        Collection $customers,
        Collection $countryNames,
        string $nameFormat,
        Request $request,
        ?User $viewer = null
    ): Collection {
        $currentPlan = $this->activeViewerPlan($viewer);
        $isUpgradeMode = !is_null($currentPlan);
        $displayedCustomerIds = $this->shouldLimitOncePerIp()
            ? $this->displayedNotificationIdsForVisitor($request)
            : [];
        $visibleCustomers = $this->visibleCustomersForViewer($customers, $currentPlan)
            ->reject(fn (SalesNotificationCustomer $customer): bool => in_array(
                (int) $customer->id,
                $displayedCustomerIds,
                true
            ))
            ->shuffle()
            ->values();

        if ($visibleCustomers->isEmpty()) {
            return collect();
        }

        $monthlyStartingPrice = $visibleCustomers->contains(fn (SalesNotificationCustomer $customer) => !$customer->plan?->is_visible)
            ? Plan::visible()->monthly()->notFree()->where('price', '>', 0)->min('price')
            : null;

        return $visibleCustomers
            ->map(fn (SalesNotificationCustomer $customer): array => $this->transformCustomer(
                $customer,
                $nameFormat,
                $countryNames,
                $request,
                $isUpgradeMode,
                $monthlyStartingPrice === null ? null : (float) $monthlyStartingPrice
            ))
            ->values();
    }

    public function transformCustomer(
        SalesNotificationCustomer $customer,
        string $nameFormat,
        Collection $countryNames,
        Request $request,
        bool $isUpgradeMode = false,
        ?float $monthlyStartingPrice = null
    ): array {
        $countryCode = strtoupper((string) $customer->country_code);
        $countryName = $countryNames->get($countryCode, $countryCode);
        $plan = $customer->plan;
        $currency = settings('currency');
        $currencySymbol = $currency->symbol ?? '$';
        $amount = $plan?->is_visible ? (float) $plan->price : $monthlyStartingPrice;
        $planPrice = '';

        if ($amount !== null) {
            $formattedAmount = price($amount);
            $planPrice = (int) ($currency->position ?? 1) === 1
                ? $currencySymbol . $formattedAmount
                : $formattedAmount . $currencySymbol;

            if (!$plan?->is_visible) {
                $planPrice = 'Monthly plans from ' . $planPrice;
            }
        }

        return [
            'id' => $customer->id,
            'avatar' => $customer->avatarInitials(),
            'name' => $customer->formattedName($nameFormat),
            'country_code' => $countryCode,
            'country_name' => $countryName,
            'flag' => Country::flagEmojiFromCode($countryCode),
            'flag_image' => Country::flagImageUrlFromCode($countryCode, '24x18'),
            'product_name' => $plan?->name ?: $customer->subscribed_plan,
            'rating' => max(1, min(5, (int) ($customer->rating ?? SalesNotificationCustomer::DEFAULT_RATING))),
            'recent_subscriptions_count' => $this->recentSubscriptionsCountForCustomer($customer, $request),
            'price' => $planPrice,
            'activity_verb' => $isUpgradeMode ? 'upgrade' : 'subscribe',
            'activity_past_tense' => $isUpgradeMode ? 'upgraded' : 'subscribed',
            'display_url' => route('api.sales-notifications.displayed', [
                'salesNotificationCustomer' => $customer->id,
            ]),
        ];
    }

    public function markNotificationAsDisplayed(SalesNotificationCustomer $customer, Request $request): void
    {
        if (!$this->shouldLimitOncePerIp()) {
            return;
        }

        $displayedCustomerIds = $this->displayedNotificationIdsForVisitor($request);
        $customerId = (int) $customer->id;

        if (in_array($customerId, $displayedCustomerIds, true)) {
            return;
        }

        $displayedCustomerIds[] = $customerId;

        Cache::put(
            $this->displayedNotificationsCacheKey($request),
            array_values(array_unique(array_map('intval', $displayedCustomerIds))),
            now()->endOfDay()
        );
    }

    private function visibleCustomersForViewer(Collection $customers, ?Plan $currentPlan): Collection
    {
        if (is_null($currentPlan)) {
            return $customers;
        }

        return $customers
            ->filter(function (SalesNotificationCustomer $customer) use ($currentPlan): bool {
                if (!$customer->plan) {
                    return false;
                }

                return $this->isPlanAboveCurrent($customer->plan, $currentPlan);
            })
            ->values();
    }

    private function activeViewerPlan(?User $viewer): ?Plan
    {
        if (!$viewer) {
            return null;
        }

        // Only an active subscription should switch the popup into upgrade mode.
        // Expired or cancelled subscriptions intentionally fall back to the
        // normal subscriber-less behavior.
        $activeSubscription = Subscription::query()
            ->with('plan:id,name,price,interval,is_free')
            ->where('user_id', $viewer->id)
            ->active()
            ->orderByDesc('id')
            ->first();

        if (!$activeSubscription || !$activeSubscription->plan) {
            return null;
        }

        return $activeSubscription->plan;
    }

    private function isPlanAboveCurrent(Plan $candidatePlan, Plan $currentPlan): bool
    {
        $candidatePrice = (float) $candidatePlan->price;
        $currentPrice = (float) $currentPlan->price;

        if ($candidatePrice > $currentPrice) {
            return true;
        }

        if ($candidatePrice < $currentPrice) {
            return false;
        }

        // Keep upgrade detection aligned with the rest of the subscription flow:
        // higher price wins first, and a longer interval only breaks price ties.
        return (int) $candidatePlan->id !== (int) $currentPlan->id
            && (int) $candidatePlan->interval > (int) $currentPlan->interval;
    }

    private function recentSubscriptionsCountForCustomer(SalesNotificationCustomer $customer, Request $request): int
    {
        $baseCount = $this->baseRecentSubscriptionsCountForCustomer($customer);
        $visitorOffset = $this->visitorOffsetForCustomer($customer, $request);

        return $baseCount + $visitorOffset;
    }

    private function baseRecentSubscriptionsCountForCustomer(SalesNotificationCustomer $customer): int
    {
        $base = $this->recentSubscriptionsBase();
        $planKey = $this->recentSubscriptionsKeyForCustomer($customer);

        if ($this->recentSubscriptionsCountByPlan === null) {
            $this->recentSubscriptionsCountByPlan = $this->customers()
                ->groupBy(fn (SalesNotificationCustomer $customer) => $this->recentSubscriptionsKeyForCustomer($customer))
                ->map(fn (Collection $customersForPlan): int => $base + max(0, $customersForPlan->count() - 1));
        }

        return (int) $this->recentSubscriptionsCountByPlan->get($planKey, $base);
    }

    private function visitorOffsetForCustomer(SalesNotificationCustomer $customer, Request $request): int
    {
        $seed = $this->visitorSeed($request) . '|' . $this->recentSubscriptionsKeyForCustomer($customer);
        $hash = sprintf('%u', crc32($seed));

        return (int) $hash % 6;
    }

    private function visitorSeed(Request $request): string
    {
        $sessionId = $request->hasSession() ? (string) $request->session()->getId() : '';
        $ipAddress = (string) $request->ip();

        return trim($ipAddress . '|' . $sessionId, '|');
    }

    private function recentSubscriptionsBase(): int
    {
        if ($this->recentSubscriptionsBase !== null) {
            return $this->recentSubscriptionsBase;
        }

        $this->recentSubscriptionsBase = max(
            1,
            (int) ($this->settings()->recent_subscriptions_base ?? SalesNotificationSetting::DEFAULT_RECENT_SUBSCRIPTIONS_BASE)
        );

        return $this->recentSubscriptionsBase;
    }

    private function displayedNotificationIdsForVisitor(Request $request): array
    {
        $displayedCustomerIds = Cache::get($this->displayedNotificationsCacheKey($request), []);

        if (!is_array($displayedCustomerIds)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $displayedCustomerIds),
            fn (int $customerId): bool => $customerId > 0
        )));
    }

    private function displayedNotificationsCacheKey(Request $request): string
    {
        $ipAddress = trim((string) $request->ip());
        $settingsVersion = (string) optional($this->settings()->updated_at)->timestamp;

        if ($ipAddress === '') {
            $ipAddress = 'unknown';
        }

        return 'sales-notifications:displayed:' . now()->format('Y-m-d') . ':' . sha1($ipAddress . '|' . $settingsVersion);
    }

    private function shouldLimitOncePerIp(): bool
    {
        return (bool) ($this->settings()->limit_once_per_ip
            ?? SalesNotificationSetting::defaultAttributes()['limit_once_per_ip']);
    }

    private function soundUrl(?string $soundPath): ?string
    {
        $soundPath = trim((string) $soundPath);

        if ($soundPath === '') {
            return null;
        }

        return getLinkFromStorageProvider($soundPath);
    }

    private function storeSoundFile(UploadedFile $soundFile, ?string $existingSoundPath): string
    {
        $storageProvider = storageProvider();

        if ($storageProvider && !$storageProvider->isLocal()) {
            return storageFileUpload(
                $soundFile,
                'sales-notifications/sounds',
                null,
                null,
                $existingSoundPath
            );
        }

        $this->deleteLocalSoundFile($existingSoundPath);

        $relativeDirectory = self::LOCAL_SOUND_DIRECTORY;
        $absoluteDirectory = $this->publicWebrootPath($relativeDirectory);

        if (!File::exists($absoluteDirectory)) {
            File::makeDirectory($absoluteDirectory, 0775, true);
        }

        $filename = Str::random(15) . '_' . time() . '.' . $soundFile->getClientOriginalExtension();

        $soundFile->move($absoluteDirectory, $filename);

        return $relativeDirectory . '/' . $filename;
    }

    private function deleteSoundFile(?string $soundPath): void
    {
        $soundPath = trim((string) $soundPath);

        if ($soundPath === '') {
            return;
        }

        $storageProvider = storageProvider();

        if (!$storageProvider || $storageProvider->isLocal()) {
            $this->deleteLocalSoundFile($soundPath);

            return;
        }

        if ($storageProvider) {
            removeFileFromStorage($soundPath);
        }
    }

    private function deleteLocalSoundFile(?string $soundPath): void
    {
        $soundPath = trim((string) $soundPath);

        if ($soundPath === '') {
            return;
        }

        $absoluteSoundPath = $this->publicWebrootPath($soundPath);

        removeFile($absoluteSoundPath);

        if ($absoluteSoundPath !== $soundPath) {
            removeFile($soundPath);
        }
    }

    private function publicWebrootPath(string $path = ''): string
    {
        $repositoryRoot = dirname(base_path());
        $normalizedPath = trim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

        if ($normalizedPath === '') {
            return $repositoryRoot;
        }

        // This project serves public files from the repository root instead of
        // Laravel's default Application/public directory.
        return $repositoryRoot . DIRECTORY_SEPARATOR . $normalizedPath;
    }

    private function recentSubscriptionsKeyForCustomer(SalesNotificationCustomer $customer): string
    {
        if (!empty($customer->plan_id)) {
            return 'plan:' . (int) $customer->plan_id;
        }

        return 'name:' . $this->normalizedPlanKey($customer->subscribed_plan);
    }

    private function normalizedPlanKey(?string $subscribedPlan): string
    {
        return mb_strtolower(trim((string) $subscribedPlan));
    }

    private function selectedPlanFromValidated(array $validated): ?Plan
    {
        $planId = (int) ($validated['plan_id'] ?? 0);

        if ($planId < 1) {
            return null;
        }

        return Plan::query()->find($planId, ['id', 'name', 'price', 'interval']);
    }
}
