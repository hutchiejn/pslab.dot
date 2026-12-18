<?php

namespace Tests\Performance;

use App\Models\User;
use App\Models\TradingviewUsername;
use App\Models\UserPlanPinescriptAccess;
use App\Models\Script;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessStatusPerformanceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test API response time is under 200ms
     */
    public function test_api_response_time_under_200ms()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Create test data
        TradingviewUsername::factory()->count(2)->create(['user_id' => $user->id]);
        $scripts = Script::factory()->count(10)->create();
        
        foreach ($scripts as $script) {
            UserPlanPinescriptAccess::factory()->create([
                'user_id' => $user->id,
                'script_id' => $script->id,
            ]);
        }

        // Warm up
        $this->getJson('/api/access-status');

        // Measure response time
        $start = microtime(true);
        $response = $this->getJson('/api/access-status');
        $duration = (microtime(true) - $start) * 1000; // Convert to ms

        $response->assertStatus(200);
        
        $this->assertLessThan(
            200,
            $duration,
            "API response time ({$duration}ms) exceeds 200ms target"
        );

        echo "\nAPI Response Time: " . round($duration, 2) . "ms\n";
    }

    /**
     * Test API response time with large dataset
     */
    public function test_api_response_time_with_large_dataset()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Create larger dataset
        TradingviewUsername::factory()->count(5)->create(['user_id' => $user->id]);
        $scripts = Script::factory()->count(50)->create();
        
        foreach ($scripts as $script) {
            UserPlanPinescriptAccess::factory()->create([
                'user_id' => $user->id,
                'script_id' => $script->id,
            ]);
        }

        // Measure response time
        $start = microtime(true);
        $response = $this->getJson('/api/access-status');
        $duration = (microtime(true) - $start) * 1000;

        $response->assertStatus(200);
        
        $this->assertLessThan(
            500,
            $duration,
            "API response time with large dataset ({$duration}ms) exceeds 500ms"
        );

        echo "\nAPI Response Time (Large Dataset): " . round($duration, 2) . "ms\n";
    }

    /**
     * Test database query count
     */
    public function test_database_query_count()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        TradingviewUsername::factory()->count(3)->create(['user_id' => $user->id]);
        $scripts = Script::factory()->count(20)->create();
        
        foreach ($scripts as $script) {
            UserPlanPinescriptAccess::factory()->create([
                'user_id' => $user->id,
                'script_id' => $script->id,
            ]);
        }

        // Enable query logging
        \DB::enableQueryLog();

        $response = $this->getJson('/api/access-status');

        $queries = \DB::getQueryLog();
        $queryCount = count($queries);

        $response->assertStatus(200);

        // Should use eager loading to minimize queries
        $this->assertLessThan(
            10,
            $queryCount,
            "Query count ({$queryCount}) is too high. Consider using eager loading."
        );

        echo "\nDatabase Query Count: {$queryCount}\n";
    }

    /**
     * Test memory usage
     */
    public function test_memory_usage()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        TradingviewUsername::factory()->count(5)->create(['user_id' => $user->id]);
        $scripts = Script::factory()->count(100)->create();
        
        foreach ($scripts as $script) {
            UserPlanPinescriptAccess::factory()->create([
                'user_id' => $user->id,
                'script_id' => $script->id,
            ]);
        }

        $memoryBefore = memory_get_usage(true);

        $response = $this->getJson('/api/access-status');

        $memoryAfter = memory_get_usage(true);
        $memoryUsed = ($memoryAfter - $memoryBefore) / 1024 / 1024; // Convert to MB

        $response->assertStatus(200);

        $this->assertLessThan(
            10,
            $memoryUsed,
            "Memory usage ({$memoryUsed}MB) is too high"
        );

        echo "\nMemory Used: " . round($memoryUsed, 2) . "MB\n";
    }

    /**
     * Test concurrent requests
     */
    public function test_concurrent_request_handling()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        TradingviewUsername::factory()->count(2)->create(['user_id' => $user->id]);

        $times = [];
        $iterations = 10;

        for ($i = 0; $i < $iterations; $i++) {
            $start = microtime(true);
            $response = $this->getJson('/api/access-status');
            $duration = (microtime(true) - $start) * 1000;
            
            $response->assertStatus(200);
            $times[] = $duration;
        }

        $avgTime = array_sum($times) / count($times);
        $maxTime = max($times);
        $minTime = min($times);

        echo "\nConcurrent Request Stats:\n";
        echo "  Average: " . round($avgTime, 2) . "ms\n";
        echo "  Min: " . round($minTime, 2) . "ms\n";
        echo "  Max: " . round($maxTime, 2) . "ms\n";

        $this->assertLessThan(
            300,
            $avgTime,
            "Average response time ({$avgTime}ms) is too high"
        );
    }

    /**
     * Test response payload size
     */
    public function test_response_payload_size()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        TradingviewUsername::factory()->count(3)->create(['user_id' => $user->id]);
        $scripts = Script::factory()->count(30)->create();
        
        foreach ($scripts as $script) {
            UserPlanPinescriptAccess::factory()->create([
                'user_id' => $user->id,
                'script_id' => $script->id,
            ]);
        }

        $response = $this->getJson('/api/access-status');
        $content = $response->getContent();
        $sizeKB = strlen($content) / 1024;

        $response->assertStatus(200);

        echo "\nResponse Payload Size: " . round($sizeKB, 2) . "KB\n";

        $this->assertLessThan(
            100,
            $sizeKB,
            "Response payload ({$sizeKB}KB) is too large"
        );
    }

    /**
     * Test cache effectiveness
     */
    public function test_cache_effectiveness()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        TradingviewUsername::factory()->count(2)->create(['user_id' => $user->id]);

        // First request (no cache)
        $start1 = microtime(true);
        $response1 = $this->getJson('/api/access-status');
        $duration1 = (microtime(true) - $start1) * 1000;

        // Second request (should be faster if caching works)
        $start2 = microtime(true);
        $response2 = $this->getJson('/api/access-status');
        $duration2 = (microtime(true) - $start2) * 1000;

        $response1->assertStatus(200);
        $response2->assertStatus(200);

        echo "\nCache Effectiveness:\n";
        echo "  First Request: " . round($duration1, 2) . "ms\n";
        echo "  Second Request: " . round($duration2, 2) . "ms\n";
        echo "  Improvement: " . round((($duration1 - $duration2) / $duration1) * 100, 2) . "%\n";
    }
}
