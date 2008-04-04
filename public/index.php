<?php
// Buffer page output so form handlers can redirect before the layout is sent.
ob_start();
try {
    require_once dirname(__FILE__) . '/../app/bootstrap.php';
} catch (Exception $e) {
    error_log($e->getMessage());
    header('HTTP/1.1 500 Internal Server Error');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'The application could not start. Check the server log and configuration.';
    exit;
}
require_once dirname(__FILE__) . '/../app/StudManagement.php';
require_once dirname(__FILE__) . '/../app/AnimalManagement.php';
require_once dirname(__FILE__) . '/../app/AnimalProfile.php';
require_once dirname(__FILE__) . '/../app/BreederManagement.php';

header('Content-Type: text/html; charset=UTF-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'dashboard';
$user = null;
$error = '';

try {
    $user = $auth->user();
    if ($user && $user['role'] === 'breeder' && !BREEDER_ACCESS_ENABLED) {
        $auth->logout();
        $user = null;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'login') {
        check_csrf();
        $username = form_value('username', '');
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if ($auth->login($username, $password)) {
            $loggedInUser = $auth->user();
            if ($loggedInUser['role'] === 'breeder' && !BREEDER_ACCESS_ENABLED) {
                $auth->logout();
                $error = 'Breeder access is not available yet.';
            } else {
                unset($_SESSION['csrf']);
                redirect('dashboard');
            }
        } else {
            $error = 'Invalid username or password.';
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'logout') {
        check_csrf();
        $auth->logout();
        unset($_SESSION['csrf']);
        redirect('login');
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $page === 'switch-stud') {
        check_csrf();
        $studId = form_value('stud_id', '');
        if (!$user || $user['role'] !== 'breeder' || !ctype_digit($studId) ||
            !$auth->switchStud($studId)) {
            throw new Exception('The selected stud is not available.');
        }
        flash('Stud changed.');
        redirect('dashboard');
    }

    if ($page === 'certificate') {
        if (!$user) {
            redirect('login');
        }
        animalCertificate($db, $auth);
        exit;
    }

    ob_start();
    if (!$user) {
        echo '<h1>Sign in</h1>';
        if ($error !== '') {
            echo '<p class="error">' . h($error) . '</p>';
        }
        echo '<form method="post" action="index.php?page=login">' . csrf_input();
        echo '<label>Username <input type="text" name="username" /></label>';
        echo '<label>Password <input type="password" name="password" /></label>';
        echo '<button type="submit">Sign in</button></form>';
    } elseif ($page === 'studs' && $user['role'] === 'admin') {
        studManagement($db);
    } elseif ($page === 'breeders' && $user['role'] === 'admin' && BREEDER_ACCESS_ENABLED) {
        breederManagement($db, $auth);
    } elseif ($page === 'animals') {
        animalManagement($db, $auth);
    } elseif ($page === 'animal') {
        animalProfile($db, $auth);
    } elseif ($page === 'dashboard') {
        echo '<h1>Dashboard</h1><p>Welcome, ' . h($user['username']) . '.</p>';
        if ($user['role'] === 'admin') {
            $studCount = $db->one('SELECT COUNT(*) AS total FROM studs');
            $animalCount = $db->one('SELECT COUNT(*) AS total FROM animals');
            echo '<div class="summary"><p><strong>' . h($studCount['total']) .
                '</strong> studs</p><p><strong>' . h($animalCount['total']) . '</strong> animals</p></div>';
        } else {
            echo '<p>Select a linked stud to view its animals and certificates.</p>';
        }
    } else {
        header('HTTP/1.1 404 Not Found');
        echo '<h1>Page not found</h1>';
    }
    $content = ob_get_clean();
} catch (Exception $e) {
    if (ob_get_level() > 1) {
        ob_end_clean();
    }
    error_log($e->getMessage());
    header('HTTP/1.1 400 Bad Request');
    $content = '<h1>Request could not be completed</h1><p>Please check your input and try again. ' .
        'If the problem continues, contact the administrator.</p>';
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <title>Studbook</title>
    <link rel="stylesheet" type="text/css" href="style.css" />
    <script type="text/javascript" src="js/vendor/jquery-1.2.3/jquery.js"></script>
    <script type="text/javascript" src="js/app.js"></script>
</head>
<body>
<div id="header"><div class="inner"><a class="brand" href="index.php">Studbook</a>
<?php if ($user) { ?>
    <div class="account"><?php echo h($user['username']); ?>
        <form method="post" action="index.php?page=logout"><?php echo csrf_input(); ?>
            <button type="submit">Sign out</button>
        </form>
    </div>
<?php } ?>
</div></div>
<?php if ($user) { ?>
<div id="navigation"><div class="inner">
    <a href="index.php">Dashboard</a>
    <?php if ($user['role'] === 'admin') { ?><a href="index.php?page=studs">Studs</a><?php } ?>
    <a href="index.php?page=animals">Animals</a>
    <?php if ($user['role'] === 'admin' && BREEDER_ACCESS_ENABLED) { ?><a href="index.php?page=breeders">Breeders</a><?php } ?>
    <?php if ($user['role'] === 'breeder') {
        $studs = $auth->linkedStuds(); ?>
    <form method="post" action="index.php?page=switch-stud" class="stud-switch">
        <?php echo csrf_input(); ?>
        <label for="stud_id">Current stud</label>
        <select name="stud_id" id="stud_id">
        <?php foreach ($studs as $stud) { ?>
            <option value="<?php echo h($stud['id']); ?>"<?php
                if ($user['current_stud_id'] == $stud['id']) { echo ' selected="selected"'; }
            ?>><?php echo h($stud['name']); ?></option>
        <?php } ?>
        </select>
        <button type="submit">Switch</button>
    </form>
    <?php } ?>
</div></div>
<?php } ?>
<div id="main" class="inner">
    <?php if (!empty($_SESSION['flash'])) { ?>
        <p class="notice"><?php echo h($_SESSION['flash']); unset($_SESSION['flash']); ?></p>
    <?php } ?>
    <?php echo $content; ?>
</div>
<div id="footer" class="inner">Studbook</div>
</body>
</html>
