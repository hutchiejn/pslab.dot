<?php

// Dependency-free smoke check for the compact, read-only Positions Details panel.
$base = dirname(__DIR__, 2);
$root = dirname($base);
$view = file_get_contents($base . '/resources/views/user/bots/show.blade.php');
$css = file_get_contents($root . '/assets/extra/css/bot-positions-table.css');

$start = strpos($view, 'class="bot-trading-details-row bot-position-details-row d-none"');
$end = $start === false ? false : strpos($view, '<tr data-bot-position-no-records>', $start);
if ($start === false || $end === false) {
    fwrite(STDERR, "FAIL: Position details row missing.\n");
    exit(1);
}
$details = substr($view, $start, $end - $start);
foreach ([
    'colspan="6"', 'data-bot-position-details=', 'data-bot-position-protection-details',
    'bot-position-detail-grid--compact', 'bot-protection-compact-line',
    'bot-protection-compact-leg--sl', 'bot-protection-compact-leg--tp',
    'Calculated trigger:', 'monitoring unverified', 'Closed P&amp;L', 'Trading fee',
    'Funding', 'Realized P&amp;L', 'close_sync_error',
] as $needle) {
    if (!str_contains($details, $needle)) {
        fwrite(STDERR, "FAIL: Missing detail marker: {$needle}\n");
        exit(1);
    }
}
foreach (['.bot-position-detail-grid--compact', '.bot-protection-compact-line',
    '.bot-position-closed-breakdown'] as $selector) {
    if (!str_contains($css, $selector)) {
        fwrite(STDERR, "FAIL: Missing scoped CSS: {$selector}\n");
        exit(1);
    }
}
if (str_contains($details, 'bot-protection-detail-card') || str_contains($details, '<span>Weighted entry</span>')) {
    fwrite(STDERR, "FAIL: Old tall detail cards or duplicate weighted entry remain.\n");
    exit(1);
}
echo "PASS: compact details preserve SL/TP triggers, monitoring disclaimer, position identifiers and closed accounting.\n";
