<?php

class Auth
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->startSession();
    }

    public function login($username, $password)
    {
        if (!is_string($username) || !is_string($password)) {
            return false;
        }

        $row = $this->db->one(
            "SELECT * FROM users WHERE username = " .
            $this->db->quote($username) .
            " AND active = 1 LIMIT 1"
        );

        if ($row === null || empty($row['active']) || !isset($row['salt']) ||
            !isset($row['password_hash']) ||
            !self::verifyPassword($password, $row['salt'], $row['password_hash'])) {
            return false;
        }

        if (!isset($row['id'])) {
            throw new Exception('The user record has no ID.');
        }
        if (!$this->regenerateSessionId()) {
            throw new Exception('Unable to regenerate the session ID.');
        }

        $_SESSION = array();
        $_SESSION['auth_user_id'] = $row['id'];
        return true;
    }

    public function logout()
    {
        $_SESSION = array();

        if (!$this->regenerateSessionId()) {
            throw new Exception('Unable to regenerate the session ID.');
        }
    }

    public function user()
    {
        if (!isset($_SESSION['auth_user_id'])) {
            return null;
        }

        $row = $this->db->one(
            "SELECT * FROM users WHERE id = " .
            $this->db->quote((string) $_SESSION['auth_user_id']) .
            " AND active = 1 LIMIT 1"
        );

        if ($row === null || empty($row['active'])) {
            unset($_SESSION['auth_user_id']);
            return null;
        }

        return $row;
    }

    public function requireRole($role)
    {
        $user = $this->user();
        return $user !== null && isset($user['role']) && $user['role'] === $role;
    }

    public function switchStud($studId)
    {
        if (!$this->requireRole('breeder')) {
            return false;
        }

        $userId = $_SESSION['auth_user_id'];
        $membership = $this->db->one(
            "SELECT s.id FROM studs s " .
            "INNER JOIN breeder_studs bs ON bs.stud_id = s.id " .
            "WHERE bs.user_id = " . $this->db->quote((string) $userId) .
            " AND s.id = " . $this->db->quote((string) $studId) .
            " LIMIT 1"
        );

        if ($membership === null) {
            return false;
        }

        $this->db->execute(
            "UPDATE users SET current_stud_id = " .
            $this->db->quote((string) $studId) .
            " WHERE id = " . $this->db->quote((string) $userId) .
            " AND active = 1 AND role = 'breeder'"
        );

        $saved = $this->db->one(
            "SELECT current_stud_id FROM users WHERE id = " .
            $this->db->quote((string) $userId) .
            " AND active = 1 AND role = 'breeder' LIMIT 1"
        );

        return $saved !== null && isset($saved['current_stud_id']) &&
            (string) $saved['current_stud_id'] === (string) $studId;
    }

    public function linkedStuds()
    {
        $user = $this->user();
        if ($user === null || !isset($user['role']) || $user['role'] !== 'breeder') {
            return array();
        }

        return $this->db->all(
            "SELECT s.id, s.name FROM studs s " .
            "INNER JOIN breeder_studs bs ON bs.stud_id = s.id " .
            "WHERE bs.user_id = " . $this->db->quote((string) $user['id']) .
            " ORDER BY s.name"
        );
    }

    public static function makePassword($password)
    {
        if (!is_string($password)) {
            throw new InvalidArgumentException('Password must be a string.');
        }

        if (!function_exists('hash_hmac')) {
            throw new Exception('The hash_hmac function is required.');
        }

        $handle = @fopen('/dev/urandom', 'rb');
        if ($handle === false) {
            throw new Exception('Unable to read secure random data from /dev/urandom.');
        }

        $random = fread($handle, 16);
        fclose($handle);

        if ($random === false || strlen($random) !== 16) {
            throw new Exception('Unable to read enough secure random data.');
        }

        $salt = bin2hex($random);
        return array(
            'hash' => self::stretchedPasswordHash($password, $salt),
            'salt' => $salt
        );
    }

    public static function verifyPassword($password, $salt, $hash)
    {
        if (!is_string($password) || !is_string($salt) || !is_string($hash) ||
            !function_exists('hash_hmac')) {
            return false;
        }

        $computed = self::stretchedPasswordHash($password, $salt);
        return self::constantTimeEquals($computed, $hash);
    }

    private static function stretchedPasswordHash($password, $salt)
    {
        // PBKDF2-HMAC-SHA256 with one block; PHP 5.2 has no hash_pbkdf2().
        $iterations = 10000;
        $block = $salt . pack('N', 1);
        $u = hash_hmac('sha256', $block, $password, true);
        $result = $u;

        for ($i = 1; $i < $iterations; $i++) {
            $u = hash_hmac('sha256', $u, $password, true);
            $result = $result ^ $u;
        }

        return bin2hex($result);
    }

    private static function constantTimeEquals($left, $right)
    {
        $leftLength = strlen($left);
        if ($leftLength !== strlen($right)) {
            return false;
        }

        $difference = 0;
        for ($i = 0; $i < $leftLength; $i++) {
            $difference |= ord($left[$i]) ^ ord($right[$i]);
        }

        return $difference === 0;
    }

    private function startSession()
    {
        if (session_id() === '' && !session_start()) {
            throw new Exception('Unable to start the session.');
        }
    }

    private function regenerateSessionId()
    {
        $this->startSession();
        return session_regenerate_id(true);
    }
}
