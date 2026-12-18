<?php

// The guest launcher provisions this private path after checking the VM boundary.
$isolatedApplication = 'C:\\pslab-test\\Application';
$isolatedRun = getenv('PSLAB_ISOLATED_RUN');
$isolatedProof = $isolatedRun !== false
    && preg_match('/^[a-f0-9]{32}$/D', $isolatedRun)
    && is_file($isolatedApplication.'/../run-id')
    && hash_equals((string) file_get_contents($isolatedApplication.'/../run-id'), $isolatedRun);
$profileOverrides = ['APP_BASE_PATH', 'APP_CONFIG_CACHE', 'DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SOCKET', 'DB_URL', 'DATABASE_URL'];
$databaseProfile = getenv('PSLAB_DB_PROFILE') ?: 'sqlite';
$unsafeOverride = false;
foreach ($profileOverrides as $variable) {
    if (getenv($variable) !== false || isset($_ENV[$variable]) || isset($_SERVER[$variable])) {
        $unsafeOverride = true;
        break;
    }
}

if (!$isolatedProof
    || realpath(dirname(__DIR__, 2)) !== $isolatedApplication
    || PHP_BINARY !== 'C:\\pslab-test\\php\\php.exe'
    || PHP_VERSION !== '8.5.13'
    || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== ':memory:'
    || !in_array($databaseProfile, ['sqlite', 'mariadb'], true)
    || $unsafeOverride
    || file_exists($isolatedApplication.'/.env')
    || file_exists($isolatedApplication.'/.env.testing')
    || file_exists($isolatedApplication.'/bootstrap/cache/config.php')) {
    $message = "Test execution requires the approved Windows Sandbox runner. See docs/php-upgrade/phase-2/isolated-test-runner-guide.md.\n";
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message);
    } else {
        http_response_code(503);
    }
    exit(1);
}

unset($isolatedApplication, $isolatedRun, $isolatedProof, $profileOverrides, $databaseProfile, $unsafeOverride, $variable);
