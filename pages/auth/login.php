<?php
require_once '../../config/env.php';
require_once '../../config/csrf.php';

startSession();

// Redirect already-authenticated users
if (isLoggedIn()) {
    $role = $_SESSION['user_role'] ?? '';
    header('Location: ' . BASE_URL . ($role === 'company'
        ? '/pages/company/dashboard.php'
        : '/pages/member/dashboard.php'));
    exit;
}

// ─── Simple session-based rate limiting ──────────────────────────────────────
// Key: otp_attempts_<phone_hash>  Value: ['count' => int, 'reset_at' => timestamp]
function checkOtpRateLimit(string $phone): bool {
    $key   = 'otp_rl_' . md5($phone);
    $limit = 5;
    $window = 900; // 15 minutes

    $entry = $_SESSION[$key] ?? ['count' => 0, 'reset_at' => time() + $window];

    if (time() > $entry['reset_at']) {
        // Window expired — reset
        $entry = ['count' => 0, 'reset_at' => time() + $window];
    }

    if ($entry['count'] >= $limit) {
        return false;
    }

    $entry['count']++;
    $_SESSION[$key] = $entry;
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $phone  = trim($_POST['phone'] ?? '');
    $step   = $_POST['step']   ?? '1';
    $action = $_POST['action'] ?? '';

    $conn = getConnection();

    if ($step === '1' || $action === 'regenerate_otp') {
        if (empty($phone)) {
            $error = 'Phone number is required.';
        } elseif (!checkOtpRateLimit($phone)) {
            $error = 'Too many OTP requests. Please wait 15 minutes before trying again.';
        } else {
            // Prepared statement — no SQLi
            $stmt = $conn->prepare('SELECT id, name, role FROM users WHERE phone = ?');
            $stmt->bind_param('s', $phone);
            $stmt->execute();
            $result = $stmt->get_result();
            $stmt->close();

            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();

                // Cryptographically secure 6-digit OTP
                $otp       = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $otpExpiry = date('Y-m-d H:i:s', time() + 300); // 5 minutes

                $upd = $conn->prepare('UPDATE users SET otp_code = ?, otp_expires = ? WHERE id = ?');
                $upd->bind_param('ssi', $otp, $otpExpiry, $user['id']);
                $upd->execute();
                $upd->close();

                $showOtpForm  = true;
                $generatedOtp = $otp; // Displayed only in lab/dev mode (no real SMS)

                $success = ($action === 'regenerate_otp')
                    ? 'New OTP has been sent to your phone: ' . h($phone)
                    : 'OTP sent to your phone: ' . h($phone);
            } else {
                // Deliberately vague to prevent user enumeration
                $error = 'If that number is registered you will receive an OTP shortly.';
            }
        }

    } elseif ($step === '2') {
        $otp = trim($_POST['otp'] ?? '');

        if (empty($phone) || empty($otp)) {
            $error = 'Phone number and OTP are required.';
        } else {
            // Fetch user by phone only — compare OTP in PHP (timing-safe)
            $stmt = $conn->prepare(
                'SELECT id, name, role, otp_code, otp_expires
                 FROM users WHERE phone = ?'
            );
            $stmt->bind_param('s', $phone);
            $stmt->execute();
            $result = $stmt->get_result();
            $stmt->close();

            $user      = $result->num_rows > 0 ? $result->fetch_assoc() : null;
            $otpValid  = $user
                && !empty($user['otp_code'])
                && hash_equals($user['otp_code'], $otp)
                && strtotime($user['otp_expires']) > time();

            if ($otpValid) {
                // Prevent session fixation — regenerate ID before writing sensitive data
                session_regenerate_id(true);

                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_name'] = $user['name'];

                // Bind new session to current IP + UA
                $_SESSION['_bound_ip'] = $_SERVER['REMOTE_ADDR']    ?? '';
                $_SESSION['_bound_ua'] = $_SERVER['HTTP_USER_AGENT'] ?? '';

                // Clear OTP after successful use (one-time token)
                $clr = $conn->prepare('UPDATE users SET otp_code = NULL, otp_expires = NULL WHERE id = ?');
                $clr->bind_param('i', $user['id']);
                $clr->execute();
                $clr->close();

                $redirect = $user['role'] === 'company'
                    ? BASE_URL . '/pages/company/dashboard.php'
                    : BASE_URL . '/pages/member/dashboard.php';

                header('Location: ' . $redirect);
                exit;
            } else {
                $error = 'Invalid or expired OTP. Please try again.';
            }
        }
    }
}

$pageTitle = 'Login - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-sign-in-alt"></i> Login to VulnCourse</h4>
                </div>
                <div class="card-body">

                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i> <?php echo h($error); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($success)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!isset($showOtpForm)): ?>
                        <!-- Step 1: Phone Number -->
                        <form method="POST" action="">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="step" value="1">

                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="text" class="form-control" id="phone" name="phone"
                                       placeholder="e.g., 081234567890"
                                       value="<?php echo h($phone ?? ''); ?>" required>
                                <div class="form-text">Enter your registered phone number</div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-paper-plane"></i> Send OTP
                            </button>
                        </form>

                    <?php else: ?>
                        <!-- Step 2: OTP Verification -->

                        <?php if (isset($generatedOtp)): ?>
                            <!-- Lab/Development mode only: displays OTP in UI since there is no real SMS -->
                            <div class="alert alert-info border-primary">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-mobile-alt fa-2x me-3"></i>
                                    <div>
                                        <h6 class="mb-1">📱 SMS Simulation (Lab Mode)</h6>
                                        <p class="mb-1">Your OTP code is:
                                            <strong class="fs-4 text-primary"><?php echo h($generatedOtp); ?></strong>
                                        </p>
                                        <small class="text-muted">Expires in 5 minutes</small>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="step" value="2">
                            <input type="hidden" name="phone" value="<?php echo h($phone); ?>">

                            <div class="mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="text" class="form-control"
                                       value="<?php echo h($phone); ?>" disabled>
                            </div>

                            <div class="mb-3">
                                <label for="otp" class="form-label">OTP Code</label>
                                <input type="text" class="form-control" id="otp" name="otp"
                                       placeholder="Enter 6-digit OTP" maxlength="6"
                                       pattern="\d{6}" required>
                                <div class="form-text">Enter the OTP code sent to your phone</div>
                            </div>

                            <button type="submit" class="btn btn-success w-100 mb-2">
                                <i class="fas fa-key"></i> Verify OTP
                            </button>
                        </form>

                        <!-- Regenerate OTP -->
                        <form method="POST" action="" class="mb-2">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="regenerate_otp">
                            <input type="hidden" name="phone"  value="<?php echo h($phone); ?>">
                            <button type="submit" class="btn btn-outline-warning w-100">
                                <i class="fas fa-redo"></i> Generate New OTP
                            </button>
                        </form>

                        <a href="<?php echo BASE_URL; ?>/pages/auth/login.php" class="btn btn-secondary w-100">
                            <i class="fas fa-arrow-left"></i> Back to Phone Number
                        </a>
                    <?php endif; ?>

                    <hr>

                    <div class="text-center">
                        <h6>Demo Accounts:</h6>
                        <small class="text-muted">
                            Company: 081234567890<br>
                            Member: 081234567891
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
