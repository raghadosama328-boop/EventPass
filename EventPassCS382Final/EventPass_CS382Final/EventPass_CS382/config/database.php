<?php

class Database {

    // Connect to MySQL database
    public function connect(): PDO {

        return new PDO(
            'mysql:host=localhost;dbname=eventpass;charset=utf8mb4',
            'root',
            '',
            [
                // Show database errors as exceptions
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

                // Return results as associative arrays
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]
        );
    }
}
