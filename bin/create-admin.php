<?php
require_once dirname(__FILE__) . '/../app/Db.php';
require_once dirname(__FILE__) . '/../app/Auth.php';

$configFile = dirname(__FILE__) . '/../config/config.php';
if (!file_exists($configFile)) {
    fwrite(STDERR, "Create config/config.php first.\n");
    exit(1);
}
if ($argc !== 2 || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php bin/create-admin.php USERNAME\n");
    exit(1);
}

try {
    $config = require $configFile;
    $db = new Db($config);
    $username = trim($argv[1]);
    if ($db->one('SELECT id FROM users WHERE username = ' . $db->quote($username))) {
        throw new Exception('Username already exists.');
    }
    echo "Password (input is visible): ";
    $password = rtrim(fgets(STDIN), "\r\n");
    if (strlen($password) < 8) {
        throw new Exception('Password must be at least eight characters.');
    }
    $passwordData = Auth::makePassword($password);
    $db->execute('INSERT INTO users (username, password_hash, salt, role, active) VALUES (' .
        $db->quote($username) . ', ' . $db->quote($passwordData['hash']) . ', ' .
        $db->quote($passwordData['salt']) . ", 'admin', 1)");
    echo "Administrator created.\n";
} catch (Exception $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
