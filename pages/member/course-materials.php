<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';

requireRole('member', 'company');

$conn       = getConnection();
$slug       = trim($_GET['slug']     ?? '');
$materialId = (int) ($_GET['material'] ?? 0);
$userId     = (int) $_SESSION['user_id'];

if (empty($slug)) {
    header('Location: ' . BASE_URL . '/pages/member/my-courses.php');
    exit;
}

// Fetch course by slug only (not title — prevents slug injection)
$stmt = $conn->prepare(
    'SELECT c.*, comp.company_name
     FROM courses c
     JOIN companies comp ON c.company_id = comp.id
     WHERE c.slug = ?'
);
$stmt->bind_param('s', $slug);
$stmt->execute();
$courseResult = $stmt->get_result();
$stmt->close();

if ($courseResult->num_rows === 0) {
    header('Location: ' . BASE_URL . '/pages/member/my-courses.php?message=Course+not+found');
    exit;
}
$course = $courseResult->fetch_assoc();

// ─── Enrolment check (prevents IDOR on course materials) ─────────────────────
$stmt = $conn->prepare(
    "SELECT id FROM enrollments WHERE user_id = ? AND course_id = ? AND status = 'confirmed'"
);
$stmt->bind_param('ii', $userId, (int) $course['id']);
$stmt->execute();
$stmt->store_result();
if ($stmt->num_rows === 0) {
    $stmt->close();
    header('Location: ' . BASE_URL . '/pages/member/course-detail.php?id=' . (int) $course['id'] . '&message=You+must+be+enrolled+to+access+these+materials');
    exit;
}
$stmt->close();

// Fetch materials list
$stmt = $conn->prepare(
    'SELECT id, title, order_number FROM course_materials WHERE course_id = ? ORDER BY order_number ASC'
);
$stmt->bind_param('i', (int) $course['id']);
$stmt->execute();
$materials = $stmt->get_result();
$stmt->close();

// Fetch current material if requested
$currentMaterial = null;
$prevMaterial    = null;
$nextMaterial    = null;

if ($materialId > 0) {
    // Verify this material belongs to this course (prevents IDOR across courses)
    $stmt = $conn->prepare(
        'SELECT * FROM course_materials WHERE id = ? AND course_id = ?'
    );
    $stmt->bind_param('ii', $materialId, (int) $course['id']);
    $stmt->execute();
    $matResult = $stmt->get_result();
    $stmt->close();

    if ($matResult->num_rows > 0) {
        $currentMaterial = $matResult->fetch_assoc();

        $stmt = $conn->prepare(
            'SELECT id, title FROM course_materials
             WHERE course_id = ? AND order_number < ?
             ORDER BY order_number DESC LIMIT 1'
        );
        $stmt->bind_param('ii', (int) $course['id'], (int) $currentMaterial['order_number']);
        $stmt->execute();
        $prevResult  = $stmt->get_result();
        $prevMaterial = $prevResult->num_rows > 0 ? $prevResult->fetch_assoc() : null;
        $stmt->close();

        $stmt = $conn->prepare(
            'SELECT id, title FROM course_materials
             WHERE course_id = ? AND order_number > ?
             ORDER BY order_number ASC LIMIT 1'
        );
        $stmt->bind_param('ii', (int) $course['id'], (int) $currentMaterial['order_number']);
        $stmt->execute();
        $nextResult  = $stmt->get_result();
        $nextMaterial = $nextResult->num_rows > 0 ? $nextResult->fetch_assoc() : null;
        $stmt->close();
    }
}

$pageTitle = 'Course Materials - ' . $course['title'];
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container-fluid mt-4">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-md-3">
            <div class="card sticky-top" style="top:20px;">
                <div class="card-header bg-primary text-white">
                    <h6 class="mb-0"><i class="fas fa-list"></i> Course Materials</h6>
                </div>
                <div class="card-body p-0">
                    <?php if ($materials && $materials->num_rows > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while ($mat = $materials->fetch_assoc()): ?>
                                <a href="?slug=<?php echo urlencode($slug); ?>&material=<?php echo (int) $mat['id']; ?>"
                                   class="list-group-item list-group-item-action
                                          <?php echo $materialId === (int) $mat['id'] ? 'active' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <i class="fas fa-play-circle me-2"></i>
                                            <small><?php echo h($mat['title']); ?></small>
                                        </div>
                                        <span class="badge bg-secondary">
                                            <?php echo (int) $mat['order_number']; ?>
                                        </span>
                                    </div>
                                </a>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="p-3 text-muted mb-0">No materials available</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="col-md-9">
            <div class="card mb-4">
                <div class="card-body d-flex justify-content-between align-items-start">
                    <div>
                        <h2><?php echo h($course['title']); ?></h2>
                        <p class="text-muted mb-2">
                            <i class="fas fa-building"></i> <?php echo h($course['company_name']); ?>
                        </p>
                    </div>
                    <a href="<?php echo BASE_URL; ?>/pages/member/my-courses.php"
                       class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to My Courses
                    </a>
                </div>
            </div>

            <?php if ($currentMaterial): ?>
                <div class="card">
                    <div class="card-header">
                        <h4>
                            <i class="fas fa-play-circle text-primary"></i>
                            <?php echo h($currentMaterial['title']); ?>
                        </h4>
                    </div>
                    <div class="card-body">
                        <!-- Content from DB is escaped to prevent stored XSS -->
                        <div class="material-content">
                            <?php echo h($currentMaterial['content']); ?>
                        </div>

                        <?php if (!empty($currentMaterial['file_path'])): ?>
                            <hr>
                            <div class="mt-3">
                                <h6><i class="fas fa-file-download"></i> Downloadable Resources</h6>
                                <a href="<?php echo BASE_URL; ?>/<?php echo h($currentMaterial['file_path']); ?>"
                                   class="btn btn-outline-primary" target="_blank">
                                    <i class="fas fa-download"></i> Download File
                                </a>
                            </div>
                        <?php endif; ?>

                        <hr>
                        <div class="d-flex justify-content-between">
                            <div>
                                <?php if ($prevMaterial): ?>
                                    <a href="?slug=<?php echo urlencode($slug); ?>&material=<?php echo (int) $prevMaterial['id']; ?>"
                                       class="btn btn-outline-secondary">
                                        <i class="fas fa-arrow-left"></i> Previous
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div>
                                <?php if ($nextMaterial): ?>
                                    <a href="?slug=<?php echo urlencode($slug); ?>&material=<?php echo (int) $nextMaterial['id']; ?>"
                                       class="btn btn-primary">
                                        Next <i class="fas fa-arrow-right"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

            <?php else: ?>
                <!-- Course Overview -->
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-play-circle fa-4x text-primary mb-4"></i>
                        <h4>Welcome to the Course</h4>
                        <p class="text-muted"><?php echo h($course['description']); ?></p>
                        <p>Select a material from the sidebar to start learning.</p>
                        <?php
                        if ($materials) {
                            $materials->data_seek(0);
                            $first = $materials->fetch_assoc();
                            if ($first): ?>
                                <a href="?slug=<?php echo urlencode($slug); ?>&material=<?php echo (int) $first['id']; ?>"
                                   class="btn btn-primary btn-lg">
                                    <i class="fas fa-play"></i> Start First Lesson
                                </a>
                            <?php endif;
                        }
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
