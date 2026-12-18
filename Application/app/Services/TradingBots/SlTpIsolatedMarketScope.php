<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotExecutionTarget;
use App\Models\BotPosition;
use App\Models\Exchange;
use App\Models\ExchangeApiKey;
use App\Services\Exchanges\Contracts\VerifiesTestnetEndpoint;
use App\Services\Exchanges\ExchangeManager;
use DomainException;

/**
 * Resolves a fresh, strictly TESTNET-only market snapshot for an acceptance run.
 * No claims, jobs, orders or position mutations are performed here.
 */
final class SlTpIsolatedMarketScope
{
    public function __construct(
        private readonly SlTpExecutionIsolation $isolation,
        private readonly BotMarketPriceService $prices,
        private readonly ExchangeManager $exchanges
    ) {
    }

    /**
     * Validate both configured targets before returning any active-position markets.
     *
     * @return array<int, array{bot: Bot, target: BotExecutionTarget, position: BotPosition, market_identity: array}>
     */
    public function openMarkets(string $runId): array
    {
        $this->isolation->assertActiveRun($runId);

        $approved = $this->isolation->approvedTargets();
        $targets = BotExecutionTarget::with([
            'bot',
            'exchangeApiKey.exchange',
            'activePosition',
        ])->whereIn('id', array_keys($approved))->get()->keyBy('id');

        $markets = [];

        foreach ($approved as $id => $specification) {
            $target = $targets->get($id);
            if (!$target instanceof BotExecutionTarget) {
                throw new DomainException('A required isolated SL/TP execution target is missing.');
            }

            $bot = $target->bot;
            $account = $target->exchangeApiKey;
            $exchange = $account?->exchange;

            if (!$bot instanceof Bot || !$account instanceof ExchangeApiKey || !$exchange instanceof Exchange) {
                throw new DomainException('An isolated SL/TP execution target has an incomplete account assignment.');
            }

            $contextBot = $bot->forExecutionTarget($target);
            $this->isolation->assertBot($bot);
            $this->isolation->assertBot($contextBot);
            $this->isolation->assertTarget($target);
            $this->isolation->assertAccount((int) $id, $account, $exchange);

            // A correct TESTNET flag is not enough: account metadata can override
            // the actual HTTP base URL. Validate the resolved adapter before reads.
            $adapter = $this->exchanges->forAccount($account);
            if (!$adapter instanceof VerifiesTestnetEndpoint) {
                throw new DomainException('The isolated SL/TP adapter cannot verify its TESTNET endpoint.');
            }
            $adapter->assertTestnetEndpoint($account);

            $position = $target->activePosition;
            if ($position === null) {
                continue;
            }

            if (!$position instanceof BotPosition) {
                throw new DomainException('The isolated SL/TP position snapshot is invalid.');
            }

            $this->isolation->assertPosition((int) $id, $position, (int) $position->getKey());
            $identity = $this->prices->identityForBot($contextBot);
            $this->isolation->assertMarketIdentity((int) $id, $identity, $identity);

            $markets[(int) $id] = [
                'bot' => $contextBot,
                'target' => $target,
                'position' => $position,
                'market_identity' => $identity,
            ];
        }

        $this->isolation->assertActiveRun($runId);

        return $markets;
    }

    /** Reject a replaced or altered position after the network price request. */
    public function assertMarketStillCurrent(string $runId, int $targetId, int $expectedPositionId, array $identity): void
    {
        $markets = $this->openMarkets($runId);
        $market = $markets[$targetId] ?? null;

        if (
            $market === null
            || (int) $market['position']->getKey() !== $expectedPositionId
            || $market['market_identity'] !== $identity
        ) {
            throw new DomainException('The isolated SL/TP market changed while its price was being collected.');
        }
    }
}
