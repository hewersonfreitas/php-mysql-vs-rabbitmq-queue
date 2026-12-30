<?php

declare(strict_types=1);

/**
 * Applies the files of database/migrations that this database does not have yet, in the order of their numbers.
 */

use OrderQueue\Storage\MysqlConnection;

require __DIR__ . '/../vendor/autoload.php';

$connection = (new MysqlConnection())->open();
$connection->query(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        name VARCHAR(255) NOT NULL,
        applied_at DATETIME(6) NOT NULL,
        PRIMARY KEY (name)
    ) ENGINE=InnoDB'
);

$applied = array_column($connection->query('SELECT name FROM schema_migrations')->fetch_all(MYSQLI_ASSOC), 'name');
$files = array_map(basename(...), glob(__DIR__ . '/../database/migrations/*.sql'));
$missing = array_diff($files, $applied);

if ($missing === []) {
    echo 'Nothing to apply.' . PHP_EOL;
    exit(0);
}

foreach ($missing as $name) {
    // Printed before running, so after an error the last line tells which file failed.
    echo "Applying $name" . PHP_EOL;
    // One statement per file: MySQL cannot roll back a table change, so a file with two could stop half done.
    $connection->query(file_get_contents(__DIR__ . '/../database/migrations/' . $name));
    $connection->execute_query(
        'INSERT INTO schema_migrations (name, applied_at) VALUES (?, UTC_TIMESTAMP(6))',
        [$name]
    );
}
