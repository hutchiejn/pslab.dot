<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Models\Exchange;
use App\Services\Exchanges\ExchangeSettingsService;
use Illuminate\View\View;

class ExchangeAccessComposer
{
    public function __construct(protected ExchangeSettingsService $exchangeSettingsService)
    {
    }

    public function compose(View $view): void
    {
        $user = auth()->user();
        $exchangeAccessAllowed = Exchange::query()
            ->selectable()
            ->where('is_visible', true)
            ->get()
            ->contains(fn (Exchange $exchange) => $this->exchangeSettingsService->isExchangeAccessibleToUser($exchange, $user));

        $view->with([
            'exchangeAccessAllowed' => $exchangeAccessAllowed,
        ]);
    }
}
