<?php

namespace App\Services\TradingBots;

use App\Models\Bot;
use App\Models\BotCopier;
use Illuminate\Validation\ValidationException;

/**
 * Coin-selection preferences. This does not enable multi-symbol execution;
 * that requires symbol-scoped order/position/reconciliation identity first.
 */
class BotCoinSelectionService
{
    public function normalize(array $symbols): array
    {
        return collect($symbols)->map(fn ($symbol) => strtoupper(trim((string) $symbol)))
            ->filter()->unique()->values()->all();
    }

    public function validateParentSelection(array $selection, string $primarySymbol): array
    {
        $symbols = $this->normalize($selection);
        $primarySymbol = strtoupper(trim($primarySymbol));
        $allowed = app(BotSettingsService::class)->allowedSymbols();
        if ($symbols && !in_array($primarySymbol, $symbols, true)) {
            throw ValidationException::withMessages([
                'trade_symbol_allowlist' => 'Include the bot primary symbol in the selected coins.',
            ]);
        }
        foreach ($symbols as $symbol) {
            if (!in_array($symbol, $allowed, true)) {
                throw ValidationException::withMessages([
                    'trade_symbol_allowlist' => "{$symbol} is not enabled by the administrator.",
                ]);
            }
        }
        return $symbols;
    }

    public function parentSymbols(Bot $parent): array
    {
        return $this->normalize($parent->trade_symbol_allowlist ?: [(string) $parent->symbol]);
    }

    public function validateCopierSelection(Bot $parent, array $selected): array
    {
        $selected = $this->normalize($selected);
        $available = $this->parentSymbols($parent);
        foreach ($selected as $symbol) {
            if (!in_array($symbol, $available, true)) {
                throw ValidationException::withMessages([
                    'symbol_filter' => "{$symbol} is not a selected parent bot symbol.",
                ]);
            }
        }
        return $selected;
    }

    public function acceptsCopierEntry(BotCopier $copier, string $symbol): bool
    {
        $selected = $this->normalize($copier->symbol_filter ?: []);
        return $selected === [] || in_array(strtoupper(trim($symbol)), $selected, true);
    }
}
