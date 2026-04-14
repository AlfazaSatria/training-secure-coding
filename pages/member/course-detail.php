<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';

requireRole('member', 'company');

$conn     = getConnection();
$courseId = (int) ($_GET['id'] ?? 0);

if ($courseId <= 0) {
    header('Location: ' . BASE_URL . '/pages/member/courses.php');
    exit;
}

$stmt = $conn->prepare(
    'SELECT c.*, comp.company_name, comp.description AS company_description
     FROM courses c
     JOIN companies comp ON c.company_id = comp.id
     WHERE c.id = ?'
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

// Materials count
$stmt = $conn->prepare('SELECT COUNT(*) AS total FROM course_materials WHERE course_id = ?');
$stmt->bind_param('i', $courseId);
$stmt->execute();
$materialsCount = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
$stmt->close();

// Enrollment check
$userId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare('SELECT * FROM enrollments WHERE user_id = ? AND course_id = ?');
$stmt->bind_param('ii', $userId, $courseId);
$stmt->execute();
$enrollmentResult = $stmt->get_result();
$isEnrolled = $enrollmentResult->num_rows > 0;
$enrollment = $isEnrolled ? $enrollmentResult->fetch_assoc() : null;
$stmt->close();

// Materials preview (no user input — safe)
$stmt = $conn->prepare(
    'SELECT title, order_number FROM course_materials WHERE course_id = ? ORDER BY order_number ASC'
);
$stmt->bind_param('i', $courseId);
$stmt->execute();
$materialsPreview = $stmt->get_result();
$stmt->close();

$pageTitle = h($course['title']) . ' - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <div class="card mb-4">
                <img src="https://images.pexels.com/photos/1181671/pexels-photo-1181671.jpeg?auto=compress&cs=tinysrgb&w=800"
                     class="card-img-top" alt="Course thumbnail"
                     style="height:300px;object-fit:cover;">
                <div class="card-body">
                    <h1 class="card-title"><?php echo h($course['title']); ?></h1>

                    <div class="d-flex align-items-center mb-3">
                        <span class="badge bg-primary me-2">
                            <i class="fas fa-building"></i> <?php echo h($course['company_name']); ?>
                        </span>
                        <span class="badge bg-success me-2">
                            <i class="fas fa-tag"></i>
                            <?php echo $course['price'] == 0 ? 'Free' : '$' . number_format($course['price'], 2); ?>
                        </span>
                        <span class="badge bg-info">
                            <i class="fas fa-book-open"></i> <?php echo (int) $materialsCount; ?> Materials
                        </span>
                    </div>

                    <p class="card-text"><?php echo h($course['description']); ?></p>

                    <?php if ($isEnrolled): ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <strong>Enrollment Status:</strong>
                            <span class="badge bg-<?php echo $enrollment['status'] === 'confirmed' ? 'success' : ($enrollment['status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                <?php echo h(ucfirst($enrollment['status'])); ?>
                            </span>

                            <?php if ($enrollment['status'] === 'confirmed'): ?>
                                <div class="mt-2">
                                    <a href="<?php echo BASE_URL; ?>/pages/member/course-materials.php?slug=<?php echo urlencode($course['slug']); ?>"
                                       class="btn btn-success">
                                        <i class="fas fa-play"></i> Start Learning
                                    </a>
                                </div>
                            <?php elseif ($enrollment['status'] === 'pending'): ?>
                                <div class="mt-2">
                                    <small>Your payment is being reviewed.</small>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Course Content Preview -->
            <div class="card">
                <div class="card-header"><h5><i class="fas fa-list"></i> Course Content</h5></div>
                <div class="card-body">
                    <?php if ($materialsPreview && $materialsPreview->num_rows > 0): ?>
                        <div class="list-group">
                            <?php while ($material = $materialsPreview->fetch_assoc()): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <i class="fas fa-play-circle text-primary me-2"></i>
                                        <?php echo h($material['title']); ?>
                                    </div>
                                    <span class="badge bg-secondary">
                                        <?php echo (int) $material['order_number']; ?>
                                    </span>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No materials available yet.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <!-- Enrolment Card -->
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5><i class="fas fa-graduation-cap"></i> Enroll in this Course</h5>
                </div>
                <div class="card-body">
                    <div class="text-center mb-3">
                        <h3 class="text-success">
                            <?php echo $course['price'] == 0 ? 'Free' : '$' . number_format($course['price'], 2); ?>
                        </h3>
                    </div>

                    <?php if (!$isEnrolled): ?>
                        <a href="<?php echo BASE_URL; ?>/pages/member/checkout.php?course_id=<?php echo (int) $course['id']; ?>"
                           class="btn btn-success w-100 mb-2">
                            <i class="fas fa-shopping-cart"></i> Enroll Now
                        </a>
                    <?php elseif ($enrollment['status'] === 'confirmed'): ?>
                        <a href="<?php echo BASE_URL; ?>/pages/member/course-materials.php?slug=<?php echo urlencode($course['slug']); ?>"
                           class="btn btn-primary w-100 mb-2">
                            <i class="fas fa-play"></i> Continue Learning
                        </a>
                    <?php else: ?>
                        <button class="btn btn-secondary w-100 mb-2" disabled>
                            <i class="fas fa-clock"></i>
                            <?php echo $enrollment['status'] === 'pending' ? 'Pending Approval' : 'Enrollment Rejected'; ?>
                        </button>
                    <?php endif; ?>

                    <a href="<?php echo BASE_URL; ?>/pages/member/courses.php"
                       class="btn btn-outline-secondary w-100">
                        <i class="fas fa-arrow-left"></i> Back to Courses
                    </a>
                </div>
            </div>

            <!-- Company Info -->
            <div class="card">
                <div class="card-header"><h6><i class="fas fa-building"></i> About the Company</h6></div>
                <div class="card-body">
                    <h6><?php echo h($course['company_name']); ?></h6>
                    <p class="small">
                        <?php echo $course['company_description']
                            ? h($course['company_description'])
                            : 'No description available.'; ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
