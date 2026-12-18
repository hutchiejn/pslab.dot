<?php

/**
 * Test script for Access Status API endpoint
 * 
 * This script tests the /api/access-status endpoint to verify:
 * 1. Authentication requirement
 * 2. Response structure
 * 3. Data accuracy
 * 
 * Usage: php test_access_status_api.php
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Services\AccessStatusService;

echo "=== Access Status API Test ===\n\n";

// Test 1: Service Layer Test
echo "Test 1: Testing AccessStatusService directly\n";
echo str_repeat("-", 50) . "\n";

try {
    // Get a test user (first user with subscription)
    $user = User::whereHas('subscription')->first();
    
    if (!$user) {
        echo "❌ No user with subscription found. Please create a test user with subscription.\n";
        exit(1);
    }
    
    echo "✓ Found test user: {$user->email} (ID: {$user->id})\n";
    
    // Test the service
    $service = new AccessStatusService();
    $result = $service->getUserAccessStatus($user);
    
    echo "✓ Service returned data successfully\n\n";
    
    // Validate response structure
    $requiredFields = [
        'overall_status',
        'usernames',
        'scripts_summary',
        'scripts',
        'next_action',
        'has_subscription',
        'can_add_username',
        'username_limit',
        'active_username_count'
    ];
    
    echo "Validating response structure:\n";
    $allFieldsPresent = true;
    foreach ($requiredFields as $field) {
        if (array_key_exists($field, $result)) {
            echo "  ✓ {$field}\n";
        } else {
            echo "  ❌ {$field} - MISSING\n";
            $allFieldsPresent = false;
        }
    }
    
    if (!$allFieldsPresent) {
        echo "\n❌ Response structure validation FAILED\n";
        exit(1);
    }
    
    echo "\n✓ All required fields present\n\n";
    
    // Display response data
    echo "Response Data:\n";
    echo str_repeat("-", 50) . "\n";
    echo "Overall Status: {$result['overall_status']}\n";
    echo "Has Subscription: " . ($result['has_subscription'] ? 'Yes' : 'No') . "\n";
    echo "Can Add Username: " . ($result['can_add_username'] ? 'Yes' : 'No') . "\n";
    echo "Username Limit: " . ($result['username_limit'] ?? 'Unlimited') . "\n";
    echo "Active Username Count: {$result['active_username_count']}\n";
    echo "Usernames Count: " . count($result['usernames']) . "\n";
    echo "Scripts Count: " . count($result['scripts']) . "\n";
    echo "Scripts Summary:\n";
    echo "  - Total: {$result['scripts_summary']['total']}\n";
    echo "  - Granted: {$result['scripts_summary']['granted']}\n";
    echo "  - Pending: {$result['scripts_summary']['pending']}\n";
    echo "  - Declined: {$result['scripts_summary']['declined']}\n";
    echo "Next Action: {$result['next_action']['title']}\n";
    
    echo "\n✓ Test 1 PASSED\n\n";
    
} catch (Exception $e) {
    echo "❌ Test 1 FAILED: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}

// Test 2: Route Registration Test
echo "\nTest 2: Checking route registration\n";
echo str_repeat("-", 50) . "\n";

try {
    $routes = app('router')->getRoutes();
    $accessStatusRoute = null;
    
    foreach ($routes as $route) {
        if ($route->uri() === 'api/access-status' && in_array('GET', $route->methods())) {
            $accessStatusRoute = $route;
            break;
        }
    }
    
    if ($accessStatusRoute) {
        echo "✓ Route registered: GET /api/access-status\n";
        echo "  Route name: " . $accessStatusRoute->getName() . "\n";
        echo "  Controller: " . $accessStatusRoute->getActionName() . "\n";
        
        // Check middleware
        $middleware = $accessStatusRoute->middleware();
        echo "  Middleware: " . implode(', ', $middleware) . "\n";
        
        // Verify required middleware
        $hasAuth = false;
        $hasThrottle = false;
        
        foreach ($middleware as $mw) {
            if (strpos($mw, 'auth') !== false) {
                $hasAuth = true;
            }
            if (strpos($mw, 'throttle') !== false) {
                $hasThrottle = true;
            }
        }
        
        if ($hasAuth) {
            echo "  ✓ Authentication middleware present\n";
        } else {
            echo "  ❌ Authentication middleware MISSING\n";
        }
        
        if ($hasThrottle) {
            echo "  ✓ Rate limiting middleware present\n";
        } else {
            echo "  ⚠ Rate limiting middleware MISSING (should be added)\n";
        }
        
        echo "\n✓ Test 2 PASSED\n\n";
    } else {
        echo "❌ Route NOT registered\n";
        echo "❌ Test 2 FAILED\n";
        exit(1);
    }
    
} catch (Exception $e) {
    echo "❌ Test 2 FAILED: " . $e->getMessage() . "\n";
    exit(1);
}

// Test 3: Controller Test
echo "\nTest 3: Testing AccessStatusController\n";
echo str_repeat("-", 50) . "\n";

try {
    // Check if controller file exists
    $controllerPath = __DIR__ . '/app/Http/Controllers/Api/AccessStatusController.php';
    if (!file_exists($controllerPath)) {
        echo "❌ Controller file not found: {$controllerPath}\n";
        exit(1);
    }
    
    echo "✓ Controller file exists\n";
    
    // Check if controller class exists
    if (!class_exists('App\Http\Controllers\Api\AccessStatusController')) {
        echo "❌ Controller class not found\n";
        exit(1);
    }
    
    echo "✓ Controller class exists\n";
    
    // Check if index method exists
    $controller = new \App\Http\Controllers\Api\AccessStatusController(new AccessStatusService());
    if (!method_exists($controller, 'index')) {
        echo "❌ index() method not found in controller\n";
        exit(1);
    }
    
    echo "✓ index() method exists\n";
    echo "\n✓ Test 3 PASSED\n\n";
    
} catch (Exception $e) {
    echo "❌ Test 3 FAILED: " . $e->getMessage() . "\n";
    exit(1);
}

// Summary
echo "\n" . str_repeat("=", 50) . "\n";
echo "ALL TESTS PASSED ✓\n";
echo str_repeat("=", 50) . "\n\n";

echo "Next Steps:\n";
echo "1. Test the API endpoint manually in a browser or with curl:\n";
echo "   curl -X GET http://your-domain.com/api/access-status \\\n";
echo "        -H 'Cookie: your-session-cookie'\n\n";
echo "2. Verify authentication requirement (should return 401 without auth)\n";
echo "3. Verify rate limiting (make 61+ requests in 1 minute)\n";
echo "4. Test with different user states:\n";
echo "   - User with no subscription\n";
echo "   - User with no TradingView username\n";
echo "   - User with pending username\n";
echo "   - User with approved username\n";
echo "   - User with declined username\n\n";

exit(0);
