<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';

requireRole('admin');

$conn = getConnection();

// No user input in this query — safe
$courses = $conn->query(
    'SELECT c.*, comp.company_name,
     (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id) AS enrollment_count
     FROM courses c
     JOIN companies comp ON c.company_id = comp.id
     ORDER BY c.created_at DESC'
);

$pageTitle = 'Manage Courses - Admin';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row"><div class="col-12">
        <h1><i class="fas fa-book"></i> Manage Courses</h1>
        <p class="text-muted">View all courses in the system</p>
    </div></div>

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
                            <div class="mb-3">
                                <span class="badge bg-primary"><?php echo h($course['company_name']); ?></span>
                                <span class="badge bg-success">$<?php echo number_format($course['price'], 2); ?></span>
                                <span class="badge bg-info"><?php echo (int) $course['enrollment_count']; ?> enrollments</span>
                                <span class="badge bg-<?php echo $course['is_active'] ? 'success' : 'secondary'; ?>">
                                    <?php echo $course['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </div>
                            <a href="<?php echo BASE_URL; ?>/pages/member/course-detail.php?id=<?php echo (int) $course['id']; ?>"
                               class="btn btn-outline-primary" target="_blank">
                                <i class="fas fa-eye"></i> View Course
                            </a>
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
                <h4>No courses found</h4>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
