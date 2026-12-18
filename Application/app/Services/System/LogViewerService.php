<?php

namespace App\Services\System;

use Generator;
use InvalidArgumentException;
use RuntimeException;

class LogViewerService
{
    public const LEVELS = [
        'EMERGENCY',
        'ALERT',
        'CRITICAL',
        'ERROR',
        'WARNING',
        'NOTICE',
        'INFO',
        'DEBUG',
        'RAW',
    ];

    private const CHUNK_BYTES = 65536;
    private const MAX_SCAN_BYTES = 12582912;

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?: storage_path('logs');
    }

    public function files(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }

        $files = [];

        foreach (new \DirectoryIterator($this->directory) as $file) {
            if (!$file->isFile() || $file->isLink() || strtolower($file->getExtension()) !== 'log') {
                continue;
            }

            $files[] = [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'modified_at' => $file->getMTime(),
            ];
        }

        usort($files, fn (array $left, array $right) => $right['modified_at'] <=> $left['modified_at']);

        return $files;
    }

    public function read(string $filename, array $filters = [], int $cursor = 0, int $limit = 50): array
    {
        $path = $this->path($filename);
        $size = filesize($path) ?: 0;
        $end = $cursor > 0 ? min($cursor, $size) : $size;
        $limit = max(1, min($limit, 100));
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('The selected log file could not be opened.');
        }

        $isLaravelLog = $this->isLaravelLog($handle);

        $entries = [];
        $continuation = [];
        $nextCursor = null;
        $bytesScanned = 0;
        $scanLimitReached = false;

        try {
            foreach ($this->linesBackward($handle, $end) as [$offset, $line, $scanned]) {
                $bytesScanned = $scanned;

                if (!$isLaravelLog) {
                    if ($line !== '') {
                        $entry = $this->rawEntry($line, $offset);

                        if ($this->matches($entry, $filters)) {
                            $entries[] = $entry;
                        }
                    }

                    if (count($entries) >= $limit || $scanned >= self::MAX_SCAN_BYTES) {
                        $nextCursor = $offset;
                        $scanLimitReached = $scanned >= self::MAX_SCAN_BYTES;
                        break;
                    }

                    continue;
                }

                $header = $this->parseHeader($line);

                if ($header === null) {
                    $continuation[] = $line;
                    continue;
                }

                $detail = implode("\n", array_reverse($continuation));
                $continuation = [];
                $entry = [
                    'timestamp' => $header['datetime'],
                    'environment' => $header['environment'],
                    'level' => $header['level'],
                    'message' => $header['message'] . ($detail !== '' ? "\n" . $detail : ''),
                    'offset' => $offset,
                ];

                if ($this->matches($entry, $filters)) {
                    $entries[] = $entry;
                }

                if (count($entries) >= $limit || $scanned >= self::MAX_SCAN_BYTES) {
                    $nextCursor = $offset;
                    $scanLimitReached = $scanned >= self::MAX_SCAN_BYTES;
                    break;
                }
            }

            if ($nextCursor === null && $continuation !== []) {
                $entry = $this->rawEntry(implode("\n", array_reverse($continuation)), 0);

                if ($this->matches($entry, $filters)) {
                    $entries[] = $entry;
                }
            }
        } finally {
            fclose($handle);
        }

        return [
            'entries' => array_slice($entries, 0, $limit),
            'next_cursor' => $nextCursor > 0 ? $nextCursor : null,
            'bytes_scanned' => $bytesScanned,
            'scan_limit_reached' => $scanLimitReached,
        ];
    }

    public function clear(string $filename): void
    {
        $path = $this->path($filename);
        $handle = fopen($path, 'c');

        if ($handle === false) {
            throw new RuntimeException('The selected log file could not be opened.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('The selected log file is currently busy.');
            }

            if (!ftruncate($handle, 0)) {
                throw new RuntimeException('The selected log file could not be cleared.');
            }

            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        clearstatcache(true, $path);
    }

    public function path(string $filename): string
    {
        if ($filename !== basename($filename) || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'log') {
            throw new InvalidArgumentException('Invalid log file.');
        }

        $directory = realpath($this->directory);
        $path = realpath($this->directory . DIRECTORY_SEPARATOR . $filename);

        if ($directory === false || $path === false || !$this->samePath(dirname($path), $directory) || !is_file($path)) {
            throw new InvalidArgumentException('Log file not found.');
        }

        return $path;
    }

    private function matches(array $entry, array $filters): bool
    {
        $level = strtoupper((string) ($filters['level'] ?? ''));

        if ($level !== '' && $entry['level'] !== $level) {
            return false;
        }

        $environment = trim((string) ($filters['environment'] ?? ''));

        if ($environment !== '' && strcasecmp($entry['environment'], $environment) !== 0) {
            return false;
        }

        $from = (string) ($filters['from'] ?? '');
        $to = (string) ($filters['to'] ?? '');

        if ($entry['timestamp'] !== null) {
            $date = substr($entry['timestamp'], 0, 10);

            if ($from !== '' && $date < $from) {
                return false;
            }

            if ($to !== '' && $date > $to) {
                return false;
            }
        } elseif ($from !== '' || $to !== '') {
            return false;
        }

        $query = trim((string) ($filters['q'] ?? ''));

        return $query === '' || stripos($entry['message'], $query) !== false;
    }

    private function parseHeader(string $line): ?array
    {
        $pattern = '/^\[(?<datetime>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] '
            . '(?<environment>[A-Za-z0-9_.-]+)\.'
            . '(?<level>EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG): ?'
            . '(?<message>.*)$/s';

        if (!preg_match($pattern, $line, $matches)) {
            return null;
        }

        return [
            'datetime' => $matches['datetime'],
            'environment' => $matches['environment'],
            'level' => $matches['level'],
            'message' => $matches['message'],
        ];
    }

    private function rawEntry(string $message, int $offset): array
    {
        return [
            'timestamp' => null,
            'environment' => 'raw',
            'level' => 'RAW',
            'message' => $message,
            'offset' => $offset,
        ];
    }

    private function isLaravelLog($handle): bool
    {
        rewind($handle);
        $sample = fread($handle, self::CHUNK_BYTES) ?: '';

        return preg_match('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] [A-Za-z0-9_.-]+\.[A-Z]+:/m', $sample) === 1;
    }

    /**
     * @return Generator<int, array{int, string, int}>
     */
    private function linesBackward($handle, int $end): Generator
    {
        $position = $end;
        $carry = '';
        $scanned = 0;

        while ($position > 0) {
            $chunkStart = max(0, $position - self::CHUNK_BYTES);
            $length = $position - $chunkStart;
            fseek($handle, $chunkStart);
            $chunk = fread($handle, $length);

            if ($chunk === false) {
                throw new RuntimeException('The selected log file could not be read.');
            }

            $scanned += strlen($chunk);
            $data = $chunk . $carry;
            $parts = explode("\n", $data);
            $segments = [];
            $offset = $chunkStart;

            foreach ($parts as $part) {
                $segments[] = [$offset, rtrim($part, "\r")];
                $offset += strlen($part) + 1;
            }

            if ($chunkStart > 0) {
                $carry = array_shift($segments)[1];
            } else {
                $carry = '';
            }

            if ($data !== '' && substr($data, -1) === "\n") {
                array_pop($segments);
            }

            for ($index = count($segments) - 1; $index >= 0; $index--) {
                yield [$segments[$index][0], $segments[$index][1], $scanned];
            }

            $position = $chunkStart;
        }
    }

    private function samePath(string $left, string $right): bool
    {
        return DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp($left, $right) === 0
            : $left === $right;
    }
}
