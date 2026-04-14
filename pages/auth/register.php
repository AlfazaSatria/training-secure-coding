<?php
require_once '../../config/env.php';
require_once '../../config/csrf.php';

startSession();

// Redirect already-authenticated users
if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/pages/member/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $name  = trim($_POST['name']  ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    // Role is NOT user-controlled; default to 'member'.
    // Only 'member' is allowed via self-registration.
    $role = 'member';

    $conn = getConnection();

    if (empty($name) || empty($email) || empty($phone)) {
        $error = 'All fields are required.';
    } elseif (strlen($name) > 100) {
        $error = 'Name must be 100 characters or fewer.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!preg_match('/^\d{9,15}$/', $phone)) {
        $error = 'Phone number must be 9–15 digits.';
    } else {
        // Check for duplicates with prepared statement
        $chk = $conn->prepare('SELECT id FROM users WHERE phone = ? OR email = ?');
        $chk->bind_param('ss', $phone, $email);
        $chk->execute();
        $chk->store_result();

        if ($chk->num_rows > 0) {
            $error = 'Phone number or email already exists.';
        } else {
            $ins = $conn->prepare(
                'INSERT INTO users (name, email, phone, role, is_verified)
                 VALUES (?, ?, ?, ?, 1)'
            );
            $ins->bind_param('ssss', $name, $email, $phone, $role);

            if ($ins->execute()) {
                $success = 'Registration successful! You can now login.';
            } else {
                error_log('Registration failed: ' . $ins->error);
                $error = 'Registration failed. Please try again.';
            }
            $ins->close();
        }
        $chk->close();
    }
}

$pageTitle = 'Register - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="fas fa-user-plus"></i> Register for VulnCourse</h4>
                </div>
                <div class="card-body">

                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i> <?php echo h($error); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($success)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i> <?php echo h($success); ?>
                            <br><a href="<?php echo BASE_URL; ?>/pages/auth/login.php">Click here to login</a>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <?php echo csrfField(); ?>

                        <div class="mb-3">
                            <label for="name" class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="name" name="name"
                                   maxlength="100"
                                   value="<?php echo h($_POST['name'] ?? ''); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?php echo h($_POST['email'] ?? ''); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label">Phone Number</label>
                            <input type="text" class="form-control" id="phone" name="phone"
                                   placeholder="e.g., 081234567890"
                                   value="<?php echo h($_POST['phone'] ?? ''); ?>"
                                   pattern="\d{9,15}" required>
                        </div>

                        <button type="submit" class="btn btn-success w-100">
                            <i class="fas fa-user-plus"></i> Register
                        </button>
                    </form>

                    <hr>

                    <div class="text-center">
                        <p>Already have an account?
                            <a href="<?php echo BASE_URL; ?>/pages/auth/login.php">Login here</a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
