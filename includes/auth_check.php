<?php
// includes/auth_check.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

/**
 * Cek apakah user memiliki permission tertentu
 */
function hasPermission(string $permissionKey): bool {
    if (!isset($_SESSION['permissions']) || !is_array($_SESSION['permissions'])) {
        return false;
    }
    return in_array($permissionKey, $_SESSION['permissions'], true);
}

/**
 * Helper untuk mencatat aktivitas ke wp_activity_logs
 */
function logActivity(PDO $pdo, ?int $userId, string $activity, string $module, string $description = ''): void {
    $stmt = $pdo->prepare("
        INSERT INTO wp_activity_logs (user_id, activity, module, description, ip_address, user_agent)
        VALUES (:user_id, :activity, :module, :description, :ip, :ua)
    ");
    $stmt->execute([
        ':user_id'     => $userId,
        ':activity'    => $activity,
        ':module'      => $module,
        ':description' => $description,
        ':ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
        ':ua'          => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)
    ]);
}
