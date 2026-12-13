<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth_check.php';

if (!hasPermission('pages.manage') && !hasPermission('sections.manage')) {
    die('Akses ditolak: Anda tidak memiliki izin mengelola halaman atau section.');
}

$pageTitle = 'Halaman & Section';
$currentUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

// CSRF Token sederhana untuk semua form POST
if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function verifyCsrf(): void {
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $postToken = $_POST['csrf_token'] ?? '';
    if (!is_string($sessionToken) || !is_string($postToken) || $sessionToken === '' || !hash_equals($sessionToken, $postToken)) {
        die('Permintaan tidak valid (CSRF token mismatch).');
    }
}

function makeSlug(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text) ?? '';
    $text = preg_replace('/[\s-]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'halaman-' . time();
}

function savePageRevision(PDO $pdo, int $pageId, string $note, ?int $userId): void {
    if (!hasPermission('revisions.manage') && !hasPermission('pages.manage')) {
        return;
    }
    $stmt = $pdo->prepare("SELECT * FROM wp_page_sections WHERE page_id = ? ORDER BY sort_order ASC, id ASC");
    $stmt->execute([$pageId]);
    $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $ins = $pdo->prepare("
        INSERT INTO wp_page_revisions (page_id, revision_data, user_id, revision_note)
        VALUES (?, ?, ?, ?)
    ");
    $ins->execute([
        $pageId,
        json_encode(['sections' => $sections], JSON_UNESCAPED_UNICODE),
        $userId,
        $note,
    ]);
}

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// ============================================================
// PROSES POST (CRUD HALAMAN & SECTION)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $redirectPageId = (int)($_POST['redirect_page_id'] ?? 0);

    try {
        // 1. Tambah / Edit Halaman
        if ($action === 'save_page') {
            if (!hasPermission('pages.manage')) {
                throw new RuntimeException('Anda tidak memiliki izin mengelola halaman.');
            }
            $pageId      = (int)($_POST['page_id'] ?? 0);
            $title       = trim($_POST['title'] ?? '');
            $slugInput   = trim($_POST['slug'] ?? '');
            $slug        = makeSlug($slugInput !== '' ? $slugInput : $title);
            $pageType    = in_array($_POST['page_type'] ?? '', ['standard', 'homepage', 'archive'], true) ? $_POST['page_type'] : 'standard';
            $status      = in_array($_POST['status'] ?? '', ['draft', 'published', 'archived'], true) ? $_POST['status'] : 'draft';
            $isHomepage  = isset($_POST['is_homepage']) ? 1 : 0;
            $sortOrder   = (int)($_POST['sort_order'] ?? 0);
            $metaTitle   = trim($_POST['meta_title'] ?? '');
            $metaDesc    = trim($_POST['meta_description'] ?? '');

            if ($title === '') {
                throw new RuntimeException('Judul halaman wajib diisi.');
            }

            $pdo->beginTransaction();

            if ($isHomepage === 1) {
                $pdo->exec("UPDATE wp_pages SET is_homepage = 0");
                $pageType = 'homepage';
            }

            if ($pageId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE wp_pages
                    SET title = ?, slug = ?, page_type = ?, status = ?, is_homepage = ?,
                        sort_order = ?, meta_title = ?, meta_description = ?,
                        published_at = IF(? = 'published' AND published_at IS NULL, NOW(), published_at)
                    WHERE id = ?
                ");
                $stmt->execute([
                    $title, $slug, $pageType, $status, $isHomepage,
                    $sortOrder, $metaTitle !== '' ? $metaTitle : null, $metaDesc !== '' ? $metaDesc : null,
                    $status, $pageId
                ]);
                logActivity($pdo, $currentUserId, 'Update Halaman', 'Page Builder', "Memperbarui halaman '{$title}' (/{$slug}).");
                $_SESSION['flash_success'] = "Halaman '{$title}' berhasil diperbarui.";
                $redirectPageId = $pageId;
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO wp_pages
                    (title, slug, page_type, template, status, is_homepage, sort_order, meta_title, meta_description, published_at, created_by)
                    VALUES (?, ?, ?, 'default', ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $title, $slug, $pageType, $status, $isHomepage,
                    $sortOrder, $metaTitle !== '' ? $metaTitle : null, $metaDesc !== '' ? $metaDesc : null,
                    $status === 'published' ? date('Y-m-d H:i:s') : null,
                    $currentUserId
                ]);
                $redirectPageId = (int)$pdo->lastInsertId();
                logActivity($pdo, $currentUserId, 'Tambah Halaman', 'Page Builder', "Membuat halaman baru '{$title}' (/{$slug}).");
                $_SESSION['flash_success'] = "Halaman baru '{$title}' berhasil dibuat.";
            }

            $pdo->commit();
        }

        // 2. Hapus Halaman
        elseif ($action === 'delete_page') {
            if (!hasPermission('pages.manage')) {
                throw new RuntimeException('Anda tidak memiliki izin menghapus halaman.');
            }
            $pageId = (int)($_POST['page_id'] ?? 0);
            $check = $pdo->prepare("SELECT title, is_homepage FROM wp_pages WHERE id = ?");
            $check->execute([$pageId]);
            $target = $check->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                throw new RuntimeException('Halaman tidak ditemukan.');
            }
            if ((int)$target['is_homepage'] === 1) {
                throw new RuntimeException('Halaman Beranda utama tidak dapat dihapus.');
            }

            $pdo->beginTransaction();
            $delSec = $pdo->prepare("DELETE FROM wp_page_sections WHERE page_id = ?");
            $delSec->execute([$pageId]);

            $del = $pdo->prepare("DELETE FROM wp_pages WHERE id = ?");
            $del->execute([$pageId]);

            logActivity($pdo, $currentUserId, 'Hapus Halaman', 'Page Builder', "Menghapus halaman '{$target['title']}'.");
            $pdo->commit();

            $_SESSION['flash_success'] = "Halaman '{$target['title']}' berhasil dihapus.";
            $redirectPageId = 0;
        }

        // 3. Tambah / Edit Section
        elseif ($action === 'save_section') {
            if (!hasPermission('sections.manage')) {
                throw new RuntimeException('Anda tidak memiliki izin mengelola section.');
            }
            $sectionId   = (int)($_POST['section_id'] ?? 0);
            $pageId      = (int)($_POST['page_id'] ?? 0);
            $sectionName = trim($_POST['section_name'] ?? '');
            $sectionType = trim($_POST['section_type'] ?? 'hero');
            $bgType      = in_array($_POST['background_type'] ?? '', ['none', 'color', 'image'], true) ? $_POST['background_type'] : 'none';
            $bgValue     = trim($_POST['background_value'] ?? '');
            $sortOrder   = (int)($_POST['sort_order'] ?? 1);
            $isActive    = isset($_POST['is_active']) ? 1 : 0;

            if ($pageId <= 0 || $sectionName === '') {
                throw new RuntimeException('Halaman dan nama section wajib diisi.');
            }

            $contentData = [
                'title'          => trim($_POST['content_title'] ?? ''),
                'subtitle'       => trim($_POST['content_subtitle'] ?? ''),
                'description'    => trim($_POST['content_description'] ?? ''),
                'button_text'    => trim($_POST['content_button_text'] ?? ''),
                'button_url'     => trim($_POST['content_button_url'] ?? ''),
                'image'          => trim($_POST['content_image'] ?? ''),
                'text_alignment' => $_POST['layout_alignment'] ?? 'left',
            ];
            $layoutData = [
                'columns'   => max(1, (int)($_POST['layout_columns'] ?? 3)),
                'alignment' => in_array($_POST['layout_alignment'] ?? '', ['left', 'center', 'right'], true) ? $_POST['layout_alignment'] : 'left',
                'height'    => trim($_POST['layout_height'] ?? 'auto'),
            ];

            $pdo->beginTransaction();

            if ($sectionId > 0) {
                $stmt = $pdo->prepare("
                    UPDATE wp_page_sections
                    SET section_name = ?, section_type = ?, content = ?, layout_config = ?,
                        background_type = ?, background_value = ?, sort_order = ?, is_active = ?
                    WHERE id = ? AND page_id = ?
                ");
                $stmt->execute([
                    $sectionName,
                    $sectionType,
                    json_encode($contentData, JSON_UNESCAPED_UNICODE),
                    json_encode($layoutData, JSON_UNESCAPED_UNICODE),
                    $bgType,
                    $bgValue !== '' ? $bgValue : null,
                    $sortOrder,
                    $isActive,
                    $sectionId,
                    $pageId
                ]);
                savePageRevision($pdo, $pageId, "Update section: {$sectionName}", $currentUserId);
                logActivity($pdo, $currentUserId, 'Update Section', 'Page Builder', "Mengubah section '{$sectionName}' pada page ID {$pageId}.");
                $_SESSION['flash_success'] = "Section '{$sectionName}' berhasil diperbarui.";
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO wp_page_sections
                    (page_id, section_name, section_type, content, layout_config, background_type, background_value, sort_order, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $pageId,
                    $sectionName,
                    $sectionType,
                    json_encode($contentData, JSON_UNESCAPED_UNICODE),
                    json_encode($layoutData, JSON_UNESCAPED_UNICODE),
                    $bgType,
                    $bgValue !== '' ? $bgValue : null,
                    $sortOrder,
                    $isActive
                ]);
                savePageRevision($pdo, $pageId, "Tambah section: {$sectionName}", $currentUserId);
                logActivity($pdo, $currentUserId, 'Tambah Section', 'Page Builder', "Menambahkan section '{$sectionName}' pada page ID {$pageId}.");
                $_SESSION['flash_success'] = "Section '{$sectionName}' berhasil ditambahkan.";
            }

            $pdo->commit();
            $redirectPageId = $pageId;
        }

        // 4. Toggle Aktif / Nonaktif Section
        elseif ($action === 'toggle_section') {
            if (!hasPermission('sections.manage')) {
                throw new RuntimeException('Anda tidak memiliki izin mengubah status section.');
            }
            $sectionId = (int)($_POST['section_id'] ?? 0);
            $pageId    = (int)($_POST['page_id'] ?? 0);

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE wp_page_sections SET is_active = 1 - is_active WHERE id = ? AND page_id = ?");
            $stmt->execute([$sectionId, $pageId]);
            savePageRevision($pdo, $pageId, "Toggle status section ID {$sectionId}", $currentUserId);
            logActivity($pdo, $currentUserId, 'Toggle Section', 'Page Builder', "Mengubah status visibilitas section ID {$sectionId} pada page ID {$pageId}.");
            $pdo->commit();

            $_SESSION['flash_success'] = 'Status visibilitas section diperbarui.';
            $redirectPageId = $pageId;
        }

        // 5. Geser Urutan Section (Naik / Turun)
        elseif ($action === 'move_section') {
            if (!hasPermission('sections.manage')) {
                throw new RuntimeException('Anda tidak memiliki izin mengubah urutan section.');
            }
            $sectionId = (int)($_POST['section_id'] ?? 0);
            $pageId    = (int)($_POST['page_id'] ?? 0);
            $direction = $_POST['direction'] ?? 'up';

            $stmt = $pdo->prepare("SELECT id, sort_order FROM wp_page_sections WHERE page_id = ? ORDER BY sort_order ASC, id ASC");
            $stmt->execute([$pageId]);
            $list = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $idx = null;
            foreach ($list as $i => $item) {
                if ((int)$item['id'] === $sectionId) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx !== null) {
                $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
                if (isset($list[$swapIdx])) {
                    $pdo->beginTransaction();
                    $upd = $pdo->prepare("UPDATE wp_page_sections SET sort_order = ? WHERE id = ?");
                    $upd->execute([(int)$list[$swapIdx]['sort_order'], (int)$list[$idx]['id']]);
                    $upd->execute([(int)$list[$idx]['sort_order'], (int)$list[$swapIdx]['id']]);
                    savePageRevision($pdo, $pageId, "Ubah urutan section ID {$sectionId}", $currentUserId);
                    logActivity($pdo, $currentUserId, 'Urutkan Section', 'Page Builder', "Menggeser urutan section ID {$sectionId} ({$direction}) pada page ID {$pageId}.");
                    $pdo->commit();
                }
            }
            $redirectPageId = $pageId;
        }

        // 6. Hapus Section
        elseif ($action === 'delete_section') {
            if (!hasPermission('sections.manage')) {
                throw new RuntimeException('Anda tidak memiliki izin menghapus section.');
            }
            $sectionId = (int)($_POST['section_id'] ?? 0);
            $pageId    = (int)($_POST['page_id'] ?? 0);

            $pdo->beginTransaction();
            $del = $pdo->prepare("DELETE FROM wp_page_sections WHERE id = ? AND page_id = ?");
            $del->execute([$sectionId, $pageId]);
            savePageRevision($pdo, $pageId, "Hapus section ID {$sectionId}", $currentUserId);
            logActivity($pdo, $currentUserId, 'Hapus Section', 'Page Builder', "Menghapus section ID {$sectionId} pada page ID {$pageId}.");
            $pdo->commit();

            $_SESSION['flash_success'] = 'Section berhasil dihapus.';
            $redirectPageId = $pageId;
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['flash_error'] = $e->getMessage();
    }

    $query = $redirectPageId > 0 ? '?page_id=' . $redirectPageId : '';
    header('Location: pages.php' . $query);
    exit;
}

// ============================================================
// AMBIL DATA HALAMAN & SECTION AKTIF
// ============================================================
$pages = $pdo->query("
    SELECT p.*,
           (SELECT COUNT(*) FROM wp_page_sections s WHERE s.page_id = p.id) AS total_sections,
           (SELECT COUNT(*) FROM wp_page_sections s WHERE s.page_id = p.id AND s.is_active = 1) AS active_sections
    FROM wp_pages p
    ORDER BY p.is_homepage DESC, p.sort_order ASC, p.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$selectedPageId = (int)($_GET['page_id'] ?? ($pages[0]['id'] ?? 0));
$selectedPage = null;
foreach ($pages as $pg) {
    if ((int)$pg['id'] === $selectedPageId) {
        $selectedPage = $pg;
        break;
    }
}
if (!$selectedPage && !empty($pages)) {
    $selectedPage = $pages[0];
    $selectedPageId = (int)$selectedPage['id'];
}

$sections = [];
if ($selectedPageId > 0) {
    $stmtSec = $pdo->prepare("
        SELECT * FROM wp_page_sections
        WHERE page_id = ?
        ORDER BY sort_order ASC, id ASC
    ");
    $stmtSec->execute([$selectedPageId]);
    $sections = $stmtSec->fetchAll(PDO::FETCH_ASSOC);
}

$sectionTypes = [
    'hero'           => 'Hero Banner',
    'about'          => 'Tentang Kami',
    'services'       => 'Layanan Kami',
    'statistics'     => 'Statistik',
    'articles'       => 'Berita Terbaru',
    'gallery'        => 'Galeri',
    'testimonials'   => 'Testimoni',
    'call_to_action' => 'Call to Action',
    'custom_html'    => 'Konten Kustom',
];

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<style>
.cms-surface-card {
    border: 1px solid #e5e7eb !important;
    border-radius: 16px !important;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03) !important;
    background-color: #ffffff;
}
.cms-icon-box {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #eff6ff;
    color: #2563eb;
    border: 1px solid #dbeafe;
    flex-shrink: 0;
}
.cms-slug-pill {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 0.78rem;
    color: #475569;
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 1px 7px;
}
.cms-page-item {
    border-radius: 14px !important;
    border: 1px solid #e5e7eb !important;
    transition: all 0.15s ease;
}
.cms-page-item.is-selected {
    background-color: #f0f7ff !important;
    border-color: #93c5fd !important;
}
.cms-section-card {
    border: 1px solid #e5e7eb !important;
    border-radius: 14px !important;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.cms-section-card:hover {
    border-color: #cbd5e1 !important;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
}
.cms-btn-soft {
    border-radius: 10px !important;
}
.cms-modal-content {
    border-radius: 16px !important;
    border: 1px solid #e5e7eb;
}
</style>

<main class="p-4">
    <!-- Header Halaman -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="cms-icon-box" style="width:42px;height:42px;border-radius:12px;">
                <i class="bi bi-layout-text-window-reverse fs-5"></i>
            </span>
            <div>
                <h4 class="fw-bold mb-1">Halaman &amp; Page Builder</h4>
                <p class="text-muted small mb-0">Kelola struktur halaman dan susun section yang tampil di website pengunjung.</p>
            </div>
        </div>
        <div class="d-flex gap-2 mt-2 mt-md-0">
            <?php if ($selectedPage): ?>
                <a href="../index.php?page=<?= urlencode($selectedPage['slug']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm cms-btn-soft px-3">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Lihat Pengunjung
                </a>
            <?php endif; ?>
            <?php if (hasPermission('pages.manage')): ?>
                <button type="button" class="btn btn-primary btn-sm cms-btn-soft px-3" data-bs-toggle="modal" data-bs-target="#pageModal" onclick="openCreatePage()">
                    <i class="bi bi-plus-lg me-1"></i> Halaman Baru
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($flashSuccess): ?>
        <div class="alert alert-success alert-dismissible fade show small shadow-sm rounded-3" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($flashSuccess) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="alert alert-danger alert-dismissible fade show small shadow-sm rounded-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($flashError) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- KOLOM KIRI: DAFTAR HALAMAN (wp_pages) -->
        <div class="col-lg-4">
            <div class="card cms-surface-card">
                <div class="card-header bg-transparent border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-2">
                        <span class="cms-icon-box">
                            <i class="bi bi-file-earmark-text"></i>
                        </span>
                        <h6 class="fw-bold mb-0">Daftar Halaman (<?= count($pages) ?>)</h6>
                    </div>
                    <span class="badge rounded-pill bg-light text-secondary border">wp_pages</span>
                </div>
                <div class="card-body p-3">
                    <?php if (empty($pages)): ?>
                        <div class="p-4 text-center text-muted small">Belum ada halaman. Klik "Halaman Baru" untuk membuat.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($pages as $pg): ?>
                                <?php $isSelected = ((int)$pg['id'] === $selectedPageId); ?>
                                <div class="p-3 cms-page-item <?= $isSelected ? 'is-selected' : 'bg-white' ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <a href="pages.php?page_id=<?= (int)$pg['id'] ?>" class="text-decoration-none text-dark flex-grow-1">
                                            <div class="fw-semibold d-flex align-items-center flex-wrap gap-1">
                                                <span><?= htmlspecialchars($pg['title']) ?></span>
                                                <?php if ($pg['is_homepage']): ?>
                                                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle">Beranda</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted mt-1 d-flex align-items-center flex-wrap gap-1">
                                                <span class="cms-slug-pill">/<?= htmlspecialchars($pg['slug']) ?></span>
                                                <span>&bull; <?= (int)$pg['active_sections'] ?>/<?= (int)$pg['total_sections'] ?> Section Aktif</span>
                                            </div>
                                        </a>
                                        <div class="text-end">
                                            <?php if ($pg['status'] === 'published'): ?>
                                                <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Published</span>
                                            <?php elseif ($pg['status'] === 'draft'): ?>
                                                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">Draft</span>
                                            <?php else: ?>
                                                <span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle">Archived</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if (hasPermission('pages.manage')): ?>
                                    <div class="d-flex gap-2 mt-2 pt-2 border-top">
                                        <button type="button"
                                            class="btn btn-outline-secondary btn-sm cms-btn-soft py-1 px-2"
                                            style="font-size:0.75rem;"
                                            data-page='<?= htmlspecialchars(json_encode($pg, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'
                                            onclick="openEditPage(this)">
                                            <i class="bi bi-pencil-square me-1"></i>Edit Info
                                        </button>
                                        <?php if (!$pg['is_homepage']): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus halaman ini beserta semua section-nya?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="delete_page">
                                            <input type="hidden" name="page_id" value="<?= (int)$pg['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm cms-btn-soft py-1 px-2" style="font-size:0.75rem;" title="Hapus Halaman">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- KOLOM KANAN: PAGE BUILDER / SECTION HALAMAN (wp_page_sections) -->
        <div class="col-lg-8">
            <div class="card cms-surface-card">
                <div class="card-header bg-transparent border-bottom py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="cms-icon-box">
                            <i class="bi bi-columns-gap"></i>
                        </span>
                        <div>
                            <h6 class="fw-bold mb-0">
                                Section Halaman: <?= $selectedPage ? htmlspecialchars($selectedPage['title']) : '-' ?>
                            </h6>
                            <?php if ($selectedPage): ?>
                                <small class="text-muted d-flex align-items-center flex-wrap gap-1 mt-1">
                                    <span>Slug:</span>
                                    <span class="cms-slug-pill">/<?= htmlspecialchars($selectedPage['slug']) ?></span>
                                    <span>&bull; Perubahan langsung tersimpan ke <span class="cms-slug-pill">wp_page_sections</span></span>
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($selectedPage && hasPermission('sections.manage')): ?>
                        <button type="button" class="btn btn-primary btn-sm cms-btn-soft px-3" data-bs-toggle="modal" data-bs-target="#sectionModal"
                                onclick="openCreateSection(<?= (int)$selectedPageId ?>, <?= count($sections) + 1 ?>)">
                            <i class="bi bi-plus-circle me-1"></i> Tambah Section
                        </button>
                    <?php endif; ?>
                </div>

                <div class="card-body p-4">
                    <?php if (!$selectedPage): ?>
                        <div class="text-center py-5 text-muted small">Pilih halaman di sebelah kiri untuk mengelola section.</div>
                    <?php elseif (empty($sections)): ?>
                        <div class="text-center py-5 text-muted">
                            <span class="cms-icon-box mb-2" style="width:48px;height:48px;border-radius:14px;">
                                <i class="bi bi-layers fs-4"></i>
                            </span>
                            <p class="small mb-3">Halaman ini belum memiliki section. Tambahkan section pertama untuk membangun tampilannya.</p>
                            <?php if (hasPermission('sections.manage')): ?>
                            <button type="button" class="btn btn-outline-primary btn-sm cms-btn-soft px-3" data-bs-toggle="modal" data-bs-target="#sectionModal"
                                    onclick="openCreateSection(<?= (int)$selectedPageId ?>, 1)">
                                <i class="bi bi-plus-lg me-1"></i> Tambah Section Pertama
                            </button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column gap-3">
                            <?php foreach ($sections as $index => $sec): ?>
                                <?php
                                $content = json_decode($sec['content'] ?? '{}', true);
                                $content = is_array($content) ? $content : [];
                                $layout  = json_decode($sec['layout_config'] ?? '{}', true);
                                $layout  = is_array($layout) ? $layout : [];
                                $isActive = (int)$sec['is_active'] === 1;
                                ?>
                                <div class="p-3 cms-section-card <?= $isActive ? 'bg-white' : 'bg-light opacity-75' ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <span class="badge rounded-pill bg-light text-dark border">#<?= (int)$sec['sort_order'] ?></span>
                                                <strong class="fs-6 text-dark"><?= htmlspecialchars($sec['section_name']) ?></strong>
                                                <span class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle"><?= htmlspecialchars($sectionTypes[$sec['section_type']] ?? $sec['section_type']) ?></span>
                                                <?php if ($isActive): ?>
                                                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Aktif (Tampil)</span>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle">Disembunyikan</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted mt-2">
                                                <?php if (!empty($content['title'])): ?>
                                                    <div><strong class="text-secondary">Judul:</strong> <?= htmlspecialchars((string)$content['title']) ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($content['description'])): ?>
                                                    <div class="text-truncate" style="max-width:520px;"><?= htmlspecialchars((string)$content['description']) ?></div>
                                                <?php endif; ?>
                                                <div class="mt-1 d-flex align-items-center flex-wrap gap-1">
                                                    <span>Background:</span>
                                                    <span class="cms-slug-pill"><?= htmlspecialchars($sec['background_type']) ?></span>
                                                    <?php if (!empty($layout['columns'])): ?>
                                                        <span>&bull; Kolom:</span>
                                                        <span class="cms-slug-pill"><?= (int)$layout['columns'] ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if (hasPermission('sections.manage')): ?>
                                        <div class="d-flex align-items-center gap-1 flex-wrap">
                                            <!-- Geser Naik -->
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="move_section">
                                                <input type="hidden" name="page_id" value="<?= (int)$selectedPageId ?>">
                                                <input type="hidden" name="section_id" value="<?= (int)$sec['id'] ?>">
                                                <input type="hidden" name="direction" value="up">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm cms-btn-soft" title="Naikkan urutan" <?= $index === 0 ? 'disabled' : '' ?>>
                                                    <i class="bi bi-arrow-up"></i>
                                                </button>
                                            </form>

                                            <!-- Geser Turun -->
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="move_section">
                                                <input type="hidden" name="page_id" value="<?= (int)$selectedPageId ?>">
                                                <input type="hidden" name="section_id" value="<?= (int)$sec['id'] ?>">
                                                <input type="hidden" name="direction" value="down">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm cms-btn-soft" title="Turunkan urutan" <?= $index === count($sections) - 1 ? 'disabled' : '' ?>>
                                                    <i class="bi bi-arrow-down"></i>
                                                </button>
                                            </form>

                                            <!-- Toggle Aktif/Nonaktif -->
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="toggle_section">
                                                <input type="hidden" name="page_id" value="<?= (int)$selectedPageId ?>">
                                                <input type="hidden" name="section_id" value="<?= (int)$sec['id'] ?>">
                                                <button type="submit" class="btn btn-outline-<?= $isActive ? 'warning' : 'success' ?> btn-sm cms-btn-soft" title="Tampilkan / Sembunyikan">
                                                    <i class="bi bi-eye<?= $isActive ? '-slash' : '' ?>"></i>
                                                </button>
                                            </form>

                                            <!-- Edit Konten -->
                                            <button type="button"
                                                class="btn btn-outline-secondary btn-sm cms-btn-soft"
                                                data-section='<?= htmlspecialchars(json_encode($sec, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'
                                                onclick="openEditSection(this)">
                                                <i class="bi bi-pencil-square me-1"></i>Edit
                                            </button>

                                            <!-- Hapus -->
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Hapus section ini?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="delete_section">
                                                <input type="hidden" name="page_id" value="<?= (int)$selectedPageId ?>">
                                                <input type="hidden" name="section_id" value="<?= (int)$sec['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm cms-btn-soft" title="Hapus Section">
                                                    <i class="bi bi-trash3"></i>
                                                </button>
                                            </form>
                                        </div>
                                        <?php endif; ?>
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

<!-- MODAL TAMBAH / EDIT HALAMAN -->
<div class="modal fade" id="pageModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content cms-modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="save_page">
            <input type="hidden" name="page_id" id="pg_id" value="0">

            <div class="modal-header border-bottom px-4 py-3">
                <h6 class="modal-title fw-bold" id="pageModalTitle">Tambah Halaman Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small px-4 py-3">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Judul Halaman</label>
                    <input type="text" name="title" id="pg_title" class="form-control form-control-sm rounded-3" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Slug URL</label>
                        <input type="text" name="slug" id="pg_slug" class="form-control form-control-sm rounded-3" placeholder="otomatis jika kosong">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Status</label>
                        <select name="status" id="pg_status" class="form-select form-select-sm rounded-3">
                            <option value="published">Published</option>
                            <option value="draft">Draft</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tipe Halaman</label>
                        <select name="page_type" id="pg_type" class="form-select form-select-sm rounded-3">
                            <option value="standard">Standard</option>
                            <option value="homepage">Homepage</option>
                            <option value="archive">Archive</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Urutan</label>
                        <input type="number" name="sort_order" id="pg_sort" class="form-control form-control-sm rounded-3" value="0">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Meta Title (SEO)</label>
                    <input type="text" name="meta_title" id="pg_meta_title" class="form-control form-control-sm rounded-3">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Meta Description (SEO)</label>
                    <textarea name="meta_description" id="pg_meta_desc" rows="2" class="form-control form-control-sm rounded-3"></textarea>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_homepage" id="pg_homepage" value="1">
                    <label class="form-check-label" for="pg_homepage">Jadikan sebagai Halaman Beranda Utama</label>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-3">
                <button type="button" class="btn btn-light btn-sm cms-btn-soft px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm cms-btn-soft px-3">Simpan Halaman</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL TAMBAH / EDIT SECTION -->
<div class="modal fade" id="sectionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content cms-modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="save_section">
            <input type="hidden" name="section_id" id="sec_id" value="0">
            <input type="hidden" name="page_id" id="sec_page_id" value="<?= (int)$selectedPageId ?>">

            <div class="modal-header border-bottom px-4 py-3">
                <h6 class="modal-title fw-bold" id="sectionModalTitle">Tambah Section Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small px-4 py-3">
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Nama Section</label>
                        <input type="text" name="section_name" id="sec_name" class="form-control form-control-sm rounded-3" required placeholder="Contoh: Hero Banner">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Tipe Section</label>
                        <select name="section_type" id="sec_type" class="form-select form-select-sm rounded-3">
                            <?php foreach ($sectionTypes as $k => $lbl): ?>
                                <option value="<?= htmlspecialchars($k) ?>"><?= htmlspecialchars($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Urutan</label>
                        <input type="number" name="sort_order" id="sec_sort" class="form-control form-control-sm rounded-3" value="1">
                    </div>
                </div>

                <hr>
                <div class="fw-bold text-primary mb-2">Konten Section (disimpan sebagai JSON)</div>
                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Judul (Title)</label>
                        <input type="text" name="content_title" id="sec_c_title" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Subjudul (Subtitle)</label>
                        <input type="text" name="content_subtitle" id="sec_c_subtitle" class="form-control form-control-sm rounded-3">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Deskripsi</label>
                    <textarea name="content_description" id="sec_c_desc" rows="3" class="form-control form-control-sm rounded-3"></textarea>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Teks Tombol</label>
                        <input type="text" name="content_button_text" id="sec_c_btn_text" class="form-control form-control-sm rounded-3">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">URL Tombol</label>
                        <input type="text" name="content_button_url" id="sec_c_btn_url" class="form-control form-control-sm rounded-3" placeholder="/kontak">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Path / URL Gambar</label>
                        <input type="text" name="content_image" id="sec_c_image" class="form-control form-control-sm rounded-3">
                    </div>
                </div>

                <hr>
                <div class="fw-bold text-primary mb-2">Pengaturan Layout &amp; Background</div>
                <div class="row g-2 mb-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Background</label>
                        <select name="background_type" id="sec_bg_type" class="form-select form-select-sm rounded-3">
                            <option value="none">None</option>
                            <option value="color">Color</option>
                            <option value="image">Image</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Nilai Background</label>
                        <input type="text" name="background_value" id="sec_bg_val" class="form-control form-control-sm rounded-3" placeholder="#F8FAFC / URL">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Kolom</label>
                        <input type="number" name="layout_columns" id="sec_l_cols" class="form-control form-control-sm rounded-3" value="3" min="1" max="12">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Perataan</label>
                        <select name="layout_alignment" id="sec_l_align" class="form-select form-select-sm rounded-3">
                            <option value="left">Left</option>
                            <option value="center">Center</option>
                            <option value="right">Right</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">Tinggi</label>
                        <input type="text" name="layout_height" id="sec_l_height" class="form-control form-control-sm rounded-3" value="auto">
                    </div>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_active" id="sec_active" value="1" checked>
                    <label class="form-check-label" for="sec_active">Aktifkan section (tampilkan di halaman pengunjung)</label>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-3">
                <button type="button" class="btn btn-light btn-sm cms-btn-soft px-3" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm cms-btn-soft px-3">Simpan Section</button>
            </div>
        </form>
    </div>
</div>

<script>
function parseJsonSafe(raw, fallback = {}) {
    if (!raw || typeof raw !== 'string') return fallback;
    try {
        const parsed = JSON.parse(raw);
        return (parsed && typeof parsed === 'object') ? parsed : fallback;
    } catch (e) {
        return fallback;
    }
}

function openCreatePage() {
    document.getElementById('pageModalTitle').innerText = 'Tambah Halaman Baru';
    document.getElementById('pg_id').value = 0;
    document.getElementById('pg_title').value = '';
    document.getElementById('pg_slug').value = '';
    document.getElementById('pg_status').value = 'published';
    document.getElementById('pg_type').value = 'standard';
    document.getElementById('pg_sort').value = 0;
    document.getElementById('pg_meta_title').value = '';
    document.getElementById('pg_meta_desc').value = '';
    document.getElementById('pg_homepage').checked = false;
}

function openEditPage(btn) {
    const pg = parseJsonSafe(btn.getAttribute('data-page'), {});
    document.getElementById('pageModalTitle').innerText = 'Edit Halaman: ' + (pg.title || '');
    document.getElementById('pg_id').value = pg.id || 0;
    document.getElementById('pg_title').value = pg.title || '';
    document.getElementById('pg_slug').value = pg.slug || '';
    document.getElementById('pg_status').value = pg.status || 'draft';
    document.getElementById('pg_type').value = pg.page_type || 'standard';
    document.getElementById('pg_sort').value = pg.sort_order || 0;
    document.getElementById('pg_meta_title').value = pg.meta_title || '';
    document.getElementById('pg_meta_desc').value = pg.meta_description || '';
    document.getElementById('pg_homepage').checked = Number(pg.is_homepage) === 1;
    new bootstrap.Modal(document.getElementById('pageModal')).show();
}

function openCreateSection(pageId, nextOrder) {
    document.getElementById('sectionModalTitle').innerText = 'Tambah Section Baru';
    document.getElementById('sec_id').value = 0;
    document.getElementById('sec_page_id').value = pageId;
    document.getElementById('sec_name').value = '';
    document.getElementById('sec_type').value = 'hero';
    document.getElementById('sec_sort').value = nextOrder;
    document.getElementById('sec_c_title').value = '';
    document.getElementById('sec_c_subtitle').value = '';
    document.getElementById('sec_c_desc').value = '';
    document.getElementById('sec_c_btn_text').value = '';
    document.getElementById('sec_c_btn_url').value = '';
    document.getElementById('sec_c_image').value = '';
    document.getElementById('sec_bg_type').value = 'none';
    document.getElementById('sec_bg_val').value = '';
    document.getElementById('sec_l_cols').value = 3;
    document.getElementById('sec_l_align').value = 'left';
    document.getElementById('sec_l_height').value = 'auto';
    document.getElementById('sec_active').checked = true;
}

function openEditSection(btn) {
    const sec = parseJsonSafe(btn.getAttribute('data-section'), {});
    const content = parseJsonSafe(sec.content, {});
    const layout  = parseJsonSafe(sec.layout_config, {});

    document.getElementById('sectionModalTitle').innerText = 'Edit Section: ' + (sec.section_name || '');
    document.getElementById('sec_id').value = sec.id || 0;
    document.getElementById('sec_page_id').value = sec.page_id || 0;
    document.getElementById('sec_name').value = sec.section_name || '';
    document.getElementById('sec_type').value = sec.section_type || 'hero';
    document.getElementById('sec_sort').value = sec.sort_order || 1;
    document.getElementById('sec_c_title').value = content.title || '';
    document.getElementById('sec_c_subtitle').value = content.subtitle || '';
    document.getElementById('sec_c_desc').value = content.description || '';
    document.getElementById('sec_c_btn_text').value = content.button_text || '';
    document.getElementById('sec_c_btn_url').value = content.button_url || '';
    document.getElementById('sec_c_image').value = content.image || '';
    document.getElementById('sec_bg_type').value = sec.background_type || 'none';
    document.getElementById('sec_bg_val').value = sec.background_value || '';
    document.getElementById('sec_l_cols').value = layout.columns || 3;
    document.getElementById('sec_l_align').value = layout.alignment || content.text_alignment || 'left';
    document.getElementById('sec_l_height').value = layout.height || 'auto';
    document.getElementById('sec_active').checked = Number(sec.is_active) === 1;
    new bootstrap.Modal(document.getElementById('sectionModal')).show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>