<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$breadcrumb_current = $breadcrumb_current ?? "Dashboard";
$search_action = $search_action ?? "kelola_lab.php";
$search_query = trim($_GET["q"] ?? "");
$adminName = $_SESSION["nama"] ?? "Admin Lab Saintek";
?>
<!-- TOP NAVBAR ADMIN -->
<header class="top-navbar">
    <div class="navbar-left">
        <button type="button" class="btn-toggle-sidebar" id="btnToggleSidebar" title="Buka Menu">
            <i class="fa-solid fa-bars"></i>
        </button>
        <nav class="breadcrumb">
            <?php if (isset($breadcrumb_parent) && is_array($breadcrumb_parent)): ?>
                <?php foreach ($breadcrumb_parent as $name => $link): ?>
                    <a href="<?= htmlspecialchars((string) $link, ENT_QUOTES, "UTF-8") ?>"><?= htmlspecialchars((string) $name, ENT_QUOTES, "UTF-8") ?></a>
                    <i class="fa-solid fa-chevron-right separator"></i>
                <?php endforeach; ?>
            <?php endif; ?>
            <span class="current"><?= htmlspecialchars((string) $breadcrumb_current, ENT_QUOTES, "UTF-8") ?></span>
        </nav>
    </div>

    <div class="navbar-right">
        <form action="<?= htmlspecialchars($search_action, ENT_QUOTES, "UTF-8") ?>" method="GET" class="search-box">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input
                type="text"
                name="q"
                value="<?= htmlspecialchars($search_query, ENT_QUOTES, "UTF-8") ?>"
                placeholder="Cari laboratorium..."
            >
        </form>

        <a href="persetujuan.php" class="btn-icon-alert" title="Pemberitahuan">!</a>

        <div class="navbar-user-pill">
            <div class="user-pill-info">
                <strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong>
                <span>Administrator</span>
            </div>
            <div class="user-pill-avatar">
                <i class="fa-regular fa-circle"></i>
            </div>
        </div>

        <a href="../logout.php" class="btn-logout-pill" title="Keluar">
            <i class="fa-solid fa-right-from-bracket"></i>
        </a>
    </div>
</header>