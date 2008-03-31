<?php

function animalManagementId($value)
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $value = (string) $value;
    if (!preg_match('/^[0-9]+$/D', $value)) {
        return null;
    }
    $value = ltrim($value, '0');
    if ($value === '' || strlen($value) > 10 ||
        (strlen($value) === 10 && strcmp($value, '4294967295') > 0)) {
        return null;
    }
    return $value;
}

function animalManagement($db, $auth)
{
    $user = $auth->user();
    if (!is_array($user) || !isset($user['role']) ||
        ($user['role'] !== 'admin' && $user['role'] !== 'breeder')) {
        echo '<p>Access denied.</p>';
        return;
    }

    $admin = $user['role'] === 'admin';
    $userId = isset($user['id']) ? animalManagementId($user['id']) : null;
    $studId = isset($user['current_stud_id']) ?
        animalManagementId($user['current_stud_id']) : null;
    $post = isset($_SERVER['REQUEST_METHOD']) &&
        $_SERVER['REQUEST_METHOD'] === 'POST';
    $action = 'list';
    if ($post) {
        check_csrf();
        $action = isset($_POST['action']) && is_string($_POST['action']) ?
            $_POST['action'] : '';
    } elseif (isset($_GET['action'])) {
        $action = is_string($_GET['action']) ? $_GET['action'] : '';
    }

    if ($post && $action === 'cull') {
        $id = isset($_POST['id']) ? animalManagementId($_POST['id']) : null;
        if ($admin || $userId === null || $studId === null || $id === null) {
            flash('You cannot cull this animal.');
            redirect('animals');
            return;
        }
        // Recheck the membership in the update, not just in the page view.
        $condition = 'id = ' . $db->quote($id) .
            ' AND stud_id = ' . $db->quote($studId) .
            ' AND EXISTS (SELECT 1 FROM breeder_studs bs WHERE bs.user_id = ' .
            $db->quote($userId) . ' AND bs.stud_id = ' . $db->quote($studId) . ')';
        $animal = $db->one('SELECT id FROM animals WHERE ' . $condition . ' LIMIT 1');
        if ($animal === null) {
            flash('You cannot cull this animal.');
        } else {
            $db->execute('UPDATE animals SET culled = 1 WHERE ' . $condition);
            flash('Animal marked as culled.');
        }
        redirect('animals');
        return;
    }

    if ($action === 'create' || $action === 'edit') {
        if (!$admin) {
            echo '<p>Access denied.</p>';
            return;
        }

        $id = null;
        $animal = array();
        if ($action === 'edit') {
            $rawId = $post ? (isset($_POST['id']) ? $_POST['id'] : null) :
                (isset($_GET['id']) ? $_GET['id'] : null);
            $id = animalManagementId($rawId);
            if ($id === null) {
                echo '<p>Animal not found.</p>';
                return;
            }
            $animal = $db->one('SELECT * FROM animals WHERE id = ' .
                $db->quote($id) . ' LIMIT 1');
            if ($animal === null) {
                echo '<p>Animal not found.</p>';
                return;
            }
        }

        $studs = $db->all('SELECT id, name FROM studs ORDER BY name');
        $rows = $db->all('SELECT id, name, sire_id, dam_id, sex FROM animals ORDER BY name');
        $animals = array();
        foreach ($rows as $row) {
            $animals[$row['id']] = $row;
        }

        $fields = array('name', 'studbook_number', 'stud_id', 'sex',
            'date_of_birth', 'sire_id', 'dam_id');
        $values = array();
        $errors = array();
        foreach ($fields as $field) {
            $default = isset($animal[$field]) ? (string) $animal[$field] : '';
            if ($post && array_key_exists($field, $_POST) && !is_string($_POST[$field])) {
                $errors[] = 'Invalid value for ' . str_replace('_', ' ', $field) . '.';
                $values[$field] = '';
            } else {
                if (!$post) {
                    $values[$field] = $default;
                } elseif ($field === 'name' || $field === 'studbook_number') {
                    $values[$field] = form_value($field, '');
                } else {
                    $values[$field] = isset($_POST[$field]) ? $_POST[$field] : '';
                }
            }
        }

        if ($post) {
            if ($values['name'] === '') {
                $errors[] = 'Name is required.';
            }
            if ($values['studbook_number'] === '') {
                $errors[] = 'Studbook number is required.';
            }
            if (strlen($values['name']) > 255 || strlen($values['studbook_number']) > 255) {
                $errors[] = 'Name and studbook number must be at most 255 bytes.';
            }
            $selectedStudId = animalManagementId($values['stud_id']);
            $validStud = false;
            foreach ($studs as $stud) {
                if ($selectedStudId !== null &&
                    (string) $stud['id'] === $selectedStudId) {
                    $validStud = true;
                    break;
                }
            }
            if (!$validStud) {
                $errors[] = 'Select a valid stud.';
            }
            if ($values['sex'] !== 'M' && $values['sex'] !== 'F') {
                $errors[] = 'Select a valid sex.';
            }
            $date = $values['date_of_birth'];
            if ($date !== '' &&
                (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) ||
                 (int) $parts[1] < 1000 ||
                 !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
                $errors[] = 'Enter a valid date of birth in YYYY-MM-DD format.';
            }
            $sireId = $values['sire_id'] === '' ? null : animalManagementId($values['sire_id']);
            $damId = $values['dam_id'] === '' ? null : animalManagementId($values['dam_id']);
            if ($values['sire_id'] !== '' && $sireId === null) {
                $errors[] = 'Select a valid sire.';
            }
            if ($values['dam_id'] !== '' && $damId === null) {
                $errors[] = 'Select a valid dam.';
            }
            $parentErrors = Pedigree::validateParents($id, $sireId, $damId, $animals);
            $errors = array_merge($errors, $parentErrors);

            $duplicateSql = 'SELECT id FROM animals WHERE studbook_number = ' .
                $db->quote($values['studbook_number']);
            if ($id !== null) {
                $duplicateSql .= ' AND id <> ' . $db->quote($id);
            }
            if ($db->one($duplicateSql . ' LIMIT 1') !== null) {
                $errors[] = 'Studbook number is already in use.';
            }

            if (count($errors) === 0) {
                $assignments = 'stud_id = ' . $db->quote($selectedStudId) .
                    ', name = ' . $db->quote($values['name']) .
                    ', studbook_number = ' . $db->quote($values['studbook_number']) .
                    ', sex = ' . $db->quote($values['sex']) .
                    ', date_of_birth = ' . ($date === '' ? 'NULL' : $db->quote($date)) .
                    ', sire_id = ' . ($sireId === null ? 'NULL' : $db->quote($sireId)) .
                    ', dam_id = ' . ($damId === null ? 'NULL' : $db->quote($damId));
                if ($id === null) {
                    $db->execute('INSERT INTO animals SET ' . $assignments);
                    flash('Animal added.');
                } else {
                    $db->execute('UPDATE animals SET ' . $assignments .
                        ' WHERE id = ' . $db->quote($id));
                    flash('Animal updated.');
                }
                redirect('animals');
                return;
            }
        }

        echo '<h1>' . ($id === null ? 'Add animal' : 'Edit animal') . '</h1>';
        if (count($errors)) {
            echo '<div role="alert"><p>Please correct the following:</p><ul>';
            foreach ($errors as $error) {
                echo '<li>' . h($error) . '</li>';
            }
            echo '</ul></div>';
        }
        echo '<form method="post" action="index.php?page=animals">';
        echo csrf_input();
        echo '<input type="hidden" name="action" value="' . h($action) . '" />';
        if ($id !== null) {
            echo '<input type="hidden" name="id" value="' . h($id) . '" />';
        }
        echo '<p><label for="animal-name">Name</label> <input id="animal-name" name="name" value="' . h($values['name']) . '" /></p>';
        echo '<p><label for="animal-number">Studbook number</label> <input id="animal-number" name="studbook_number" value="' . h($values['studbook_number']) . '" /></p>';
        echo '<p><label for="animal-stud">Stud</label> <select id="animal-stud" name="stud_id"><option value="">Select a stud</option>';
        foreach ($studs as $stud) {
            echo '<option value="' . h($stud['id']) . '"' .
                ((string) $stud['id'] === $values['stud_id'] ? ' selected="selected"' : '') .
                '>' . h($stud['name']) . '</option>';
        }
        echo '</select></p>';
        echo '<p><label for="animal-sex">Sex</label> <select id="animal-sex" name="sex"><option value="">Select sex</option>';
        foreach (array('M' => 'Male', 'F' => 'Female') as $sex => $label) {
            echo '<option value="' . h($sex) . '"' .
                ($values['sex'] === $sex ? ' selected="selected"' : '') .
                '>' . h($label) . '</option>';
        }
        echo '</select></p>';
        echo '<p><label for="animal-date">Date of birth (YYYY-MM-DD)</label> <input id="animal-date" name="date_of_birth" value="' . h($values['date_of_birth']) . '" /></p>';
        foreach (array('sire_id' => 'Sire', 'dam_id' => 'Dam') as $field => $label) {
            echo '<p><label for="animal-' . h($field) . '">' . h($label) .
                '</label> <select id="animal-' . h($field) . '" name="' . h($field) .
                '"><option value="">None</option>';
            foreach ($rows as $row) {
                if ($row['sex'] !== ($field === 'sire_id' ? 'M' : 'F')) {
                    continue;
                }
                echo '<option value="' . h($row['id']) . '"' .
                    ((string) $row['id'] === $values[$field] ? ' selected="selected"' : '') .
                    '>' . h($row['name']) . ' (#' . h($row['id']) . ')</option>';
            }
            echo '</select></p>';
        }
        echo '<p><button type="submit">Save</button> <a href="index.php?page=animals">Cancel</a></p></form>';
        return;
    }

    if ($action !== 'list' || $post) {
        echo '<p>Invalid action.</p>';
        return;
    }

    echo '<h1>Animals</h1>';
    if ($admin) {
        echo '<p><a href="index.php?page=animals&amp;action=create">Add animal</a></p>';
        $list = $db->all('SELECT a.*, s.name AS stud_name FROM animals a ' .
            'INNER JOIN studs s ON s.id = a.stud_id ORDER BY a.name');
    } elseif ($userId === null || $studId === null) {
        $list = array();
    } else {
        $list = $db->all('SELECT a.*, s.name AS stud_name FROM animals a ' .
            'INNER JOIN studs s ON s.id = a.stud_id WHERE a.stud_id = ' .
            $db->quote($studId) .
            ' AND EXISTS (SELECT 1 FROM breeder_studs bs WHERE bs.stud_id = a.stud_id' .
            ' AND bs.user_id = ' . $db->quote($userId) . ') ORDER BY a.name');
    }
    if (!count($list)) {
        echo '<p>No animals found.</p>';
        return;
    }
    echo '<table><thead><tr><th scope="col">Name</th><th scope="col">Studbook number</th>' .
        '<th scope="col">Stud</th><th scope="col">Sex</th><th scope="col">Status</th>' .
        '<th scope="col">Actions</th></tr></thead><tbody>';
    foreach ($list as $row) {
        echo '<tr><td><a href="index.php?page=animal&amp;id=' . h($row['id']) . '">' .
            h($row['name']) . '</a></td><td>' . h($row['studbook_number']) .
            '</td><td>' . h($row['stud_name']) . '</td><td>' . h($row['sex']) .
            '</td><td>' . (!empty($row['culled']) ? 'Culled' : 'Active') . '</td><td>';
        if ($admin) {
            echo '<a href="index.php?page=animals&amp;action=edit&amp;id=' . h($row['id']) . '">Edit</a>';
        } elseif (empty($row['culled'])) {
            echo '<form class="confirm-cull" method="post" action="index.php?page=animals">' .
                csrf_input() . '<input type="hidden" name="action" value="cull" />' .
                '<input type="hidden" name="id" value="' . h($row['id']) . '" />' .
                '<button type="submit">Cull ' . h($row['name']) . '</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
}
