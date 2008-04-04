<?php
error_reporting(E_ALL);
define('BREEDER_ACCESS_ENABLED', false);
ini_set('display_errors', '0');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
    ini_set('session.cookie_secure', '1');
}
if (!session_start()) {
    throw new Exception('Could not start the session.');
}

require_once dirname(__FILE__) . '/Db.php';
require_once dirname(__FILE__) . '/Auth.php';
require_once dirname(__FILE__) . '/Pedigree.php';

$configFile = dirname(__FILE__) . '/../config/config.php';
if (!file_exists($configFile)) {
    throw new Exception('Create config/config.php from config/config.example.php.');
}
$config = require $configFile;
$db = new Db($config);
$auth = new Auth($db);

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        // Fail closed rather than using a predictable random value.
        $source = fopen('/dev/urandom', 'rb');
        if (!$source) {
            throw new Exception('Could not generate a security token.');
        }
        $bytes = fread($source, 32);
        fclose($source);
        if (strlen($bytes) !== 32) {
            throw new Exception('Could not generate a security token.');
        }
        $_SESSION['csrf'] = bin2hex($bytes);
    }
    return $_SESSION['csrf'];
}

function csrf_input()
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '" />';
}

function check_csrf()
{
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) ||
        !isset($_SESSION['csrf']) || $_POST['csrf'] !== $_SESSION['csrf']) {
        throw new Exception('The form has expired. Please reload the page.');
    }
}

function redirect($page)
{
    header('Location: index.php?page=' . urlencode($page));
    exit;
}

function flash($message)
{
    $_SESSION['flash'] = $message;
}

function form_value($name, $default)
{
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : $default;
}
