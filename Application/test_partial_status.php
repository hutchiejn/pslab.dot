<?php

/**
 * Test script to verify partial status works correctly
 * This simulates a user with both approved and pending usernames
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Models\TradingviewUsername;
use App\Services\AccessStatusService;

echo "=== Testing Partial Status Logic ===\n\n";

// Find the test user
$user = User::where('email', 'hutchiejn@gmail.com')->first();

if (!$user) {
    echo "ERROR: User not found\n";
    exit(1);
}

echo "User: {$user->name} ({$user->email})\n\n";

// Get current usernames
$usernames = TradingviewUsername::where('user_id', $user->id)
    ->whereNotIn('status', [TradingviewUsername::STATUS_REMOVED])
    ->get();

echo "=== Current Usernames ===\n";
foreach ($usernames as $username) {
    $statusName = match($username->status) {
        TradingviewUsername::STATUS_PENDING => 'PENDING',
        TradingviewUsername::STATUS_APPROVED => 'APPROVED',
        TradingviewUsername::STATUS_DECLINED => 'DECLINED',
        TradingviewUsername::STATUS_PARTIAL => 'PARTIAL',
        default => 'UNKNOWN'
    };
    echo "  - {$username->username}: {$statusName} (status={$username->status})\n";
}
echo "\n";

// Test the service
$service = new AccessStatusService();
$statusData = $service->getUserAccessStatus($user);

echo "=== Service Response ===\n";
echo "Overall Status: {$statusData['overall_status']}\n";
echo "Has Subscription: " . ($statusData['has_subscription'] ? 'Yes' : 'No') . "\n";
echo "Username Count: " . count($statusData['usernames']) . "\n\n";

// Check status logic
$hasApproved = $usernames->contains(fn($u) => $u->status === TradingviewUsername::STATUS_APPROVED);
$hasPending = $usernames->contains(fn($u) => $u->status === TradingviewUsername::STATUS_PENDING);
$hasDeclined = $usernames->contains(fn($u) => $u->status === TradingviewUsername::STATUS_DECLINED);

echo "=== Status Flags ===\n";
echo "Has Approved: " . ($hasApproved ? 'Yes' : 'No') . "\n";
echo "Has Pending: " . ($hasPending ? 'Yes' : 'No') . "\n";
echo "Has Declined: " . ($hasDeclined ? 'Yes' : 'No') . "\n\n";

echo "=== Expected Status ===\n";
if ($hasApproved && $hasPending) {
    echo "PARTIAL (has both approved and pending)\n";
} elseif ($hasApproved) {
    echo "APPROVED (only approved)\n";
} elseif ($hasPending) {
    echo "PENDING (only pending)\n";
} elseif ($hasDeclined) {
    echo "DECLINED (only declined)\n";
} else {
    echo "NOT-SUBMITTED (no usernames)\n";
}

echo "\n=== Verification ===\n";
if ($hasApproved && $hasPending && $statusData['overall_status'] === 'partial') {
    echo "✓ SUCCESS: Service correctly returns 'partial' status\n";
} elseif (!$hasApproved && $hasPending && $statusData['overall_status'] === 'pending') {
    echo "✓ SUCCESS: Service correctly returns 'pending' status\n";
} elseif ($hasApproved && !$hasPending && $statusData['overall_status'] === 'approved') {
    echo "✓ SUCCESS: Service correctly returns 'approved' status\n";
} else {
    echo "✗ MISMATCH: Expected different status\n";
    echo "  Expected: " . ($hasApproved && $hasPending ? 'partial' : ($hasApproved ? 'approved' : 'pending')) . "\n";
    echo "  Got: {$statusData['overall_status']}\n";
}

echo "\n=== Next Action ===\n";
echo "Type: {$statusData['next_action']['type']}\n";
echo "Title: {$statusData['next_action']['title']}\n";
echo "Description: {$statusData['next_action']['description']}\n";
