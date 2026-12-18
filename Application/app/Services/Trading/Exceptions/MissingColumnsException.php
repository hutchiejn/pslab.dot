<?php

namespace App\Services\Trading\Exceptions;

class MissingColumnsException extends TradingException
{
    public function __construct(string $message = "Missing required columns")
    {
        parent::__construct($message);
    }
}
