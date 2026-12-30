<?php

declare(strict_types=1);

namespace OrderQueue\Storage;

use mysqli;
use mysqli_sql_exception;

final class MysqlConnection
{
    /**
     * @throws mysqli_sql_exception
     */
    public function open(): mysqli
    {
        $connection = new mysqli(
            (string) getenv('MYSQL_HOST'),
            (string) getenv('MYSQL_USER'),
            (string) getenv('MYSQL_PASSWORD'),
            (string) getenv('MYSQL_DATABASE')
        );
        $connection->set_charset('utf8mb4');
        // The default level also locks the gaps between index entries, so one worker can block another's insert or update.
        $connection->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        return $connection;
    }
}
