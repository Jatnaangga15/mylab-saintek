<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$active_menu = $active_menu ?? "dashboard";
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
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "lab_list") ? "active" : "" ?>">
                <a href="lab_list.php">
                    <i class="fa-regular fa-square"></i>
                    <span>Daftar Lab</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "jadwal") ? "active" : "" ?>">
                <a href="jadwal.php">
                    <i class="fa-regular fa-calendar"></i>
                    <span>Jadwal</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "status_booking") ? "active" : "" ?>">
                <a href="status_booking.php">
                    <i class="fa-regular fa-rectangle-list"></i>
                    <span>Status Booking</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "kondisi_lab") ? "active" : "" ?>">
                <a href="kondisi_lab.php">
                    <i class="fa-regular fa-folder"></i>
                    <span>Kondisi Lab</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "notifikasi") ? "active" : "" ?>">
                <a href="notifikasi.php">
                    <i class="fa-regular fa-bell"></i>
                    <span>Notifikasi</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "pengaturan") ? "active" : "" ?>">
                <a href="pengaturan.php">
                    <i class="fa-solid fa-gear"></i>
                    <span>Profil</span>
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
                <strong><?= htmlspecialchars($userName, ENT_QUOTES, "UTF-8") ?></strong>
                <span><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, "UTF-8") ?></span>
            </div>
        </div>
    </div>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>