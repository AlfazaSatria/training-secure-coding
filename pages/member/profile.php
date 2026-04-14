<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('member', 'company');

$currentUser = getCurrentUser();
$conn        = getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $name  = trim($_POST['name']  ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    $errors = [];

    if (empty($name))  $errors[] = 'Name is required.';
    if (strlen($name) > 100) $errors[] = 'Name must be 100 characters or fewer.';
    if (empty($email)) $errors[] = 'Email is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
    if (empty($phone)) $errors[] = 'Phone is required.';
    if (!preg_match('/^\d{9,15}$/', $phone)) $errors[] = 'Phone must be 9–15 digits.';

    $avatarPath = $currentUser['avatar'];

    // Handle avatar upload
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $uploaded    = uploadFile($_FILES['avatar'], 'avatars/', $allowedMime, 2 * 1024 * 1024);
        if ($uploaded === false) {
            $errors[] = 'Invalid avatar. Please upload a JPG/PNG/GIF/WEBP image up to 2 MB.';
        } else {
            $avatarPath = $uploaded;
        }
    }

    if (empty($errors)) {
        $userId = (int) $_SESSION['user_id'];
        $stmt   = $conn->prepare(
            'UPDATE users SET name = ?, email = ?, phone = ?, avatar = ? WHERE id = ?'
        );
        $stmt->bind_param('ssssi', $name, $email, $phone, $avatarPath, $userId);

        if ($stmt->execute()) {
            $success     = 'Profile updated successfully!';
            $currentUser = getCurrentUser(); // Refresh
        } else {
            error_log('Profile update error: ' . $stmt->error);
            $errors[] = 'Failed to update profile. Please try again.';
        }
        $stmt->close();
    }
}

$pageTitle = 'Profile - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8 mx-auto">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4><i class="fas fa-user-edit"></i> Edit Profile –
                        <?php echo h($currentUser['name']); ?></h4>
                </div>
                <div class="card-body">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $e): ?>
                                    <li><?php echo h($e); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($success)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i> <?php echo h($success); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrfField(); ?>

                        <div class="row">
                            <div class="col-md-4 text-center mb-3">
                                <?php if ($currentUser['avatar']): ?>
                                    <img src="<?php echo BASE_URL; ?>/pages/member/<?php echo h($currentUser['avatar']); ?>"
                                         class="img-thumbnail rounded-circle"
                                         style="width:150px;height:150px;object-fit:cover;"
                                         alt="Avatar">
                                <?php else: ?>
                                    <div class="bg-secondary rounded-circle d-flex align-items-center justify-content-center"
                                         style="width:150px;height:150px;margin:0 auto;">
                                        <i class="fas fa-user fa-3x text-white"></i>
                                    </div>
                                <?php endif; ?>

                                <div class="mt-3">
                                    <label for="avatar" class="form-label">Change Avatar</label>
                                    <input type="file" class="form-control" id="avatar" name="avatar"
                                           accept="image/jpeg,image/png,image/gif,image/webp">
                                    <div class="form-text">JPG/PNG/GIF/WEBP, max 2 MB</div>
                                </div>
                            </div>

                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="name" class="form-label">Full Name</label>
                                    <input type="text" class="form-control" id="name" name="name"
                                           maxlength="100"
                                           value="<?php echo h($currentUser['name']); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email"
                                           value="<?php echo h($currentUser['email']); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="text" class="form-control" id="phone" name="phone"
                                           pattern="\d{9,15}"
                                           value="<?php echo h($currentUser['phone']); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Role</label>
                                    <input type="text" class="form-control"
                                           value="<?php echo h(ucfirst($currentUser['role'])); ?>" disabled>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Member Since</label>
                                    <input type="text" class="form-control"
                                           value="<?php echo date('F j, Y', strtotime($currentUser['created_at'])); ?>"
                                           disabled>
                                </div>
                            </div>
                        </div>

                        <hr>

                        <div class="d-flex justify-content-between">
                            <a href="<?php echo BASE_URL; ?>/pages/member/dashboard.php"
                               class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Back to Dashboard
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Update Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
