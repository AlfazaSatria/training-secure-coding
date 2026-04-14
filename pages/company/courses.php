<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('company');

$currentUser = getCurrentUser();
$conn        = getConnection();
$userId      = (int) $_SESSION['user_id'];

// Scope to THIS company only
$stmt = $conn->prepare('SELECT * FROM companies WHERE user_id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$company = $stmt->get_result()->fetch_assoc();
$stmt->close();

$companyId = (int) ($company['id'] ?? 0);
if ($companyId === 0) {
    http_response_code(403);
    exit('Company profile not found.');
}

// ─── Mutations — POST + CSRF ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $title       = trim($_POST['title']       ?? '');
        $description = trim($_POST['description'] ?? '');
        $price       = (float) ($_POST['price']   ?? 0);

        if (empty($title)) {
            $error = 'Title is required.';
        } elseif (strlen($title) > 255) {
            $error = 'Title must be 255 characters or fewer.';
        } elseif ($price < 0) {
            $error = 'Price cannot be negative.';
        } else {
            // Generate URL-safe slug
            $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($title));
            $slug = trim($slug, '-');

            $ins = $conn->prepare(
                'INSERT INTO courses (company_id, title, slug, description, price)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $ins->bind_param('isssd', $companyId, $title, $slug, $description, $price);
            if ($ins->execute()) {
                $success = 'Course created successfully!';
            } else {
                error_log('Course create error: ' . $ins->error);
                $error = 'Failed to create course.';
            }
            $ins->close();
        }

    } elseif ($action === 'update') {
        $courseId    = (int) ($_POST['course_id']   ?? 0);
        $title       = trim($_POST['title']          ?? '');
        $description = trim($_POST['description']    ?? '');
        $price       = (float) ($_POST['price']      ?? 0);

        if ($courseId <= 0 || empty($title)) {
            $error = 'Invalid input.';
        } else {
            // Authorisation: only update courses owned by THIS company
            $upd = $conn->prepare(
                'UPDATE courses SET title = ?, description = ?, price = ?
                 WHERE id = ? AND company_id = ?'
            );
            $upd->bind_param('ssdii', $title, $description, $price, $courseId, $companyId);
            if ($upd->execute()) {
                $success = 'Course updated successfully!';
            } else {
                $error = 'Failed to update course.';
            }
            $upd->close();
        }

    } elseif ($action === 'delete') {
        $courseId = (int) ($_POST['course_id'] ?? 0);

        // Authorisation: only delete courses owned by THIS company
        $del = $conn->prepare('DELETE FROM courses WHERE id = ? AND company_id = ?');
        $del->bind_param('ii', $courseId, $companyId);
        if ($del->execute()) {
            $success = 'Course deleted successfully!';
        } else {
            $error = 'Failed to delete course.';
        }
        $del->close();
    }
}

// Fetch courses for this company only
$stmt = $conn->prepare(
    'SELECT * FROM courses WHERE company_id = ? ORDER BY created_at DESC'
);
$stmt->bind_param('i', $companyId);
$stmt->execute();
$courses = $stmt->get_result();
$stmt->close();

$pageTitle = 'Manage Courses - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12 d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-book-open"></i> Manage Courses</h1>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createCourseModal">
                <i class="fas fa-plus"></i> Create New Course
            </button>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?php echo h($error); ?></div>
    <?php endif; ?>
    <?php if (isset($success)): ?>
        <div class="alert alert-success"><?php echo h($success); ?></div>
    <?php endif; ?>

    <div class="row">
        <?php if ($courses && $courses->num_rows > 0): ?>
            <?php while ($course = $courses->fetch_assoc()): ?>
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <h5 class="card-title"><?php echo h($course['title']); ?></h5>
                            <p class="card-text">
                                <?php echo h(mb_substr($course['description'], 0, 150)) . '...'; ?>
                            </p>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="badge bg-success fs-6">
                                    $<?php echo number_format($course['price'], 2); ?>
                                </span>
                                <span class="badge bg-<?php echo $course['is_active'] ? 'success' : 'secondary'; ?>">
                                    <?php echo $course['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </div>
                            <div class="d-grid gap-2">
                                <button class="btn btn-outline-primary"
                                        onclick="editCourse(<?php echo h(json_encode($course)); ?>)">
                                    <i class="fas fa-edit"></i> Edit Course
                                </button>

                                <form method="POST"
                                      onsubmit="return confirm('Delete this course permanently?')">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action"    value="delete">
                                    <input type="hidden" name="course_id" value="<?php echo (int) $course['id']; ?>">
                                    <button type="submit" class="btn btn-danger w-100">
                                        <i class="fas fa-trash"></i> Delete Course
                                    </button>
                                </form>

                                <a href="<?php echo BASE_URL; ?>/pages/member/course-detail.php?id=<?php echo (int) $course['id']; ?>"
                                   class="btn btn-outline-secondary" target="_blank">
                                    <i class="fas fa-eye"></i> View Public
                                </a>
                            </div>
                        </div>
                        <div class="card-footer text-muted">
                            <small>
                                Created: <?php echo date('M d, Y', strtotime($course['created_at'])); ?>
                                &nbsp;|&nbsp; Slug: <?php echo h($course['slug']); ?>
                            </small>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="col-12 text-center py-5">
                <i class="fas fa-book fa-3x text-muted mb-3"></i>
                <h4>No courses yet</h4>
                <p class="text-muted">Create your first course to get started.</p>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createCourseModal">
                    <i class="fas fa-plus"></i> Create Your First Course
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Create Course Modal -->
<div class="modal fade" id="createCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus"></i> Create New Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="title" class="form-label">Course Title</label>
                        <input type="text" class="form-control" id="title" name="title"
                               maxlength="255" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="4"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="price" class="form-label">Price ($)</label>
                        <input type="number" class="form-control" id="price" name="price"
                               min="0" step="0.01" value="0">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Create Course
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Course Modal -->
<div class="modal fade" id="editCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editCourseForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="course_id" id="edit_course_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_title" class="form-label">Course Title</label>
                        <input type="text" class="form-control" id="edit_title" name="title"
                               maxlength="255" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_description" class="form-label">Description</label>
                        <textarea class="form-control" id="edit_description" name="description" rows="4"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="edit_price" class="form-label">Price ($)</label>
                        <input type="number" class="form-control" id="edit_price" name="price"
                               min="0" step="0.01">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Course
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editCourse(course) {
    // Use safe DOM property assignment (not innerHTML) to prevent XSS
    document.getElementById('edit_course_id').value    = course.id    ?? '';
    document.getElementById('edit_title').value         = course.title ?? '';
    document.getElementById('edit_description').value   = course.description ?? '';
    document.getElementById('edit_price').value         = course.price ?? 0;
    new bootstrap.Modal(document.getElementById('editCourseModal')).show();
}
</script>

<?php require_once '../../template/footer.php'; ?>
