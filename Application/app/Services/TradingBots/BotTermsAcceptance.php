<?php

namespace App\Services\TradingBots;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

final class BotTermsAcceptance
{
    private function __construct(
        private readonly string $revision,
        private readonly CarbonImmutable $acceptedAt,
        private readonly ?string $ip,
    ) {}

    public static function currentRevision(): string
    {
        $documents = [
            'landing/pages/terms.blade.php',
            'landing/pages/disclaimer.blade.php',
            'user/bots/partials/risk-consent.blade.php',
        ];

        return hash('sha256', implode('', array_map(
            fn (string $path) => hash('sha256', str_replace("\r\n", "\n", File::get(resource_path('views/'.$path)))),
            $documents,
        )));
    }

    public static function capture(Request $request): self
    {
        $revision = self::currentRevision();
        $request->validate([
            'bot_terms_accepted' => ['required', 'accepted'],
            'bot_terms_revision' => ['bail', 'required', 'string', Rule::in([$revision])],
        ], [
            'bot_terms_accepted.required' => 'Confirm the Terms and Conditions and trading risks for this bot.',
            'bot_terms_accepted.accepted' => 'Confirm the Terms and Conditions and trading risks for this bot.',
            'bot_terms_revision.required' => 'Refresh this page and review the current terms before continuing.',
            'bot_terms_revision.string' => 'Refresh this page and review the current terms before continuing.',
            'bot_terms_revision.in' => 'The terms have changed. Refresh this page and review the current terms before continuing.',
        ]);

        $ip = $request->ip();

        return new self($revision, now('UTC')->toImmutable(), filter_var($ip, FILTER_VALIDATE_IP) ?: null);
    }

    public function attributes(): array
    {
        return [
            'bot_terms_accepted_at' => $this->acceptedAt,
            'bot_terms_accepted_ip' => $this->ip,
            'bot_terms_revision' => $this->revision,
        ];
    }
}
