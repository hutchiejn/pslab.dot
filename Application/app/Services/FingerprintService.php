<?php

namespace App\Services;

use App\Models\BrowserFingerprint;
use App\Models\ToolUsageLog;
use App\Models\DailyToolUsage;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Service for managing browser fingerprints and usage tracking
 * 
 * Prevents abuse through:
 * - Browser fingerprinting (survives IP changes, VPN, incognito)
 * - IP tracking (fallback)
 * - User account tracking
 * - Daily usage limits with midnight reset
 */
class FingerprintService
{
    // Usage limits - configurable via environment variables
    const SUBSCRIBED_UNLIMITED = -1;  // Unlimited for subscribers

    /**
     * Get the usage limit for guest users (not logged in)
     */
    protected function getGuestLimit(): int
    {
        return (int) config('app.tool_guest_limit', 3);
    }

    /**
     * Get the usage limit for logged-in users without subscription
     */
    protected function getLoggedLimit(): int
    {
        return (int) config('app.tool_logged_limit', 10);
    }

    /**
     * Record or update browser fingerprint
     */
    public function recordFingerprint(
        string $fingerprintHash,
        ?array $fingerprintData = null,
        ?int $userId = null
    ): BrowserFingerprint {
        $fingerprint = BrowserFingerprint::firstOrNew([
            'fingerprint_hash' => $fingerprintHash,
        ]);

        if ($fingerprint->exists) {
            $fingerprint->update([
                'last_seen_at' => now(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'user_id' => $userId ?? $fingerprint->user_id,
            ]);
        } else {
            $fingerprint->fill([
                'fingerprint_data' => $fingerprintData,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'user_id' => $userId,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ])->save();
        }

        return $fingerprint;
    }

    /**
     * Check if fingerprint is blocked
     */
    public function isBlocked(string $fingerprintHash): bool
    {
        return BrowserFingerprint::where('fingerprint_hash', $fingerprintHash)
            ->where('is_blocked', true)
            ->exists();
    }

    /**
     * Log tool usage
     */
    public function logUsage(
        string $toolName,
        string $action,
        ?string $fingerprintHash = null,
        ?int $userId = null,
        ?array $requestData = null
    ): void {
        $isSubscribed = false;
        
        if ($userId) {
            $user = \App\Models\User::find($userId);
            $isSubscribed = $user && $user->subscription()->active()->exists();
        }

        ToolUsageLog::create([
            'tool_name' => $toolName,
            'action' => $action,
            'user_id' => $userId,
            'fingerprint_hash' => $fingerprintHash,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'request_data' => $requestData,
            'is_subscribed' => $isSubscribed,
            'created_at' => now(),
        ]);

        // Update daily usage summary
        $this->updateDailyUsage($toolName, $fingerprintHash, $userId, $isSubscribed);
    }

    /**
     * Update daily usage summary for quick lookups
     */
    protected function updateDailyUsage(
        string $toolName,
        ?string $fingerprintHash,
        ?int $userId,
        bool $isSubscribed
    ): void {
        $today = Carbon::today();

        // Track by fingerprint (primary)
        if ($fingerprintHash) {
            DailyToolUsage::updateOrCreate(
                [
                    'usage_date' => $today,
                    'tool_name' => $toolName,
                    'identifier_type' => 'fingerprint',
                    'identifier_value' => $fingerprintHash,
                ],
                [
                    'is_subscribed' => $isSubscribed,
                ]
            )->increment('usage_count');
        }

        // Track by user (secondary)
        if ($userId) {
            DailyToolUsage::updateOrCreate(
                [
                    'usage_date' => $today,
                    'tool_name' => $toolName,
                    'identifier_type' => 'user',
                    'identifier_value' => (string) $userId,
                ],
                [
                    'is_subscribed' => $isSubscribed,
                ]
            )->increment('usage_count');
        }

        // Track by IP (fallback)
        DailyToolUsage::updateOrCreate(
            [
                'usage_date' => $today,
                'tool_name' => $toolName,
                'identifier_type' => 'ip',
                'identifier_value' => request()->ip(),
            ],
            [
                'is_subscribed' => $isSubscribed,
            ]
        )->increment('usage_count');
    }

    /**
     * Check usage limit and return remaining uses
     * 
     * @return array ['allowed' => bool, 'remaining' => int, 'limit' => int, 'reason' => string]
     */
    public function checkUsageLimit(
        string $toolName,
        ?string $fingerprintHash = null,
        ?int $userId = null
    ): array {
        // Check if tools are in free mode (no limits)
        if (config('app.tools_free_mode', false)) {
            return [
                'allowed' => true,
                'remaining' => -1,
                'limit' => self::SUBSCRIBED_UNLIMITED,
                'reason' => 'free_mode',
                'used' => 0,
            ];
        }

        // Check if subscribed
        $isSubscribed = false;
        if ($userId) {
            $user = \App\Models\User::find($userId);
            $isSubscribed = $user && $user->subscription()->active()->exists();
        }

        // Unlimited for subscribers
        if ($isSubscribed) {
            return [
                'allowed' => true,
                'remaining' => -1,
                'limit' => self::SUBSCRIBED_UNLIMITED,
                'reason' => 'subscribed',
                'used' => 0,
            ];
        }

        $today = Carbon::today();

        // For logged-in users, track by user ID (separate from guest usage)
        if ($userId) {
            $limit = $this->getLoggedLimit();
            
            $usage = DailyToolUsage::where('usage_date', $today)
                ->where('tool_name', $toolName)
                ->where('identifier_type', 'user')
                ->where('identifier_value', (string) $userId)
                ->first();

            $usageCount = $usage ? $usage->usage_count : 0;
            $remaining = max(0, $limit - $usageCount);

            return [
                'allowed' => $usageCount < $limit,
                'remaining' => $remaining,
                'limit' => $limit,
                'reason' => 'authenticated',
                'used' => $usageCount,
            ];
        }

        // For guests, track by fingerprint (most reliable)
        $limit = $this->getGuestLimit();

        if ($fingerprintHash) {
            $fingerprintUsageCount = $this->getDailyUsageCount(
                $toolName,
                'fingerprint',
                $fingerprintHash,
                $today
            );
            $ipUsageCount = $this->getDailyUsageCount(
                $toolName,
                'ip',
                (string) request()->ip(),
                $today
            );
            $usageCount = max($fingerprintUsageCount, $ipUsageCount);
            $remaining = max(0, $limit - $usageCount);

            return [
                'allowed' => $usageCount < $limit,
                'remaining' => $remaining,
                'limit' => $limit,
                'reason' => 'anonymous_fingerprint_ip',
                'used' => $usageCount,
            ];
        }

        // Fallback to IP-based tracking for guests
        $usageCount = $this->getDailyUsageCount(
            $toolName,
            'ip',
            (string) request()->ip(),
            $today
        );
        $remaining = max(0, $limit - $usageCount);

        return [
            'allowed' => $usageCount < $limit,
            'remaining' => $remaining,
            'limit' => $limit,
            'reason' => 'ip_fallback',
            'used' => $usageCount,
        ];
    }

    private function getDailyUsageCount(
        string $toolName,
        string $identifierType,
        string $identifierValue,
        Carbon $usageDate
    ): int {
        $usage = DailyToolUsage::where('usage_date', $usageDate)
            ->where('tool_name', $toolName)
            ->where('identifier_type', $identifierType)
            ->where('identifier_value', $identifierValue)
            ->first();

        return $usage ? (int) $usage->usage_count : 0;
    }

    /**
     * Detect suspicious patterns and block if necessary
     */
    public function detectAbusePatterns(string $fingerprintHash): ?string
    {
        $recentLogs = ToolUsageLog::where('fingerprint_hash', $fingerprintHash)
            ->where('created_at', '>=', now()->subHour())
            ->get();

        // Check for rapid requests (more than 50 in an hour)
        if ($recentLogs->count() > 50) {
            return 'Excessive requests detected';
        }

        // Check for multiple IP addresses (VPN hopping)
        $uniqueIps = $recentLogs->pluck('ip_address')->unique();
        if ($uniqueIps->count() > 5) {
            return 'Multiple IP addresses detected (VPN abuse)';
        }

        // Check for pattern of hitting limits across multiple tools
        $toolsAtLimit = DailyToolUsage::where('usage_date', Carbon::today())
            ->where('identifier_type', 'fingerprint')
            ->where('identifier_value', $fingerprintHash)
            ->where('usage_count', '>=', $this->getLoggedLimit())
            ->count();

        if ($toolsAtLimit >= 3) {
            return 'Systematic limit abuse detected';
        }

        return null;
    }

    /**
     * Clean up old data (run daily via cron)
     */
    public function cleanupOldData(int $daysToKeep = 90): void
    {
        $cutoffDate = now()->subDays($daysToKeep);

        ToolUsageLog::where('created_at', '<', $cutoffDate)->delete();
        DailyToolUsage::where('usage_date', '<', $cutoffDate)->delete();
        
        // Clean up fingerprints not seen in 180 days
        BrowserFingerprint::where('last_seen_at', '<', now()->subDays(180))
            ->where('is_blocked', false)
            ->delete();
    }
}
