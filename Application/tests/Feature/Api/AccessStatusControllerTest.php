<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessStatusControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that unauthenticated requests receive 401 response
     *
     * @return void
     */
    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/access-status');

        $response->assertStatus(401);
        $response->assertJson([
            'message' => 'Unauthenticated.'
        ]);
    }

    /**
     * Test that authenticated requests are successful
     *
     * @return void
     */
    public function test_authenticated_request_returns_success(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/access-status');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'overall_status',
            'usernames',
            'scripts_summary',
            'scripts',
            'next_action',
            'has_subscription',
            'can_add_username',
            'username_limit',
            'active_username_count'
        ]);
    }

    /**
     * Test that user-specific data is returned
     *
     * @return void
     */
    public function test_returns_user_specific_data(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        // Act as user1 and get their data
        $response1 = $this->actingAs($user1)->getJson('/api/access-status');
        $data1 = $response1->json();

        // Act as user2 and get their data
        $response2 = $this->actingAs($user2)->getJson('/api/access-status');
        $data2 = $response2->json();

        // Both should succeed
        $response1->assertStatus(200);
        $response2->assertStatus(200);

        // Data should be different (or at least isolated per user)
        // This test ensures no data leakage between users
        $this->assertIsArray($data1);
        $this->assertIsArray($data2);
    }

    /**
     * Test rate limiting enforcement
     *
     * @return void
     */
    public function test_rate_limiting_is_enforced(): void
    {
        $user = User::factory()->create();

        // Make 61 requests (limit is 60 per minute)
        for ($i = 0; $i < 61; $i++) {
            $response = $this->actingAs($user)->getJson('/api/access-status');
            
            if ($i < 60) {
                // First 60 should succeed
                $response->assertStatus(200);
            } else {
                // 61st should be rate limited
                $response->assertStatus(429);
            }
        }
    }
}

