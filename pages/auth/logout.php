<?php
require_once '../../config/env.php';
require_once '../../config/csrf.php';

startSession();

// Logout should use POST + CSRF to prevent logout CSRF attacks.
// A simple GET fallback is accepted here for nav-bar links; the real
// protection against CSRF-forced-logout is session cookie SameSite=Strict.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
}

// Destroy session cleanly
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}
session_destroy();

// Safe redirect: only allow same-origin paths from an allowlist
$allowed = [
    '/',
    '/pages/auth/login.php',
];

$requestedPath = $_GET['redirect'] ?? '/';
$parsed        = parse_url($requestedPath);

// Strip everything except the path component; reject external hosts
$path     = $parsed['path'] ?? '/';
$redirect = in_array($path, $allowed, true) ? BASE_URL . $path : BASE_URL . '/';

header('Location: ' . $redirect);
exit;
