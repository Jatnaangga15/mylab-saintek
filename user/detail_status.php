<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$userRole = strtolower((string) ($_SESSION["role"] ?? "mahasiswa"));
$bookingId = (int) ($_GET["id"] ?? 0);

$flashMessage = "";
$flashType = "success";

$fallbackList = [
    101 => [
        "id" => 101,
        "kode_booking" => "BKG-2026-001",
        "keperluan" => "Praktikum Genetika Dasar",
        "nama_lab" => "Lab Biologi Molekuler",
        "lokasi" => "Ruang 103, Gedung Saintek Lt. 2",
        "tanggal_booking" => "2026-10-12",
        "jam_mulai" => "08:00:00",
        "jam_selesai" => "12:00:00",
        "jumlah_peserta" => 32,
        "dosen_pembimbing" => "Dr. Ahmad Fauzi, M.T.",
        "status_dokumen" => "Proposal terverifikasi",
        "keterangan" => "Praktikum rutin sesi pagi dengan mikroskop dan modul genetika.",
        "status" => "disetujui",
    ],
    102 => [
        "id" => 102,
        "kode_booking" => "BKG-2026-002",
        "keperluan" => "Penelitian Skripsi: Analisis Tanah",
        "nama_lab" => "Lab Kimia Dasar",
        "lokasi" => "Ruang 102, Gedung Saintek Lt. 1",
        "tanggal_booking" => "2026-10-15",
        "jam_mulai" => "13:00:00",
        "jam_selesai" => "17:00:00",
        "jumlah_peserta" => 4,
        "dosen_pembimbing" => "Siti Aminah, M.Kom.",
        "status_dokumen" => "Menunggu validasi koordinator",
        "keterangan" => "Pengujian sampel tanah untuk tugas akhir.",
        "status" => "pending",
    ],
    103 => [
        "id" => 103,
        "kode_booking" => "BKG-2026-003",
        "keperluan" => "Workshop UI/UX Design",
        "nama_lab" => "Lab Komputer A",
        "lokasi" => "Ruang 201, Gedung Saintek Lt. 2",
        "tanggal_booking" => "2026-10-18",
        "jam_mulai" => "09:00:00",
        "jam_selesai" => "15:00:00",
        "jumlah_peserta" => 35,
        "dosen_pembimbing" => "Dr. Ahmad Fauzi, M.Kom.",
        "status_dokumen" => "Perlu revisi jadwal",
        "keterangan" => "Pelatihan desain antarmuka aplikasi web.",
        "status" => "ditolak",
    ],
];

$booking = null;
$isFromDb = false;

if ($bookingId > 0 && isset($conn) && $conn instanceof mysqli) {
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0) {
        $colsRes = $conn->query("SHOW COLUMNS FROM bookings");
        $cols = [];
        while ($c = $colsRes->fetch_assoc()) {
            $cols[] = strtolower((string) $c["Field"]);
        }

        $hasKode = in_array("kode_booking", $cols, true);
        $hasLab = in_array("lab_id", $cols, true);
        $hasUser = in_array("user_id", $cols, true);
        $hasPeserta = in_array("jumlah_peserta", $cols, true);
        $hasKet = in_array("keterangan", $cols, true);

        $selKode = $hasKode ? "COALESCE(b.kode_booking, CONCAT('BKG-', b.id))" : "CONCAT('BKG-', b.id) AS kode_booking";
        $selPeserta = $hasPeserta ? "COALESCE(b.jumlah_peserta, 1)" : "1 AS jumlah_peserta";
        $selKet = $hasKet ? "COALESCE(b.keterangan, '')" : "'' AS keterangan";
        $joinLab = $hasLab ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";
        $selLab = $hasLab
            ? "COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab, COALESCE(l.lokasi, 'Gedung Saintek') AS lokasi"
            : "'Laboratorium Saintek' AS nama_lab, 'Gedung Saintek' AS lokasi";

        $sql = "
            SELECT
                b.id,
                {$selKode},
                COALESCE(b.keperluan, 'Peminjaman Lab') AS keperluan,
                b.tanggal_booking,
                b.jam_mulai,
                b.jam_selesai,
                {$selPeserta},
                {$selKet},
                COALESCE(b.status, 'pending') AS status,
                {$selLab},
                COALESCE(u.nama, 'Civitas Akademika') AS pemohon_nama
            FROM bookings b
            {$joinLab}
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.id = ?
        ";

        if ($userId > 0 && $hasUser && $userRole !== "admin") {
            $sql .= " AND b.user_id = ? LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("ii", $bookingId, $userId);
                $stmt->execute();
                $resRow = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($resRow) {
                    $booking = $resRow;
                    $isFromDb = true;
                }
            }
        } else {
            $sql .= " LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $bookingId);
                $stmt->execute();
                $resRow = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($resRow) {
                    $booking = $resRow;
                    $isFromDb = true;
                }
            }
        }
    }
}

if (!$booking) {
    $booking = $fallbackList[$bookingId] ?? reset($fallbackList);
}

// Proses aksi di halaman detail status
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $act = trim($_POST["action"] ?? "");
    $curStatus = strtolower(trim((string) ($booking["status"] ?? "pending")));

    if ($act === "cancel_booking") {
        if (in_array($curStatus, ["pending", "menunggu"], true)) {
            if ($isFromDb && isset($conn) && $conn instanceof mysqli && (int) $booking["id"] > 0) {
                $idTarget = (int) $booking["id"];
                $stmtC = $conn->prepare("UPDATE bookings SET status = 'dibatalkan' WHERE id = ?");
                if ($stmtC) {
                    $stmtC->bind_param("i", $idTarget);
                    $stmtC->execute();
                    $stmtC->close();
                }
            }
            $booking["status"] = "dibatalkan";
            $flashMessage = "Permohonan peminjaman telah dibatalkan.";
            $flashType = "success";
        } else {
            $flashMessage = "Permohonan yang sudah diproses atau dibatalkan tidak dapat dibatalkan ulang.";
            $flashType = "error";
        }
    } elseif ($act === "request_reschedule") {
        if (in_array($curStatus, ["pending", "menunggu", "disetujui", "approved"], true)) {
            $_SESSION["booking_draft"] = [
                "user_id"         => $userId,
                "nama"            => $_SESSION["nama"] ?? ($booking["pemohon_nama"] ?? ""),
                "identity_number" => $_SESSION["identity_number"] ?? "",
                "email"           => $_SESSION["email"] ?? "",
                "role"            => $userRole,
                "no_hp"           => $_SESSION["no_hp"] ?? "",
                "prodi"           => $_SESSION["prodi"] ?? "",
                "kelas"           => $_SESSION["kelas"] ?? "",
                "lab_id"          => (int) ($booking["lab_id"] ?? 1),
                "tanggal_booking" => (string) ($booking["tanggal_booking"] ?? date("Y-m-d")),
                "jam_mulai"       => substr((string) ($booking["jam_mulai"] ?? "08:00:00"), 0, 5),
                "jam_selesai"     => substr((string) ($booking["jam_selesai"] ?? "10:00:00"), 0, 5),
                "keperluan"       => (string) ($booking["keperluan"] ?? ""),
            ];
            header("Location: booking_step1.php");
            exit;
        } else {
            $flashMessage = "Pengajuan ubah jadwal tidak tersedia untuk status ini.";
            $flashType = "error";
        }
    }
}

$ketRaw = (string) ($booking["keterangan"] ?? "");
$dosenParsed = (string) ($booking["dosen_pembimbing"] ?? "");
if ($dosenParsed === "" && preg_match('/Dosen:\s*([^|]+)/i', $ketRaw, $mDosen)) {
    $dosenParsed = trim($mDosen[1]);
}
if ($dosenParsed === "") {
    $dosenParsed = "Dr. Ahmad Fauzi, M.T.";
}

$statusDocParsed = (string) ($booking["status_dokumen"] ?? "");
if ($statusDocParsed === "") {
    $stNow = strtolower(trim((string) ($booking["status"] ?? "pending")));
    $statusDocParsed = in_array($stNow, ["disetujui", "approved"], true)
        ? "Proposal terverifikasi"
        : "Menunggu verifikasi";
}

function formatTanggalDetail(string $ymd): string
{
    $ts = strtotime($ymd);
    if (!$ts) {
        return $ymd;
    }
    $bln = [
        1 => "Jan", 2 => "Feb", 3 => "Mar", 4 => "Apr",
        5 => "Mei", 6 => "Jun", 7 => "Jul", 8 => "Agu",
        9 => "Sep", 10 => "Okt", 11 => "Nov", 12 => "Des",
    ];
    return (int) date("d", $ts) . " " . ($bln[(int) date("n", $ts)] ?? date("M", $ts)) . " " . date("Y", $ts);
}

$stLower = strtolower(trim((string) ($booking["status"] ?? "pending")));
$isApproved = in_array($stLower, ["disetujui", "approved", "selesai"], true);
$isRejected = in_array($stLower, ["ditolak", "rejected", "dibatalkan", "cancelled"], true);
$canCancel  = in_array($stLower, ["pending", "menunggu"], true);
$canResched = in_array($stLower, ["pending", "menunggu", "disetujui", "approved"], true);

$jamM = substr((string) ($booking["jam_mulai"] ?? "08:00:00"), 0, 5);
$jamS = substr((string) ($booking["jam_selesai"] ?? "12:00:00"), 0, 5);
$kodeTampil = (string) ($booking["kode_booking"] ?? ("BKG-" . (int) ($booking["id"] ?? 1)));

$steps = [
    ["label" => "Pengajuan dikirim", "done" => true],
    ["label" => "Diverifikasi Admin", "done" => !$isRejected],
    ["label" => "Menunggu Koordinator", "done" => $isApproved],
    ["label" => "E-ticket terbit", "done" => $isApproved],
];

$active_menu = "status_booking";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Lab Saya" => "lab_list.php", "Status Booking" => "status_booking.php"];
$breadcrumb_current = $kodeTampil;
$search_action = "lab_list.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Status <?= htmlspecialchars($kodeTampil, ENT_QUOTES, "UTF-8") ?> - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/detail-status.css">
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMessage !== ""): ?>
                    <div class="detail-flash <?= $flashType === "error" ? "is-error" : "is-success" ?>">
                        <?= htmlspecialchars($flashMessage, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="detail-top-header">
                    <div class="detail-title-group">
                        <div class="detail-code-row">
                            <h2><?= htmlspecialchars($kodeTampil, ENT_QUOTES, "UTF-8") ?></h2>
                            <span class="detail-status-pill <?= $isApproved ? "is-approved" : ($isRejected ? "is-rejected" : "is-pending") ?>">
                                <?= strtoupper(htmlspecialchars((string) ($booking["status"] ?? "pending"), ENT_QUOTES, "UTF-8")) ?>
                            </span>
                        </div>
                        <p><?= htmlspecialchars((string) ($booking["keperluan"] ?? ""), ENT_QUOTES, "UTF-8") ?> | <?= htmlspecialchars((string) ($booking["nama_lab"] ?? ""), ENT_QUOTES, "UTF-8") ?></p>
                    </div>

                    <div class="detail-header-actions">
                        <button type="button" class="btn-export-pdf" onclick="window.print();">
                            Ekspor PDF
                        </button>
                        <a href="booking_step1.php" class="btn-booking-baru">
                            Booking Baru
                        </a>
                    </div>
                </div>

                <!-- RIWAYAT PERSETUJUAN TIMELINE -->
                <section class="timeline-panel">
                    <h3>Riwayat Persetujuan</h3>
                    <p class="timeline-subtitle">Setiap tahap tercatat otomatis beserta waktu dan pelakunya.</p>

                    <div class="approval-stepper">
                        <?php foreach ($steps as $idx => $st): ?>
                            <div class="approval-step <?= $st["done"] ? "is-done" : "is-pending" ?>">
                                <?php if ($idx > 0): ?>
                                    <div class="approval-connector <?= $st["done"] ? "is-done" : "" ?>"></div>
                                <?php endif; ?>
                                <div class="approval-node">
                                    <?php if ($st["done"]): ?>
                                        <i class="fa-solid fa-check"></i>
                                    <?php endif; ?>
                                </div>
                                <span class="approval-label"><?= htmlspecialchars($st["label"], ENT_QUOTES, "UTF-8") ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- DETAIL KEGIATAN & AKSI PEMINJAMAN -->
                <div class="detail-main-grid">
                    <section class="detail-info-card">
                        <h3>Detail Kegiatan</h3>

                        <dl class="detail-kv-list">
                            <div class="detail-kv-row">
                                <dt>Nama Kegiatan</dt>
                                <dd><?= htmlspecialchars((string) ($booking["keperluan"] ?? "-"), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Laboratorium</dt>
                                <dd><?= htmlspecialchars((string) ($booking["nama_lab"] ?? "-"), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Ruangan</dt>
                                <dd><?= htmlspecialchars((string) ($booking["lokasi"] ?? "Gedung Saintek"), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Tanggal</dt>
                                <dd><?= htmlspecialchars(formatTanggalDetail((string) ($booking["tanggal_booking"] ?? "")), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Waktu</dt>
                                <dd><?= htmlspecialchars($jamM . " - " . $jamS . " WIB", ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Jumlah Peserta</dt>
                                <dd><?= (int) ($booking["jumlah_peserta"] ?? 1) ?> mahasiswa</dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Dosen Pembimbing</dt>
                                <dd><?= htmlspecialchars($dosenParsed, ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Status Dokumen</dt>
                                <dd><?= htmlspecialchars($statusDocParsed, ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                        </dl>
                    </section>

                    <div class="detail-right-column">
                        <section class="action-card">
                            <h3>Aksi Peminjaman</h3>

                            <form method="POST" action="detail_status.php?id=<?= (int) ($booking["id"] ?? $bookingId) ?>" class="action-btn-stack">
                                <button
                                    type="submit"
                                    name="action"
                                    value="cancel_booking"
                                    class="btn-action-outline"
                                    <?= $canCancel ? 'onclick="return confirm(\'Batalkan permohonan peminjaman ini?\');"' : "disabled" ?>
                                >
                                    Batalkan Peminjaman
                                </button>

                                <button
                                    type="submit"
                                    name="action"
                                    value="request_reschedule"
                                    class="btn-action-outline"
                                    <?= $canResched ? "" : "disabled" ?>
                                >
                                    Ajukan Ubah Jadwal
                                </button>

                                <button
                                    type="button"
                                    class="btn-action-soft-yellow"
                                    onclick="window.print();"
                                >
                                    Unduh Bukti Pengajuan
                                </button>
                            </form>

                            <a href="status_booking.php" class="back-to-status-link">
                                &lsaquo; Kembali ke Status Booking
                            </a>
                        </section>

                        <section class="notice-card">
                            <h4>Informasi Penting</h4>
                            <p>
                                Peminjaman diproses maksimal 1 &times; 24 jam kerja oleh Admin Lab. Pantau menu Status Booking untuk update terbaru.
                            </p>
                            <a href="notifikasi.php" class="notice-link">Hubungi Admin &rsaquo;</a>
                        </section>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">
                    © 2026 SIMLAB SAINTEK UIN SAIZU. All rights reserved.
                </div>
                <div class="footer-right">
                    <a href="lab_list.php">Panduan Penggunaan</a>
                    <a href="pengaturan.php">Kebijakan Privasi</a>
                    <a href="notifikasi.php">Kontak Kami</a>
                </div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>