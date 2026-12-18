<?php

namespace App\Services\Trading;

use App\Services\Trading\Contracts\FileParserInterface;
use App\Services\Trading\DTOs\TradeData;
use App\Services\Trading\DTOs\TradeDataCollection;
use App\Services\Trading\Exceptions\InvalidFileFormatException;
use App\Services\Trading\Exceptions\MissingColumnsException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use DateTime;

/**
 * Service for parsing Excel/CSV files containing trading data
 */
class ExcelFileParserService implements FileParserInterface
{
    private const REQUIRED_COLUMNS = ['date'];
    // Prioritize percentage columns first, then USDT columns
    private const PNL_COLUMNS = ['net_pnl_percent', 'net_p_l', 'pnl', 'profit', 'profit_loss', 'net_profit', 'return', 'net_p_l_usdt', 'profit_usdt', 'cumulative_p_l_usdt', 'cumulative_p_l'];
    private const DATE_COLUMNS = ['date', 'entry_time', 'exit_time', 'close_time', 'time', 'timestamp', 'date_and_time'];
    private const ENTRY_DATE_COLUMNS = ['entry_time', 'entry_date', 'open_time', 'open_date', 'entry'];
    private const EXIT_DATE_COLUMNS = ['exit_time', 'exit_date', 'close_time', 'close_date', 'date'];
    private const ENTRY_COLUMNS = ['entry', 'entry_type', 'type', 'action', 'event', 'signal', 'order_action', 'trade_action', 'side', 'status', 'position_status', 'trade_status', 'open_close'];
    private const SIGNAL_COLUMNS = ['signal', 'type', 'side', 'direction', 'position', 'trade_type', 'order_type'];
    private const CLOSE_MARKERS = ['close', 'closed', 'exit', 'open_close', 'close_order', 'position_close', 'close_position', 'closing', 'order_close', 'position_closed', 'closed_trade'];
    private const TRADE_NUMBER_COLUMNS = ['trade', 'trade_number', 'trade_'];
    private const TYPE_COLUMNS = ['type', 'entry_type', 'trade_type'];
    private const PRICE_COLUMNS = ['price_usdt', 'price', 'entry_price', 'exit_price'];
    private const POSITION_SIZE_QTY_COLUMNS = ['position_size_qty', 'qty', 'quantity', 'contracts', 'position_qty', 'size_qty'];
    private const POSITION_SIZE_VALUE_COLUMNS = ['position_size_value', 'position_value', 'position_size_usdt', 'position_size', 'size_value'];
    private const NET_PNL_USDT_COLUMNS = ['net_p_l_usdt', 'net_pnl_usdt', 'profit_usdt'];
    private const NET_PNL_PERCENT_COLUMNS = ['net_p_l', 'net_pnl_percent', 'pnl_percent', 'profit_percent', 'return'];
    private const CUMULATIVE_PNL_USDT_COLUMNS = ['cumulative_p_l_usdt', 'cumulative_pnl_usdt', 'cumulative_profit_usdt'];
    private const CUMULATIVE_PNL_PERCENT_COLUMNS = ['cumulative_p_l', 'cumulative_pnl_percent', 'cumulative_profit_percent'];
    
    /**
     * Parse uploaded file and extract trade data
     * 
     * @param \Illuminate\Http\UploadedFile $file
     * @return TradeDataCollection
     * @throws InvalidFileFormatException
     * @throws MissingColumnsException
     */
    public function parse($file): TradeDataCollection
    {
        if (!$this->validateFormat($file)) {
            throw new InvalidFileFormatException('File must be .xlsx, .xls, or .csv format');
        }
        
        // Get file path - use getRealPath() or getPathname() as fallback
        $filePath = $file->getRealPath() ?: $file->getPathname();
        
        if (empty($filePath) || !file_exists($filePath)) {
            throw new InvalidFileFormatException('File path is invalid or file does not exist');
        }
        
        $spreadsheet = IOFactory::load($filePath);
        
        // Try to find "List of trades" worksheet first
        $worksheet = null;
        $sheetNames = ['List of trades', 'Trades', 'Trade List', 'TradeList'];
        
        foreach ($sheetNames as $sheetName) {
            try {
                $worksheet = $spreadsheet->getSheetByName($sheetName);
                if ($worksheet) {
                    break;
                }
            } catch (\Exception $e) {
                continue;
            }
        }
        
        // If no trades worksheet found, use active sheet
        if (!$worksheet) {
            $worksheet = $spreadsheet->getActiveSheet();
        }
        
        $headers = $this->extractHeaders($worksheet);
        $this->validateHeaders($headers);
        
        // First pass: collect all rows and build entry/exit pairs
        $tradeRows = [];
        $highestRow = $worksheet->getHighestRow();
        
        for ($row = 2; $row <= $highestRow; $row++) {
            $rowData = $this->parseRowData($worksheet, $row, $headers);
            if ($rowData) {
                $tradeRows[] = $rowData;
            }
        }
        
        // Second pass: match entry/exit pairs and calculate durations
        $tradePairs = $this->matchEntryExitPairs($tradeRows);
        // Kept for the current Peak & Drawdown table rendering (no separate Trades tab needed).
        $tradeBreakdown = $this->buildTradeBreakdown($tradePairs);
        
        // Third pass: create TradeData objects
        $collection = new TradeDataCollection();
        
        foreach ($tradeRows as $rowData) {
            $tradeData = $this->createTradeData($rowData, $tradePairs);
            if ($tradeData) {
                $collection->add($tradeData);
            }
        }
        
        if ($collection->isEmpty()) {
            throw new InvalidFileFormatException('No valid trade data found in the file. Please ensure the file contains a "List of trades" worksheet with date and profit/loss columns.');
        }

        $collection->setTradeBreakdown($tradeBreakdown);

        return $collection;
    }

    /**
     * Validate file format
     * 
     * @param \Illuminate\Http\UploadedFile $file
     * @return bool
     */
    public function validateFormat($file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());
        return in_array($extension, ['xlsx', 'xls', 'csv'], true);
    }
    
    /**
     * Extract and normalize column headers from first row
     * 
     * @param Worksheet $worksheet
     * @return array Map of normalized column names to column indices
     */
    private function extractHeaders(Worksheet $worksheet): array
    {
        $headers = [];
        $highestColumn = Coordinate::columnIndexFromString($worksheet->getHighestColumn());

        for ($column = 1; $column <= $highestColumn; $column++) {
            $columnIndex = Coordinate::stringFromColumnIndex($column);
            $cellValue = $worksheet->getCell($columnIndex . '1')->getValue();
            
            if ($cellValue !== null && $cellValue !== '') {
                // Normalize header: lowercase, replace spaces with underscores, remove special chars
                $normalized = strtolower(trim($cellValue));
                $normalized = preg_replace('/[^a-z0-9_]/', '_', $normalized);
                $normalized = preg_replace('/_+/', '_', $normalized);
                $normalized = trim($normalized, '_');
                
                $headers[$normalized] = $columnIndex;
            }
        }

        return $headers;
    }
    
    /**
     * Validate that required columns exist
     * 
     * @param array $headers
     * @return void
     * @throws MissingColumnsException
     */
    private function validateHeaders(array $headers): void
    {
        $missingColumns = [];
        
        // Check for at least one date column
        $hasDateColumn = false;
        foreach (self::DATE_COLUMNS as $dateColumn) {
            if (isset($headers[$dateColumn])) {
                $hasDateColumn = true;
                break;
            }
        }
        
        if (!$hasDateColumn) {
            $missingColumns[] = 'date (or entry_time, exit_time, close_time, time, timestamp)';
        }
        
        // Check for at least one P&L column
        $hasPnLColumn = false;
        foreach (self::PNL_COLUMNS as $pnlColumn) {
            if (isset($headers[$pnlColumn])) {
                $hasPnLColumn = true;
                break;
            }
        }
        
        if (!$hasPnLColumn) {
            $missingColumns[] = 'profit/loss column (net_pnl_percent, profit_usdt, pnl, profit, etc.)';
        }
        
        if (!empty($missingColumns)) {
            throw new MissingColumnsException('Missing required columns: ' . implode(', ', $missingColumns) . '. Available columns: ' . implode(', ', array_keys($headers)));
        }
    }

    /**
     * Parse individual row into TradeData object
     * 
     * @param Worksheet $worksheet
     * @param int $row
     * @param array $headers
     * @return TradeData|null Returns null for empty rows
     */
    private function parseRow(Worksheet $worksheet, int $row, array $headers): ?TradeData
    {
        // Get date column - try multiple possible column names
        $dateColumn = null;
        foreach (self::DATE_COLUMNS as $dateColName) {
            if (isset($headers[$dateColName])) {
                $dateColumn = $headers[$dateColName];
                break;
            }
        }
        
        if (!$dateColumn) {
            return null;
        }
        
        $dateValue = $worksheet->getCell($dateColumn . $row)->getValue();
        
        // Skip empty rows
        if ($dateValue === null || $dateValue === '') {
            return null;
        }
        
        // Parse date
        try {
            if (is_numeric($dateValue)) {
                // Excel date serial number
                $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($dateValue);
            } else {
                // String date
                $date = new DateTime($dateValue);
            }
        } catch (\Exception $e) {
            // Skip rows with invalid dates
            return null;
        }
        
        // Check entry type column to filter for closed trades only (following index28.php logic)
        // If an entry column exists, only process rows that indicate a "close" action
        $entryColumn = null;
        foreach (self::ENTRY_COLUMNS as $entryColName) {
            if (isset($headers[$entryColName])) {
                $entryColumn = $headers[$entryColName];
                break;
            }
        }
        
        if ($entryColumn) {
            $entryValue = $worksheet->getCell($entryColumn . $row)->getValue();
            if ($entryValue !== null && $entryValue !== '') {
                $normalizedEntry = strtolower(trim((string)$entryValue));
                $normalizedEntry = preg_replace('/[^a-z0-9]/', '', $normalizedEntry);
                
                // Check if this row represents a close/exit action
                $isCloseAction = false;
                foreach (self::CLOSE_MARKERS as $marker) {
                    $normalizedMarker = preg_replace('/[^a-z0-9]/', '', $marker);
                    if ($normalizedEntry === $normalizedMarker || strpos($normalizedEntry, $normalizedMarker) !== false) {
                        $isCloseAction = true;
                        break;
                    }
                }
                
                // Skip non-close rows (open/entry rows)
                if (!$isCloseAction) {
                    return null;
                }
            }
        }
        
        // Get P&L value - try multiple column names
        $profitLossPercent = null;
        $profitUsdt = null;
        
        foreach (self::PNL_COLUMNS as $pnlColName) {
            if (isset($headers[$pnlColName])) {
                $pnlValue = $worksheet->getCell($headers[$pnlColName] . $row)->getValue();
                
                // Check if this is a percentage column by looking at the original header
                $isPercentColumn = false;
                foreach ($headers as $normalizedName => $colLetter) {
                    if ($normalizedName === $pnlColName) {
                        // Find the original header text
                        $originalHeader = $worksheet->getCell($colLetter . '1')->getValue();
                        $isPercentColumn = strpos($originalHeader, '%') !== false;
                        break;
                    }
                }
                
                $parsedValue = $this->parseNumericValue($pnlValue, $isPercentColumn);
                
                if ($parsedValue !== null) {
                    // Check if this looks like a percentage or absolute value
                    if (strpos($pnlColName, 'percent') !== false || strpos($pnlColName, 'return') !== false || $isPercentColumn) {
                        $profitLossPercent = $parsedValue;
                    } elseif (strpos($pnlColName, 'usdt') !== false || strpos($pnlColName, 'usd') !== false) {
                        $profitUsdt = $parsedValue;
                    } else {
                        // Default to percentage if unclear
                        $profitLossPercent = $parsedValue;
                    }
                    break;
                }
            }
        }
        
        // If still no P&L value, skip this row
        if ($profitLossPercent === null && $profitUsdt === null) {
            return null;
        }
        
        // Use whichever we have
        if ($profitLossPercent === null && $profitUsdt !== null) {
            $profitLossPercent = $profitUsdt;
        }
        
        // Check if trade is closed (default to true if column doesn't exist)
        $isClosed = true;
        if (isset($headers['only_closed_trades']) || isset($headers['status']) || isset($headers['closed'])) {
            $statusColumn = $headers['only_closed_trades'] ?? $headers['status'] ?? $headers['closed'];
            $statusValue = $worksheet->getCell($statusColumn . $row)->getValue();
            $isClosed = $this->parseClosedStatus($statusValue);
        }
        
        // Extract signal (Long/Short) if available
        $signal = null;
        foreach (self::SIGNAL_COLUMNS as $signalColName) {
            if (isset($headers[$signalColName])) {
                $signalValue = $worksheet->getCell($headers[$signalColName] . $row)->getValue();
                if ($signalValue !== null && $signalValue !== '') {
                    $signal = $this->parseSignal($signalValue);
                    break;
                }
            }
        }
        
        // Extract entry date if available
        $entryDate = null;
        foreach (self::ENTRY_DATE_COLUMNS as $entryDateColName) {
            if (isset($headers[$entryDateColName])) {
                $entryDateValue = $worksheet->getCell($headers[$entryDateColName] . $row)->getValue();
                if ($entryDateValue !== null && $entryDateValue !== '') {
                    try {
                        if (is_numeric($entryDateValue)) {
                            $entryDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($entryDateValue);
                        } else {
                            $entryDate = new DateTime($entryDateValue);
                        }
                        break;
                    } catch (\Exception $e) {
                        // Continue to next column if parsing fails
                    }
                }
            }
        }
        
        // Extract exit date if available
        $exitDate = null;
        foreach (self::EXIT_DATE_COLUMNS as $exitDateColName) {
            if (isset($headers[$exitDateColName])) {
                $exitDateValue = $worksheet->getCell($headers[$exitDateColName] . $row)->getValue();
                if ($exitDateValue !== null && $exitDateValue !== '') {
                    try {
                        if (is_numeric($exitDateValue)) {
                            $exitDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($exitDateValue);
                        } else {
                            $exitDate = new DateTime($exitDateValue);
                        }
                        break;
                    } catch (\Exception $e) {
                        // Continue to next column if parsing fails
                    }
                }
            }
        }
        
        return new TradeData(
            date: $date,
            profitLossPercent: $profitLossPercent,
            profitUsdt: $profitUsdt,
            isClosed: $isClosed,
            signal: $signal,
            entryDate: $entryDate,
            exitDate: $exitDate
        );
    }
    
    /**
     * Parse numeric value from cell, handling various formats
     * Following index28.php toPercent logic:
     * - If value has % sign in the cell, remove it and return as-is
     * - If reading from a percentage column (header has %), return as-is
     * - If value is between -1 and 1 (decimal format), multiply by 100
     * - Otherwise return as-is
     * 
     * @param mixed $value
     * @param bool $isPercentColumn Whether this value is from a column with % in the header
     * @return float|null
     */
    private function parseNumericValue($value, bool $isPercentColumn = false): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        
        $original = $value;
        $hasPercentSign = false;
        
        // Remove percentage signs and convert to float
        if (is_string($value)) {
            $hasPercentSign = strpos($value, '%') !== false;
            $value = str_replace(['%', ',', ' '], '', $value);
        }
        
        if (!is_numeric($value)) {
            return null;
        }
        
        $num = (float) $value;
        
        // If reading from a percentage column, the value is already a percentage
        // (e.g., 15.22 means 15.22%, not 0.1522)
        if ($isPercentColumn) {
            return $num;
        }
        
        // Following index28.php logic (lines 60-65):
        // If the number is between -1 and 1 AND doesn't have a % sign,
        // it's likely in decimal format (0.025 = 2.5%), so multiply by 100
        if (abs($num) <= 1.0 && !$hasPercentSign) {
            return $num * 100.0;
        }
        
        return $num;
    }
    
    /**
     * Parse closed status from cell value
     * 
     * @param mixed $value
     * @return bool
     */
    private function parseClosedStatus($value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        
        if (is_bool($value)) {
            return $value;
        }
        
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            return in_array($normalized, ['true', 'yes', '1', 'closed']);
        }
        
        return (bool) $value;
    }
    
    /**
     * Parse signal value and normalize to Long/Short only
     * Filters out "sl", "exit" and other non-directional signals
     * 
     * @param mixed $value
     * @return string|null
     */
    private function parseSignal($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        
        $normalized = strtolower(trim((string)$value));
        
        // Check for Long signals (including variations with sl/exit)
        if (strpos($normalized, 'long') !== false || in_array($normalized, ['buy', 'l', 'b'])) {
            return 'Long';
        }
        
        // Check for Short signals (including variations with sl/exit)
        if (strpos($normalized, 'short') !== false || in_array($normalized, ['sell', 's'])) {
            return 'Short';
        }
        
        // Return null for any other signals (sl, exit, etc.)
        return null;
    }

    /**
     * Parse a raw numeric value without percentage normalization.
     */
    private function parsePlainNumericValue($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        if (!is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * Find the first matching normalized header key.
     */
    private function findColumn(array $headers, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (isset($headers[$candidate])) {
                return $headers[$candidate];
            }
        }

        return null;
    }

    /**
     * Extract a plain numeric field from the row.
     */
    private function extractNumericField(Worksheet $worksheet, int $row, array $headers, array $candidates, bool $isPercent = false): ?float
    {
        $column = $this->findColumn($headers, $candidates);
        if (!$column) {
            return null;
        }

        $value = $worksheet->getCell($column . $row)->getValue();

        if ($isPercent) {
            return $this->parseNumericValue($value, true);
        }

        return $this->parsePlainNumericValue($value);
    }
    
    /**
     * Parse row data without creating TradeData object yet
     */
    private function parseRowData(Worksheet $worksheet, int $row, array $headers): ?array
    {
        // Get date column
        $dateColumn = null;
        foreach (self::DATE_COLUMNS as $dateColName) {
            if (isset($headers[$dateColName])) {
                $dateColumn = $headers[$dateColName];
                break;
            }
        }
        
        if (!$dateColumn) {
            return null;
        }
        
        $dateValue = $worksheet->getCell($dateColumn . $row)->getValue();
        if ($dateValue === null || $dateValue === '') {
            return null;
        }
        
        // Parse date
        try {
            if (is_numeric($dateValue)) {
                $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($dateValue);
            } else {
                $date = new DateTime($dateValue);
            }
        } catch (\Exception $e) {
            return null;
        }
        
        // Get trade number if available
        $tradeNumber = null;
        $tradeNumCol = $this->findColumn($headers, self::TRADE_NUMBER_COLUMNS);
        if ($tradeNumCol) {
            $tradeNumber = $worksheet->getCell($tradeNumCol . $row)->getValue();
        }
        
        // Get type (Entry/Exit)
        $type = null;
        $typeCol = $this->findColumn($headers, self::TYPE_COLUMNS);
        if ($typeCol) {
            $type = $worksheet->getCell($typeCol . $row)->getValue();
        }
        
        // Check if this is an exit row
        $isExit = false;
        if ($type) {
            $normalizedType = strtolower(trim((string)$type));
            $isExit = strpos($normalizedType, 'exit') !== false || strpos($normalizedType, 'close') !== false;
        }
        
        // Get P&L values
        $profitLossPercent = null;
        $profitUsdt = null;
        
        foreach (self::PNL_COLUMNS as $pnlColName) {
            if (isset($headers[$pnlColName])) {
                $pnlValue = $worksheet->getCell($headers[$pnlColName] . $row)->getValue();
                
                $isPercentColumn = false;
                foreach ($headers as $normalizedName => $colLetter) {
                    if ($normalizedName === $pnlColName) {
                        $originalHeader = $worksheet->getCell($colLetter . '1')->getValue();
                        $isPercentColumn = strpos($originalHeader, '%') !== false;
                        break;
                    }
                }
                
                $parsedValue = $this->parseNumericValue($pnlValue, $isPercentColumn);
                
                if ($parsedValue !== null) {
                    if (strpos($pnlColName, 'percent') !== false || strpos($pnlColName, 'return') !== false || $isPercentColumn) {
                        $profitLossPercent = $parsedValue;
                    } elseif (strpos($pnlColName, 'usdt') !== false || strpos($pnlColName, 'usd') !== false) {
                        $profitUsdt = $parsedValue;
                    } else {
                        $profitLossPercent = $parsedValue;
                    }
                    break;
                }
            }
        }
        
        if ($profitLossPercent === null && $profitUsdt !== null) {
            $profitLossPercent = $profitUsdt;
        }
        
        // Exit rows need a valid P&L to be used for metrics.
        if ($isExit && $profitLossPercent === null) {
            return null;
        }
        
        // Get signal and keep both raw + normalized values.
        $signal = null;
        $signalRaw = null;
        $isClosed = true;
        foreach (self::SIGNAL_COLUMNS as $signalColName) {
            if (isset($headers[$signalColName])) {
                $signalValue = $worksheet->getCell($headers[$signalColName] . $row)->getValue();
                if ($signalValue !== null && $signalValue !== '') {
                    $signalRaw = trim((string) $signalValue);

                    // Some exports use "Open" as a signal/status label even on Exit rows.
                    // Keep the exit row for metrics; just leave signal unset in that case.
                    $normalizedSignal = strtolower($signalRaw);
                    if ($normalizedSignal === 'open') {
                        $signal = null;
                    } else {
                        $signal = $this->parseSignal($signalValue);
                    }
                    break;
                }
            }
        }

        $price = $this->extractNumericField($worksheet, $row, $headers, self::PRICE_COLUMNS);
        $positionSizeQty = $this->extractNumericField($worksheet, $row, $headers, self::POSITION_SIZE_QTY_COLUMNS);
        $positionSizeValue = $this->extractNumericField($worksheet, $row, $headers, self::POSITION_SIZE_VALUE_COLUMNS);
        $netPnlUsdt = $this->extractNumericField($worksheet, $row, $headers, self::NET_PNL_USDT_COLUMNS);
        $netPnlPercent = $this->extractNumericField($worksheet, $row, $headers, self::NET_PNL_PERCENT_COLUMNS, true);
        $cumulativePnlUsdt = $this->extractNumericField($worksheet, $row, $headers, self::CUMULATIVE_PNL_USDT_COLUMNS);
        $cumulativePnlPercent = $this->extractNumericField($worksheet, $row, $headers, self::CUMULATIVE_PNL_PERCENT_COLUMNS, true);
        
        return [
            'row' => $row,
            'date' => $date,
            'trade_number' => $tradeNumber,
            'type' => $type,
            'is_exit' => $isExit,
            'profit_loss_percent' => $profitLossPercent,
            'profit_usdt' => $profitUsdt,
            'signal' => $signal,
            'signal_raw' => $signalRaw,
            'is_closed' => true,
            'price' => $price,
            'position_size_qty' => $positionSizeQty,
            'position_size_value' => $positionSizeValue,
            'net_pnl_usdt' => $netPnlUsdt,
            'net_pnl_percent' => $netPnlPercent,
            'cumulative_pnl_usdt' => $cumulativePnlUsdt,
            'cumulative_pnl_percent' => $cumulativePnlPercent,
        ];
    }
    
    /**
     * Match entry and exit rows to calculate trade durations
     */
    private function matchEntryExitPairs(array $tradeRows): array
    {
        $pairs = [];
        $entryRows = [];
        $exitRows = [];
        
        // First pass: separate entry and exit rows
        foreach ($tradeRows as $rowData) {
            $tradeNum = $rowData['trade_number'];
            if ($tradeNum === null || $tradeNum === '') {
                continue;
            }
            
            if (!$rowData['is_exit']) {
                $entryRows[$tradeNum] = $rowData;
            } else {
                $exitRows[$tradeNum] = $rowData;
            }
        }
        
        // Second pass: match them
        foreach ($exitRows as $tradeNum => $exitRow) {
            $entryRow = $entryRows[$tradeNum] ?? null;
            $entryDate = $entryRow['date'] ?? null;
            $exitDate = $exitRow['date'] ?? null;

            $durationDays = null;
            if ($entryDate instanceof DateTime && $exitDate instanceof DateTime) {
                $diff = $entryDate->diff($exitDate);
                $durationDays = $diff->days;
            }

            $pairs[$tradeNum] = [
                'trade_number' => $tradeNum,
                'entry_date' => $entryDate,
                'exit_date' => $exitDate,
                'duration_days' => $durationDays,
                'entry_row' => $entryRow,
                'exit_row' => $exitRow,
            ];
        }
        
        return $pairs;
    }

    /**
     * Build a render-ready trade breakdown table from matched entry/exit pairs.
     */
    private function buildTradeBreakdown(array $tradePairs): array
    {
        $rows = [];

        foreach ($tradePairs as $tradeNum => $pair) {
            $entryRow = $pair['entry_row'] ?? null;
            $exitRow = $pair['exit_row'] ?? null;
            $baseRow = $exitRow ?? $entryRow;

            if (!$baseRow) {
                continue;
            }

            $direction = $this->inferTradeDirection($entryRow['type'] ?? null, $exitRow['type'] ?? null, $entryRow['signal_raw'] ?? null, $exitRow['signal_raw'] ?? null);

            $rows[] = [
                'trade_number' => is_numeric($tradeNum) ? (int) $tradeNum : $tradeNum,
                'direction' => $direction,
                'entry' => [
                    'type' => 'Entry',
                    'date' => isset($entryRow['date']) && $entryRow['date'] instanceof DateTime ? $entryRow['date']->format('Y-m-d H:i:s') : null,
                    'signal' => $entryRow['signal_raw'] ?? null,
                    'price' => $entryRow['price'] ?? null,
                ],
                'exit' => [
                    'type' => 'Exit',
                    'date' => isset($exitRow['date']) && $exitRow['date'] instanceof DateTime ? $exitRow['date']->format('Y-m-d H:i:s') : null,
                    'signal' => $exitRow['signal_raw'] ?? null,
                    'price' => $exitRow['price'] ?? null,
                ],
                'position_size_qty' => $baseRow['position_size_qty'] ?? null,
                'position_size_value' => $baseRow['position_size_value'] ?? null,
                'net_pnl_usdt' => $baseRow['net_pnl_usdt'] ?? null,
                'net_pnl_percent' => $baseRow['net_pnl_percent'] ?? null,
                'cumulative_pnl_usdt' => $baseRow['cumulative_pnl_usdt'] ?? null,
                'cumulative_pnl_percent' => $baseRow['cumulative_pnl_percent'] ?? null,
            ];
        }

        usort($rows, function ($a, $b) {
            $aTrade = $a['trade_number'];
            $bTrade = $b['trade_number'];

            if (is_numeric($aTrade) && is_numeric($bTrade) && (float)$aTrade !== (float)$bTrade) {
                return (float)$bTrade <=> (float)$aTrade;
            }

            return strcmp((string)($b['exit']['date'] ?? ''), (string)($a['exit']['date'] ?? ''));
        });

        return $rows;
    }

    /**
     * Infer Long/Short direction from row type/signal values.
     */
    private function inferTradeDirection(?string $entryType, ?string $exitType, ?string $entrySignal, ?string $exitSignal): ?string
    {
        $candidates = [
            strtolower(trim((string) $entryType)),
            strtolower(trim((string) $exitType)),
            strtolower(trim((string) $entrySignal)),
            strtolower(trim((string) $exitSignal)),
        ];

        foreach ($candidates as $value) {
            if ($value === '') {
                continue;
            }

            if (strpos($value, 'long') !== false) {
                return 'Long';
            }

            if (strpos($value, 'short') !== false) {
                return 'Short';
            }
        }

        return null;
    }
    
    /**
     * Create TradeData object from row data and pairs
     */
    private function createTradeData(array $rowData, array $tradePairs): ?TradeData
    {
        if (!$rowData['is_exit']) {
            return null; // Only create TradeData for exit rows
        }
        
        $tradeNum = $rowData['trade_number'];
        $entryDate = null;
        $exitDate = null;
        
        if ($tradeNum !== null && isset($tradePairs[$tradeNum])) {
            $entryDate = $tradePairs[$tradeNum]['entry_date'];
            $exitDate = $tradePairs[$tradeNum]['exit_date'];
        }
        
        // Get isClosed status from row data (defaults to true if not set)
        $isClosed = $rowData['is_closed'] ?? true;

        $profitLossPercent = $this->resolveTradeProfitLossPercent($rowData);
        $profitUsdt = $this->resolveTradeProfitUsdt($rowData);
        
        return new TradeData(
            date: $rowData['date'],
            profitLossPercent: $profitLossPercent,
            profitUsdt: $profitUsdt,
            isClosed: $isClosed,
            signal: $rowData['signal'],
            entryDate: $entryDate,
            exitDate: $exitDate
        );
    }

    /**
     * Prefer the exact net USDT/position-value ratio so later recalculations
     * do not drift from the exported cumulative totals due to rounded % columns.
     */
    private function resolveTradeProfitLossPercent(array $rowData): float
    {
        $netPnlUsdt = $rowData['net_pnl_usdt'] ?? null;
        $positionSizeValue = $rowData['position_size_value'] ?? null;

        if (is_numeric($netPnlUsdt) && is_numeric($positionSizeValue) && (float) $positionSizeValue != 0.0) {
            return ((float) $netPnlUsdt / (float) $positionSizeValue) * 100.0;
        }

        if (is_numeric($rowData['net_pnl_percent'] ?? null)) {
            return (float) $rowData['net_pnl_percent'];
        }

        return (float) ($rowData['profit_loss_percent'] ?? 0.0);
    }

    /**
     * Prefer the exact exported net P&L amount when available.
     */
    private function resolveTradeProfitUsdt(array $rowData): ?float
    {
        if (is_numeric($rowData['net_pnl_usdt'] ?? null)) {
            return (float) $rowData['net_pnl_usdt'];
        }

        if (is_numeric($rowData['profit_usdt'] ?? null)) {
            return (float) $rowData['profit_usdt'];
        }

        return null;
    }
}
