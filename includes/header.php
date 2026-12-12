<?php
// Ambil pengaturan situs untuk judul & status maintenance
$siteSetting = $pdo->query("SELECT site_name, maintenance_mode FROM wp_site_settings LIMIT 1")->fetch();
$siteName = $siteSetting['site_name'] ?? 'Web Profile CMS';
$isMaintenance = (int)($siteSetting['maintenance_mode'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?> - <?= htmlspecialchars($siteName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .sidebar { min-height: 100vh; width: 250px; background: #1e293b; color: #fff; flex-shrink: 0; }
        .sidebar .nav-link { color: #cbd5e1; padding: 0.65rem 1.25rem; font-size: 0.9rem; border-radius: 6px; margin: 2px 10px; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #334155; color: #fff; }
        .sidebar .nav-section { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.08em; color: #64748b; padding: 1rem 1.25rem 0.35rem; font-weight: 700; }
        .stat-card { border: none; border-radius: 10px; transition: transform 0.15s ease; }
        .stat-card:hover { transform: translateY(-2px); }
        .icon-box { width: 48px; height: 48px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
    </style>
</head>
<body>
<div class="d-flex">
