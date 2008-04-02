<?php

function breederManagementId($value)
{
    if (!is_string($value) || !preg_match('/^[0-9]+$/D', $value)) {
        return false;
    }
    $canonical = ltrim($value, '0');
    $id = (int) $value;
    // Reject IDs that overflow the platform's integer range.
    if ($id < 1 || (string) $id !== $canonical) {
        return false;
    }
    return $id;
}

function breederManagement($db, $auth)
{
    $page = 'breeders';
    if (isset($_GET['page']) && is_string($_GET['page'])
        && preg_match('/^[a-zA-Z0-9_-]+$/D', $_GET['page'])) {
        $page = $_GET['page'];
    }

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $errors = array();
        $notice = '';
        $username = '';
        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action'] : '';

        if ($action === 'create') {
            $username = isset($_POST['username']) && is_string($_POST['username'])
                ? trim($_POST['username']) : '';
            $password = isset($_POST['password']) && is_string($_POST['password'])
                ? $_POST['password'] : '';
            if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{2,49}$/D', $username)) {
                $errors[] = 'Use a username of 3–50 letters, numbers, dots, underscores or hyphens, starting with a letter or number.';
            }
            if (strlen($password) < 8 || strlen($password) > 4096
                || trim($password) === '' || strpos($password, "\0") !== false) {
                $errors[] = 'Use a password of 8–4096 bytes, not just whitespace, without null characters.';
            }
            if (empty($errors)) {
                $existing = $db->one('SELECT id FROM users WHERE username = '
                    . $db->quote($username) . ' LIMIT 1');
                if ($existing) {
                    $errors[] = 'That username is already in use. Choose another username.';
                } else {
                    $credentials = Auth::makePassword($password);
                    $db->execute('INSERT INTO users '
                        . '(username, password_hash, salt, role, current_stud_id, active) VALUES ('
                        . $db->quote($username) . ', '
                        . $db->quote($credentials['hash']) . ', '
                        . $db->quote($credentials['salt']) . ", 'breeder', NULL, 1)");
                    $notice = 'Breeder login created. Link its studs below.';
                }
            }
        } elseif ($action === 'link' || $action === 'unlink' || $action === 'set_active') {
            $userId = breederManagementId(isset($_POST['user_id']) ? $_POST['user_id'] : null);
            $breeder = false;
            if ($userId !== false) {
                $breeder = $db->one("SELECT id FROM users WHERE role = 'breeder' AND id = " . $userId);
            }
            if (!$breeder) {
                $errors[] = 'Choose an existing breeder login.';
            } elseif ($action === 'set_active') {
                $active = isset($_POST['active']) ? $_POST['active'] : null;
                if ($active !== '0' && $active !== '1') {
                    $errors[] = 'Choose a valid login status.';
                } else {
                    $db->execute('UPDATE users SET active = ' . (int) $active
                        . " WHERE role = 'breeder' AND id = " . $userId);
                    $notice = $active === '1' ? 'Breeder login activated.' : 'Breeder login deactivated.';
                }
            } else {
                $studId = breederManagementId(isset($_POST['stud_id']) ? $_POST['stud_id'] : null);
                $stud = false;
                if ($studId !== false) {
                    $stud = $db->one('SELECT id FROM studs WHERE id = ' . $studId);
                }
                if (!$stud) {
                    $errors[] = 'Choose an existing stud.';
                } else {
                    $link = $db->one('SELECT user_id FROM breeder_studs WHERE user_id = '
                        . $userId . ' AND stud_id = ' . $studId);
                    if ($action === 'link') {
                        if (!$link) {
                            $db->execute('INSERT INTO breeder_studs (user_id, stud_id) VALUES ('
                                . $userId . ', ' . $studId . ')');
                        }
                        $notice = $link ? 'This stud is already linked.' : 'Stud linked to breeder.';
                    } elseif (!$link) {
                        $errors[] = 'This stud is not linked to that breeder.';
                    } else {
                        // Clear the current selection and remove the link together.
                        $db->execute('START TRANSACTION');
                        try {
                            $db->execute('UPDATE users SET current_stud_id = NULL'
                                . " WHERE role = 'breeder' AND id = " . $userId
                                . ' AND current_stud_id = ' . $studId);
                            $db->execute('DELETE FROM breeder_studs WHERE user_id = '
                                . $userId . ' AND stud_id = ' . $studId);
                            $db->execute('COMMIT');
                        } catch (Exception $exception) {
                            $db->execute('ROLLBACK');
                            throw $exception;
                        }
                        $notice = 'Stud unlinked from breeder.';
                    }
                }
            }
        } else {
            $errors[] = 'Choose a valid breeder management action.';
        }

        // Preserve feedback across the redirect, but never retain the password.
        $_SESSION['breeder_management_flash'] = array(
            'errors' => $errors,
            'notice' => $notice,
            'username' => $action === 'create' && !empty($errors) ? $username : ''
        );
        redirect($page);
        return;
    }

    $errors = array();
    $notice = '';
    $username = '';
    if (isset($_SESSION['breeder_management_flash'])) {
        $flash = $_SESSION['breeder_management_flash'];
        unset($_SESSION['breeder_management_flash']);
        $errors = $flash['errors'];
        $notice = $flash['notice'];
        $username = $flash['username'];
    }

    $breeders = $db->all("SELECT id, username, active, current_stud_id FROM users"
        . " WHERE role = 'breeder' ORDER BY username, id");
    $studs = $db->all('SELECT id, name FROM studs ORDER BY name, id');
    $links = $db->all('SELECT bs.user_id, bs.stud_id FROM breeder_studs bs'
        . " INNER JOIN users u ON u.id = bs.user_id WHERE u.role = 'breeder'");
    $linkedStuds = array();
    foreach ($links as $link) {
        $linkedStuds[(int) $link['user_id']][(int) $link['stud_id']] = true;
    }

    echo '<h1>Breeder management</h1>';
    if (!empty($errors)) {
        echo '<div><h2>Unable to save changes</h2><ul>';
        foreach ($errors as $error) {
            echo '<li>' . h($error) . '</li>';
        }
        echo '</ul></div>';
    }
    if ($notice !== '') {
        echo '<p>' . h($notice) . '</p>';
    }

    $formStart = '<form method="post" action="index.php?page=' . h($page) . '"><div>';
    echo '<div>';
    echo '<h2 id="create-breeder-heading">Create breeder login</h2>';
    echo $formStart . csrf_input();
    echo '<input type="hidden" name="action" value="create" />';
    echo '<p><label for="breeder-username">Username</label><br />';
    echo '<input id="breeder-username" name="username" type="text"'
        . ' maxlength="50" value="' . h($username) . '" /></p>';
    echo '<p id="breeder-username-help">3–50 letters, numbers, dots, underscores or hyphens;'
        . ' start with a letter or number.</p>';
    echo '<p><label for="breeder-password">Password</label><br />';
    echo '<input id="breeder-password" name="password" type="password"'
        . ' maxlength="4096" /></p>';
    echo '<p id="breeder-password-help">At least 8 bytes. Share the password securely with the breeder.</p>';
    echo '<button type="submit">Create breeder login</button></div></form></div>';

    echo '<div>';
    echo '<h2 id="breeder-logins-heading">Breeder logins</h2>';
    if (empty($breeders)) {
        echo '<p>No breeder logins yet.</p>';
    }
    foreach ($breeders as $breeder) {
        $userId = (int) $breeder['id'];
        $isActive = (int) $breeder['active'] === 1;
        echo '<div>';
        echo '<h3 id="breeder-heading-' . $userId . '">' . h($breeder['username']) . '</h3>';
        echo '<p>Status: ' . ($isActive ? 'Active' : 'Inactive') . '</p>';
        echo $formStart . csrf_input();
        echo '<input type="hidden" name="action" value="set_active" />';
        echo '<input type="hidden" name="user_id" value="' . $userId . '" />';
        echo '<input type="hidden" name="active" value="' . ($isActive ? '0' : '1') . '" />';
        echo '<button type="submit">' . ($isActive ? 'Deactivate' : 'Activate')
            . ' login for ' . h($breeder['username']) . '</button></div></form>';
        echo '<h4>Linked studs</h4>';
        $available = array();
        $hasLinks = false;
        foreach ($studs as $stud) {
            $studId = (int) $stud['id'];
            if (!isset($linkedStuds[$userId][$studId])) {
                $available[] = $stud;
                continue;
            }
            if (!$hasLinks) {
                echo '<ul>';
                $hasLinks = true;
            }
            echo '<li>' . h($stud['name']);
            if ((int) $breeder['current_stud_id'] === $studId) {
                echo ' (current stud)';
            }
            echo $formStart . csrf_input();
            echo '<input type="hidden" name="action" value="unlink" />';
            echo '<input type="hidden" name="user_id" value="' . $userId . '" />';
            echo '<input type="hidden" name="stud_id" value="' . $studId . '" />';
            echo '<button type="submit">Unlink ' . h($stud['name']) . ' from '
                . h($breeder['username']) . '</button></div></form></li>';
        }
        echo $hasLinks ? '</ul>' : '<p>No studs linked.</p>';
        if (!empty($available)) {
            echo $formStart . csrf_input();
            echo '<input type="hidden" name="action" value="link" />';
            echo '<input type="hidden" name="user_id" value="' . $userId . '" />';
            echo '<p><label for="breeder-stud-' . $userId . '">Stud to link</label><br />';
            echo '<select id="breeder-stud-' . $userId . '" name="stud_id">';
            echo '<option value="">Choose a stud</option>';
            foreach ($available as $stud) {
                echo '<option value="' . (int) $stud['id'] . '">' . h($stud['name']) . '</option>';
            }
            echo '</select></p><button type="submit">Link stud to '
                . h($breeder['username']) . '</button></div></form>';
        } else {
            echo empty($studs) ? '<p>No studs available.</p>' : '<p>All studs are linked.</p>';
        }
        echo '</div>';
    }
    echo '</div>';
}
