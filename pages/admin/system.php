<?php
require_once '../../config/env.php';
require_once '../../config/auth.php';
require_once '../../config/csrf.php';

requireRole('admin');

$conn = getConnection();

// ─── Destructive system actions — POST + CSRF only ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'clear_sessions') {
        if ($conn->query('DELETE FROM sessions')) {
            $success = 'All sessions cleared!';
        }
    } elseif ($action === 'reset_otp') {
        if ($conn->query('UPDATE users SET otp_code = NULL, otp_expires = NULL')) {
            $success = 'All OTP codes reset!';
        }
    }
}

// System info
$phpVersion   = PHP_VERSION;
$mysqlVersion = $conn->server_info ?? 'Unknown';

$tablesResult = $conn->query('SHOW TABLES');
$tableCount   = $tablesResult ? $tablesResult->num_rows : 0;

$pageTitle = 'System Settings - Admin';
require_once '../../template/header.php';
require_once '../../template/nav.php';
?>

<div class="container mt-4">
    <div class="row"><div class="col-12">
        <h1><i class="fas fa-cog"></i> System Settings</h1>
        <p class="text-muted">System information and administrative tools</p>
    </div></div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?php echo h($success); ?>
        </div>
    <?php endif; ?>

    <div class="row mb-4">
        <!-- System Information -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header"><h5><i class="fas fa-info-circle"></i> System Information</h5></div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr><td><strong>PHP Version:</strong></td>     <td><?php echo h($phpVersion); ?></td></tr>
                        <tr><td><strong>MySQL Version:</strong></td>    <td><?php echo h($mysqlVersion); ?></td></tr>
                        <tr><td><strong>Database Tables:</strong></td>  <td><?php echo (int) $tableCount; ?></td></tr>
                        <tr><td><strong>Debug Mode:</strong></td>
                            <td>
                                <span class="badge bg-<?php echo DEBUG ? 'warning' : 'success'; ?>">
                                    <?php echo DEBUG ? 'Enabled' : 'Disabled'; ?>
                                </span>
                            </td>
                        </tr>
                        <tr><td><strong>Upload Directory:</strong></td> <td><?php echo h(UPLOAD_DIR); ?></td></tr>
                    </table>
                </div>
            </div>
        </div>

        <!-- System Actions -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header"><h5><i class="fas fa-tools"></i> System Actions</h5></div>
                <div class="card-body">
                    <form method="POST" class="mb-3">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="clear_sessions">
                        <button type="submit" class="btn btn-warning w-100"
                                onclick="return confirm('Clear all user sessions? This will log out everyone.')">
                            <i class="fas fa-trash"></i> Clear All Sessions
                        </button>
                    </form>

                    <form method="POST">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="reset_otp">
                        <button type="submit" class="btn btn-info w-100"
                                onclick="return confirm('Reset all OTP codes?')">
                            <i class="fas fa-key"></i> Reset All OTP Codes
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Database Tables -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h5><i class="fas fa-database"></i> Database Tables</h5></div>
                <div class="card-body">
                    <?php if ($tablesResult): ?>
                        <div class="row">
                            <?php while ($table = $tablesResult->fetch_array()): ?>
                                <div class="col-md-3 mb-2">
                                    <span class="badge bg-secondary"><?php echo h($table[0]); ?></span>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../template/footer.php'; ?>
