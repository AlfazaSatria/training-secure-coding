<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('admin');

$conn = getConnection();

// ─── Destructive actions via POST only (CSRF-protected) ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);

    if ($userId > 0) {
        if ($action === 'delete') {
            $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
            $stmt->bind_param('i', $userId);
            if ($stmt->execute()) {
                $success = 'User deleted successfully!';
            }
            $stmt->close();
        } elseif ($action === 'toggle_verify') {
            $stmt = $conn->prepare('UPDATE users SET is_verified = NOT is_verified WHERE id = ?');
            $stmt->bind_param('i', $userId);
            if ($stmt->execute()) {
                $success = 'User verification status updated!';
            }
            $stmt->close();
        }
    }
}

// ─── List / search users ──────────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$role   = $_GET['role']   ?? '';

// Allowlist for the role filter to prevent injection
$allowedRoles = ['', 'member', 'company', 'admin'];
if (!in_array($role, $allowedRoles, true)) {
    $role = '';
}

$params = [];
$types  = '';
$where  = ['1=1'];

if ($search !== '') {
    $like     = '%' . $search . '%';
    $where[]  = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $types   .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($role !== '') {
    $where[]  = 'u.role = ?';
    $types   .= 's';
    $params[] = $role;
}

$sql  = 'SELECT u.*, c.company_name
         FROM users u
         LEFT JOIN companies c ON u.id = c.user_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY u.created_at DESC';

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result();
$stmt->close();

$pageTitle = 'Manage Users - Admin';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row"><div class="col-12">
        <h1><i class="fas fa-users"></i> Manage Users</h1>
        <p class="text-muted">View and manage all system users</p>
    </div></div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?php echo h($success); ?>
        </div>
    <?php endif; ?>

    <!-- Search & Filters (GET — safe, read-only) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <form method="GET" action="">
                        <div class="row">
                            <div class="col-md-6">
                                <label for="search" class="form-label">Search</label>
                                <input type="text" class="form-control" id="search" name="search"
                                       placeholder="Search by name, email, or phone..."
                                       value="<?php echo h($search); ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="role" class="form-label">Role</label>
                                <select class="form-select" id="role" name="role">
                                    <option value="">All Roles</option>
                                    <option value="member"  <?php echo $role === 'member'  ? 'selected' : ''; ?>>Member</option>
                                    <option value="company" <?php echo $role === 'company' ? 'selected' : ''; ?>>Company</option>
                                    <option value="admin"   <?php echo $role === 'admin'   ? 'selected' : ''; ?>>Admin</option>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search"></i> Search
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Users Table -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h5><i class="fas fa-list"></i> All Users</h5></div>
                <div class="card-body">
                    <?php if ($users && $users->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th><th>Name</th><th>Email</th>
                                        <th>Phone</th><th>Role</th><th>Company</th>
                                        <th>Verified</th><th>Joined</th><th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($user = $users->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo (int) $user['id']; ?></td>
                                            <td><?php echo h($user['name']); ?></td>
                                            <td><?php echo h($user['email']); ?></td>
                                            <td><?php echo h($user['phone']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $user['role'] === 'company' ? 'primary' : ($user['role'] === 'admin' ? 'danger' : 'secondary'); ?>">
                                                    <?php echo h(ucfirst($user['role'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo h($user['company_name'] ?? '-'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $user['is_verified'] ? 'success' : 'warning'; ?>">
                                                    <?php echo $user['is_verified'] ? 'Verified' : 'Unverified'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                            <td>
                                                <!-- Toggle verify — POST + CSRF -->
                                                <form method="POST" class="d-inline">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action"  value="toggle_verify">
                                                    <input type="hidden" name="user_id" value="<?php echo (int) $user['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-warning">
                                                        <i class="fas fa-toggle-on"></i>
                                                    </button>
                                                </form>
                                                <!-- Delete — POST + CSRF -->
                                                <form method="POST" class="d-inline"
                                                      onsubmit="return confirm('Delete this user permanently?')">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action"  value="delete">
                                                    <input type="hidden" name="user_id" value="<?php echo (int) $user['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No users found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
