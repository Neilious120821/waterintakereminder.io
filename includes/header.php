<?php
// ============================================
// Shared Header / Sidebar Include
// ============================================
if (!defined('PAGE_TITLE')) define('PAGE_TITLE', 'Water Intake Reminder');

$current_page = basename($_SERVER['PHP_SELF']);

// Fetch user full name for sidebar
$sidebar_name = $_SESSION['full_name'] ?? 'User';
$sidebar_username = $_SESSION['username'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars(PAGE_TITLE) ?> – Water Intake Reminder</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>💧</text></svg>">
</head>
<body>

<!-- Mobile Hamburger -->
<button class="hamburger" id="hamburgerBtn" aria-label="Menu">
    <span></span><span></span><span></span>
</button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- Toast Container -->
<div id="toast-container"></div>

<div class="app-wrapper">
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon">💧</div>
            <div class="brand-text">
                <strong>Water Intake<br>Reminder</strong>
                <span><?= htmlspecialchars($sidebar_name) ?></span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                <span class="nav-icon">💧</span> Today
            </a>
            <a href="settings.php" class="nav-item <?= $current_page === 'settings.php' ? 'active' : '' ?>">
                <span class="nav-icon">⚙️</span> Settings
            </a>
            <a href="history.php" class="nav-item <?= $current_page === 'history.php' ? 'active' : '' ?>">
                <span class="nav-icon">📋</span> History
            </a>
        </nav>

        <div class="sidebar-logout">
            <form method="POST" action="logout.php">
                <button type="submit" class="logout-btn">
                    <span>🚪</span> Log Out
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
