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

// GitHub-hosted Linux uses a separate, loopback-only network namespace.
$ciWorkspace = getenv('GITHUB_WORKSPACE');
$ciProof = PHP_OS_FAMILY === 'Linux'
    && getenv('GITHUB_ACTIONS') === 'true'
    && getenv('RUNNER_ENVIRONMENT') === 'github-hosted'
    && is_string($ciWorkspace)
    && realpath($ciWorkspace.'/Application') === realpath(dirname(__DIR__, 2))
    && is_string($isolatedRun)
    && preg_match('/^[a-f0-9]{32}$/D', $isolatedRun)
    && is_file($ciWorkspace.'/.pslab-ci-run-id')
    && hash_equals((string) file_get_contents($ciWorkspace.'/.pslab-ci-run-id'), $isolatedRun)
    && is_readable('/proc/net/dev')
    && preg_match_all('/^\s*([^\s:]+):/m', (string) file_get_contents('/proc/net/dev'), $interfaces) === 1
    && $interfaces[1] === ['lo']
    && $databaseProfile === 'sqlite'
    && PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 80600;
$windowsProof = $isolatedProof
    && realpath(dirname(__DIR__, 2)) === $isolatedApplication
    && PHP_BINARY === 'C:\\pslab-test\\php\\php.exe'
    && PHP_VERSION === '8.5.13';
$applicationPath = dirname(__DIR__, 2);

if ((!$windowsProof && !$ciProof)
    || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite'
    || getenv('DB_DATABASE') !== ':memory:'
    || !in_array($databaseProfile, ['sqlite', 'mariadb'], true)
    || $unsafeOverride
    || file_exists($applicationPath.'/.env')
    || file_exists($applicationPath.'/.env.testing')
    || file_exists($applicationPath.'/bootstrap/cache/config.php')) {
    $message = "Test execution requires the approved Windows Sandbox runner or isolated GitHub-hosted Actions runner. See docs/php-upgrade/phase-2/isolated-test-runner-guide.md.\n";
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message);
    } else {
        http_response_code(503);
    }
    exit(1);
}

unset($ciWorkspace, $ciProof, $windowsProof, $applicationPath, $interfaces, $isolatedApplication, $isolatedRun, $isolatedProof, $profileOverrides, $databaseProfile, $unsafeOverride, $variable);
