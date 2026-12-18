<?php

namespace App\Jobs\Concerns;

use App\Services\TradingBots\SlTpExecutionIsolation;
use DomainException;

/**
 * Temporary fail-closed barrier until signed, handler-enforced isolation
 * authorization and fresh recovery envelopes are integrated.
 */
trait RejectsUnverifiedIsolationQueue
{
    protected function rejectUnverifiedIsolationQueue(): void
    {
        $declaredQueue = $this->queue ?? null;
        $reservedQueue = $this->job?->getQueue();

        foreach ([$declaredQueue, $reservedQueue] as $queue) {
            if (is_string($queue) && str_starts_with($queue, SlTpExecutionIsolation::QUEUE_PREFIX)) {
                throw new DomainException('This job cannot execute on an isolated TESTNET queue until its handler-level authorization is implemented.');
            }
        }
    }
}
