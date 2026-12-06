<?php
/**
 * auth.php: sessions, role checks and small helpers used on every page.
 *
 * After login, $_SESSION['user'] holds:
 *   id, username, role ('staff' | 'instructor' | 'customer'),
 *   customer_id, instructor_id, display_name
 */

if (session_status() === PHP_SESSION_NONE) {
    // Behind Render's HTTPS proxy, mark the session cookie Secure so it is never sent over plain HTTP.
    $isHttps = ($_SERVER['HTTPS'] ?? '') === 'on'
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $isHttps]);
    session_start();
}

/** Escape text for HTML output. Use this on EVERY value printed into a page (prevents XSS). */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** The page each role lands on after logging in. */
function homeFor(string $role): string
{
    return match ($role) {
        'staff'      => 'schedule.php',
        'instructor' => 'materials.php',
        'customer'   => 'portal.php',
        default      => 'login.php',
    };
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Call at the top of every protected page, e.g. requireRole('staff', 'instructor').
 * Sends the visitor to login.php if they aren't logged in or their role isn't allowed.
 * (login.php then forwards an already-logged-in user to their own home page.)
 */
function requireRole(string ...$roles): array
{
    $user = currentUser();
    if ($user === null) {
        flash('Please log in first.', 'error');
        redirect('login.php');
    }
    if (!in_array($user['role'], $roles, true)) {
        flash('Your account does not have access to that page.', 'error');
        redirect('login.php');
    }
    return $user;
}

// ---- Flash messages: shown once on the next page load ----------------------
function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['message' => $message, 'type' => $type];
}

function takeFlashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// ---- CSRF protection: every POST form carries a secret per-session token ----
function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function checkCsrf(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        http_response_code(400);
        exit('Invalid or expired form. Go back, refresh the page and try again.');
    }
}

// ---- Input and formatting helpers -------------------------------------------

/** Read a string from $_GET or $_POST safely (arrays and missing keys become ''). */
function param(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Return the date if it's a valid YYYY-MM-DD string, otherwise null. */
function validDate(string $s): ?string
{
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

function money($amount): string
{
    return '$' . number_format((float) $amount, 2);
}

function fmtDateTime(string $dt): string
{
    return date('D M j, Y g:i A', strtotime($dt));
}

function fmtDate(string $dt): string
{
    return date('M j, Y', strtotime($dt));
}
