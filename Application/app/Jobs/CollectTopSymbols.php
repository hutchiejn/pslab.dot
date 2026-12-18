<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class CollectTopSymbols implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 360;
    public int $uniqueFor = 1800;
    public bool $failOnTimeout = true;

    public function handle(): void
    {
        if (Artisan::call('exchanges:sync-top-symbols') !== 0) {
            throw new RuntimeException('Top symbol collection was incomplete. ' . Artisan::output());
        }

        $this->notifyAdmin('Top symbol collection completed');
    }

    public function failed(): void
    {
        $this->notifyAdmin('Top symbol collection failed or was incomplete');
    }

    private function notifyAdmin(string $title): void
    {
        adminNotify($title, asset('images/notifications/comment.png'), route('admin.trading-bots.symbols.index', absolute: false));
    }
}
