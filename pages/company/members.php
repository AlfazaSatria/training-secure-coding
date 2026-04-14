<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('company');

$currentUser = getCurrentUser();
$conn        = getConnection();
$userId      = (int) $_SESSION['user_id'];

// Scope to THIS company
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

// ─── Approve / reject via POST + CSRF ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['enrollment_id'])) {
    requireCsrf();

    $action       = $_POST['action'];
    $enrollmentId = (int) $_POST['enrollment_id'];

    // Verify ownership: enrollment must belong to this company's course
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
            $upd = $conn->prepare('UPDATE enrollments SET status = ? WHERE id = ?');
            $upd->bind_param('si', $newStatus, $enrollmentId);
            if ($upd->execute()) {
                $success = 'Enrollment ' . ($newStatus === 'confirmed' ? 'approved' : 'rejected') . '!';
            }
            $upd->close();
        }
    } else {
        $chk->close();
    }

    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// ─── Filters ─────────────────────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

$allowedStatuses = ['', 'pending', 'confirmed', 'rejected'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$where  = ['c.company_id = ?'];
$params = [$companyId];
$types  = 'i';

if ($search !== '') {
    $like     = '%' . $search . '%';
    $where[]  = '(u.name LIKE ? OR u.email LIKE ? OR c.title LIKE ?)';
    $types   .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($status !== '') {
    $where[]  = 'e.status = ?';
    $types   .= 's';
    $params[] = $status;
}

$sql = 'SELECT e.*, c.title AS course_title, u.name, u.email, u.phone
        FROM enrollments e
        JOIN courses c ON e.course_id = c.id
        JOIN users   u ON e.user_id   = u.id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY e.enrolled_at DESC';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$members = $stmt->get_result();
$stmt->close();

// Stats
$stmt = $conn->prepare(
    "SELECT
       COUNT(*) AS total,
       SUM(CASE WHEN e.status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed,
       SUM(CASE WHEN e.status = 'pending'   THEN 1 ELSE 0 END) AS pending,
       SUM(CASE WHEN e.status = 'rejected'  THEN 1 ELSE 0 END) AS rejected
     FROM enrollments e
     JOIN courses c ON e.course_id = c.id
     WHERE c.company_id = ?"
);
$stmt->bind_param('i', $companyId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc() ?? [];
$stmt->close();

$pageTitle = 'Members - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row"><div class="col-12">
        <h1><i class="fas fa-users"></i> Course Members</h1>
        <p class="text-muted">Manage students enrolled in your courses</p>
    </div></div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success"><?php echo h($success); ?></div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="row mb-4"><div class="col-12">
        <div class="card">
            <div class="card-body">
                <form method="GET" action="">
                    <div class="row">
                        <div class="col-md-6">
                            <label for="search" class="form-label">Search</label>
                            <input type="text" class="form-control" id="search" name="search"
                                   placeholder="Search by name, email, or course..."
                                   value="<?php echo h($search); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All Status</option>
                                <option value="pending"   <?php echo $status === 'pending'   ? 'selected' : ''; ?>>Pending</option>
                                <option value="confirmed" <?php echo $status === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="rejected"  <?php echo $status === 'rejected'  ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div></div>

    <!-- Members Table -->
    <div class="row"><div class="col-12">
        <div class="card">
            <div class="card-header"><h5><i class="fas fa-list"></i> Enrolled Members</h5></div>
            <div class="card-body">
                <?php if ($members && $members->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Student</th><th>Course</th><th>Status</th>
                                    <th>Enrolled Date</th><th>Payment Proof</th><th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($member = $members->fetch_assoc()): ?>
                                    <?php
                                    $statusClass = match($member['status']) {
                                        'confirmed' => 'bg-success',
                                        'pending'   => 'bg-warning',
                                        'rejected'  => 'bg-danger',
                                        default     => 'bg-secondary',
                                    };
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo h($member['name']); ?></strong>
                                            <br><small class="text-muted"><?php echo h($member['email']); ?></small>
                                            <br><small class="text-muted"><?php echo h($member['phone']); ?></small>
                                        </td>
                                        <td><?php echo h($member['course_title']); ?></td>
                                        <td>
                                            <span class="badge <?php echo $statusClass; ?>">
                                                <?php echo h(ucfirst($member['status'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($member['enrolled_at'])); ?></td>
                                        <td>
                                            <?php if ($member['payment_proof']): ?>
                                                <a href="/pages/member/<?php echo h($member['payment_proof']); ?>"
                                                   target="_blank" class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-file-image"></i> View Proof
                                                </a>
                                            <?php else: ?>
                                                <small class="text-muted">None</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($member['status'] === 'pending'): ?>
                                                <form method="POST" class="d-inline">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action"        value="approve">
                                                    <input type="hidden" name="enrollment_id" value="<?php echo (int) $member['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-success">
                                                        <i class="fas fa-check"></i> Approve
                                                    </button>
                                                </form>
                                                <form method="POST" class="d-inline">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action"        value="reject">
                                                    <input type="hidden" name="enrollment_id" value="<?php echo (int) $member['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">
                                                        <i class="fas fa-times"></i> Reject
                                                    </button>
                                                </form>
                                            <?php elseif ($member['status'] === 'confirmed'): ?>
                                                <small class="text-success">Approved</small>
                                            <?php else: ?>
                                                <small class="text-danger">Rejected</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                        <h5>No members found</h5>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div></div>

    <!-- Stats -->
    <div class="row mt-4"><div class="col-12">
        <div class="card bg-light">
            <div class="card-body">
                <h6><i class="fas fa-chart-pie"></i> Enrollment Statistics</h6>
                <div class="row text-center">
                    <div class="col-md-3">
                        <h4 class="text-primary"><?php echo (int)($stats['total']     ?? 0); ?></h4>
                        <small>Total</small>
                    </div>
                    <div class="col-md-3">
                        <h4 class="text-success"><?php echo (int)($stats['confirmed'] ?? 0); ?></h4>
                        <small>Confirmed</small>
                    </div>
                    <div class="col-md-3">
                        <h4 class="text-warning"><?php echo (int)($stats['pending']   ?? 0); ?></h4>
                        <small>Pending</small>
                    </div>
                    <div class="col-md-3">
                        <h4 class="text-danger"><?php echo (int)($stats['rejected']  ?? 0); ?></h4>
                        <small>Rejected</small>
                    </div>
                </div>
            </div>
        </div>
    </div></div>
</div>

<?php require_once '../../template/footer.php'; ?>
