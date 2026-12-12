<?php
$siteName = $siteName ?? 'Webprofile CMS';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar d-flex flex-column">
    <div class="p-3 border-bottom border-secondary">
        <a href="index.php" class="text-white text-decoration-none d-flex align-items-center gap-2">
            <i class="bi bi-layers-fill text-primary fs-4"></i>
            <div>
                <div class="fw-bold lh-1"><?= htmlspecialchars($siteName) ?></div>
                <small class="text-secondary" style="font-size: 0.75rem;">Panel Administrator</small>
            </div>
        </a>
    </div>

    <div class="flex-grow-1 overflow-auto py-2">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">
                    <i class="bi bi-speedometer2 me-2"></i> Dashboard
                </a>
            </li>

            <div class="nav-section">Konten & Halaman</div>
            <?php if (hasPermission('pages.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-file-earmark-text me-2"></i> Halaman & Section</a></li>
            <?php endif; ?>
            
            <?php if (hasPermission('posts.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-newspaper me-2"></i> Berita / Artikel</a></li>
            <?php endif; ?>

            <?php if (hasPermission('services.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-briefcase me-2"></i> Layanan</a></li>
            <?php endif; ?>

            <?php if (hasPermission('galleries.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-images me-2"></i> Galeri</a></li>
            <?php endif; ?>

            <?php if (hasPermission('media.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-folder2-open me-2"></i> Pustaka Media</a></li>
            <?php endif; ?>

            <div class="nav-section">Profil & Interaksi</div>
            <?php if (hasPermission('team.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-people me-2"></i> Tim & Testimoni</a></li>
            <?php endif; ?>

            <?php if (hasPermission('contacts.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-envelope me-2"></i> Pesan Masuk</a></li>
            <?php endif; ?>

            <div class="nav-section">Tampilan & Sistem</div>
            <?php if (hasPermission('menus.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-list-nested me-2"></i> Menu Navigasi</a></li>
            <?php endif; ?>

            <?php if (hasPermission('themes.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-palette me-2"></i> Tema & Tampilan</a></li>
            <?php endif; ?>

            <?php if (hasPermission('settings.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-gear me-2"></i> Pengaturan Situs</a></li>
            <?php endif; ?>

            <?php if (hasPermission('users.manage')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-shield-lock me-2"></i> Pengguna & Role</a></li>
            <?php endif; ?>

            <?php if (hasPermission('logs.view')): ?>
            <li class="nav-item"><a class="nav-link" href="#"><i class="bi bi-clock-history me-2"></i> Log Aktivitas</a></li>
            <?php endif; ?>
        </ul>
    </div>

    <div class="p-3 border-top border-secondary">
        <a href="logout.php" class="btn btn-outline-danger btn-sm w-100">
            <i class="bi bi-box-arrow-right me-1"></i> Keluar
        </a>
    </div>
</aside>

<div class="flex-grow-1 d-flex flex-column min-vh-100">
    <!-- Top Navbar -->
    <nav class="navbar navbar-expand bg-white border-bottom px-4 py-2">
        <div class="container-fluid px-0">
            <div class="d-flex align-items-center gap-2">
                <span class="badge <?= $isMaintenance ? 'bg-warning text-dark' : 'bg-success' ?>">
                    <i class="bi bi-circle-fill me-1" style="font-size: 0.5rem;"></i>
                    <?= $isMaintenance ? 'Mode Maintenance Aktif' : 'Website Online' ?>
                </span>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end">
                    <div class="fw-semibold small lh-1"><?= htmlspecialchars($_SESSION['user_name']) ?></div>
                    <small class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($_SESSION['role_name']) ?></small>
                </div>
                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 36px; height: 36px;">
                    <?= strtoupper(substr($_SESSION['user_name'], 0, 1)) ?>
                </div>
            </div>
        </div>
    </nav>
