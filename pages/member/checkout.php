<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('member', 'company');

$conn       = getConnection();
$courseId   = (int) ($_GET['course_id'] ?? 0);
$currentUser = getCurrentUser();

if ($courseId <= 0) {
    header('Location: ' . BASE_URL . '/pages/member/courses.php');
    exit;
}

// Fetch course with prepared statement
$stmt = $conn->prepare(
    'SELECT c.*, comp.company_name
     FROM courses c
     JOIN companies comp ON c.company_id = comp.id
     WHERE c.id = ? AND c.is_active = 1'
);
$stmt->bind_param('i', $courseId);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();

if ($result->num_rows === 0) {
    header('Location: ' . BASE_URL . '/pages/member/courses.php?message=Course+not+found');
    exit;
}
$course = $result->fetch_assoc();

// Check if already enrolled
$userId = (int) $_SESSION['user_id'];
$chk = $conn->prepare('SELECT id FROM enrollments WHERE user_id = ? AND course_id = ?');
$chk->bind_param('ii', $userId, $courseId);
$chk->execute();
$chk->store_result();
$isEnrolled = $chk->num_rows > 0;
$chk->close();

if ($isEnrolled) {
    header('Location: ' . BASE_URL . '/pages/member/course-detail.php?id=' . $courseId . '&message=Already+enrolled');
    exit;
}

// ─── POST handler ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    if ((float) $course['price'] == 0) {
        // Free course — enrol immediately
        $ins = $conn->prepare(
            "INSERT INTO enrollments (user_id, course_id, status) VALUES (?, ?, 'confirmed')"
        );
        $ins->bind_param('ii', $userId, $courseId);
        if ($ins->execute()) {
            $ins->close();
            header('Location: ' . BASE_URL . '/pages/member/course-detail.php?id=' . $courseId . '&message=Successfully+enrolled!');
            exit;
        }
        $ins->close();
        $error = 'Failed to enrol. Please try again.';
    } else {
        // Paid course — upload payment proof
        if (!isset($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Payment proof is required for paid courses.';
        } else {
            try {
                $allowedMime = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
                $savedPath   = uploadFile($_FILES['payment_proof'], 'payments/', $allowedMime, 5 * 1024 * 1024);

                if ($savedPath === false) {
                    $error = 'Invalid file type or size. Please upload an image (JPG/PNG/GIF/WEBP) or PDF up to 5 MB.';
                } else {
                    $ins = $conn->prepare(
                        "INSERT INTO enrollments (user_id, course_id, payment_proof, status)
                         VALUES (?, ?, ?, 'pending')"
                    );
                    $ins->bind_param('iis', $userId, $courseId, $savedPath);
                    if ($ins->execute()) {
                        $ins->close();
                        header('Location: ' . BASE_URL . '/pages/member/course-detail.php?id=' . $courseId . '&message=Payment+submitted+for+review');
                        exit;
                    }
                    $ins->close();
                    $error = 'Failed to submit payment. Please try again.';
                }
            } catch (Throwable $e) {
                error_log('Checkout upload error: ' . $e->getMessage());
                $error = 'Upload error. Please try again.';
            }
        }
    }
}

$pageTitle = 'Checkout - ' . $course['title'];
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h4><i class="fas fa-shopping-cart"></i> Checkout</h4>
                </div>
                <div class="card-body">
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle"></i> <?php echo h($error); ?>
                        </div>
                    <?php endif; ?>

                    <!-- Course Information -->
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-8">
                                    <h5><?php echo h($course['title']); ?></h5>
                                    <p class="text-muted">By <?php echo h($course['company_name']); ?></p>
                                    <p><?php echo h(mb_substr($course['description'], 0, 200)) . '...'; ?></p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <h3 class="text-success">
                                        <?php echo $course['price'] == 0 ? 'Free' : '$' . number_format($course['price'], 2); ?>
                                    </h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrfField(); ?>

                        <!-- Student Information -->
                        <div class="card mb-4">
                            <div class="card-header"><h6><i class="fas fa-user"></i> Student Information</h6></div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <label class="form-label">Name</label>
                                        <input type="text" class="form-control"
                                               value="<?php echo h($currentUser['name']); ?>" disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Email</label>
                                        <input type="email" class="form-control"
                                               value="<?php echo h($currentUser['email']); ?>" disabled>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Payment for paid courses -->
                        <?php if ($course['price'] > 0): ?>
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h6><i class="fas fa-credit-card"></i> Payment Information</h6>
                                </div>
                                <div class="card-body">
                                    <div class="alert alert-info">
                                        <h6><i class="fas fa-university"></i> Bank Transfer Details</h6>
                                        <p><strong>Bank:</strong> VulnBank</p>
                                        <p><strong>Account Number:</strong> 1234567890</p>
                                        <p><strong>Account Name:</strong> VulnCourse Platform</p>
                                        <p><strong>Amount:</strong> $<?php echo number_format($course['price'], 2); ?></p>
                                    </div>
                                    <div class="mb-3">
                                        <label for="payment_proof" class="form-label">Payment Proof</label>
                                        <input type="file" class="form-control" id="payment_proof"
                                               name="payment_proof"
                                               accept="image/jpeg,image/png,image/gif,image/webp,application/pdf"
                                               required>
                                        <div class="form-text">Upload your payment receipt (JPG/PNG/GIF/WEBP/PDF, max 5 MB)</div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Order Summary -->
                        <div class="card mb-4">
                            <div class="card-header"><h6><i class="fas fa-receipt"></i> Order Summary</h6></div>
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <span>Course Price:</span>
                                    <span class="fw-bold">
                                        <?php echo $course['price'] == 0 ? 'Free' : '$' . number_format($course['price'], 2); ?>
                                    </span>
                                </div>
                                <hr>
                                <div class="d-flex justify-content-between h5">
                                    <span>Total:</span>
                                    <span class="text-success">
                                        <?php echo $course['price'] == 0 ? 'Free' : '$' . number_format($course['price'], 2); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="<?php echo BASE_URL; ?>/pages/member/course-detail.php?id=<?php echo (int) $course['id']; ?>"
                               class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Back to Course
                            </a>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-check"></i>
                                <?php echo $course['price'] == 0 ? 'Enroll for Free' : 'Submit Payment'; ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
