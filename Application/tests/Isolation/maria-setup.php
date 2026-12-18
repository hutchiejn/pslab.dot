<?php

require __DIR__.'/preflight.php';

$port = filter_var(getenv('PSLAB_MARIA_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 49152, 'max_range' => 65535]]);
$admin = getenv('PSLAB_MARIA_ADMIN_PASSWORD');
$restricted = getenv('PSLAB_MARIA_RESTRICTED_PASSWORD');
if ($port === false || !is_string($admin) || !is_string($restricted)
    || !preg_match('/^[a-f0-9]{32}$/D', $admin) || !preg_match('/^[a-f0-9]{32}$/D', $restricted)) {
    exit(2);
}

$schema = 'pslab-test-'.substr(getenv('PSLAB_ISOLATED_RUN'), 0, 12);
try {
    $connection = new PDO("mysql:host=127.0.0.1;port={$port}", 'root', $admin, [PDO::ATTR_TIMEOUT => 5]);
    [$version, $boundPort, $data] = $connection->query('SELECT VERSION(), @@port, @@datadir')->fetch(PDO::FETCH_NUM);
    $identity = str_starts_with($version, '11.8.2-MariaDB') && (int) $boundPort === $port
        && strcasecmp(str_replace('/', '\\', rtrim($data, '/\\')), 'C:\\pslab-test\\tmp\\mariadb-data') === 0;
    if (!$identity) {
        echo json_encode(['identity_verified' => false]);
        exit(2);
    }

    $connection->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4");
    $connection->exec('CREATE DATABASE pslab_other_fixture');
    $connection->exec('CREATE TABLE pslab_other_fixture.anchor (id INT)');
    $connection->exec("CREATE USER 'pslab_test'@'127.0.0.1' IDENTIFIED BY '{$restricted}'");
    $connection->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES ON `{$schema}`.* TO 'pslab_test'@'127.0.0.1'");
    echo json_encode(['identity_verified' => true, 'version' => $version, 'restricted_schema_created' => true]);
} catch (PDOException $exception) {
    echo json_encode(['sql_state' => $exception->getCode(), 'driver_error' => $exception->errorInfo[1] ?? null]);
    exit(2);
}
