<?php

namespace Tests\Feature\Admin;

use App\Services\Impersonation\ImpersonationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class ImpersonationRouteSecurityTest extends TestCase
{
    use UsesMinimalTradingBotSchema;
    private const IMPERSONATION_TEST_USER_AGENT = 'ImpersonationRouteSecurityTestAgent';

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
        $this->bootImpersonationLogSchema();
    }

    public function test_admin_can_start_impersonation_and_create_an_audit_log_entry(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createSubscribedUser();

        $response = $this->actingAs($admin, 'admin')
            ->post(route('admin.users.impersonate', $user));

        $response->assertRedirect(route('user.dashboard.index'));
        $response->assertSessionHas(ImpersonationService::SESSION_ADMIN_ID, $admin->id);
        $response->assertSessionHas(ImpersonationService::SESSION_TARGET_USER_ID, $user->id);
        $response->assertSessionHas(ImpersonationService::SESSION_LOG_ID);
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('impersonation_session_logs', [
            'admin_id' => $admin->id,
            'user_id' => $user->id,
            'ended_at' => null,
        ]);
    }

    public function test_impersonation_leave_route_ends_the_audit_session_and_clears_impersonation_state(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createSubscribedUser();
        $session = $this->buildImpersonationSessionPayload($admin->id, $user->id);
        $logId = (int) $session[ImpersonationService::SESSION_LOG_ID];

        $this->actingAs($admin, 'admin');
        $this->actingAs($user, 'web');

        $response = $this
            ->withSession($session)
            ->withHeader('User-Agent', self::IMPERSONATION_TEST_USER_AGENT)
            ->post(route('user.impersonation.leave'));

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionMissing(ImpersonationService::SESSION_ADMIN_ID);
        $response->assertSessionMissing(ImpersonationService::SESSION_TARGET_USER_ID);
        $response->assertSessionMissing(ImpersonationService::SESSION_LOG_ID);
        $this->assertNotNull(DB::table('impersonation_session_logs')->where('id', $logId)->value('ended_at'));
    }

    public function test_impersonating_admin_cannot_store_exchange_api_credentials(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createSubscribedUser();
        $exchange = $this->createExchange([
            'name' => 'Binance Spot',
        ]);
        $session = $this->buildImpersonationSessionPayload($admin->id, $user->id);

        $this->actingAs($admin, 'admin');
        $this->actingAs($user, 'web');

        $response = $this
            ->withSession($session)
            ->withHeader('User-Agent', self::IMPERSONATION_TEST_USER_AGENT)
            ->post(route('user.exchange-accounts.store'), [
            'name' => 'Blocked During Impersonation',
            'description' => 'Must not be created',
            'exchange_id' => $exchange->id,
            'mode' => 'testnet',
            'api_key' => 'blocked-key',
            'api_secret' => 'blocked-secret',
        ]);

        $response->assertRedirect(route('user.dashboard.index'));
        $this->assertDatabaseMissing('exchange_api_keys', [
            'user_id' => $user->id,
            'name' => 'Blocked During Impersonation',
        ]);
    }

    public function test_impersonating_admin_cannot_open_bot_create_route(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createSubscribedUser();
        $session = $this->buildImpersonationSessionPayload($admin->id, $user->id);

        $this->actingAs($admin, 'admin');
        $this->actingAs($user, 'web');

        $response = $this
            ->withSession($session)
            ->withHeader('User-Agent', self::IMPERSONATION_TEST_USER_AGENT)
            ->get(route('user.bots.create'));

        $response->assertRedirect(route('user.bots.index'));
    }

    public function test_impersonation_logs_page_requires_admin_authentication(): void
    {
        $response = $this->get(route('admin.users.impersonation.logs'));

        $response->assertRedirect(route('admin.login'));
    }

    protected function bootImpersonationLogSchema(): void
    {
        Schema::dropIfExists('impersonation_session_logs');

        Schema::create('impersonation_session_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['admin_id', 'started_at']);
            $table->index(['user_id', 'started_at']);
            $table->index('ended_at');
        });
    }

    protected function buildImpersonationSessionPayload(int $adminId, int $userId): array
    {
        $now = now();
        $logId = (int) DB::table('impersonation_session_logs')->insertGetId([
            'admin_id' => $adminId,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'started_at' => $now,
            'ended_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            ImpersonationService::SESSION_ADMIN_ID => $adminId,
            ImpersonationService::SESSION_TARGET_USER_ID => $userId,
            ImpersonationService::SESSION_ORIGINAL_USER_ID => null,
            ImpersonationService::SESSION_LOG_ID => $logId,
            ImpersonationService::SESSION_STARTED_AT => $now->timestamp,
            ImpersonationService::SESSION_FINGERPRINT => hash('sha256', self::IMPERSONATION_TEST_USER_AGENT),
        ];
    }
}
