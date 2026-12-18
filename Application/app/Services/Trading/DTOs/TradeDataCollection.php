<?php

namespace App\Services\Trading\DTOs;

use Iterator;
use Countable;

class TradeDataCollection implements Iterator, Countable
{
    private array $trades = [];
    private array $tradeBreakdown = [];
    private int $position = 0;
    
    public function add(TradeData $trade): void
    {
        $this->trades[] = $trade;
    }
    
    public function all(): array
    {
        return $this->trades;
    }
    
    public function filter(callable $callback): self
    {
        $filtered = new self();
        foreach ($this->trades as $trade) {
            if ($callback($trade)) {
                $filtered->add($trade);
            }
        }
        $filtered->setTradeBreakdown($this->tradeBreakdown);
        return $filtered;
    }

    public function setTradeBreakdown(array $tradeBreakdown): void
    {
        $this->tradeBreakdown = $tradeBreakdown;
    }

    public function getTradeBreakdown(): array
    {
        return $this->tradeBreakdown;
    }
    
    // Iterator implementation
    public function current(): mixed
    {
        return $this->trades[$this->position];
    }
    
    public function key(): mixed
    {
        return $this->position;
    }
    
    public function next(): void
    {
        ++$this->position;
    }
    
    public function rewind(): void
    {
        $this->position = 0;
    }
    
    public function valid(): bool
    {
        return isset($this->trades[$this->position]);
    }
    
    // Countable implementation
    public function count(): int
    {
        return count($this->trades);
    }
    
    public function isEmpty(): bool
    {
        return empty($this->trades);
    }
    
    /**
     * Convert to array for serialization
     */
    public function toArray(): array
    {
        return array_map(fn($trade) => $trade->toArray(), $this->trades);
    }
    
    /**
     * Create from array
     */
    public static function fromArray(array $data): self
    {
        $collection = new self();
        foreach ($data as $tradeData) {
            $collection->add(TradeData::fromArray($tradeData));
        }
        return $collection;
    }
}
