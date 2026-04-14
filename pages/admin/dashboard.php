<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';

// Only users with 'admin' role can access this panel.
// To grant admin access, update the user's role in the database:
//   UPDATE users SET role = 'admin' WHERE id = <user_id>;
requireRole('admin');

$conn = getConnection();

// Simple aggregate queries — no user input, no injection risk
$usersCount       = $conn->query('SELECT COUNT(*) as t FROM users')->fetch_assoc()['t']       ?? 0;
$coursesCount     = $conn->query('SELECT COUNT(*) as t FROM courses')->fetch_assoc()['t']     ?? 0;
$enrollmentsCount = $conn->query('SELECT COUNT(*) as t FROM enrollments')->fetch_assoc()['t'] ?? 0;
$companiesCount   = $conn->query('SELECT COUNT(*) as t FROM companies')->fetch_assoc()['t']   ?? 0;

// Recent activity (no user input)
$recentActivities = $conn->query(
    "SELECT 'enrollment' AS type, e.id, u.name, c.title, e.enrolled_at AS created_at
     FROM enrollments e
     JOIN users   u ON e.user_id  = u.id
     JOIN courses c ON e.course_id = c.id
     UNION ALL
     SELECT 'course' AS type, c.id, comp.company_name AS name, c.title, c.created_at
     FROM courses c
     JOIN companies comp ON c.company_id = comp.id
     ORDER BY created_at DESC
     LIMIT 10"
);

$pageTitle = 'Admin Dashboard - VulnCourse';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <h1><i class="fas fa-tachometer-alt"></i> Admin Dashboard</h1>
            <p class="text-muted">System overview and management</p>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row mb-4">
        <?php foreach ([
            ['label' => 'Total Users',       'count' => $usersCount,       'icon' => 'fa-users',          'bg' => 'primary'],
            ['label' => 'Total Courses',      'count' => $coursesCount,     'icon' => 'fa-book',            'bg' => 'success'],
            ['label' => 'Total Enrollments',  'count' => $enrollmentsCount, 'icon' => 'fa-graduation-cap',  'bg' => 'warning'],
            ['label' => 'Total Companies',    'count' => $companiesCount,   'icon' => 'fa-building',        'bg' => 'info'],
        ] as $card): ?>
            <div class="col-md-3">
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
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-tools"></i> Admin Actions</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <a href="<?php echo BASE_URL; ?>/pages/admin/users.php"
                               class="btn btn-outline-primary w-100">
                                <i class="fas fa-users"></i> Manage Users
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="<?php echo BASE_URL; ?>/pages/admin/courses.php"
                               class="btn btn-outline-success w-100">
                                <i class="fas fa-book"></i> Manage Courses
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="<?php echo BASE_URL; ?>/pages/admin/companies.php"
                               class="btn btn-outline-info w-100">
                                <i class="fas fa-building"></i> Manage Companies
                            </a>
                        </div>
                        <div class="col-md-3 mb-2">
                            <a href="<?php echo BASE_URL; ?>/pages/admin/system.php"
                               class="btn btn-outline-warning w-100">
                                <i class="fas fa-cog"></i> System Settings
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activities -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-history"></i> Recent Activities</h5>
                </div>
                <div class="card-body">
                    <?php if ($recentActivities && $recentActivities->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Type</th><th>User/Company</th>
                                        <th>Course/Action</th><th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($a = $recentActivities->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-<?php echo $a['type'] === 'enrollment' ? 'primary' : 'success'; ?>">
                                                    <?php echo h(ucfirst($a['type'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo h($a['name']); ?></td>
                                            <td><?php echo h($a['title']); ?></td>
                                            <td><?php echo date('M d, Y H:i', strtotime($a['created_at'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No recent activities found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
