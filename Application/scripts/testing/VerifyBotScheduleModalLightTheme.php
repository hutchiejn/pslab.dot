<?php

// Standalone source-contract check; no Laravel bootstrap required.
$root = dirname(__DIR__, 2);
$cssFile = $root.'/resources/views/user/bots/partials/scheduled-action-modal-styles.blade.php';
$viewFile = $root.'/resources/views/user/bots/show.blade.php';
if (!is_file($cssFile) || !is_file($viewFile)) {
    fwrite(STDERR, "FAIL: missing scheduled modal stylesheet or view.\n");
    exit(1);
}
$css = file_get_contents($cssFile);
$view = file_get_contents($viewFile);
$prefix = 'html[data-theme="light"] body.dash #botScheduleActionModal';
foreach (['.bot-schedule-count', '.bot-schedule-target-item', '.form-select', '.form-control', '.bot-scheduled-protection', '.bot-scheduled-preview', '.modal-footer'] as $selector) {
    if (!str_contains($css, $prefix.' '.$selector)) {
        fwrite(STDERR, "FAIL: missing light-mode style for {$selector}.\n");
        exit(1);
    }
}
foreach (['id="botScheduleActionForm"', 'data-scheduled-target-choice', 'data-scheduled-sl-tp-fields', 'data-scheduled-target-count'] as $marker) {
    if (!str_contains($view, $marker)) {
        fwrite(STDERR, "FAIL: scheduled form marker missing: {$marker}\n");
        exit(1);
    }
}
if (substr_count($css, '<style>') !== 1 || substr_count($css, '</style>') !== 1) {
    fwrite(STDERR, "FAIL: scheduled modal stylesheet is not well formed.\n");
    exit(1);
}
echo "PASS: scoped light-mode styles, multi-account and SL/TP form hooks preserved.\n";
