<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

// Already logged in? Go straight to this role's home page.
if (currentUser()) {
    redirect(homeFor(currentUser()['role']));
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $username = param($_POST, 'username');
    $password = $_POST['password'] ?? '';

    // Prepared statement: the username is sent as data, never pasted into the SQL.
    $stmt = db()->prepare(
        'SELECT u.id, u.username, u.password_hash, u.role, u.customer_id, u.instructor_id,
                COALESCE(c.name, i.name, u.username) AS display_name
         FROM user_account u
         LEFT JOIN customer   c ON c.id = u.customer_id
         LEFT JOIN instructor i ON i.id = u.instructor_id
         WHERE u.username = ?'
    );
    $stmt->execute([$username]);
    $row = $stmt->fetch();

    // password_verify() re-hashes the typed password with the stored salt and compares.
    if ($row && is_string($password) && password_verify($password, $row['password_hash'])) {
        // Upgrade the hash automatically if PHP's default algorithm/cost has changed.
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE user_account SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }

        session_regenerate_id(true);   // new session id on login (stops session fixation)
        $_SESSION['user'] = [
            'id'            => (int) $row['id'],
            'username'      => $row['username'],
            'role'          => $row['role'],
            'customer_id'   => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
            'instructor_id' => $row['instructor_id'] !== null ? (int) $row['instructor_id'] : null,
            'display_name'  => $row['display_name'],
        ];
        redirect(homeFor($row['role']));
    }

    // Same message for "no such user" and "wrong password", so it doesn't reveal which usernames exist.
    $error = 'Incorrect username or password.';
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<div class="login-box card">
    <h1>Log in</h1>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <?php if (isset($_GET['logged_out']) && !$error): ?><div class="flash flash-success">You have been logged out.</div><?php endif; ?>
    <form method="post" action="login.php">
        <?= csrfField() ?>
        <label>Username
            <input type="text" name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
        </label>
        <label>Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit" class="btn btn-primary">Log in</button>
    </form>

    <details class="demo-logins">
        <summary>Demo logins (password: password123)</summary>
        <table>
            <tr><th>Role</th><th>Usernames</th></tr>
            <tr><td>Staff</td><td>staff</td></tr>
            <tr><td>Instructor</td><td>maria, james, aiko</td></tr>
            <tr><td>Customer</td><td>emma, liam, olivia, noah, ava</td></tr>
        </table>
    </details>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
