<?php
session_start();
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/reports.php';
requireLogin();

$cfg     = getConfig();
$reports = getReports();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Report System</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-layout">

    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <?php if (!empty($cfg['logo'])): ?>
            <img src="logo.php" alt="Logo" class="sidebar-logo">
            <?php endif; ?>
            Report System
            <span>Business Intelligence</span>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="active">&#128202; Reports</a>
            <a href="settings.php">&#9881; Settings</a>
        </nav>
        <div class="sidebar-footer">
            Signed in as <strong><?= htmlspecialchars($_SESSION['username']) ?></strong><br>
            <a href="logout.php">Sign out</a>
        </div>
    </aside>

    <!-- Main content -->
    <div class="main-content">
        <div class="topbar">
            <h2>Reports Dashboard</h2>
            <span class="user-info"><?= htmlspecialchars($_SESSION['username']) ?></span>
        </div>

        <div class="page-body">
            <div class="page-intro">
                <h3>Available Reports</h3>
                <p>Click any report card below to run the report and view results.</p>
            </div>

            <div class="report-grid">
                <?php foreach ($reports as $r): ?>
                <a class="report-card" href="report.php?id=<?= urlencode($r['id']) ?>">
                    <div class="card-icon"><?= $r['icon'] ?></div>
                    <h3><?= htmlspecialchars($r['title']) ?></h3>
                    <p><?= htmlspecialchars($r['desc']) ?></p>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

</div>
</body>
</html>
