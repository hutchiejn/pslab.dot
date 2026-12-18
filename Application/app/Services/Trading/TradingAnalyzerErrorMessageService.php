<?php

namespace App\Services\Trading;

use App\Services\Trading\Exceptions\MissingColumnsException;

class TradingAnalyzerErrorMessageService
{
    public function validationMessage(
        \Throwable $exception,
        string $unreadableFileMessage = 'The uploaded file could not be read. Please upload the export again.'
    ): string {
        $message = trim($exception->getMessage());

        $allowedMessages = [
            'File must be .xlsx or .xls format' => 'Please upload a TradingView export in .xlsx or .xls format.',
            'File must be .xlsx, .xls, or .csv format' => 'Please upload a TradingView export in .xlsx, .xls, or .csv format.',
            'No valid trade data found in the file. Please ensure the file contains a "List of trades" worksheet with date and profit/loss columns.' => 'No valid trade data was found. Please export the TradingView report with the List of Trades data included.',
            'File path is invalid or file does not exist' => $unreadableFileMessage,
        ];

        if (isset($allowedMessages[$message])) {
            return $allowedMessages[$message];
        }

        if ($exception instanceof MissingColumnsException || str_starts_with($message, 'Missing required columns')) {
            return 'The uploaded file is missing required TradingView trade-history columns. Please export the full report and try again.';
        }

        return 'The uploaded file could not be validated. Please verify the TradingView export format and try again.';
    }
}
