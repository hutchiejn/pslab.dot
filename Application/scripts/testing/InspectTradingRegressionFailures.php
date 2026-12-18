<?php
/**
 * Read-only JUnit diagnostics. Does NOT bootstrap Laravel or reach DB/exchanges.
 * Prints only sanitized short exception/assertion summaries, never payload dumps.
 */
declare(strict_types=1);

$app = dirname(__DIR__, 2);
$dir = $app . '/storage/app/testing/phase6';
$files = [
    'UserBotLifecycleControllerTest' => '05-UserBotLifecycleControllerTest.xml',
    'Phase13MultiExchangeExecutionTest' => '08-Phase13MultiExchangeExecutionTest.xml',
];

if (!extension_loaded('simplexml')) {
    fwrite(STDERR, "SimpleXML extension unavailable.\n");
    exit(2);
}

$summary = [
    'purpose' => 'phase6_isolated_failure_root_diagnostics',
    'read_only' => true,
    'bootstrapped_laravel' => false,
    'queried_database' => false,
    'queried_exchange' => false,
    'started_worker' => false,
    'placed_order' => false,
    'suites' => [],
];
$missing = false;
foreach ($files as $suite => $filename) {
    $path = $dir . '/' . $filename;
    if (!is_file($path)) {
        $summary['suites'][$suite] = ['status' => 'missing', 'file' => $filename];
        $missing = true;
        continue;
    }
    $xml = @simplexml_load_file($path, SimpleXMLElement::class, LIBXML_NONET);
    if ($xml === false) {
        $summary['suites'][$suite] = ['status' => 'invalid_xml', 'file' => $filename];
        $missing = true;
        continue;
    }
    $nodes = $xml->xpath('//testcase[failure or error]') ?: [];
    $results = [];
    foreach ($nodes as $node) {
        $problem = isset($node->error) ? $node->error : $node->failure;
        $kind = isset($node->error) ? 'error' : 'failure';
        $raw = trim((string) $problem['message'] . "\n" . (string) $problem);
        $lines = preg_split('/\R/u', $raw) ?: [];
        $safe = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            // Ignore source dumps, secret-bearing JSON and huge raw template lines.
            if (preg_match('/[@<>{}`]|(api.?key|secret|password|token)\s*[:=]/i', $line)) continue;
            if (preg_match('/^Tests\\\\Feature\\\\TradingBots\\\\/', $line)) continue;
            if (preg_match('/^C:\\\\ProgramData\\\\/', $line)) continue;
            if (preg_match('/^\d+\)/', $line)) continue;
            $line = preg_replace('/\s+/', ' ', $line) ?? $line;
            if (mbSafeSize($line) > 250) continue;
            $safe[] = $line;
            if (count($safe) === 3) break;
        }
        preg_match('/(?:UserBotLifecycleControllerTest|Phase13MultiExchangeExecutionTest)\.php:\d+/', $raw, $location);
        $results[] = [
            'test' => (string) $node['name'],
            'kind' => $kind,
            'type' => (string) $problem['type'],
            'diagnostic' => $safe,
            'location' => $location[0] ?? null,
        ];
    }
    $summary['suites'][$suite] = [
        'status' => count($results) === 0 ? 'green' : 'failed',
        'failures' => count($results),
        'first_error' => current(array_values(array_filter($results, static fn ($v) => $v['kind'] === 'error'))) ?: null,
        'first_failures' => array_slice(array_values(array_filter($results, static fn ($v) => $v['kind'] === 'failure')), 0, 4),
    ];
}
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
exit($missing ? 1 : 0);

function mbSafeSize(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
}
