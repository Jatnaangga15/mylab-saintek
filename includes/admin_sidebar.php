<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$active_menu = $active_menu ?? "dashboard";
$adminName = $_SESSION["nama"] ?? "Admin Lab Saintek";
?>
<!-- SIDEBAR MENU ADMIN -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="brand-logo">
            <div class="logo-icon">S</div>
            <div class="logo-text">
                <strong>SIMLAB</strong>
                <span>SAINTEK UIN</span>
            </div>
        </div>
        <button type="button" class="btn-close-sidebar" id="btnCloseSidebar" title="Tutup Menu">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <nav class="sidebar-menu">
        <ul>
            <li class="<?= ($active_menu === "dashboard") ? "active" : "" ?>">
                <a href="dashboard.php">
                    <i class="fa-regular fa-square-check"></i>
                    <span>Dashboard Admin</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "persetujuan") ? "active" : "" ?>">
                <a href="persetujuan.php">
                    <i class="fa-regular fa-rectangle-list"></i>
                    <span>Persetujuan</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "booking_manual") ? "active" : "" ?>">
                <a href="booking_manual.php">
                    <i class="fa-regular fa-calendar-plus"></i>
                    <span>Booking Manual</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "kelola_lab") ? "active" : "" ?>">
                <a href="kelola_lab.php">
                    <i class="fa-regular fa-square"></i>
                    <span>Kelola Lab</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "kelola_pengguna") ? "active" : "" ?>">
                <a href="kelola_pengguna.php">
                    <i class="fa-solid fa-users"></i>
                    <span>Kelola Pengguna</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "logbook") ? "active" : "" ?>">
                <a href="logbook.php">
                    <i class="fa-regular fa-file-lines"></i>
                    <span>Logbook</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "pengaturan") ? "active" : "" ?>">
                <a href="pengaturan.php">
                    <i class="fa-solid fa-gear"></i>
                    <span>Pengaturan</span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <div class="user-profile-card">
            <div class="avatar-circle">
                <i class="fa-regular fa-circle"></i>
            </div>
            <div class="user-info">
                <strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong>
                <span>Administrator</span>
            </div>
        </div>
    </div>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>