<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';

requireRole('member', 'company');

$conn   = getConnection();
$userId = (int) $_SESSION['user_id'];

$stmt = $conn->prepare(
    'SELECT e.*, c.title, c.slug, c.price, comp.company_name
     FROM enrollments e
     JOIN courses   c    ON e.course_id   = c.id
     JOIN companies comp ON c.company_id  = comp.id
     WHERE e.user_id = ?
     ORDER BY e.enrolled_at DESC'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$enrollments = $stmt->get_result();
$stmt->close();

// Stats
$stmt = $conn->prepare(
    "SELECT
       COUNT(*) AS total,
       SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed,
       SUM(CASE WHEN status = 'pending'   THEN 1 ELSE 0 END) AS pending,
       SUM(CASE WHEN status = 'rejected'  THEN 1 ELSE 0 END) AS rejected
     FROM enrollments WHERE user_id = ?"
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc() ?? [];
$stmt->close();

$pageTitle = 'My Courses - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';

// Helper to render an enrollment card
function renderCard(array $e): void {
    $statusClass = match($e['status']) {
        'confirmed' => 'bg-success',
        'pending'   => 'bg-warning',
        'rejected'  => 'bg-danger',
        default     => 'bg-secondary',
    };
    $statusIcon = match($e['status']) {
        'confirmed' => 'fas fa-check-circle',
        'pending'   => 'fas fa-clock',
        'rejected'  => 'fas fa-times-circle',
        default     => 'fas fa-question-circle',
    };
    ?>
    <div class="col-md-6 mb-4">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h5 class="card-title"><?php echo h($e['title']); ?></h5>
                    <span class="badge <?php echo $statusClass; ?>">
                        <i class="<?php echo $statusIcon; ?>"></i>
                        <?php echo h(ucfirst($e['status'])); ?>
                    </span>
                </div>
                <p class="text-muted mb-2">
                    <i class="fas fa-building"></i> <?php echo h($e['company_name']); ?>
                </p>
                <p class="text-muted mb-3">
                    <i class="fas fa-calendar"></i>
                    Enrolled: <?php echo date('M d, Y', strtotime($e['enrolled_at'])); ?>
                </p>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="badge bg-info">
                        $<?php echo number_format($e['price'], 2); ?>
                    </span>
                    <div>
                        <?php if ($e['status'] === 'confirmed'): ?>
                            <a href="<?php echo BASE_URL; ?>/pages/member/course-materials.php?slug=<?php echo urlencode($e['slug']); ?>"
                               class="btn btn-primary btn-sm">
                                <i class="fas fa-play"></i> Start Learning
                            </a>
                        <?php elseif ($e['status'] === 'pending'): ?>
                            <button class="btn btn-warning btn-sm" disabled>
                                <i class="fas fa-clock"></i> Pending Review
                            </button>
                        <?php else: ?>
                            <button class="btn btn-danger btn-sm" disabled>
                                <i class="fas fa-times"></i> Rejected
                            </button>
                        <?php endif; ?>
                        <a href="<?php echo BASE_URL; ?>/pages/member/course-detail.php?id=<?php echo (int) $e['course_id']; ?>"
                           class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-eye"></i> Details
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}
?>

<div class="container mt-4">
    <div class="row"><div class="col-12">
        <h1><i class="fas fa-play-circle"></i> My Courses</h1>
        <p class="text-muted">Track your enrolled courses and learning progress</p>
    </div></div>

    <ul class="nav nav-tabs mb-4" id="courseStatusTabs" role="tablist">
        <?php foreach (['all' => 'All Courses', 'confirmed' => 'Active', 'pending' => 'Pending', 'rejected' => 'Rejected'] as $tab => $label): ?>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $tab === 'all' ? 'active' : ''; ?>"
                        data-bs-toggle="tab"
                        data-bs-target="#tab-<?php echo $tab; ?>"
                        type="button">
                    <?php echo h($label); ?>
                </button>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="tab-content">
        <?php
        $allRows = [];
        while ($e = $enrollments->fetch_assoc()) {
            $allRows[] = $e;
        }
        ?>

        <!-- All -->
        <div class="tab-pane fade show active" id="tab-all" role="tabpanel">
            <?php if (!empty($allRows)): ?>
                <div class="row">
                    <?php foreach ($allRows as $e): renderCard($e); endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-book fa-3x text-muted mb-3"></i>
                    <h4>No courses enrolled yet</h4>
                    <a href="<?php echo BASE_URL; ?>/pages/member/courses.php" class="btn btn-primary">Browse Courses</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Confirmed -->
        <div class="tab-pane fade" id="tab-confirmed" role="tabpanel">
            <?php $filtered = array_filter($allRows, fn($e) => $e['status'] === 'confirmed'); ?>
            <?php if (!empty($filtered)): ?>
                <div class="row">
                    <?php foreach ($filtered as $e): renderCard($e); endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted mt-3">No active courses.</p>
            <?php endif; ?>
        </div>

        <!-- Pending -->
        <div class="tab-pane fade" id="tab-pending" role="tabpanel">
            <?php $filtered = array_filter($allRows, fn($e) => $e['status'] === 'pending'); ?>
            <?php if (!empty($filtered)): ?>
                <div class="row">
                    <?php foreach ($filtered as $e): renderCard($e); endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted mt-3">No pending enrollments.</p>
            <?php endif; ?>
        </div>

        <!-- Rejected -->
        <div class="tab-pane fade" id="tab-rejected" role="tabpanel">
            <?php $filtered = array_filter($allRows, fn($e) => $e['status'] === 'rejected'); ?>
            <?php if (!empty($filtered)): ?>
                <div class="row">
                    <?php foreach ($filtered as $e): renderCard($e); endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted mt-3">No rejected enrollments.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stats -->
    <div class="row mt-5">
        <div class="col-12">
            <div class="card bg-light">
                <div class="card-body">
                    <h6><i class="fas fa-chart-bar"></i> Learning Statistics</h6>
                    <div class="row text-center">
                        <div class="col-md-3">
                            <h4 class="text-primary"><?php echo (int)($stats['total']     ?? 0); ?></h4>
                            <small>Total Enrollments</small>
                        </div>
                        <div class="col-md-3">
                            <h4 class="text-success"><?php echo (int)($stats['confirmed'] ?? 0); ?></h4>
                            <small>Active Courses</small>
                        </div>
                        <div class="col-md-3">
                            <h4 class="text-warning"><?php echo (int)($stats['pending']   ?? 0); ?></h4>
                            <small>Pending Review</small>
                        </div>
                        <div class="col-md-3">
                            <h4 class="text-danger"><?php echo (int)($stats['rejected']  ?? 0); ?></h4>
                            <small>Rejected</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
