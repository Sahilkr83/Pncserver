<?php

// Validate the process environment before loading Laravel or making a database connection.
$key = getenv('APP_KEY') ?: '';
if (getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'mariadb'
    || getenv('DB_HOST') !== 'test-database'
    || getenv('DB_PORT') !== '3306'
    || getenv('DB_DATABASE') !== 'paymenter_phase2a_test'
    || getenv('DB_USERNAME') !== 'paymenter_test'
    || !getenv('DB_PASSWORD')
    || is_file(dirname(__DIR__) . '/.env.testing')
    || getenv('DB_URL')
    || getenv('DB_SOCKET')
    || getenv('APP_CONFIG_CACHE')
    || getenv('APP_PREVIOUS_KEYS')
    || !str_starts_with($key, 'base64:')
    || strlen((string) base64_decode(substr($key, 7), true)) !== 32
) {
    fwrite(STDERR, "Refusing to boot tests outside the dedicated Compose test environment.\n");
    exit(1);
}

try {
    $pdo = new PDO(
        'mysql:host=test-database;port=3306;dbname=paymenter_phase2a_test',
        'paymenter_test',
        getenv('DB_PASSWORD'),
        [PDO::ATTR_TIMEOUT => 3],
    );
    $identity = $pdo->query('SELECT DATABASE(), @@hostname')->fetch(PDO::FETCH_NUM);
} catch (Throwable) {
    fwrite(STDERR, "Could not verify the test database identity.\n");
    exit(1);
}

if ($identity !== ['paymenter_phase2a_test', 'paymenter-phase2a-test-db']) {
    fwrite(STDERR, "Refusing to run tests against an unexpected database.\n");
    exit(1);
}

unset($key, $pdo, $identity);

require dirname(__DIR__) . '/vendor/autoload.php';
