<?php

namespace App\Services\Trading\Contracts;

use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\Exceptions\InvalidFileFormatException;
use App\Services\Trading\Exceptions\MissingColumnsException;

/**
 * Interface for parsing uploaded trading data files
 */
interface FileParserInterface
{
    /**
     * Parse uploaded file and extract trade data
     * 
     * @param \Illuminate\Http\UploadedFile $file The uploaded file to parse
     * @return TradeDataCollection Collection of parsed trade data
     * @throws InvalidFileFormatException If file format is not supported
     * @throws MissingColumnsException If required columns are missing
     */
    public function parse($file): TradeDataCollection;
    
    /**
     * Validate file format
     * 
     * @param \Illuminate\Http\UploadedFile $file The file to validate
     * @return bool True if file format is valid, false otherwise
     */
    public function validateFormat($file): bool;
}
