<?php
/**
 * header.php: page top, navigation bar (links depend on role) and flash messages.
 * Set $pageTitle before including this file.
 */
$user  = currentUser();
$role  = $user['role'] ?? null;
$here  = basename($_SERVER['SCRIPT_NAME']);

$links = match ($role) {
    'staff'      => ['schedule.php' => 'Schedule', 'payroll.php' => 'Payroll', 'materials.php' => 'Materials'],
    'instructor' => ['schedule.php' => 'My lessons', 'materials.php' => 'Materials'],
    'customer'   => ['portal.php' => 'My account'],
    default      => [],
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Music Lessons') ?> | Harmony Music Lessons</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="index.php">&#9835; Harmony Music Lessons</a>
        <?php if ($user): ?>
            <nav>
                <?php foreach ($links as $href => $label): ?>
                    <a href="<?= e($href) ?>" class="<?= $here === $href ? 'active' : '' ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
            <div class="who">
                <?= e($user['display_name']) ?> <span class="badge"><?= e($role) ?></span>
                <a href="logout.php">Log out</a>
            </div>
        <?php endif; ?>
    </div>
</header>
<main class="wrap">
<?php foreach (takeFlashes() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
