<?php

namespace App\Events;

use App\Models\BotHistory;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class BotActivityCreated implements ShouldDispatchAfterCommit
{
    public int $activityId;

    public function __construct(BotHistory $activity)
    {
        $this->activityId = (int) $activity->getKey();
    }
}