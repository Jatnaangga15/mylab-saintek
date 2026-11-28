<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

$active_menu = "status_booking";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Lab Saya" => "lab_list.php"];
$breadcrumb_current = "Status Booking";
$search_action = "lab_list.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Berhasil - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/booking-success.css">
</head>
<body class="simlab-user-body">

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper simlab-main">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body simlab-content success-body">
                <div class="success-card-clean">
                    <div class="success-check-clean">
                        <i class="fa-solid fa-check"></i>
                    </div>

                    <h2 class="success-title-clean">Pengajuan berhasil dikirim</h2>

                    <a href="status_booking.php" class="btn-lihat-status-clean">Lihat Status Booking</a>

                    <p class="success-note-clean">Cek status booking untuk melihat persetujuan Admin...</p>
                </div>
            </main>

            <footer class="main-footer simlab-footer">
                <div class="footer-left">© 2026 SIMLAB SAINTEK UIN SAIZU</div>
                <div class="footer-right">
                    <a href="#">Panduan Penggunaan</a>
                    <a href="#">Kebijakan Privasi</a>
                    <a href="#">Kontak Kami</a>
                </div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>