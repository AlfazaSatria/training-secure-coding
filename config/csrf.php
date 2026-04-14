<?php
// ─── CSRF Protection helpers ───────────────────────────────────────────────────
// Must be called after startSession().

function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(string $token): bool {
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Render a hidden CSRF input field (safe to embed directly in a form).
 */
function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(generateCsrfToken()) . '">';
}

/**
 * Abort with 403 if the CSRF token in the POST body is missing or invalid.
 */
function requireCsrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($token)) {
        http_response_code(403);
        exit('CSRF validation failed. Please go back and try again.');
    }
}
