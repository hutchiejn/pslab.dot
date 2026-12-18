<?php

namespace App\Events;

use App\Models\Admin;
use App\Models\ImpersonationSessionLog;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ImpersonationEnded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ?Admin $admin,
        public ?User $user,
        public ?ImpersonationSessionLog $sessionLog
    ) {
    }
}

