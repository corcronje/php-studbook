<?php
class Db
{
    private $connection;

    public function __construct($config)
    {
        $this->connection = new mysqli(
            $config['host'], $config['user'], $config['password'], $config['database'],
            $config['port']
        );
        if ($this->connection->connect_error) {
            throw new Exception('Could not connect to the database.');
        }
        if (!$this->connection->set_charset('utf8')) {
            throw new Exception('Could not set the database character set.');
        }
    }

    public function execute($sql)
    {
        $result = $this->connection->query($sql);
        if ($result === false) {
            throw new Exception('Database error: ' . $this->connection->error);
        }
        return $result;
    }

    public function one($sql)
    {
        $result = $this->execute($sql);
        $row = $result->fetch_assoc();
        $result->free();
        return $row ? $row : null;
    }

    public function all($sql)
    {
        $result = $this->execute($sql);
        $rows = array();
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
        return $rows;
    }

    public function quote($value)
    {
        return "'" . $this->connection->real_escape_string($value) . "'";
    }

    public function insertId()
    {
        return $this->connection->insert_id;
    }
}
