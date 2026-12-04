<?php
// Entry point: send logged-in users to their home page, everyone else to login.
require_once __DIR__ . '/includes/auth.php';

$user = currentUser();
redirect($user ? homeFor($user['role']) : 'login.php');
