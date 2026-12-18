<?php

/**
 * Test script to verify AccessStatusComposer is working correctly
 * Run: php test_view_composer.php
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Services\AccessStatusService;
use App\View\Composers\AccessStatusComposer;

echo "=== Testing AccessStatusComposer ===\n\n";

// Find a user with TradingView usernames
$user = User::whereHas('tradingview_usernames')->first();

if (!$user) {
    echo "No user found with TradingView usernames. Testing with user ID 1...\n";
    $user = User::find(1);
}

if (!$user) {
    echo "ERROR: No users found in database.\n";
    exit(1);
}

echo "Testing with User ID: {$user->id}\n";
echo "User Email: {$user->email}\n\n";

// Test the service directly
echo "--- Testing AccessStatusService ---\n";
$service = new AccessStatusService();
$statusData = $service->getUserAccessStatus($user);

echo "Overall Status: {$statusData['overall_status']}\n";
echo "Has Subscription: " . ($statusData['has_subscription'] ? 'Yes' : 'No') . "\n";
echo "Username Count: " . count($statusData['usernames']) . "\n";
echo "Scripts Summary: {$statusData['scripts_summary']['total']} total, ";
echo "{$statusData['scripts_summary']['granted']} granted, ";
echo "{$statusData['scripts_summary']['pending']} pending\n\n";

// Test the composer
echo "--- Testing AccessStatusComposer ---\n";
$composer = new AccessStatusComposer($service);

// Mock a view
$view = Mockery::mock(Illuminate\View\View::class);
$capturedData = [];

$view->shouldReceive('with')
    ->once()
    ->andReturnUsing(function($data) use (&$capturedData, $view) {
        $capturedData = $data;
        return $view;
    });

// Simulate authenticated user
auth()->login($user);

// Compose the view
$composer->compose($view);

echo "Composer provided data:\n";
echo "  accessStatus: {$capturedData['accessStatus']}\n";
echo "  accessStatusText: {$capturedData['accessStatusText']}\n\n";

// Verify consistency
if ($capturedData['accessStatus'] === $statusData['overall_status']) {
    echo "✓ SUCCESS: Composer status matches service status\n";
} else {
    echo "✗ ERROR: Status mismatch!\n";
    echo "  Service: {$statusData['overall_status']}\n";
    echo "  Composer: {$capturedData['accessStatus']}\n";
}

echo "\n=== Test Complete ===\n";
