<?php

/*
 * Safety net: the test suite uses RefreshDatabase, which WIPES the configured database.
 * Refuse to start unless the database is in-memory SQLite or a PostgreSQL database whose name ends in "_test".
 * phpunit.xml force-sets these values, so this only trips if someone edits the config or overrides it by mistake.
 */
$connection = (string) (getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? ''));
$database = (string) (getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? ''));
$url = (string) (getenv('DB_URL') ?: ($_ENV['DB_URL'] ?? ''));

$safe = $url === '' && (
    ($connection === 'sqlite' && $database === ':memory:')
    || ($connection === 'pgsql' && str_ends_with($database, '_test'))
);

if (! $safe) {
    fwrite(STDERR, "\nRefusing to run tests: connection='{$connection}', database='{$database}'"
        .($url !== '' ? ', DB_URL is set' : '')
        .".\nTests wipe their database. Use the in-memory SQLite default (phpunit.xml) or a PostgreSQL database named *_test.\n\n");
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';