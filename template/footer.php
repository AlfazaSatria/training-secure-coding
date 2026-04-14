<footer class="footer mt-auto">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5><i class="fas fa-graduation-cap"></i> VulnCourse Platform</h5>
                    <p>Educational platform with intentional vulnerabilities for security testing and learning purposes.</p>
                </div>
                <div class="col-md-3">
                    <h6>Quick Links</h6>
                    <ul class="list-unstyled">
                        <li><a href="<?php echo BASE_URL; ?>/" class="text-light">Home</a></li>
                        <li><a href="<?php echo BASE_URL; ?>/pages/member/courses.php" class="text-light">Courses</a></li>
                        <li><a href="<?php echo BASE_URL; ?>/pages/auth/login.php" class="text-light">Login</a></li>
                    </ul>
                </div>
                <div class="col-md-3">
                    <h6>Security Notice</h6>
                    <p class="small">This application contains intentional security vulnerabilities. Do not use in production!</p>
                </div>
            </div>
            <hr>
            <div class="row">
                <div class="col-12 text-center">
                    <p>&copy; 2025 VulnCourse Platform. For educational purposes only.</p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Display a flash message from the URL ?message= parameter using textContent (safe, no XSS)
        (function () {
            const params  = new URLSearchParams(window.location.search);
            const message = params.get('message');
            if (message) {
                document.addEventListener('DOMContentLoaded', function () {
                    const div = document.createElement('div');
                    div.className = 'alert alert-info alert-dismissible fade show';
                    div.setAttribute('role', 'alert');
                    // textContent encodes the value — never use innerHTML for user-supplied data
                    div.textContent = message;

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'btn-close';
                    btn.setAttribute('data-bs-dismiss', 'alert');
                    div.appendChild(btn);

                    const container = document.querySelector('.container');
                    if (container) {
                        container.insertBefore(div, container.firstChild);
                    }
                });
            }
        })();
    </script>
</body>
</html>
