<?php

namespace App\Services\Exchanges\Bybit;

use DomainException;

/** Complete symbol-scoped GET inventory, including both hedge legs and repeated boundary rows. */
final class BybitPositionInventory
{
    public static function collect(string $symbol, array $first, callable $nextPage, int $maxPages = 10): array
    {
        $page = $first;
        $rows = [];
        $seen = [];
        for ($count = 0; $count < $maxPages; $count++) {
            $list = $page['list'] ?? null;
            $cursor = $page['nextPageCursor'] ?? null;
            if (($page['category'] ?? null) !== 'linear' || !is_array($list) || !array_is_list($list)
                || count($list) > 200 || !is_string($cursor) || strlen($cursor) > 4096) {
                throw new DomainException('Bybit position inventory metadata or page is incomplete.');
            }
            foreach ($list as $row) {
                if (!is_array($row) || ($row['symbol'] ?? null) !== $symbol
                    || !in_array((string) ($row['positionIdx'] ?? ''), ['0', '1', '2'], true)
                    || (!is_string($row['size'] ?? null) && !is_int($row['size'] ?? null))
                    || !is_numeric($row['size'] ?? null) || !is_finite((float) $row['size'])
                    || !in_array($row['side'] ?? null, ['', 'Buy', 'Sell'], true)) {
                    throw new DomainException('Bybit position inventory contains an invalid symbol, leg or quantity.');
                }
                $identity = $symbol . ':' . $row['positionIdx'];
                if (isset($rows[$identity])) {
                    // A terminal never-initialised row is a placeholder, not a position update.
                    if ($count > 0 && $cursor === '' && $row['side'] === ''
                        && ($row['avgPrice'] ?? null) === '' && ($row['positionStatus'] ?? null) === ''
                        && preg_match('/^[+-]?0+(?:\.0+)?(?:[eE][+-]?\d+)?$/D', trim((string) $row['size']))
                        && (preg_match('/^[+-]?0+(?:\.0+)?(?:[eE][+-]?\d+)?$/D', trim((string) $rows[$identity]['size']))
                            || (($row['createdTime'] ?? null) === '' && ($row['updatedTime'] ?? null) === ''
                                && ($row['isReduceOnly'] ?? null) === false
                                && (float) $rows[$identity]['size'] > 0
                                && in_array($rows[$identity]['side'], ['Buy', 'Sell'], true)
                                && (int) ($rows[$identity]['createdTime'] ?? 0) > 0
                                && (int) ($rows[$identity]['updatedTime'] ?? 0) > 0))) {
                        continue;
                    }
                    foreach (['size', 'side', 'avgPrice', 'leverage', 'tradeMode', 'positionStatus', 'isReduceOnly'] as $field) {
                        if ((string) ($rows[$identity][$field] ?? '') !== (string) ($row[$field] ?? '')) {
                            throw new DomainException('Bybit position changed between inventory pages. Refresh before editing or trading.');
                        }
                    }
                } else {
                    $rows[$identity] = $row;
                }
            }
            if ($cursor === '') {
                return array_replace($first, ['list' => array_values($rows), 'nextPageCursor' => '']);
            }
            if (isset($seen[$cursor])) {
                throw new DomainException('Bybit position inventory cursor repeated; completeness is unverified.');
            }
            $seen[$cursor] = true;
            if ($count === $maxPages - 1) { break; }
            $page = $nextPage($cursor);
            if (!is_array($page)) {
                throw new DomainException('Bybit position inventory continuation is unavailable.');
            }
        }
        throw new DomainException('Bybit position inventory exceeded the bounded page limit.');
    }
}
