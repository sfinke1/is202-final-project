<?php
/**
 * setup.php: OPTIONAL one-time helper.
 *
 * seed.sql already contains valid bcrypt hashes for "password123", so you
 * normally don't need this. Use it if logins ever stop working (for example
 * after hand-editing user_account): it resets EVERY demo account's password
 * to "password123" using PHP's own password_hash().
 *
 * It only runs from the same computer (localhost). Delete it before putting
 * the app anywhere public.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('setup.php can only be run from localhost.');
}

$done = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $users  = db()->query('SELECT id FROM user_account')->fetchAll();
    $update = db()->prepare('UPDATE user_account SET password_hash = ? WHERE id = ?');
    foreach ($users as $u) {
        // password_hash() adds a random salt, so every user gets a different hash.
        $update->execute([password_hash('password123', PASSWORD_DEFAULT), $u['id']]);
        $done++;
    }
}

$pageTitle = 'Setup';
require __DIR__ . '/includes/header.php';
?>
<div class="card narrow">
    <h1>Demo setup</h1>
    <?php if ($done): ?>
        <div class="flash flash-success">Reset <?= e($done) ?> accounts to password "password123".</div>
        <p><a class="btn btn-primary" href="login.php">Go to login</a></p>
    <?php else: ?>
        <p>This resets the password of every account in <code>user_account</code> to <strong>password123</strong>.</p>
        <form method="post">
            <?= csrfField() ?>
            <button class="btn btn-primary" type="submit">Reset demo passwords</button>
        </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
