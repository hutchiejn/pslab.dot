<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TradingBots\BotDemoVisibilityService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class BotDemoVisibility extends Command
{
    protected $signature = 'bots:demo-visibility {email} {--from= : First visible month (YYYY-MM)} {--restore : Show all bot history again}';

    protected $description = 'Set or clear the bot history demo cutoff for one user';

    public function handle(BotDemoVisibilityService $visibility): int
    {
        $month = $this->option('from');
        if (($month !== null) === $this->option('restore')) {
            $this->error('Specify either --from=YYYY-MM or --restore.');

            return self::INVALID;
        }

        $user = User::where('email', trim($this->argument('email')))->first();
        if (!$user) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        try {
            $visibility->setFromMonth($user, $month);
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::INVALID;
        }

        $this->info($month ? "Demo visibility starts in {$month}." : 'Full bot history restored.');

        return self::SUCCESS;
    }
}
