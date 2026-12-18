<?php

namespace Tests\Feature\TradingBots;

use App\Services\TradingBots\BotSymbolReservationService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class SymbolReservationConcurrencyTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootMinimalTradingBotSchema();
    }

    public function test_activation_locks_scope_before_recheck_and_active_transition(): void
    {
        $source = (string) file_get_contents(
            app_path('Services/TradingBots/BotActivationService.php')
        );

        $transaction = strpos($source, 'return DB::transaction(');
        $lock = strpos(
            $source,
            '$this->symbolReservations->lockMatchingAccountScope('
        );
        $check = strpos(
            $source,
            '$this->symbolReservations->assertSymbolAvailable('
        );
        $active = strpos($source, "'status' => 1");

        $this->assertStringContainsString(
            'SYMBOL_SCOPE_SERIALIZATION_V1',
            $source
        );

        $this->assertNotFalse($transaction);
        $this->assertNotFalse($lock);
        $this->assertNotFalse($check);
        $this->assertNotFalse($active);

        $this->assertTrue($transaction < $lock);
        $this->assertTrue($lock < $check);
        $this->assertTrue($check < $active);
    }

    public function test_scope_hash_aliases_share_the_same_lock_scope(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();

        $first = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => str_repeat('a', 64),
        ]);

        $alias = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => str_repeat('a', 64),
        ]);

        $other = $this->createExchangeApiKey($user, $exchange, [
            'account_scope_hash' => str_repeat('b', 64),
        ]);

        $service = new BotSymbolReservationService();

        $ids = DB::transaction(
            fn (): array =>
                $service->lockMatchingAccountScope($user, $first)
        );

        $this->assertSame(
            [$first->id, $alias->id],
            $ids
        );

        $this->assertNotContains($other->id, $ids);
    }

    public function test_legacy_aliases_are_matched_after_candidate_rows_are_locked(): void
    {
        $exchange = $this->createExchange();
        $user = $this->createSubscribedUser();

        $key = 'shared-legacy-key';

        $first = $this->createExchangeApiKey($user, $exchange, [
            'key' => $key,
            'account_scope_hash' => null,
        ]);

        $alias = $this->createExchangeApiKey($user, $exchange, [
            'key' => $key,
            'account_scope_hash' => null,
        ]);

        $other = $this->createExchangeApiKey($user, $exchange, [
            'key' => 'different-key',
            'account_scope_hash' => null,
        ]);

        $service = new BotSymbolReservationService();

        $ids = DB::transaction(
            fn (): array =>
                $service->lockMatchingAccountScope($user, $first)
        );

        $this->assertSame(
            [$first->id, $alias->id],
            $ids
        );

        $this->assertNotContains($other->id, $ids);

        $source = (string) file_get_contents(
            app_path(
                'Services/TradingBots/BotSymbolReservationService.php'
            )
        );

        $legacy = strpos(
            $source,
            '// Legacy accounts may not yet have account_scope_hash.'
        );

        $lockedRows = strpos(
            $source,
            '$lockedAccounts = $query',
            $legacy
        );

        $keyRead = strpos(
            $source,
            '$apiKey = trim((string) $account->key);',
            $legacy
        );

        $this->assertNotFalse($lockedRows);
        $this->assertNotFalse($keyRead);
        $this->assertTrue($lockedRows < $keyRead);
    }

    public function test_all_relevant_paths_share_the_activation_boundary(): void
    {
        $creation = (string) file_get_contents(
            app_path('Services/TradingBots/BotCreationService.php')
        );

        $copy = (string) file_get_contents(
            app_path('Services/TradingBots/BotCopyAcceptService.php')
        );

        $lifecycle = (string) file_get_contents(
            app_path('Services/TradingBots/BotCopierLifecycleService.php')
        );

        $this->assertStringContainsString(
            'BotActivationService',
            $creation
        );

        $this->assertStringContainsString(
            '->activate(',
            $creation
        );

        $this->assertStringContainsString(
            '$this->activationService->activate($bot)',
            $copy
        );

        $this->assertStringContainsString(
            '$this->activationService->activate($lockedCopier->childBot)',
            $lifecycle
        );
    }
}