<?php

function animalProfileAccess($db, $auth)
{
    if (!isset($_GET['id']) || !is_string($_GET['id']) ||
        !preg_match('/^[0-9]+$/D', $_GET['id'])) {
        throw new Exception('A valid animal ID is required.');
    }
    $id = ltrim($_GET['id'], '0');
    if ($id === '' || strlen($id) > 10 ||
        (strlen($id) === 10 && strcmp($id, '4294967295') > 0)) {
        throw new Exception('A valid animal ID is required.');
    }

    $user = $auth->user();
    if (!$user || !isset($user['role']) ||
        ($user['role'] !== 'admin' && $user['role'] !== 'breeder')) {
        throw new Exception('Access to this animal is denied.');
    }

    $animal = $db->one(
        'SELECT a.id, a.stud_id, a.name, a.studbook_number, a.sex, a.date_of_birth, ' .
        'a.sire_id, a.dam_id, a.culled, s.name AS stud_name FROM animals a ' .
        'INNER JOIN studs s ON s.id = a.stud_id WHERE a.id = ' . $db->quote($id) . ' LIMIT 1'
    );
    if (!$animal) {
        throw new Exception('Animal not found.');
    }
    if ($user['role'] === 'breeder') {
        // A selected stud alone is insufficient: the breeder must still be linked to it.
        if (!isset($user['id'], $user['current_stud_id']) ||
            (string) $user['current_stud_id'] !== (string) $animal['stud_id'] ||
            !$db->one('SELECT user_id FROM breeder_studs WHERE user_id = ' .
                $db->quote((string) $user['id']) . ' AND stud_id = ' .
                $db->quote((string) $animal['stud_id']) . ' LIMIT 1')) {
            throw new Exception('Access to this animal is denied.');
        }
    }
    return array($id, $animal, $user);
}

function animalProfileTree($db, $animal)
{
    $animals = array($animal['id'] => $animal);
    $level = array($animal);
    // Load only reachable ancestors; buildTree handles repeated animals and ancestry cycles.
    for ($generation = 0; $generation < 3; $generation++) {
        $ids = array();
        foreach ($level as $row) {
            foreach (array('sire_id', 'dam_id') as $field) {
                if (!empty($row[$field]) && !isset($animals[$row[$field]])) {
                    $ids[$row[$field]] = $db->quote((string) $row[$field]);
                }
            }
        }
        if (empty($ids)) {
            break;
        }
        $level = $db->all(
            'SELECT id, stud_id, name, studbook_number, sex, date_of_birth, sire_id, dam_id, culled ' .
            'FROM animals WHERE id IN (' . implode(', ', $ids) . ')'
        );
        foreach ($level as $row) {
            $animals[$row['id']] = $row;
        }
    }
    return Pedigree::buildTree($animal['id'], $animals, 3);
}

function animalProfileEvaluation($db, $id)
{
    return $db->one(
        'SELECT id, animal_id, conformation, movement, temperament, notes, evaluated_at ' .
        'FROM evaluations WHERE animal_id = ' . $db->quote($id) . ' LIMIT 1'
    );
}

function animalProfileRenderAncestors($node, $generation)
{
    if ($generation > 3) {
        return;
    }
    echo '<ul>';
    foreach (array('sire' => 'Sire', 'dam' => 'Dam') as $key => $label) {
        echo '<li>' . h($label) . ': ';
        if (empty($node[$key])) {
            echo 'Unknown';
        } else {
            $parent = $node[$key]['animal'];
            echo h($parent['name']) . ' (' . h($parent['studbook_number']) . ')';
            animalProfileRenderAncestors($node[$key], $generation + 1);
        }
        echo '</li>';
    }
    echo '</ul>';
}

function animalProfile($db, $auth)
{
    list($id, $animal, $user) = animalProfileAccess($db, $auth);
    $isAdmin = $user['role'] === 'admin';
    $fields = array('conformation' => 'Conformation', 'movement' => 'Movement',
        'temperament' => 'Temperament');

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$isAdmin) {
            throw new Exception('Only administrators may submit evaluations.');
        }
        check_csrf();
        $errors = array();
        $values = array();
        foreach ($fields as $field => $label) {
            $values[$field] = isset($_POST[$field]) && is_string($_POST[$field])
                ? trim($_POST[$field]) : '';
            if (!preg_match('/^[0-5]$/D', $values[$field])) {
                $errors[] = $label . ' must be an integer from 0 to 5.';
            }
        }
        $values['notes'] = isset($_POST['notes']) && is_string($_POST['notes'])
            ? $_POST['notes'] : '';
        if ((isset($_POST['notes']) && !is_string($_POST['notes'])) ||
            strlen($values['notes']) > 65535 || strpos($values['notes'], "\0") !== false ||
            !preg_match('//u', $values['notes'])) {
            $errors[] = 'Notes must be valid text of at most 65535 bytes.';
        }
        if (empty($errors)) {
            $db->execute(
                'INSERT INTO evaluations (animal_id, conformation, movement, temperament, notes, evaluated_at) VALUES (' .
                $db->quote($id) . ', ' . (int) $values['conformation'] . ', ' .
                (int) $values['movement'] . ', ' . (int) $values['temperament'] . ', ' .
                $db->quote($values['notes']) . ', NOW()) ON DUPLICATE KEY UPDATE ' .
                'conformation = VALUES(conformation), movement = VALUES(movement), ' .
                'temperament = VALUES(temperament), notes = VALUES(notes), evaluated_at = NOW()'
            );
            unset($_SESSION['animal_profile_form']);
            flash('Evaluation saved.');
        } else {
            $_SESSION['animal_profile_form'] = array(
                'id' => $id, 'user_id' => $user['id'], 'values' => $values, 'errors' => $errors
            );
        }
        header('Location: index.php?page=animal&id=' . urlencode($id));
        exit;
    }

    $evaluation = animalProfileEvaluation($db, $id);
    $tree = animalProfileTree($db, $animal);
    $values = array('conformation' => '', 'movement' => '', 'temperament' => '', 'notes' => '');
    if ($evaluation) {
        foreach ($values as $field => $unused) {
            $values[$field] = $evaluation[$field];
        }
    }
    $errors = array();
    if ($isAdmin && isset($_SESSION['animal_profile_form'])) {
        $form = $_SESSION['animal_profile_form'];
        unset($_SESSION['animal_profile_form']);
        if ($form['id'] === $id && (string) $form['user_id'] === (string) $user['id']) {
            $values = $form['values'];
            $errors = $form['errors'];
        }
    }

    echo '<h1>' . h($animal['name']) . '</h1>';
    echo '<dl><dt>Studbook number</dt><dd>' . h($animal['studbook_number']) .
        '</dd><dt>Sex</dt><dd>' . h($animal['sex']) .
        '</dd><dt>Birth date</dt><dd>' . h($animal['date_of_birth'] ? $animal['date_of_birth'] : 'Unknown') .
        '</dd><dt>Stud</dt><dd>' . h($animal['stud_name']) . '</dd></dl>';
    echo '<p><a href="index.php?page=certificate&amp;id=' . h(urlencode($id)) .
        '">View PDF</a> | <a href="index.php?page=certificate&amp;id=' .
        h(urlencode($id)) . '&amp;download=1">Download PDF</a></p>';
    echo '<div><h2>Ancestors</h2>';
    animalProfileRenderAncestors($tree, 1);
    echo '</div><div><h2>Evaluation</h2>';
    if ($evaluation) {
        echo '<dl>';
        $total = 0;
        foreach ($fields as $field => $label) {
            echo '<dt>' . h($label) . '</dt><dd>' . h($evaluation[$field]) . ' / 5</dd>';
            $total += (int) $evaluation[$field];
        }
        echo '<dt>Total</dt><dd>' . h($total) . ' / 15</dd><dt>Notes</dt><dd>' .
            nl2br(h($evaluation['notes'])) . '</dd><dt>Evaluated at</dt><dd>' .
            h($evaluation['evaluated_at']) . '</dd></dl>';
    } else {
        echo '<p>No evaluation recorded.</p>';
    }
    if ($isAdmin) {
        echo '<h3>Evaluation questionnaire</h3>';
        if (!empty($errors)) {
            echo '<div role="alert"><ul>';
            foreach ($errors as $error) {
                echo '<li>' . h($error) . '</li>';
            }
            echo '</ul></div>';
        }
        echo '<form method="post" action="index.php?page=animal&amp;id=' . h(urlencode($id)) . '">';
        echo csrf_input();
        foreach ($fields as $field => $label) {
            echo '<p><label for="evaluation-' . h($field) . '">' . h($label) .
                ' (0–5)</label> <select id="evaluation-' . h($field) . '" name="' .
                h($field) . '"><option value="">Choose a score</option>';
            for ($score = 0; $score <= 5; $score++) {
                echo '<option value="' . h($score) . '"' .
                    ((string) $values[$field] === (string) $score ? ' selected="selected"' : '') .
                    '>' . h($score) . '</option>';
            }
            echo '</select></p>';
        }
        echo '<p><label for="evaluation-notes">Notes</label><br />' .
            '<textarea id="evaluation-notes" name="notes">' . h($values['notes']) .
            '</textarea></p><button type="submit">Save evaluation</button></form>';
    }
    echo '</div>';
}

function animalCertificateText($value)
{
    return preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string) $value);
}

function animalCertificateAncestors($node, $generation, $prefix)
{
    if ($generation > 3) {
        return '';
    }
    $text = '';
    foreach (array('sire' => 'Sire', 'dam' => 'Dam') as $key => $label) {
        $path = $prefix === '' ? $label : $prefix . ' / ' . $label;
        if (empty($node[$key])) {
            $text .= $path . ": Unknown\n";
        } else {
            $parent = $node[$key]['animal'];
            $text .= $path . ': ' . animalCertificateText($parent['name']) . ' (' .
                animalCertificateText($parent['studbook_number']) . ")\n";
            $text .= animalCertificateAncestors($node[$key], $generation + 1, $path);
        }
    }
    return $text;
}

function animalCertificate($db, $auth)
{
    list($id, $animal, $user) = animalProfileAccess($db, $auth);
    $tree = animalProfileTree($db, $animal);
    $evaluation = animalProfileEvaluation($db, $id);
    $text = "Studbook certificate\n\nName: " . animalCertificateText($animal['name']) .
        "\nStudbook number: " . animalCertificateText($animal['studbook_number']) .
        "\nSex: " . animalCertificateText($animal['sex']) .
        "\nBirth date: " . animalCertificateText($animal['date_of_birth'] ? $animal['date_of_birth'] : 'Unknown') .
        "\nStud: " . animalCertificateText($animal['stud_name']) . "\n";
    if ($evaluation) {
        $total = (int) $evaluation['conformation'] + (int) $evaluation['movement'] +
            (int) $evaluation['temperament'];
        $text .= 'Evaluation total: ' . $total . " / 15\n";
    }
    $text .= "\nAncestors\n" . animalCertificateAncestors($tree, 1, '');

    require_once dirname(__FILE__) . '/CertificatePdf.php';
    $pdf = new CertificatePdf();
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->AddPage();
    $pdf->SetFont('vera', '', 11);
    $pdf->Write(0, $text);
    $destination = isset($_GET['download']) && $_GET['download'] === '1' ? 'D' : 'I';
    $pdf->Output('animal-' . $id . '.pdf', $destination);
    exit;
}
