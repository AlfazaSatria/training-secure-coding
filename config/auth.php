<?php
// ─── Role-based access control helpers ───────────────────────────────────────
// Must be called after startSession() and require_once 'env.php'.

/**
 * Require the current user to be logged in AND have one of $allowedRoles.
 * Redirects to login if not authenticated; returns HTTP 403 if wrong role.
 *
 * Usage:
 *   requireRole('admin');
 *   requireRole('member', 'company');
 */
function requireRole(string ...$allowedRoles): void {
    startSession();

    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/pages/auth/login.php');
        exit;
    }

    $role = $_SESSION['user_role'] ?? '';
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        // Simple inline 403 page; replace with a proper template if desired
        echo '<!DOCTYPE html><html><head><title>403 Forbidden</title>
              <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
              </head><body class="container mt-5 text-center">
              <h1 class="text-danger"><i class="fas fa-ban"></i> 403 – Access Denied</h1>
              <p>You do not have permission to access this page.</p>
              <a href="' . BASE_URL . '/" class="btn btn-primary">Go Home</a>
              </body></html>';
        exit;
    }
}
