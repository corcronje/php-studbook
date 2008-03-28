<?php

function studManagement($db)
{
    $values = array('name' => '', 'prefix' => '', 'contact_name' => '', 'email' => '');
    $errors = array();
    $action = 'list';
    $id = '';

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
        foreach ($values as $field => $unused) {
            if (isset($_POST[$field]) && is_string($_POST[$field])) {
                $values[$field] = trim($_POST[$field]);
            } elseif (isset($_POST[$field])) {
                $errors[] = 'Please enter a valid ' . str_replace('_', ' ', $field) . '.';
            }
        }

        try {
            check_csrf();
        } catch (Exception $e) {
            $errors[] = 'The form has expired. Please reload the page and try again.';
        }

        if ($action !== 'create' && $action !== 'edit') {
            $errors[] = 'Invalid stud action.';
            $action = 'list';
        }

        if ($action === 'edit') {
            if (isset($_POST['id']) && is_string($_POST['id']) &&
                preg_match('/^[0-9]+$/D', $_POST['id'])) {
                $id = ltrim($_POST['id'], '0');
            }
            if ($id === '' || strlen($id) > 10 ||
                (strlen($id) === 10 && strcmp($id, '4294967295') > 0)) {
                $errors[] = 'Invalid stud ID.';
                $action = 'list';
                $id = '';
            } elseif ($db->one('SELECT id FROM studs WHERE id = ' . $db->quote($id) . ' LIMIT 1') === null) {
                $errors[] = 'The stud could not be found.';
                $action = 'list';
                $id = '';
            }
        }

        if ($action === 'create' || $action === 'edit') {
            if ($values['name'] === '') {
                $errors[] = 'Name is required.';
            }
            foreach ($values as $field => $value) {
                $length = preg_match_all('/./us', $value, $matches);
                if ($length === false || $length > 255) {
                    $errors[] = 'Please enter a valid ' . str_replace('_', ' ', $field) .
                        ' of at most 255 characters.';
                }
            }
            if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            }
        }

        if (count($errors) === 0) {
            if ($action === 'create') {
                $db->execute(
                    'INSERT INTO studs (name, prefix, contact_name, email) VALUES (' .
                    $db->quote($values['name']) . ', ' . $db->quote($values['prefix']) . ', ' .
                    $db->quote($values['contact_name']) . ', ' . $db->quote($values['email']) . ')'
                );
                flash('Stud created.');
            } else {
                $db->execute(
                    'UPDATE studs SET name = ' . $db->quote($values['name']) .
                    ', prefix = ' . $db->quote($values['prefix']) .
                    ', contact_name = ' . $db->quote($values['contact_name']) .
                    ', email = ' . $db->quote($values['email']) .
                    ' WHERE id = ' . $db->quote($id)
                );
                flash('Stud updated.');
            }
            unset($_SESSION['stud_management_form']);
        } else {
            $_SESSION['stud_management_form'] = array(
                'action' => $action, 'id' => $id, 'values' => $values, 'errors' => $errors
            );
        }
        redirect('studs');
    }

    if (isset($_SESSION['stud_management_form'])) {
        $form = $_SESSION['stud_management_form'];
        unset($_SESSION['stud_management_form']);
        $action = $form['action'];
        $id = $form['id'];
        $values = $form['values'];
        $errors = $form['errors'];
    } elseif (isset($_GET['action']) && is_string($_GET['action'])) {
        if ($_GET['action'] === 'create') {
            $action = 'create';
        } elseif ($_GET['action'] === 'edit') {
            if (isset($_GET['id']) && is_string($_GET['id']) &&
                preg_match('/^[0-9]+$/D', $_GET['id'])) {
                $id = ltrim($_GET['id'], '0');
            }
            if ($id === '' || strlen($id) > 10 ||
                (strlen($id) === 10 && strcmp($id, '4294967295') > 0)) {
                $errors[] = 'Invalid stud ID.';
            } else {
                $stud = $db->one(
                    'SELECT id, name, prefix, contact_name, email FROM studs WHERE id = ' .
                    $db->quote($id) . ' LIMIT 1'
                );
                if ($stud === null) {
                    $errors[] = 'The stud could not be found.';
                } else {
                    $action = 'edit';
                    foreach ($values as $field => $unused) {
                        $values[$field] = $stud[$field];
                    }
                }
            }
        } elseif ($_GET['action'] !== 'list') {
            $errors[] = 'Invalid stud action.';
        }
    }

    echo '<h1>Stud management</h1>';
    foreach ($errors as $error) {
        echo '<p class="error">' . h($error) . '</p>';
    }

    if ($action === 'create' || $action === 'edit') {
        echo '<h2>' . ($action === 'create' ? 'Create stud' : 'Edit stud') . '</h2>';
        echo '<form method="post" action="index.php?page=studs">';
        echo csrf_input();
        echo '<input type="hidden" name="action" value="' . h($action) . '" />';
        if ($action === 'edit') {
            echo '<input type="hidden" name="id" value="' . h($id) . '" />';
        }
        echo '<p><label>Name <input type="text" name="name" maxlength="255" value="' .
            h($values['name']) . '" /></label> (required)</p>';
        echo '<p><label>Prefix <input type="text" name="prefix" maxlength="255" value="' .
            h($values['prefix']) . '" /></label></p>';
        echo '<p><label>Contact name <input type="text" name="contact_name" maxlength="255" value="' .
            h($values['contact_name']) . '" /></label></p>';
        echo '<p><label>Email <input type="text" name="email" maxlength="255" value="' .
            h($values['email']) . '" /></label></p>';
        echo '<p><input type="submit" value="Save" /> ' .
            '<a href="index.php?page=studs">Cancel</a></p></form>';
        return;
    }

    $studs = $db->all('SELECT id, name, prefix, contact_name, email FROM studs ORDER BY name, id');
    echo '<p><a href="index.php?page=studs&amp;action=create">Create stud</a></p>';
    if (count($studs) === 0) {
        echo '<p>No studs found.</p>';
        return;
    }
    echo '<table><thead><tr><th>Name</th><th>Prefix</th><th>Contact name</th>' .
        '<th>Email</th><th>Action</th></tr></thead><tbody>';
    foreach ($studs as $stud) {
        echo '<tr><td>' . h($stud['name']) . '</td><td>' . h($stud['prefix']) .
            '</td><td>' . h($stud['contact_name']) . '</td><td>' . h($stud['email']) .
            '</td><td><a href="index.php?page=studs&amp;action=edit&amp;id=' .
            h(urlencode($stud['id'])) . '">Edit</a></td></tr>';
    }
    echo '</tbody></table>';
}
