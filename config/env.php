<?php
// ─── Database configuration (from environment, no hardcoded credentials) ──────
define('DB_HOST',     $_ENV['DB_HOST']     ?? 'mysql_db');
define('DB_PORT',     $_ENV['DB_PORT']     ?? '3306');
define('DB_USER',     $_ENV['DB_USER']     ?? 'root');
define('DB_PASSWORD', $_ENV['DB_PASSWORD'] ?? 'root');
define('DB_NAME',     $_ENV['DB_NAME']     ?? 'db_lab_online_course');

// ─── Application ──────────────────────────────────────────────────────────────
define('BASE_URL',    rtrim($_ENV['BASE_URL'] ?? 'http://localhost:8005', '/'));
define('UPLOAD_DIR',  'uploads/');

// ─── Secrets (read from environment — never hardcode) ─────────────────────────
define('SECRET_KEY',        $_ENV['APP_SECRET_KEY']  ?? 'change-me-in-production');
define('MAILTRAP_HOST',     $_ENV['MAILTRAP_HOST']   ?? 'sandbox.smtp.mailtrap.io');
define('MAILTRAP_PORT',     (int)($_ENV['MAILTRAP_PORT'] ?? 2525));
define('MAILTRAP_USERNAME', $_ENV['MAILTRAP_USERNAME'] ?? '');
define('MAILTRAP_PASSWORD', $_ENV['MAILTRAP_PASSWORD'] ?? '');

// ─── Debug: disabled in production; can be turned on via environment only ─────
define('DEBUG',       filter_var($_ENV['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOLEAN));
define('SHOW_ERRORS', false);   // never display errors to the user

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
// In Docker the default error_log is stderr, which Apache captures automatically.

// ─── Output-escaping helper ───────────────────────────────────────────────────
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// ─── Database connection (singleton) ─────────────────────────────────────────
function getConnection(): mysqli {
    static $connection = null;

    if ($connection === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $connection = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, (int) DB_PORT);
            $connection->set_charset('utf8mb4');
        } catch (mysqli_sql_exception $e) {
            // Log internally; never expose connection details to the browser
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(503);
            exit('Service unavailable. Please try again later.');
        }
    }

    return $connection;
}

// ─── Session management ───────────────────────────────────────────────────────
function startSession(): void {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    if (headers_sent()) {
        @session_start();
        return;
    }

    // Secure cookie flags
    ini_set('session.cookie_httponly', 1);   // XSS cannot steal cookie via JS
    ini_set('session.cookie_secure',   0);   // Set to 1 when HTTPS is enforced
    ini_set('session.use_strict_mode', 1);   // Reject externally supplied session IDs
    ini_set('session.cookie_samesite', 'Strict'); // CSRF mitigation
    ini_set('session.gc_maxlifetime',  1800); // 30-minute idle timeout

    session_start();

    // Bind session to originating IP + User-Agent to detect hijacking
    if (!isset($_SESSION['_bound_ip'])) {
        $_SESSION['_bound_ip'] = $_SERVER['REMOTE_ADDR']    ?? '';
        $_SESSION['_bound_ua'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
    } else {
        $currentIp = $_SERVER['REMOTE_ADDR']    ?? '';
        $currentUa = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if ($_SESSION['_bound_ip'] !== $currentIp || $_SESSION['_bound_ua'] !== $currentUa) {
            // Likely session hijacking; destroy and restart
            session_unset();
            session_destroy();
            session_start();
            session_regenerate_id(true);
        }
    }
}

// ─── Authentication checks ────────────────────────────────────────────────────
function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function getCurrentUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }

    $conn   = getConnection();
    $userId = (int) $_SESSION['user_id'];

    $stmt = $conn->prepare(
        'SELECT id, name, email, phone, role, is_verified, avatar, created_at
         FROM users WHERE id = ?'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

// ─── File upload ──────────────────────────────────────────────────────────────
/**
 * Validate and move an uploaded file.
 *
 * @param  array   $file        Entry from $_FILES
 * @param  string  $subDir      Sub-directory inside UPLOAD_DIR (e.g. 'avatars/')
 * @param  array   $allowedMime Allowed MIME types (detected via finfo, not user input)
 * @param  int     $maxBytes    Maximum allowed file size in bytes
 * @return string|false         Relative path on success, false on failure
 */
function uploadFile(array $file, string $subDir, array $allowedMime = [], int $maxBytes = 5242880): string|false {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }

    // Size check
    if ($file['size'] > $maxBytes) {
        return false;
    }

    // MIME detection (server-side, not from Content-Type header)
    $finfo       = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($file['tmp_name']);

    if (!empty($allowedMime) && !in_array($detectedMime, $allowedMime, true)) {
        return false;
    }

    $extMap = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/gif'       => 'gif',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];
    $ext = $extMap[$detectedMime] ?? 'bin';

    // Generate a random, non-guessable filename (no user-supplied name in path)
    $safeFileName = bin2hex(random_bytes(16)) . '.' . $ext;

    $targetDir = UPLOAD_DIR . ltrim($subDir, '/');
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0750, true);
    }

    $targetPath = $targetDir . $safeFileName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return false;
    }

    return $targetPath;
}
