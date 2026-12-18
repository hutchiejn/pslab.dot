<?php

namespace App\Services\Exchanges\Contracts;

use App\Models\BotManualCoinExecutionAttempt;

interface ManualCoinDemoProtectionClient extends ManualCoinDemoClient
{
    /** Quantity uses the certified venue order unit (contracts for OKX, base coin otherwise). */
    public function protectionDraft(BotManualCoinExecutionAttempt $attempt, string $quantity, string $kind, string $trigger): array;
    public function cancellationDraft(BotManualCoinExecutionAttempt $attempt, string $nativeOrderId): array;
}
