<?php

namespace App\Jobs;

use App\Models\Bot;
use App\Models\BotCopier;
use App\Services\System\SystemOperationsMonitorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PropagateParentAction implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(
        public int $parentBotId,
        public string $action,
        public array $context = []
    ) {
    }

    public function handle(): void
    {
        $operations = app(SystemOperationsMonitorService::class);
        $parentBot = Bot::with('exchangeApiKey')->find($this->parentBotId);

        if (!$parentBot || $parentBot->is_child_bot) {
            return;
        }

        $operations->tagCurrentQueueRun(
            $this->job,
            (int) $parentBot->user_id,
            (int) $parentBot->id,
            'Copy trading dispatch'
        );

        $copiers = BotCopier::query()
            ->with(['childBot.exchangeApiKey', 'childBot.user.subscription'])
            ->where('parent_bot_id', $this->parentBotId)
            ->where('status', 'active')
            ->whereNull('parent_paused_at')
            ->get();

        foreach ($copiers as $copier) {
            $child = $copier->childBot;

            if (!$child) {
                continue;
            }

            ExecuteChildBotAction::dispatch($child->id, $this->action, $this->context)
                ->onConnection('database')
                ->onQueue('bot-copy');
        }
    }
}
