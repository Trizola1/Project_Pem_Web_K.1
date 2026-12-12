<?php
session_start();
require_once 'config/database.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM wp_users WHERE (username = :u OR email = :e) AND status = 1 LIMIT 1");
    $stmt->execute([':u' => $username, ':e' => $username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        // Ambil role user
        $stmtRole = $pdo->prepare("
            SELECT r.id, r.role_name, r.role_key 
            FROM wp_roles r
            INNER JOIN wp_user_roles ur ON r.id = ur.role_id
            WHERE ur.user_id = :uid
        ");
        $stmtRole->execute([':uid' => $user['id']]);
        $roles = $stmtRole->fetchAll();

        // Ambil seluruh permission dari role tersebut
        $stmtPerm = $pdo->prepare("
            SELECT DISTINCT p.permission_key
            FROM wp_permissions p
            INNER JOIN wp_role_permissions rp ON p.id = rp.permission_id
            INNER JOIN wp_user_roles ur ON rp.role_id = ur.role_id
            WHERE ur.user_id = :uid
        ");
        $stmtPerm->execute([':uid' => $user['id']]);
        $permissions = $stmtPerm->fetchAll(PDO::FETCH_COLUMN);

        // Simpan ke session
        $_SESSION['user_id']     = $user['id'];
        $_SESSION['user_name']   = $user['name'];
        $_SESSION['username']    = $user['username'];
        $_SESSION['role_name']   = $roles[0]['role_name'] ?? 'User';
        $_SESSION['permissions'] = $permissions;

        // Update last_login & log aktivitas
        $pdo->prepare("UPDATE wp_users SET last_login = NOW() WHERE id = :id")->execute([':id' => $user['id']]);
        
        $logStmt = $pdo->prepare("INSERT INTO wp_activity_logs (user_id, activity, module, description, ip_address, user_agent) VALUES (?, 'Login Berhasil', 'Auth', 'User masuk ke sistem CMS', ?, ?)");
        $logStmt->execute([$user['id'], $_SERVER['REMOTE_ADDR'] ?? null, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]);

        header('Location: index.php');
        exit;
    } else {
        $error = 'Username/email atau password salah, atau akun tidak aktif.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login CMS - Web Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="card shadow-sm border-0" style="width: 100%; max-width: 400px;">
        <div class="card-body p-4">
            <h4 class="fw-bold text-center mb-1">CMS Web Profile</h4>
            <p class="text-muted text-center small mb-4">Masuk untuk mengelola konten website</p>
            
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Username atau Email</label>
                    <input type="text" name="username" class="form-control" required autofocus placeholder="admin">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control" required placeholder="••••••••">
                </div>
                <button type="submit" class="btn btn-primary w-100 fw-semibold">Masuk</button>
            </form>
        </div>
    </div>
</body>
</html>
