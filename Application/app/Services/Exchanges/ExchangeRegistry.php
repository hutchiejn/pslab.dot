<?php

namespace App\Services\Exchanges;

use App\Services\Exchanges\Contracts\ExchangeAdapter;
use App\Services\Exchanges\Contracts\ExchangeDriver;
use InvalidArgumentException;

class ExchangeRegistry
{
    /**
     * @var array<string, ExchangeDriver>
     */
    protected array $drivers = [];

    public function __construct(iterable $drivers = [])
    {
        foreach ($drivers as $driver) {
            $this->add($driver);
        }
    }

    public function add(ExchangeDriver $driver): self
    {
        $this->drivers[$this->normalizeKey($driver->key())] = $driver;

        return $this;
    }

    public function has(string $key): bool
    {
        return array_key_exists($this->normalizeKey($key), $this->drivers);
    }

    public function driver(string $key): ExchangeDriver
    {
        $normalized = $this->normalizeKey($key);

        if (!$this->has($normalized)) {
            throw new InvalidArgumentException("Unsupported exchange driver [{$key}].");
        }

        return $this->drivers[$normalized];
    }

    public function adapter(string $key): ExchangeAdapter
    {
        return $this->driver($key)->adapter();
    }

    public function keys(): array
    {
        return array_keys($this->drivers);
    }

    protected function normalizeKey(string $key): string
    {
        return strtolower(trim($key));
    }
}
