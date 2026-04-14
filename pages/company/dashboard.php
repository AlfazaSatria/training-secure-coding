<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('company');

$currentUser = getCurrentUser();
$conn        = getConnection();
$userId      = (int) $_SESSION['user_id'];

// Fetch THIS company only (scoped to session user)
$stmt = $conn->prepare('SELECT * FROM companies WHERE user_id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$company = $stmt->get_result()->fetch_assoc();
$stmt->close();

$companyId = (int) ($company['id'] ?? 0);

if ($companyId === 0) {
    // User has company role but no company record — misconfigured account
    http_response_code(403);
    exit('Company profile not found. Please contact an administrator.');
}

// ─── Enrollment approval/rejection — POST + CSRF ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['enrollment_id'])) {
    requireCsrf();

    $action       = $_POST['action'];
    $enrollmentId = (int) $_POST['enrollment_id'];

    // Verify the enrollment belongs to a course owned by THIS company
    $chk = $conn->prepare(
        'SELECT e.id FROM enrollments e
         JOIN courses c ON e.course_id = c.id
         WHERE e.id = ? AND c.company_id = ?'
    );
    $chk->bind_param('ii', $enrollmentId, $companyId);
    $chk->execute();
    $chk->store_result();

    if ($chk->num_rows > 0) {
        $chk->close();

        $newStatus = match($action) {
            'approve' => 'confirmed',
            'reject'  => 'rejected',
            default   => null,
        };

        if ($newStatus !== null) {
            $upd = $conn->prepare("UPDATE enrollments SET status = ? WHERE id = ?");
            $upd->bind_param('si', $newStatus, $enrollmentId);
            if ($upd->execute()) {
                $success = 'Enrollment ' . ($newStatus === 'confirmed' ? 'approved' : 'rejected') . '!';
            }
            $upd->close();
        }
    } else {
        $chk->close();
    }

    // PRG pattern — redirect after POST to prevent re-submission
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Statistics
$stmt = $conn->prepare('SELECT COUNT(*) AS t FROM courses WHERE company_id = ?');
$stmt->bind_param('i', $companyId);
$stmt->execute();
$coursesCount = $stmt->get_result()->fetch_assoc()['t'] ?? 0;
$stmt->close();

$stmt = $conn->prepare(
    'SELECT COUNT(*) AS t FROM enrollments e JOIN courses c ON e.course_id = c.id WHERE c.company_id = ?'
);
$stmt->bind_param('i', $companyId);
$stmt->execute();
$enrollmentsCount = $stmt->get_result()->fetch_assoc()['t'] ?? 0;
$stmt->close();

$stmt = $conn->prepare(
    "SELECT COUNT(*) AS t FROM enrollments e JOIN courses c ON e.course_id = c.id
     WHERE c.company_id = ? AND e.status = 'pending'"
);
$stmt->bind_param('i', $companyId);
$stmt->execute();
$pendingCount = $stmt->get_result()->fetch_assoc()['t'] ?? 0;
$stmt->close();

// Recent enrollments
$stmt = $conn->prepare(
    'SELECT e.*, c.title, u.name AS student_name, u.email
     FROM enrollments e
     JOIN courses c ON e.course_id = c.id
     JOIN users   u ON e.user_id   = u.id
     WHERE c.company_id = ?
     ORDER BY e.enrolled_at DESC
     LIMIT 10'
);
$stmt->bind_param('i', $companyId);
$stmt->execute();
$recentEnrollments = $stmt->get_result();
$stmt->close();

$pageTitle = 'Company Dashboard - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row mb-4"><div class="col-12">
        <h1><i class="fas fa-chart-line"></i> Company Dashboard</h1>
        <p class="text-muted">
            Welcome, <?php echo h($currentUser['name']); ?>
            from <?php echo h($company['company_name']); ?>
        </p>
    </div></div>

    <!-- Stats -->
    <div class="row mb-4">
        <?php foreach ([
            ['label' => 'Total Courses',      'count' => $coursesCount,     'bg' => 'primary',  'icon' => 'fa-book'],
            ['label' => 'Total Enrollments',   'count' => $enrollmentsCount, 'bg' => 'success',  'icon' => 'fa-users'],
            ['label' => 'Pending Approvals',   'count' => $pendingCount,     'bg' => 'warning',  'icon' => 'fa-clock'],
        ] as $card): ?>
            <div class="col-md-4">
                <div class="card bg-<?php echo $card['bg']; ?> text-white">
                    <div class="card-body d-flex justify-content-between">
                        <div>
                            <h4><?php echo (int) $card['count']; ?></h4>
                            <p class="mb-0"><?php echo h($card['label']); ?></p>
                        </div>
                        <div class="align-self-center">
                            <i class="fas <?php echo $card['icon']; ?> fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Quick Actions -->
    <div class="row mb-4"><div class="col-12">
        <div class="card">
            <div class="card-header"><h5><i class="fas fa-bolt"></i> Quick Actions</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 mb-2">
                        <a href="<?php echo BASE_URL; ?>/pages/company/courses.php"
                           class="btn btn-outline-primary w-100">
                            <i class="fas fa-plus"></i> Manage Courses
                        </a>
                    </div>
                    <div class="col-md-4 mb-2">
                        <a href="<?php echo BASE_URL; ?>/pages/company/members.php"
                           class="btn btn-outline-success w-100">
                            <i class="fas fa-users"></i> View Members
                        </a>
                    </div>
                    <div class="col-md-4 mb-2">
                        <a href="<?php echo BASE_URL; ?>/pages/member/profile.php"
                           class="btn btn-outline-info w-100">
                            <i class="fas fa-building"></i> Company Profile
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div></div>

    <!-- Recent Enrollments -->
    <div class="row"><div class="col-12">
        <div class="card">
            <div class="card-header"><h5><i class="fas fa-history"></i> Recent Enrollments</h5></div>
            <div class="card-body">
                <?php if ($recentEnrollments && $recentEnrollments->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Student</th><th>Course</th>
                                    <th>Status</th><th>Date</th><th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($enrollment = $recentEnrollments->fetch_assoc()): ?>
                                    <?php
                                    $statusClass = match($enrollment['status']) {
                                        'confirmed' => 'bg-success',
                                        'pending'   => 'bg-warning',
                                        'rejected'  => 'bg-danger',
                                        default     => 'bg-secondary',
                                    };
                                    ?>
                                    <tr>
                                        <td>
                                            <?php echo h($enrollment['student_name']); ?>
                                            <br>
                                            <small class="text-muted"><?php echo h($enrollment['email']); ?></small>
                                        </td>
                                        <td><?php echo h($enrollment['title']); ?></td>
                                        <td>
                                            <span class="badge <?php echo $statusClass; ?>">
                                                <?php echo h(ucfirst($enrollment['status'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($enrollment['enrolled_at'])); ?></td>
                                        <td>
                                            <?php if ($enrollment['status'] === 'pending'): ?>
                                                <form method="POST" class="d-inline">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action"        value="approve">
                                                    <input type="hidden" name="enrollment_id" value="<?php echo (int) $enrollment['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-success">
                                                        <i class="fas fa-check"></i> Approve
                                                    </button>
                                                </form>
                                                <form method="POST" class="d-inline">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action"        value="reject">
                                                    <input type="hidden" name="enrollment_id" value="<?php echo (int) $enrollment['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">
                                                        <i class="fas fa-times"></i> Reject
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <small class="text-muted">No actions</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center">
                        <a href="<?php echo BASE_URL; ?>/pages/company/members.php"
                           class="btn btn-outline-primary">
                            <i class="fas fa-eye"></i> View All Members
                        </a>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                        <h5>No enrollments yet</h5>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div></div>
</div>

<?php require_once '../../template/footer.php'; ?>
