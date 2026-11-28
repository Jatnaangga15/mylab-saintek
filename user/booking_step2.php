<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
if ($userId <= 0) {
    header("Location: ../login.php");
    exit;
}

$draft = $_SESSION["booking_draft"] ?? null;
if (!$draft || empty($draft["lab_id"]) || empty($draft["tanggal_booking"])) {
    header("Location: booking_step1.php");
    exit;
}

$errorStep2 = "";
$namaPeminjam  = (string) ($draft["nama"] ?? "");
$dosenPengampu = "";
$mataKuliah    = "";
$jumlahPeserta = 1;
$keterangan    = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $namaPeminjam  = trim($_POST["nama"] ?? $draft["nama"]);
    $dosenPengampu = trim($_POST["dosen_pengampu"] ?? "");
    $mataKuliah    = trim($_POST["mata_kuliah"] ?? "");
    $jumlahPeserta = max(1, (int) ($_POST["jumlah_peserta"] ?? 1));
    $keterangan    = trim($_POST["keterangan"] ?? "");

    if ($namaPeminjam === "" || $dosenPengampu === "" || $mataKuliah === "") {
        $errorStep2 = "Nama, Dosen Pengampu Mata Kuliah, dan Mata Kuliah wajib diisi.";
    } else {
        $jamMulaiDb   = strlen((string) $draft["jam_mulai"]) === 5 ? $draft["jam_mulai"] . ":00" : (string) $draft["jam_mulai"];
        $jamSelesaiDb = strlen((string) $draft["jam_selesai"]) === 5 ? $draft["jam_selesai"] . ":00" : (string) $draft["jam_selesai"];
        $kodeBooking  = "BKG-" . date("Ymd") . "-" . strtoupper(substr(uniqid(), -4));
        $gabunganKet  = "Dosen: " . $dosenPengampu
            . " | Mata Kuliah: " . $mataKuliah
            . (!empty($draft["prodi"]) ? " | Prodi: " . $draft["prodi"] : "")
            . (!empty($draft["kelas"]) ? " | Kelas: " . $draft["kelas"] : "")
            . (!empty($draft["no_hp"]) ? " | HP: " . $draft["no_hp"] : "")
            . ($keterangan !== "" ? " | Catatan: " . $keterangan : "");

        if (isset($conn) && $conn instanceof mysqli) {
            $stmtUpdUser = $conn->prepare("UPDATE users SET no_hp = ?, kelas = ?, prodi = ? WHERE id = ?");
            if ($stmtUpdUser) {
                $hpVal = (string) ($draft["no_hp"] ?? "");
                $klsVal = (string) ($draft["kelas"] ?? "");
                $prdVal = (string) ($draft["prodi"] ?? "");
                $stmtUpdUser->bind_param("sssi", $hpVal, $klsVal, $prdVal, $userId);
                $stmtUpdUser->execute();
                $stmtUpdUser->close();
            }

            $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
            if ($checkBookings && $checkBookings->num_rows > 0) {
                $stmtIns = $conn->prepare("
                    INSERT INTO bookings
                        (kode_booking, user_id, lab_id, keperluan, keterangan, tanggal_booking, jam_mulai, jam_selesai, jumlah_peserta, status)
                    VALUES
                        (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                ");
                if ($stmtIns) {
                    $labIdInt = (int) $draft["lab_id"];
                    $keperluanStr = (string) $draft["keperluan"];
                    $tglStr = (string) $draft["tanggal_booking"];
                    $stmtIns->bind_param(
                        "siisssssi",
                        $kodeBooking,
                        $userId,
                        $labIdInt,
                        $keperluanStr,
                        $gabunganKet,
                        $tglStr,
                        $jamMulaiDb,
                        $jamSelesaiDb,
                        $jumlahPeserta
                    );
                    $stmtIns->execute();
                    $stmtIns->close();
                }
            }

            $checkNotif = $conn->query("SHOW TABLES LIKE 'notifications'");
            if ($checkNotif && $checkNotif->num_rows > 0) {
                $stmtNotif = $conn->prepare("INSERT INTO notifications (user_id, judul, pesan, is_read) VALUES (?, ?, ?, 0)");
                if ($stmtNotif) {
                    $judulN = "Pengajuan Booking Dikirim";
                    $pesanN = "Pengajuan " . $draft["keperluan"] . " pada tanggal " . $draft["tanggal_booking"] . " (" . $draft["jam_mulai"] . " - " . $draft["jam_selesai"] . ") menunggu persetujuan admin.";
                    $stmtNotif->bind_param("iss", $userId, $judulN, $pesanN);
                    $stmtNotif->execute();
                    $stmtNotif->close();
                }
            }
        }

        unset($_SESSION["booking_draft"]);
        $_SESSION["booking_submitted"] = true;
        header("Location: booking_success.php");
        exit;
    }
}

$active_menu = "lab_list";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Lab Saya" => "lab_list.php"];
$breadcrumb_current = "Form Booking (Langkah 2)";
$search_action = "lab_list.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Form Booking - Langkah 2 - SIMLAB SAINTEK UIN SAIZU</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/booking-wizard.css">
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <div class="wizard-header">
                    <div class="header-title-box">
                        <div class="plus-icon-badge"><i class="fa-solid fa-plus"></i></div>
                        <div class="header-text">
                            <h2>Formulir Booking Lab</h2>
                            <p>Silakan lengkapi detail pengajuan peminjaman laboratorium secara berurutan.</p>
                        </div>
                    </div>
                    <div class="stepper-wrapper">
                        <div class="step-item"><div class="step-circle"></div><span class="step-label">INFORMASI KEGIATAN</span></div>
                        <div class="step-line"></div>
                        <div class="step-item active"><div class="step-circle"><span class="step-dot"></span></div><span class="step-label">PESERTA &amp; DOSEN</span></div>
                    </div>
                </div>

                <div class="wizard-layout">
                    <div class="wizard-card-container">
                        <form action="booking_step2.php" method="POST">
                            <div class="card-form-header">
                                <h3>Peserta &amp; Dosen Pengampu</h3>
                                <p>Ketik manual nama dosen pengampu beserta mata kuliah dan jumlah peserta.</p>
                            </div>
                            <div class="form-body">
                                <?php if ($errorStep2 !== ""): ?>
                                    <div class="wizard-alert"><?= htmlspecialchars($errorStep2, ENT_QUOTES, "UTF-8") ?></div>
                                <?php endif; ?>

                                <div class="form-group">
                                    <label for="nama">Nama Penanggung Jawab</label>
                                    <input type="text" id="nama" name="nama" value="<?= htmlspecialchars($namaPeminjam, ENT_QUOTES, "UTF-8") ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="dosen_pengampu">Dosen Pengampu Mata Kuliah</label>
                                    <input
                                        type="text"
                                        id="dosen_pengampu"
                                        name="dosen_pengampu"
                                        value="<?= htmlspecialchars($dosenPengampu, ENT_QUOTES, "UTF-8") ?>"
                                        placeholder="Ketik nama lengkap dosen pengampu (contoh: Dr. Ahmad Fauzi, M.Kom.)"
                                        required
                                    >
                                </div>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label for="mata_kuliah">Mata Kuliah</label>
                                        <input type="text" id="mata_kuliah" name="mata_kuliah" value="<?= htmlspecialchars($mataKuliah, ENT_QUOTES, "UTF-8") ?>" placeholder="Contoh: Pemrograman Web" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="jumlah_peserta">Jumlah Peserta</label>
                                        <input type="number" id="jumlah_peserta" name="jumlah_peserta" min="1" max="200" value="<?= (int) $jumlahPeserta ?>" required>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="keterangan">Catatan Tambahan (Opsional)</label>
                                    <input type="text" id="keterangan" name="keterangan" value="<?= htmlspecialchars($keterangan, ENT_QUOTES, "UTF-8") ?>" placeholder="Kebutuhan alat atau catatan khusus">
                                </div>
                            </div>
                            <div class="card-form-footer">
                                
                                <button type="submit" class="btn-submit-final">
                                    Kirim <i class="fa-solid fa-arrow-right"></i>
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="wizard-sidebar">
                        <div class="widget-card guide-widget">
                            <div class="widget-head"><i class="fa-regular fa-square"></i><h3>Ringkasan Jadwal</h3></div>
                            <ol class="guide-number-list">
                                <li><span class="num-badge">1</span><p><strong>Tanggal:</strong> <?= htmlspecialchars((string) $draft["tanggal_booking"], ENT_QUOTES, "UTF-8") ?></p></li>
                                <li><span class="num-badge">2</span><p><strong>Waktu (24 Jam):</strong> <?= htmlspecialchars((string) $draft["jam_mulai"], ENT_QUOTES, "UTF-8") ?> - <?= htmlspecialchars((string) $draft["jam_selesai"], ENT_QUOTES, "UTF-8") ?></p></li>
                                <li><span class="num-badge">3</span><p><strong>Keperluan:</strong> <?= htmlspecialchars((string) $draft["keperluan"], ENT_QUOTES, "UTF-8") ?></p></li>
                            </ol>
                        </div>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">© 2026 SIMLAB SAINTEK UIN SAIZU</div>
                <div class="footer-right"><a href="#">BANTUAN</a><a href="#">SYARAT &amp; KETENTUAN</a></div>
            </footer>
        </div>
    </div>
    <script src="../assets/js/main.js"></script>
</body>
</html>