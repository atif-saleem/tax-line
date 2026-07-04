<?php

declare(strict_types=1);

require_once __DIR__ . '/inc/session.php';

if (isset($_SESSION['taxline_authenticated']) && $_SESSION['taxline_authenticated'] === true) {
    header('Location: dashboard.php');
    exit;
}

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = trim((string) ($_POST['password'] ?? ''));

    $accounts = [
        'admin@taxline.com' => [
            'password' => 'admin123',
            'name' => 'Tax Line Administrator',
            'role' => 'Master Admin',
            'view_value' => true,
        ],
        'user@taxline.com' => [
            'password' => 'user123',
            'name' => 'Tax Line Operator',
            'role' => 'Standard User',
            'view_value' => false,
        ],
    ];

    $email = strtolower(trim((string) $email));

    if (isset($accounts[$email]) && hash_equals($accounts[$email]['password'], $password)) {
        session_regenerate_id(false);
        $_SESSION['taxline_authenticated'] = true;
        $_SESSION['operator_email'] = $email;
        $_SESSION['operator_name'] = $accounts[$email]['name'];
        $_SESSION['operator_role'] = $accounts[$email]['role'];
        $_SESSION['view_value'] = $accounts[$email]['view_value'];
        $_SESSION['login_time'] = time();

        header('Location: dashboard.php');
        exit;
    }

    $errorMessage = 'Invalid login credentials. Please verify your email and password.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tax Line | Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=2" rel="stylesheet">
</head>
<body class="auth-body">
    <main class="auth-shell">
        <section class="login-panel">
            <div class="brand-lockup">
                <div class="brand-mark">
                    <i class="bi bi-shield-check"></i>
                </div>
                <div>
                    <p class="eyebrow mb-1">Enterprise Compliance Suite</p>
                    <h1 class="brand-title mb-0">TAX LINE</h1>
                </div>
            </div>

            <div class="login-card">
                <div class="mb-4">
                    <h2 class="card-title mb-2">Secure Operator Login</h2>
                    <p class="muted-copy mb-0">Access income tax, sales tax, PRA, SECP, LCCI, trademark, and firm registration modules.</p>
                </div>

                <?php if ($errorMessage !== ''): ?>
                    <div class="alert alert-danger border-0" role="alert">
                        <?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="login.php" autocomplete="off" novalidate>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" placeholder="admin@taxline.com" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text"><i class="bi bi-key"></i></span>
                            <input type="password" class="form-control" id="password" name="password" placeholder="Enter password" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                    </button>
                </form>

                <div class="credential-strip mt-4">
                    <div>
                        <span>Admin</span>
                        <strong>admin@taxline.com / admin123</strong>
                    </div>
                    <div>
                        <span>User</span>
                        <strong>user@taxline.com / user123</strong>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
