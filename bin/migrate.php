<?php
require_once dirname(__FILE__) . '/../app/Db.php';

$configFile = dirname(__FILE__) . '/../config/config.php';
if (!file_exists($configFile)) {
    fwrite(STDERR, "Create config/config.php first.\n");
    exit(1);
}

try {
    $config = require $configFile;
    $db = new Db($config);
    $db->execute("CREATE TABLE IF NOT EXISTS schema_migrations (
        name VARCHAR(255) NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8");

    $files = glob(dirname(__FILE__) . '/../db/migrations/*.sql');
    sort($files);
    foreach ($files as $file) {
        $name = basename($file);
        $existing = $db->one('SELECT name FROM schema_migrations WHERE name = ' . $db->quote($name));
        if ($existing) {
            continue;
        }
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new Exception('Could not read migration ' . $name);
        }
        // Migration files contain plain statements without embedded semicolons.
        $statements = explode(';', $sql);
        foreach ($statements as $statement) {
            if (trim($statement) !== '') {
                $db->execute($statement);
            }
        }
        // Record a migration only after each statement has completed.
        $db->execute('INSERT INTO schema_migrations (name) VALUES (' . $db->quote($name) . ')');
        echo $name . "\n";
    }
} catch (Exception $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
