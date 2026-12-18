<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotOrderExecution;
use App\Services\UserTimezoneService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BotExecutionRestrictionsService
{
    public function __construct(private UserTimezoneService $timezones)
    {
    }

    public function canSetEntryDirection(Bot $bot): bool
    {
        return !$bot->is_child_bot && !BotMarketTypeResolver::isSpotBot($bot);
    }

    public function rules(Bot $bot): array
    {
        return [
            'entry_direction' => $this->canSetEntryDirection($bot)
                ? ['required', Rule::in(array_keys(Bot::ENTRY_DIRECTIONS))]
                : ['missing'],
            'execution_end_date' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before:9999-12-31'],
            'entry_execution_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    public function cutoffTimezone(Bot $bot): string
    {
        return $bot->execution_end_timezone ?? $this->timezones->resolveForUser($bot->user);
    }

    public function update(Bot $bot, array $settings): void
    {
        DB::transaction(function () use ($bot, $settings) {
            $bot = Bot::query()->lockForUpdate()->findOrFail($bot->id);

            if (array_key_exists('entry_direction', $settings)) {
                if (!$this->canSetEntryDirection($bot)) {
                    throw ValidationException::withMessages([
                        'entry_direction' => 'Entry direction is unavailable for this bot.',
                    ]);
                }
                $bot->entry_direction = $settings['entry_direction'];
            }

            if (array_key_exists('execution_end_date', $settings)) {
                $bot->execution_end_date = $settings['execution_end_date'];
                $bot->execution_end_timezone = $bot->execution_end_date === null ? null : $this->cutoffTimezone($bot);
            }

            if (array_key_exists('entry_execution_limit', $settings)) {
                $bot->entry_execution_limit = $settings['entry_execution_limit'];
                if ($bot->entry_execution_limit !== null && !$bot->entry_execution_tracking_started_at) {
                    $hasUnsettledEntry = BotOrderExecution::query()->where('bot_id', $bot->id)
                        ->where('execution_key', 'like', 'open:%')
                        ->whereNotIn('status', [BotOrderExecution::STATUS_COMPLETED, BotOrderExecution::STATUS_FAILED])
                        ->exists();
                    if ($hasUnsettledEntry) {
                        throw ValidationException::withMessages([
                            'entry_execution_limit' => 'Wait for existing entry orders to settle before setting a limit.',
                        ]);
                    }
                    $bot->entry_execution_tracking_started_at = now();
                }
            }

            $bot->save();
        });
    }
}
