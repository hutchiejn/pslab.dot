<?php

namespace App\Services\TradingBots;

use App\Models\Symbol;

class SymbolRankingService
{
    public function nextRankForExchange(int $exchangeId, ?int $excludingSymbolId = null): int
    {
        $query = Symbol::query()->where('exchange_id', $exchangeId);

        if ($excludingSymbolId) {
            $query->whereKeyNot($excludingSymbolId);
        }

        return ((int) $query->max('ranking')) + 1;
    }

    public function defaultRankForPayload(array $data, ?Symbol $symbol = null): int
    {
        $ranking = (int) ($data['ranking'] ?? 0);

        if ($ranking > 0) {
            return $ranking;
        }

        return $this->nextRankForExchange((int) ($data['exchange_id'] ?? 0), $symbol?->id);
    }
}
