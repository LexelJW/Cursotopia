<?php

class Database {
    private $host;
    private $port;
    private $dbName;
    private $username;
    private $password;

    public function __construct(
        $host = 'localhost',
        $port = '3307',
        $dbName = 'portal_cursos',
        $username = 'root',
        $password = ''
    ) {
        $this->host = $host;
        $this->port = $port;
        $this->dbName = $dbName;
        $this->username = $username;
        $this->password = $password;
    }

    public function getConnection() {
        try {
            return new PDO(
                'mysql:host=' . $this->host . ';port=' . $this->port . ';dbname=' . $this->dbName . ';charset=utf8mb4',
                $this->username,
                $this->password,
                array(
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                )
            );
        } catch (PDOException $exception) {
            throw new RuntimeException('No fue posible conectarse a la base de datos.', 0, $exception);
        }
    }
}