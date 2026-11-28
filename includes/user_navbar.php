<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$breadcrumb_current = $breadcrumb_current ?? "Dashboard";
$search_action = $search_action ?? "lab_list.php";
$search_query = trim($_GET["q"] ?? "");

$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);
$userName = $_SESSION["nama"] ?? "Civitas User";

$roleLabels = [
    "mahasiswa" => "Mahasiswa",
    "dosen"     => "Dosen",
    "mitra"     => "Mitra",
    "user"      => "Mahasiswa",
];
$rawRole = strtolower(trim((string) ($_SESSION["role"] ?? "mahasiswa")));
$userRoleLabel = $roleLabels[$rawRole] ?? ucfirst($rawRole);
?>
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

        <a href="notifikasi.php" class="btn-icon-alert" title="Notifikasi">!</a>

        <?php if ($isLoggedIn): ?>
            <div class="navbar-user-pill">
                <div class="user-pill-info">
                    <strong><?= htmlspecialchars($userName, ENT_QUOTES, "UTF-8") ?></strong>
                    <span><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, "UTF-8") ?></span>
                </div>
                <div class="user-pill-avatar">
                    <i class="fa-regular fa-circle"></i>
                </div>
            </div>
            <a href="../logout.php" class="btn-logout-pill" title="Keluar">
                <i class="fa-solid fa-right-from-bracket"></i>
            </a>
        <?php else: ?>
            <a href="../login.php" class="btn-login-pill">
                Masuk <i class="fa-solid fa-arrow-right"></i>
            </a>
        <?php endif; ?>
    </div>
</header>