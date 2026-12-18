<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class BotPositionCloseFinalized implements ShouldDispatchAfterCommit
{
    public function __construct(public int $positionId)
    {
    }
}