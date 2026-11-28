<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$userRole = strtolower((string) ($_SESSION["role"] ?? "mahasiswa"));

$flashMessage = "";
$flashType = "success";

// Proses aksi batalkan booking (hanya jika status masih pending/menunggu)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($conn) && $conn instanceof mysqli) {
    $postAction = trim($_POST["action"] ?? "");
    $bookingId  = (int) ($_POST["booking_id"] ?? 0);

    if ($postAction === "cancel_booking" && $bookingId > 0) {
        $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
        if ($checkBookings && $checkBookings->num_rows > 0) {
            if ($userId > 0) {
                $stmtChk = $conn->prepare("SELECT status FROM bookings WHERE id = ? AND user_id = ? LIMIT 1");
                $stmtChk->bind_param("ii", $bookingId, $userId);
            } else {
                $stmtChk = $conn->prepare("SELECT status FROM bookings WHERE id = ? LIMIT 1");
                $stmtChk->bind_param("i", $bookingId);
            }

            if ($stmtChk) {
                $stmtChk->execute();
                $rowChk = $stmtChk->get_result()->fetch_assoc();
                $stmtChk->close();

                if (!$rowChk) {
                    $flashMessage = "Data peminjaman tidak ditemukan.";
                    $flashType = "error";
                } else {
                    $curSt = strtolower(trim((string) ($rowChk["status"] ?? "")));
                    if (!in_array($curSt, ["pending", "menunggu"], true)) {
                        $flashMessage = "Hanya peminjaman berstatus PENDING yang dapat dibatalkan.";
                        $flashType = "error";
                    } else {
                        $stmtUpd = $conn->prepare("UPDATE bookings SET status = 'dibatalkan' WHERE id = ?");
                        if ($stmtUpd) {
                            $stmtUpd->bind_param("i", $bookingId);
                            if ($stmtUpd->execute()) {
                                $flashMessage = "Permohonan peminjaman berhasil dibatalkan.";
                                $flashType = "success";
                            } else {
                                $flashMessage = "Gagal membatalkan permohonan.";
                                $flashType = "error";
                            }
                            $stmtUpd->close();
                        }
                    }
                }
            }
        }
    }
}

$bookings = [];
$hasDbBookings = false;

if (isset($conn) && $conn instanceof mysqli) {
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0) {
        $colsRes = $conn->query("SHOW COLUMNS FROM bookings");
        $cols = [];
        while ($c = $colsRes->fetch_assoc()) {
            $cols[] = strtolower((string) $c["Field"]);
        }

        $hasUserCol = in_array("user_id", $cols, true);
        $hasLabCol  = in_array("lab_id", $cols, true);
        $hasKetCol  = in_array("keterangan", $cols, true);
        $hasAlasanCol = in_array("alasan_penolakan", $cols, true);

        $selectKet = $hasKetCol ? "b.keterangan" : "'' AS keterangan";
        $selectAlasan = $hasAlasanCol ? "b.alasan_penolakan" : "'' AS alasan_penolakan";
        $joinLab = $hasLabCol ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";
        $selectLab = $hasLabCol ? "COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab, COALESCE(l.lokasi, 'Gedung Saintek') AS lokasi" : "'Laboratorium Saintek' AS nama_lab, 'Gedung Saintek' AS lokasi";

        $sql = "
            SELECT
                b.id,
                COALESCE(b.keperluan, 'Peminjaman Lab') AS keperluan,
                {$selectKet},
                {$selectAlasan},
                b.tanggal_booking,
                b.jam_mulai,
                b.jam_selesai,
                COALESCE(b.status, 'pending') AS status,
                {$selectLab},
                COALESCE(u.nama, 'Civitas Akademika') AS pemohon_nama,
                COALESCE(u.prodi, 'INFORMATIKA') AS pemohon_prodi
            FROM bookings b
            {$joinLab}
            LEFT JOIN users u ON b.user_id = u.id
        ";

        if ($userId > 0 && $hasUserCol && $userRole !== "admin") {
            $sql .= " WHERE b.user_id = ? ORDER BY b.tanggal_booking DESC, b.jam_mulai DESC";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $hasDbBookings = true;
                    $bookings[] = $r;
                }
                $stmt->close();
            }
        } else {
            $sql .= " ORDER BY b.tanggal_booking DESC, b.jam_mulai DESC";
            $res = $conn->query($sql);
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $hasDbBookings = true;
                    $bookings[] = $r;
                }
            }
        }
    }
}

if (!$hasDbBookings) {
    $bookings = [
        [
            "id" => 101,
            "keperluan" => "Praktikum Genetika Dasar",
            "keterangan" => "Praktikum rutin sesi pagi dengan mikroskop dan modul genetika.",
            "alasan_penolakan" => "",
            "tanggal_booking" => "2026-10-12",
            "jam_mulai" => "08:00:00",
            "jam_selesai" => "12:00:00",
            "status" => "disetujui",
            "nama_lab" => "Lab Biologi Molekuler",
            "lokasi" => "Gedung Saintek Lt. 2",
            "pemohon_nama" => "Budi Santoso",
            "pemohon_prodi" => "INFORMATIKA",
        ],
        [
            "id" => 102,
            "keperluan" => "Penelitian Skripsi: Analisis Tanah",
            "keterangan" => "Pengujian sampel tanah untuk tugas akhir.",
            "alasan_penolakan" => "",
            "tanggal_booking" => "2026-10-15",
            "jam_mulai" => "13:00:00",
            "jam_selesai" => "17:00:00",
            "status" => "pending",
            "nama_lab" => "Lab Kimia Dasar",
            "lokasi" => "Gedung Saintek Lt. 1",
            "pemohon_nama" => "Siti Aminah",
            "pemohon_prodi" => "TEKNIK KIMIA",
        ],
        [
            "id" => 103,
            "keperluan" => "Workshop UI/UX Design",
            "keterangan" => "Pelatihan desain antarmuka aplikasi web.",
            "alasan_penolakan" => "Ruangan penuh untuk kegiatan praktikum terjadwal.",
            "tanggal_booking" => "2026-10-18",
            "jam_mulai" => "09:00:00",
            "jam_selesai" => "15:00:00",
            "status" => "ditolak",
            "nama_lab" => "Lab Komputer A",
            "lokasi" => "Gedung Saintek Lt. 2",
            "pemohon_nama" => "Ahmad Fauzi",
            "pemohon_prodi" => "INFORMATIKA",
        ],
        [
            "id" => 104,
            "keperluan" => "Uji Eksperimen Optik",
            "keterangan" => "Pengukuran pembiasan cahaya pada lensa.",
            "alasan_penolakan" => "",
            "tanggal_booking" => "2026-10-20",
            "jam_mulai" => "10:00:00",
            "jam_selesai" => "12:00:00",
            "status" => "disetujui",
            "nama_lab" => "Lab Fisika Lanjut",
            "lokasi" => "Gedung Saintek Lt. 3",
            "pemohon_nama" => "Rina Wijaya",
            "pemohon_prodi" => "FISIKA",
        ],
        [
            "id" => 105,
            "keperluan" => "Sertifikasi Cisco CCNA",
            "keterangan" => "Simulasi konfigurasi router dan switch.",
            "alasan_penolakan" => "",
            "tanggal_booking" => "2026-10-25",
            "jam_mulai" => "08:00:00",
            "jam_selesai" => "16:00:00",
            "status" => "pending",
            "nama_lab" => "Lab Jaringan",
            "lokasi" => "Gedung Saintek Lt. 2",
            "pemohon_nama" => "Budi Santoso",
            "pemohon_prodi" => "INFORMATIKA",
        ],
    ];
}

// Hitung statistik status
$stats = [
    "total"    => count($bookings),
    "approved" => 0,
    "pending"  => 0,
    "rejected" => 0,
];

foreach ($bookings as $b) {
    $st = strtolower(trim((string) ($b["status"] ?? "pending")));
    if (in_array($st, ["disetujui", "approved", "selesai"], true)) {
        $stats["approved"]++;
    } elseif (in_array($st, ["ditolak", "rejected", "dibatalkan", "cancelled"], true)) {
        $stats["rejected"]++;
    } else {
        $stats["pending"]++;
    }
}

// Ekspor CSV jika diminta
if (isset($_GET["export"]) && $_GET["export"] === "csv") {
    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=status_peminjaman_simlab_" . date("Ymd") . ".csv");
    $out = fopen("php://output", "w");
    fputcsv($out, ["Kegiatan", "Laboratorium", "Lokasi", "Tanggal", "Jam Mulai", "Jam Selesai", "Pemohon", "Prodi", "Status"]);
    foreach ($bookings as $b) {
        fputcsv($out, [
            (string) ($b["keperluan"] ?? ""),
            (string) ($b["nama_lab"] ?? ""),
            (string) ($b["lokasi"] ?? ""),
            (string) ($b["tanggal_booking"] ?? ""),
            substr((string) ($b["jam_mulai"] ?? "00:00:00"), 0, 5),
            substr((string) ($b["jam_selesai"] ?? "00:00:00"), 0, 5),
            (string) ($b["pemohon_nama"] ?? ""),
            strtoupper((string) ($b["pemohon_prodi"] ?? "")),
            strtoupper((string) ($b["status"] ?? "pending")),
        ]);
    }
    fclose($out);
    exit;
}

function getInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || count($parts) === 0 || $parts[0] === "") {
        return "CU";
    }
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }
    return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
}

function formatIndoDate(string $ymd): string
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
    <title>Status Peminjaman - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/status-booking.css">
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMessage !== ""): ?>
                    <div class="status-flash <?= $flashType === "error" ? "is-error" : "is-success" ?>">
                        <?= htmlspecialchars($flashMessage, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="status-header-row">
                    <div class="header-title-box">
                        <h2>Status Peminjaman</h2>
                        <p>Pantau riwayat dan status permohonan peminjaman laboratorium Anda di lingkungan Fakultas Sains dan Teknologi UIN SAIZU.</p>
                    </div>
                    <div class="top-actions-group">
                        <a href="status_booking.php?export=csv" class="btn-export-report">
                            <i class="fa-solid fa-arrow-down"></i> Ekspor Laporan
                        </a>
                        <a href="booking_step1.php" class="btn-create-booking">
                            <i class="fa-solid fa-plus"></i> Buat Booking Baru
                        </a>
                    </div>
                </div>

                <div class="status-stats-grid">
                    <div class="stat-box">
                        <div class="stat-icon icon-yellow-bg">
                            <i class="fa-solid fa-plus"></i>
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Total Request</span>
                            <h3 class="stat-number"><?= (int) $stats["total"] ?></h3>
                        </div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-icon icon-green-bg">
                            <i class="fa-solid fa-check"></i>
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Disetujui</span>
                            <h3 class="stat-number"><?= (int) $stats["approved"] ?></h3>
                        </div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-icon icon-orange-bg">
                            <i class="fa-regular fa-circle"></i>
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Menunggu</span>
                            <h3 class="stat-number"><?= (int) $stats["pending"] ?></h3>
                        </div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-icon icon-red-bg">
                            !
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Ditolak</span>
                            <h3 class="stat-number"><?= (int) $stats["rejected"] ?></h3>
                        </div>
                    </div>
                </div>

                <div class="table-card-panel">
                    <div class="table-filter-bar">
                        <div class="filter-tabs" id="statusFilterTabs">
                            <button type="button" class="tab-btn active" data-filter="semua">Semua</button>
                            <button type="button" class="tab-btn" data-filter="disetujui">Disetujui</button>
                            <button type="button" class="tab-btn" data-filter="pending">Pending</button>
                            <button type="button" class="tab-btn" data-filter="ditolak">Ditolak</button>
                        </div>

                        <div class="filter-controls-right">
                            <div class="table-search-box">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="tableSearchInput" placeholder="Cari kegiatan atau lab...">
                            </div>
                            <button type="button" class="btn-filter-icon" id="btnToggleSort" data-sort="newest" title="Urutkan Tanggal (Terbaru / Terlama)">
                                <i class="fa-solid fa-sliders"></i>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="status-table" id="statusBookingTable">
                            <thead>
                                <tr>
                                    <th>Laboratorium &amp; Kegiatan</th>
                                    <th>Waktu Pelaksanaan</th>
                                    <th>Pemohon</th>
                                    <th>Status</th>
                                    <th class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="statusTableBody">
                                <?php foreach ($bookings as $row): ?>
                                    <?php
                                        $rawStatus = strtolower(trim((string) ($row["status"] ?? "pending")));
                                        if (in_array($rawStatus, ["disetujui", "approved", "selesai"], true)) {
                                            $catStatus = "disetujui";
                                            $badgeClass = "badge-approved";
                                            $badgeIcon = '<i class="fa-solid fa-check"></i>';
                                            $badgeLabel = "DISETUJUI";
                                        } elseif (in_array($rawStatus, ["ditolak", "rejected", "dibatalkan", "cancelled"], true)) {
                                            $catStatus = "ditolak";
                                            $badgeClass = "badge-rejected";
                                            $badgeIcon = '<i class="fa-solid fa-xmark"></i>';
                                            $badgeLabel = strtoupper($rawStatus === "dibatalkan" ? "DIBATALKAN" : "DITOLAK");
                                        } else {
                                            $catStatus = "pending";
                                            $badgeClass = "badge-pending";
                                            $badgeIcon = '<i class="fa-regular fa-circle"></i>';
                                            $badgeLabel = "PENDING";
                                        }

                                        $tglRaw = (string) ($row["tanggal_booking"] ?? "");
                                        $jamM = substr((string) ($row["jam_mulai"] ?? "00:00:00"), 0, 5);
                                        $jamS = substr((string) ($row["jam_selesai"] ?? "00:00:00"), 0, 5);
                                        $pemohonNama = (string) ($row["pemohon_nama"] ?? "Civitas Akademika");
                                        $pemohonProdi = strtoupper((string) ($row["pemohon_prodi"] ?? "INFORMATIKA"));
                                        $initials = getInitials($pemohonNama);
                                        $searchBlob = strtolower(
                                            (string) ($row["keperluan"] ?? "") . " " .
                                            (string) ($row["nama_lab"] ?? "") . " " .
                                            $pemohonNama . " " .
                                            $pemohonProdi
                                        );
                                    ?>
                                    <tr
                                        class="booking-row"
                                        data-status="<?= htmlspecialchars($catStatus, ENT_QUOTES, "UTF-8") ?>"
                                        data-date="<?= htmlspecialchars($tglRaw, ENT_QUOTES, "UTF-8") ?>"
                                        data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, "UTF-8") ?>"
                                        data-id="<?= (int) ($row["id"] ?? 0) ?>"
                                        data-kegiatan="<?= htmlspecialchars((string) ($row["keperluan"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-lab="<?= htmlspecialchars((string) ($row["nama_lab"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-lokasi="<?= htmlspecialchars((string) ($row["lokasi"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-waktu="<?= htmlspecialchars(formatIndoDate($tglRaw) . " • " . $jamM . " - " . $jamS . " WIB", ENT_QUOTES, "UTF-8") ?>"
                                        data-pemohon="<?= htmlspecialchars($pemohonNama . " (" . $pemohonProdi . ")", ENT_QUOTES, "UTF-8") ?>"
                                        data-status-label="<?= htmlspecialchars($badgeLabel, ENT_QUOTES, "UTF-8") ?>"
                                        data-keterangan="<?= htmlspecialchars((string) ($row["keterangan"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-alasan="<?= htmlspecialchars((string) ($row["alasan_penolakan"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                    >
                                        <td>
                                            <strong class="activity-title"><?= htmlspecialchars((string) ($row["keperluan"] ?? "Peminjaman Lab"), ENT_QUOTES, "UTF-8") ?></strong>
                                            <span class="lab-subname"><i class="fa-solid fa-diamond"></i> <?= htmlspecialchars((string) ($row["nama_lab"] ?? "Laboratorium Saintek"), ENT_QUOTES, "UTF-8") ?></span>
                                        </td>
                                        <td>
                                            <div class="date-text"><i class="fa-regular fa-square"></i> <?= htmlspecialchars(formatIndoDate($tglRaw), ENT_QUOTES, "UTF-8") ?></div>
                                            <div class="time-text"><i class="fa-regular fa-clock"></i> <?= htmlspecialchars($jamM . " - " . $jamS, ENT_QUOTES, "UTF-8") ?></div>
                                        </td>
                                        <td>
                                            <div class="user-cell">
                                                <div class="user-avatar-initial"><?= htmlspecialchars($initials, ENT_QUOTES, "UTF-8") ?></div>
                                                <div class="user-cell-info">
                                                    <strong><?= htmlspecialchars($pemohonNama, ENT_QUOTES, "UTF-8") ?></strong>
                                                    <span><?= htmlspecialchars($pemohonProdi, ENT_QUOTES, "UTF-8") ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $badgeClass ?>"><?= $badgeIcon ?> <?= htmlspecialchars($badgeLabel, ENT_QUOTES, "UTF-8") ?></span>
                                        </td>
                                        <td class="text-right">
    <a href="detail_status.php?id=<?= (int) ($row["id"] ?? 0) ?>" class="btn-detail-status">
        Detail Status
    </a>
</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-pagination">
                        <span class="pagination-info" id="paginationInfo">Menampilkan data peminjaman</span>
                        <div class="pagination-buttons">
                            <button type="button" class="btn-page" id="btnPrevPage">Sebelumnya</button>
                            <button type="button" class="btn-page" id="btnNextPage">Berikutnya</button>
                        </div>
                    </div>
                </div>

                <div class="bottom-info-grid">
                    <div class="info-card card-warning-yellow">
                        <div class="info-card-header">
                            <span class="icon-warning-symbol">!</span>
                            <h4>Informasi Penting</h4>
                        </div>
                        <p class="info-card-text">
                            Setiap permintaan peminjaman akan diproses maksimal 2×24 jam kerja oleh Admin Lab. Pastikan dokumen pendukung telah diunggah dengan benar pada saat pengajuan.
                        </p>
                    </div>

                    <div class="info-card card-help-grey">
                        <div class="info-card-header">
                            <i class="fa-regular fa-circle icon-circle-symbol"></i>
                            <h4>Butuh Bantuan Cepat?</h4>
                        </div>
                        <p class="info-card-text">
                            Jika status peminjaman Anda belum berubah melebihi batas waktu yang ditentukan, silakan hubungi pusat layanan SAINTEK atau kirim email ke simlab@uinsaizu.ac.id.
                        </p>
                        <a href="notifikasi.php" class="link-contact-admin">Hubungi Admin &rsaquo;</a>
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

    <!-- MODAL DETAIL & AKSI BOOKING -->
    <div class="booking-modal-backdrop" id="bookingDetailModal" aria-hidden="true">
        <div class="booking-modal-box">
            <div class="booking-modal-head">
                <h4 id="modalKegiatanTitle">Detail Peminjaman</h4>
                <button type="button" class="booking-modal-close" id="btnCloseModal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="booking-modal-body">
                <div class="modal-detail-row"><span>Laboratorium</span><strong id="modalLabName">-</strong></div>
                <div class="modal-detail-row"><span>Lokasi</span><strong id="modalLabLokasi">-</strong></div>
                <div class="modal-detail-row"><span>Waktu</span><strong id="modalWaktu">-</strong></div>
                <div class="modal-detail-row"><span>Pemohon</span><strong id="modalPemohon">-</strong></div>
                <div class="modal-detail-row"><span>Status</span><strong id="modalStatus">-</strong></div>
                <div class="modal-detail-block">
                    <span>Keterangan</span>
                    <p id="modalKeterangan">-</p>
                </div>
                <div class="modal-detail-block is-rejection" id="modalRejectionWrap" style="display:none;">
                    <span>Catatan / Alasan Penolakan</span>
                    <p id="modalAlasan">-</p>
                </div>
            </div>
            <div class="booking-modal-foot">
                <form method="POST" action="status_booking.php" id="cancelBookingForm" style="display:none;">
                    <input type="hidden" name="action" value="cancel_booking">
                    <input type="hidden" name="booking_id" id="cancelBookingId" value="">
                    <button type="submit" class="btn-cancel-booking" onclick="return confirm('Yakin ingin membatalkan permohonan peminjaman ini?');">
                        Batalkan Permohonan
                    </button>
                </form>
                <button type="button" class="btn-close-detail" id="btnDismissModal">Tutup</button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const rows = Array.from(document.querySelectorAll("#statusTableBody .booking-row"));
            const tabs = Array.from(document.querySelectorAll("#statusFilterTabs .tab-btn"));
            const searchInput = document.getElementById("tableSearchInput");
            const sortBtn = document.getElementById("btnToggleSort");
            const paginationInfo = document.getElementById("paginationInfo");
            const btnPrev = document.getElementById("btnPrevPage");
            const btnNext = document.getElementById("btnNextPage");

            const modal = document.getElementById("bookingDetailModal");
            const btnCloseModal = document.getElementById("btnCloseModal");
            const btnDismissModal = document.getElementById("btnDismissModal");
            const cancelForm = document.getElementById("cancelBookingForm");
            const cancelBookingId = document.getElementById("cancelBookingId");

            let activeStatus = "semua";
            let searchQuery = "";
            let sortNewest = true;
            let currentPage = 1;
            const pageSize = 5;

            function getFilteredRows() {
                const filtered = rows.filter((r) => {
                    const st = (r.getAttribute("data-status") || "").toLowerCase();
                    const blob = (r.getAttribute("data-search") || "").toLowerCase();
                    const matchStatus = (activeStatus === "semua") || (st === activeStatus);
                    const matchQuery = (searchQuery === "") || blob.includes(searchQuery);
                    return matchStatus && matchQuery;
                });

                filtered.sort((a, b) => {
                    const da = a.getAttribute("data-date") || "";
                    const db = b.getAttribute("data-date") || "";
                    return sortNewest ? db.localeCompare(da) : da.localeCompare(db);
                });

                return filtered;
            }

            function renderTable() {
                const filtered = getFilteredRows();
                const totalFiltered = filtered.length;
                const totalPages = Math.max(1, Math.ceil(totalFiltered / pageSize));
                if (currentPage > totalPages) currentPage = totalPages;

                const startIdx = (currentPage - 1) * pageSize;
                const endIdx = startIdx + pageSize;

                const tbody = document.getElementById("statusTableBody");
                rows.forEach((r) => {
                    r.style.display = "none";
                });

                filtered.forEach((r, idx) => {
                    tbody.appendChild(r);
                    if (idx >= startIdx && idx < endIdx) {
                        r.style.display = "";
                    }
                });

                if (totalFiltered === 0) {
                    paginationInfo.textContent = "Menampilkan 0 permintaan";
                } else {
                    paginationInfo.textContent = `Menampilkan ${Math.min(endIdx, totalFiltered)} dari ${totalFiltered} permintaan`;
                }

                btnPrev.disabled = currentPage <= 1;
                btnNext.disabled = currentPage >= totalPages;
            }

            tabs.forEach((btn) => {
                btn.addEventListener("click", function () {
                    tabs.forEach((t) => t.classList.remove("active"));
                    btn.classList.add("active");
                    activeStatus = (btn.getAttribute("data-filter") || "semua").toLowerCase();
                    currentPage = 1;
                    renderTable();
                });
            });

            if (searchInput) {
                searchInput.addEventListener("input", function () {
                    searchQuery = searchInput.value.trim().toLowerCase();
                    currentPage = 1;
                    renderTable();
                });
            }

            if (sortBtn) {
                sortBtn.addEventListener("click", function () {
                    sortNewest = !sortNewest;
                    sortBtn.setAttribute("data-sort", sortNewest ? "newest" : "oldest");
                    renderTable();
                });
            }

            if (btnPrev) {
                btnPrev.addEventListener("click", function () {
                    if (currentPage > 1) {
                        currentPage--;
                        renderTable();
                    }
                });
            }

            if (btnNext) {
                btnNext.addEventListener("click", function () {
                    const totalPages = Math.max(1, Math.ceil(getFilteredRows().length / pageSize));
                    if (currentPage < totalPages) {
                        currentPage++;
                        renderTable();
                    }
                });
            }

            function openRowModal(row) {
                if (!row || !modal) return;
                const statusCat = (row.getAttribute("data-status") || "").toLowerCase();
                const alasan = row.getAttribute("data-alasan") || "";

                document.getElementById("modalKegiatanTitle").textContent = row.getAttribute("data-kegiatan") || "Detail Peminjaman";
                document.getElementById("modalLabName").textContent = row.getAttribute("data-lab") || "-";
                document.getElementById("modalLabLokasi").textContent = row.getAttribute("data-lokasi") || "-";
                document.getElementById("modalWaktu").textContent = row.getAttribute("data-waktu") || "-";
                document.getElementById("modalPemohon").textContent = row.getAttribute("data-pemohon") || "-";
                document.getElementById("modalStatus").textContent = row.getAttribute("data-status-label") || "-";
                document.getElementById("modalKeterangan").textContent = row.getAttribute("data-keterangan") || "Tidak ada keterangan tambahan.";

                const rejWrap = document.getElementById("modalRejectionWrap");
                if (alasan !== "") {
                    rejWrap.style.display = "block";
                    document.getElementById("modalAlasan").textContent = alasan;
                } else {
                    rejWrap.style.display = "none";
                }

                if (statusCat === "pending" && cancelForm && cancelBookingId) {
                    cancelBookingId.value = row.getAttribute("data-id") || "";
                    cancelForm.style.display = "inline-block";
                } else if (cancelForm) {
                    cancelForm.style.display = "none";
                }

                modal.classList.add("is-open");
                modal.setAttribute("aria-hidden", "false");
            }

            function closeModal() {
                if (!modal) return;
                modal.classList.remove("is-open");
                modal.setAttribute("aria-hidden", "true");
            }

            rows.forEach((row) => {
                const moreBtn = row.querySelector(".btn-action-more");
                if (moreBtn) {
                    moreBtn.addEventListener("click", function (e) {
                        e.stopPropagation();
                        openRowModal(row);
                    });
                }
            });

            if (btnCloseModal) btnCloseModal.addEventListener("click", closeModal);
            if (btnDismissModal) btnDismissModal.addEventListener("click", closeModal);
            if (modal) {
                modal.addEventListener("click", function (e) {
                    if (e.target === modal) closeModal();
                });
            }

            renderTable();
        })();
    </script>
    <script src="../assets/js/main.js"></script>
</body>
</html>