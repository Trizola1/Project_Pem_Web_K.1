<?php
require_once 'config/database.php';
require_once 'includes/auth_check.php';

if (!hasPermission('dashboard.view')) {
    die('Akses ditolak: Anda tidak memiliki izin melihat dashboard.');
}

$pageTitle = 'Dashboard';

// 1. Cek apakah user masih memakai password default 'ChangeMe123!'
$stmtUser = $pdo->prepare("SELECT password FROM wp_users WHERE id = ?");
$stmtUser->execute([$_SESSION['user_id']]);
$currentHash = $stmtUser->fetchColumn();
$isDefaultPassword = $currentHash && password_verify('ChangeMe123!', $currentHash);

// 2. Statistik Ringkasan Entitas CMS
$totalPages       = (int)$pdo->query("SELECT COUNT(*) FROM wp_pages")->fetchColumn();
$publishedPages   = (int)$pdo->query("SELECT COUNT(*) FROM wp_pages WHERE status = 'published'")->fetchColumn();

$totalPosts       = (int)$pdo->query("SELECT COUNT(*) FROM wp_posts")->fetchColumn();
$publishedPosts   = (int)$pdo->query("SELECT COUNT(*) FROM wp_posts WHERE status = 'published'")->fetchColumn();

$totalServices    = (int)$pdo->query("SELECT COUNT(*) FROM wp_services WHERE status = 'published'")->fetchColumn();
$totalGalleries   = (int)$pdo->query("SELECT COUNT(*) FROM wp_galleries WHERE status = 1")->fetchColumn();
$totalMedia       = (int)$pdo->query("SELECT COUNT(*) FROM wp_media")->fetchColumn();
$unreadMessages   = (int)$pdo->query("SELECT COUNT(*) FROM wp_contact_messages WHERE status = 'unread'")->fetchColumn();

// 3. Tema Aktif saat ini
$activeTheme = $pdo->query("SELECT theme_name, primary_color, secondary_color, accent_color, font_family FROM wp_theme_settings WHERE is_active = 1 LIMIT 1")->fetch();

// 4. Pesan Kontak Terbaru (5 terakhir)
$recentMessages = $pdo->query("
    SELECT id, name, email, subject, status, created_at 
    FROM wp_contact_messages 
    ORDER BY created_at DESC 
    LIMIT 5
")->fetchAll();

// 5. Log Aktivitas Terbaru (6 terakhir)
$recentLogs = $pdo->query("
    SELECT l.activity, l.module, l.description, l.created_at, u.name AS user_name
    FROM wp_activity_logs l
    LEFT JOIN wp_users u ON l.user_id = u.id
    ORDER BY l.created_at DESC
    LIMIT 6
")->fetchAll();

// 6. Halaman & Status Section (untuk melihat struktur halaman aktif)
$pagesOverview = $pdo->query("
    SELECT p.id, p.title, p.slug, p.status, p.is_homepage,
           (SELECT COUNT(*) FROM wp_page_sections s WHERE s.page_id = p.id AND s.is_active = 1) AS active_sections
    FROM wp_pages p
    ORDER BY p.sort_order ASC
")->fetchAll();

require_once 'includes/header.php';
require_once 'includes/sidebar.php';
?>

<main class="p-4">
    <!-- Header Sambutan -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Selamat Datang, <?= htmlspecialchars($_SESSION['user_name']) ?></h4>
            <p class="text-muted small mb-0">Ringkasan status konten, pesan masuk, dan aktivitas sistem CMS Anda.</p>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0">
            <?php if (hasPermission('posts.manage')): ?>
                <a href="#" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> Tulis Artikel</a>
            <?php endif; ?>
            <?php if (hasPermission('pages.manage')): ?>
                <a href="#" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-plus me-1"></i> Halaman Baru</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Peringatan Keamanan Password Default -->
    <?php if ($isDefaultPassword): ?>
    <div class="alert alert-warning border-warning d-flex align-items-center justify-content-between shadow-sm mb-4" role="alert">
        <div>
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <strong>Peringatan Keamanan:</strong> Anda masih menggunakan password bawaan (<code>ChangeMe123!</code>). Segera perbarui password akun Anda.
        </div>
        <a href="#" class="btn btn-warning btn-sm fw-semibold">Ganti Password</a>
    </div>
    <?php endif; ?>

    <!-- Kartu Statistik Utama (4 Kolom) -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Halaman Terbit</div>
                        <div class="fs-3 fw-bold my-1"><?= $publishedPages ?> <span class="fs-6 text-muted fw-normal">/ <?= $totalPages ?></span></div>
                        <small class="text-success"><i class="bi bi-check-circle me-1"></i>Struktur aktif</small>
                    </div>
                    <div class="icon-box bg-primary bg-opacity-10 text-primary">
                        <i class="bi bi-file-earmark-richtext"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Berita & Artikel</div>
                        <div class="fs-3 fw-bold my-1"><?= $publishedPosts ?> <span class="fs-6 text-muted fw-normal">/ <?= $totalPosts ?></span></div>
                        <small class="text-muted">Total publikasi</small>
                    </div>
                    <div class="icon-box bg-info bg-opacity-10 text-info">
                        <i class="bi bi-newspaper"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Pesan Belum Dibaca</div>
                        <div class="fs-3 fw-bold my-1"><?= $unreadMessages ?></div>
                        <small class="<?= $unreadMessages > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>">
                            <?= $unreadMessages > 0 ? 'Perlu tindak lanjut' : 'Semua pesan terbaca' ?>
                        </small>
                    </div>
                    <div class="icon-box bg-warning bg-opacity-10 text-warning">
                        <i class="bi bi-envelope-exclamation"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Pustaka Media</div>
                        <div class="fs-3 fw-bold my-1"><?= $totalMedia ?></div>
                        <small class="text-muted"><?= $totalServices ?> Layanan &bull; <?= $totalGalleries ?> Galeri</small>
                    </div>
                    <div class="icon-box bg-success bg-opacity-10 text-success">
                        <i class="bi bi-images"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Baris Konten Tengah: Struktur Halaman & Konfigurasi Tema -->
    <div class="row g-4 mb-4">
        <!-- Tabel Daftar Halaman & Section -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-layout-text-window-reverse me-2 text-primary"></i>Struktur Halaman & Page Builder</h6>
                    <a href="#" class="text-decoration-none small">Kelola Semua &rarr;</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Judul Halaman</th>
                                <th>Slug</th>
                                <th>Section Aktif</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pagesOverview)): ?>
                                <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada data halaman.</td></tr>
                            <?php else: ?>
                                <?php foreach ($pagesOverview as $pg): ?>
                                <tr>
                                    <td class="fw-semibold">
                                        <?= htmlspecialchars($pg['title']) ?>
                                        <?php if ($pg['is_homepage']): ?>
                                            <span class="badge bg-primary-subtle text-primary ms-1">Beranda</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code>/<?= htmlspecialchars($pg['slug']) ?></code></td>
                                    <td><span class="badge bg-secondary-subtle text-dark"><?= (int)$pg['active_sections'] ?> Section</span></td>
                                    <td>
                                        <?php if ($pg['status'] === 'published'): ?>
                                            <span class="badge bg-success">Published</span>
                                        <?php elseif ($pg['status'] === 'draft'): ?>
                                            <span class="badge bg-warning text-dark">Draft</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Archived</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Info Tema Aktif -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="fw-bold mb-0"><i class="bi bi-palette me-2 text-primary"></i>Tema & Identitas Visual</h6>
                </div>
                <div class="card-body small">
                    <?php if ($activeTheme): ?>
                        <div class="mb-3">
                            <span class="text-muted d-block">Tema Aktif:</span>
                            <span class="fs-6 fw-bold"><?= htmlspecialchars($activeTheme['theme_name']) ?></span>
                        </div>
                        <div class="mb-3">
                            <span class="text-muted d-block mb-1">Palet Warna:</span>
                            <div class="d-flex gap-2">
                                <div class="border rounded p-2 text-center flex-fill">
                                    <div class="rounded mb-1 mx-auto" style="width:24px;height:24px;background:<?= htmlspecialchars($activeTheme['primary_color']) ?>;"></div>
                                    <code style="font-size:0.7rem;"><?= htmlspecialchars($activeTheme['primary_color']) ?></code>
                                </div>
                                <div class="border rounded p-2 text-center flex-fill">
                                    <div class="rounded mb-1 mx-auto" style="width:24px;height:24px;background:<?= htmlspecialchars($activeTheme['secondary_color']) ?>;"></div>
                                    <code style="font-size:0.7rem;"><?= htmlspecialchars($activeTheme['secondary_color']) ?></code>
                                </div>
                                <div class="border rounded p-2 text-center flex-fill">
                                    <div class="rounded mb-1 mx-auto" style="width:24px;height:24px;background:<?= htmlspecialchars($activeTheme['accent_color']) ?>;"></div>
                                    <code style="font-size:0.7rem;"><?= htmlspecialchars($activeTheme['accent_color']) ?></code>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <span class="text-muted d-block">Tipografi Utama:</span>
                            <strong><?= htmlspecialchars($activeTheme['font_family']) ?></strong>
                        </div>
                        <a href="#" class="btn btn-outline-primary btn-sm w-100 mt-2">Sesuaikan Tema</a>
                    <?php else: ?>
                        <p class="text-muted">Belum ada tema aktif yang dikonfigurasi.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Baris Bawah: Pesan Kontak Terbaru & Log Aktivitas -->
    <div class="row g-4">
        <!-- Pesan Kontak -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-chat-left-text me-2 text-primary"></i>Pesan Kontak Terbaru</h6>
                    <a href="#" class="text-decoration-none small">Kotak Masuk &rarr;</a>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentMessages)): ?>
                        <div class="p-4 text-center text-muted small">Belum ada pesan masuk dari pengunjung.</div>
                    <?php else: ?>
                        <div class="list-group list-group-flush small">
                            <?php foreach ($recentMessages as $msg): ?>
                            <div class="list-group-item px-3 py-2">
                                <div class="d-flex justify-content-between">
                                    <strong><?= htmlspecialchars($msg['name']) ?></strong>
                                    <span class="text-muted" style="font-size:0.75rem;"><?= date('d M Y H:i', strtotime($msg['created_at'])) ?></span>
                                </div>
                                <div class="text-truncate text-muted"><?= htmlspecialchars($msg['subject'] ?: '(Tanpa Subjek)') ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Log Aktivitas -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-activity me-2 text-primary"></i>Log Aktivitas Sistem</h6>
                    <a href="#" class="text-decoration-none small">Riwayat Lengkap &rarr;</a>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($recentLogs)): ?>
                        <div class="p-4 text-center text-muted small">Belum ada riwayat aktivitas tercatat.</div>
                    <?php else: ?>
                        <div class="list-group list-group-flush small">
                            <?php foreach ($recentLogs as $log): ?>
                            <div class="list-group-item px-3 py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="badge bg-light text-dark border me-1"><?= htmlspecialchars($log['module']) ?></span>
                                        <strong><?= htmlspecialchars($log['activity']) ?></strong>
                                    </div>
                                    <span class="text-muted" style="font-size:0.75rem;"><?= date('d M H:i', strtotime($log['created_at'])) ?></span>
                                </div>
                                <div class="text-muted mt-1" style="font-size:0.8rem;">
                                    Oleh <strong><?= htmlspecialchars($log['user_name'] ?? 'Sistem') ?></strong>
                                    <?= $log['description'] ? '— ' . htmlspecialchars($log['description']) : '' ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once 'includes/footer.php'; ?>
