<?php
ob_start();
require_once '../../config/env.php';
require_once '../../config/csrf.php';
ob_clean();

header('Content-Type: application/json');

// Restrict CORS to same origin only (no wildcard on authenticated endpoints)
$allowedOrigin = BASE_URL;
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin === $allowedOrigin) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Access-Control-Allow-Credentials: true');
}
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

startSession();

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// CSRF verification — check header token (for JSON/AJAX) or body token (for form POST)
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN']
    ?? (json_decode(file_get_contents('php://input'), true)['csrf_token'] ?? null)
    ?? ($_POST['csrf_token'] ?? '');

if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF validation failed.']);
    exit;
}

$conn   = getConnection();
$userId = (int) $_SESSION['user_id'];

// Parse request body
$rawInput = file_get_contents('php://input');
$input    = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE || empty($input)) {
    $input = $_POST;
}

if (empty($input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No input data received.']);
    exit;
}

// ─── Allowlist: only safe, non-privileged fields ──────────────────────────────
// 'role', 'is_verified', 'otp_code', 'otp_expires' are intentionally excluded.
$safeFields = ['name', 'email', 'phone', 'avatar'];

$updateFields = [];
$types        = '';
$values       = [];

foreach ($input as $key => $value) {
    if (in_array($key, $safeFields, true)) {
        // Per-field validation
        if ($key === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
            exit;
        }
        if ($key === 'phone' && !preg_match('/^\d{9,15}$/', $value)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Invalid phone number.']);
            exit;
        }
        if (strlen((string) $value) > 255) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => "Field '$key' exceeds maximum length."]);
            exit;
        }
        $updateFields[] = "$key = ?";
        $types          .= 's';
        $values[]       = (string) $value;
    }
}

if (empty($updateFields)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No valid fields to update.']);
    exit;
}

$types   .= 'i';
$values[] = $userId;

$stmt = $conn->prepare('UPDATE users SET ' . implode(', ', $updateFields) . ' WHERE id = ?');
$stmt->bind_param($types, ...$values);

if ($stmt->execute()) {
    $stmt->close();

    // Fetch updated record (only safe columns — no SELECT *)
    $sel = $conn->prepare(
        'SELECT id, name, email, phone, role, is_verified, avatar, created_at
         FROM users WHERE id = ?'
    );
    $sel->bind_param('i', $userId);
    $sel->execute();
    $updatedUser = $sel->get_result()->fetch_assoc();
    $sel->close();

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Profile updated successfully.',
        'data'    => ['user' => $updatedUser],
    ], JSON_PRETTY_PRINT);
} else {
    error_log('Profile update failed for user ' . $userId . ': ' . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Update failed. Please try again.']);
}
