<?php

namespace App\Services\Trading\DTOs;

use DateTime;

class TradeData
{
    public function __construct(
        public readonly DateTime $date,
        public readonly float $profitLossPercent,
        public readonly ?float $profitUsdt = null,
        public readonly bool $isClosed = true,
        public readonly ?string $signal = null,
        public readonly ?DateTime $entryDate = null,
        public readonly ?DateTime $exitDate = null
    ) {}
    
    /**
     * Get trade duration in days
     */
    public function getDurationDays(): ?int
    {
        if ($this->entryDate === null || $this->exitDate === null) {
            return null;
        }
        
        $diff = $this->entryDate->diff($this->exitDate);
        return $diff->days;
    }
    
    /**
     * Convert to array for serialization
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date->format('Y-m-d H:i:s'),
            'profitLossPercent' => $this->profitLossPercent,
            'profitUsdt' => $this->profitUsdt,
            'isClosed' => $this->isClosed,
            'signal' => $this->signal,
            'entryDate' => $this->entryDate?->format('Y-m-d H:i:s'),
            'exitDate' => $this->exitDate?->format('Y-m-d H:i:s'),
        ];
    }
    
    /**
     * Create from array
     */
    public static function fromArray(array $data): self
    {
        return new self(
            date: new DateTime($data['date']),
            profitLossPercent: $data['profitLossPercent'],
            profitUsdt: $data['profitUsdt'] ?? null,
            isClosed: $data['isClosed'] ?? true,
            signal: $data['signal'] ?? null,
            entryDate: isset($data['entryDate']) ? new DateTime($data['entryDate']) : null,
            exitDate: isset($data['exitDate']) ? new DateTime($data['exitDate']) : null
        );
    }
}
