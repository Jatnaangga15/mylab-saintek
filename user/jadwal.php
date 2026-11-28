<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$selectedDate = trim($_GET["tgl"] ?? "");
if ($selectedDate === "" || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate) || !strtotime($selectedDate)) {
    $selectedDate = "2026-10-05";
}

$searchLab = trim($_GET["q"] ?? "");
$quickFilter = trim($_GET["filter"] ?? "");

$tsSelected = strtotime($selectedDate);
$year = (int) date("Y", $tsSelected);
$month = (int) date("m", $tsSelected);

$firstOfMonthTs = strtotime(sprintf("%04d-%02d-01", $year, $month));
$daysInMonth = (int) date("t", $firstOfMonthTs);
$startWeekday = (int) date("w", $firstOfMonthTs);

$prevMonthStr = date("Y-m-d", strtotime("-1 month", $firstOfMonthTs));
$nextMonthStr = date("Y-m-d", strtotime("+1 month", $firstOfMonthTs));
$prevDayStr = date("Y-m-d", strtotime("-1 day", $tsSelected));
$nextDayStr = date("Y-m-d", strtotime("+1 day", $tsSelected));

$monthNamesEn = [
    1 => "January", 2 => "February", 3 => "March", 4 => "April",
    5 => "May", 6 => "June", 7 => "July", 8 => "August",
    9 => "September", 10 => "October", 11 => "November", 12 => "December",
];
$dayNamesId = [
    "Sunday" => "Minggu",
    "Monday" => "Senin",
    "Tuesday" => "Selasa",
    "Wednesday" => "Rabu",
    "Thursday" => "Kamis",
    "Friday" => "Jumat",
    "Saturday" => "Sabtu",
];
$monthNamesId = [
    1 => "Januari", 2 => "Februari", 3 => "Maret", 4 => "April",
    5 => "Mei", 6 => "Juni", 7 => "Juli", 8 => "Agustus",
    9 => "September", 10 => "Oktober", 11 => "November", 12 => "Desember",
];

$dayId = $dayNamesId[date("l", $tsSelected)] ?? date("l", $tsSelected);
$monthId = $monthNamesId[$month] ?? date("F", $tsSelected);
$agendaHeadingDate = $dayId . ", " . (int) date("d", $tsSelected) . " " . $monthId . " " . $year;
$monthYearLabel = ($monthNamesEn[$month] ?? date("F", $tsSelected)) . " " . $year;

$agendas = [];
$hasDbRows = false;

if (isset($conn) && $conn instanceof mysqli) {
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0) {
        $sql = "
            SELECT
                b.id,
                b.keperluan,
                b.keterangan,
                b.tanggal_booking,
                b.jam_mulai,
                b.jam_selesai,
                b.status,
                COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab,
                COALESCE(l.lokasi, 'Gedung Saintek') AS lokasi,
                COALESCE(u.nama, 'Civitas Akademika') AS peminjam
            FROM bookings b
            LEFT JOIN labs l ON b.lab_id = l.id
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.tanggal_booking = ?
              AND LOWER(b.status) NOT IN ('ditolak', 'rejected', 'dibatalkan', 'cancelled', 'canceled')
        ";
        $params = [$selectedDate];
        $types = "s";

        if ($searchLab !== "") {
            $sql .= " AND (l.nama_lab LIKE ? OR l.lokasi LIKE ? OR b.keperluan LIKE ?)";
            $like = "%" . $searchLab . "%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "sss";
        }

        if ($quickFilter !== "") {
            $sql .= " AND (l.nama_lab LIKE ? OR b.keperluan LIKE ? OR b.keterangan LIKE ?)";
            $likeF = "%" . $quickFilter . "%";
            $params[] = $likeF;
            $params[] = $likeF;
            $params[] = $likeF;
            $types .= "sss";
        }

        $sql .= " ORDER BY b.jam_mulai ASC";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $hasDbRows = true;
                $agendas[] = $row;
            }
            $stmt->close();
        }
    }
}

if (!$hasDbRows && $searchLab === "" && $quickFilter === "") {
    $agendas = [
        [
            "keperluan" => "Praktikum Machine Learning",
            "nama_lab" => "Lab Komputer dan Informatika - Lt. 2",
            "jam_mulai" => "08:00:00",
            "jam_selesai" => "10:00:00",
            "peminjam" => "Dr. Ahmad Fauzi",
            "status" => "disetujui",
        ],
        [
            "keperluan" => "Struktur Data & Algoritma",
            "nama_lab" => "Lab Komputer 1 - Gedung Saintek",
            "jam_mulai" => "10:30:00",
            "jam_selesai" => "12:30:00",
            "peminjam" => "Siti Aminah, M.Kom",
            "status" => "disetujui",
        ],
        [
            "keperluan" => "Penelitian Mandiri: Sintesis Polimer",
            "nama_lab" => "Lab Ilmu Lingkungan",
            "jam_mulai" => "13:00:00",
            "jam_selesai" => "15:00:00",
            "peminjam" => "Budi Raharjo (Mahasiswa)",
            "status" => "pending",
        ],
        [
            "keperluan" => "Pengolahan Citra Digital",
            "nama_lab" => "Lab Pemrograman",
            "jam_mulai" => "15:30:00",
            "jam_selesai" => "17:30:00",
            "peminjam" => "Prof. Suprapto",
            "status" => "disetujui",
        ],
    ];
}

function renderAgendaBadge(string $status): string
{
    $st = strtolower(trim($status));
    return match ($st) {
        "disetujui", "approved", "selesai" => '<span class="badge-agenda approved">DISETUJUI</span>',
        "pending", "menunggu"              => '<span class="badge-agenda pending">PENDING</span>',
        default                            => '<span class="badge-agenda pending">' . strtoupper(htmlspecialchars($status, ENT_QUOTES, "UTF-8")) . '</span>',
    };
}

$quickFilters = [
    "Ilmu Lingkungan",
    "Arsitektur",
    "Informatika",
    "Pemrograman",
];

$active_menu = "jadwal";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Lab Saya" => "lab_list.php"];
$breadcrumb_current = "Jadwal";
$search_action = "jadwal.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Penggunaan Lab - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/jadwal.css">
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Jadwal Penggunaan Lab</h2>
                        <p>Lihat ketersediaan dan agenda harian seluruh laboratorium Fakultas Saintek.</p>
                    </div>
                    <a href="booking_step1.php" class="btn-new-booking">
                        <i class="fa-regular fa-square"></i> Booking Jadwal Baru
                    </a>
                </div>

                <div class="jadwal-layout">
                    <!-- LEFT COLUMN -->
                    <div class="left-jadwal-column">
                        <div class="calendar-card">
                            <div class="calendar-header">
                                <h3>Kalender Akademik</h3>
                                <div class="calendar-nav-top">
                                    <a href="jadwal.php?tgl=<?= urlencode($prevDayStr) ?>&q=<?= urlencode($searchLab) ?>&filter=<?= urlencode($quickFilter) ?>" class="cal-arrow-btn" title="Hari Sebelumnya"><i class="fa-solid fa-chevron-left"></i></a>
                                    <a href="jadwal.php?tgl=<?= urlencode($nextDayStr) ?>&q=<?= urlencode($searchLab) ?>&filter=<?= urlencode($quickFilter) ?>" class="cal-arrow-btn" title="Hari Berikutnya"><i class="fa-solid fa-chevron-right"></i></a>
                                </div>
                            </div>

                            <div class="calendar-month-selector">
                                <a href="jadwal.php?tgl=<?= urlencode($prevMonthStr) ?>&q=<?= urlencode($searchLab) ?>&filter=<?= urlencode($quickFilter) ?>" class="month-arrow" title="Bulan Sebelumnya"><i class="fa-solid fa-chevron-left"></i></a>
                                <span class="current-month-year"><?= htmlspecialchars($monthYearLabel, ENT_QUOTES, "UTF-8") ?></span>
                                <a href="jadwal.php?tgl=<?= urlencode($nextMonthStr) ?>&q=<?= urlencode($searchLab) ?>&filter=<?= urlencode($quickFilter) ?>" class="month-arrow" title="Bulan Berikutnya"><i class="fa-solid fa-chevron-right"></i></a>
                            </div>

                            <div class="calendar-grid">
                                <div class="day-name">Su</div>
                                <div class="day-name">Mo</div>
                                <div class="day-name">Tu</div>
                                <div class="day-name">We</div>
                                <div class="day-name">Th</div>
                                <div class="day-name">Fr</div>
                                <div class="day-name">Sa</div>

                                <?php
                                $prevMonthTotalDays = (int) date("t", strtotime("-1 month", $firstOfMonthTs));
                                for ($i = $startWeekday - 1; $i >= 0; $i--) {
                                    $prevDayNum = $prevMonthTotalDays - $i;
                                    echo '<div class="day-num muted">' . $prevDayNum . '</div>';
                                }

                                for ($d = 1; $d <= $daysInMonth; $d++) {
                                    $dateCell = sprintf("%04d-%02d-%02d", $year, $month, $d);
                                    $isActive = ($dateCell === $selectedDate);
                                    $hrefCell = "jadwal.php?tgl=" . urlencode($dateCell) . "&q=" . urlencode($searchLab) . "&filter=" . urlencode($quickFilter);
                                    echo '<a href="' . htmlspecialchars($hrefCell, ENT_QUOTES, "UTF-8") . '" class="day-num' . ($isActive ? ' active' : '') . '">' . $d . '</a>';
                                }

                                $totalCells = $startWeekday + $daysInMonth;
                                $trailing = (7 - ($totalCells % 7)) % 7;
                                for ($t = 1; $t <= $trailing; $t++) {
                                    echo '<div class="day-num muted">' . $t . '</div>';
                                }
                                ?>
                            </div>
                        </div>

                        <div class="notes-card">
                            <div class="notes-head">
                                <span class="notes-dot"></span>
                                <h4>Catatan Penting</h4>
                            </div>
                            <p class="notes-text">
                                Waktu operasional laboratorium adalah Senin - Jumat, pukul 07:30 - 18:00 WIB. Peminjaman di luar jam operasional memerlukan izin khusus dekanat.
                            </p>
                        </div>
                    </div>

                    <!-- RIGHT COLUMN -->
                    <div class="right-jadwal-column">
                        <div class="agenda-section-header">
                            <div class="agenda-title-box">
                                <h3>Agenda: <?= htmlspecialchars($agendaHeadingDate, ENT_QUOTES, "UTF-8") ?></h3>
                                <p>Menampilkan <?= count($agendas) ?> kegiatan aktif di laboratorium.</p>
                            </div>
                            <form method="GET" action="jadwal.php" class="agenda-search-input">
                                <input type="hidden" name="tgl" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, "UTF-8") ?>">
                                <?php if ($quickFilter !== ""): ?>
                                    <input type="hidden" name="filter" value="<?= htmlspecialchars($quickFilter, ENT_QUOTES, "UTF-8") ?>">
                                <?php endif; ?>
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" name="q" value="<?= htmlspecialchars($searchLab, ENT_QUOTES, "UTF-8") ?>" placeholder="Cari Lab..">
                            </form>
                        </div>

                        <div class="agenda-list">
                            <?php if (empty($agendas)): ?>
                                <div class="agenda-empty-card">
                                    <p>Tidak ada agenda kegiatan laboratorium pada tanggal ini sesuai filter yang dipilih.</p>
                                    <a href="jadwal.php?tgl=<?= urlencode($selectedDate) ?>" class="btn-reset-agenda">Tampilkan Semua Agenda Tanggal Ini</a>
                                </div>
                            <?php else: ?>
                                <?php foreach ($agendas as $ag): ?>
                                    <?php
                                        $jamM = substr((string) ($ag["jam_mulai"] ?? "08:00:00"), 0, 5);
                                        $jamS = substr((string) ($ag["jam_selesai"] ?? "10:00:00"), 0, 5);
                                        $stVal = strtolower((string) ($ag["status"] ?? "pending"));
                                        $iconClass = ($stVal === "pending" || $stVal === "menunggu") ? "fa-regular fa-circle" : "fa-regular fa-square";
                                    ?>
                                    <div class="agenda-card">
                                        <div class="agenda-thumb">
                                            <i class="<?= $iconClass ?>"></i>
                                        </div>
                                        <div class="agenda-info">
                                            <h4 class="agenda-title"><?= htmlspecialchars((string) ($ag["keperluan"] ?? "Kegiatan Lab"), ENT_QUOTES, "UTF-8") ?></h4>
                                            <div class="agenda-location">
                                                <i class="fa-solid fa-diamond"></i>
                                                <span><?= htmlspecialchars((string) ($ag["nama_lab"] ?? "Laboratorium Saintek"), ENT_QUOTES, "UTF-8") ?></span>
                                            </div>
                                            <div class="agenda-meta">
                                                <span><i class="fa-regular fa-circle"></i> <?= htmlspecialchars($jamM . " - " . $jamS . " WIB", ENT_QUOTES, "UTF-8") ?></span>
                                                <span><i class="fa-regular fa-circle"></i> <?= htmlspecialchars((string) ($ag["peminjam"] ?? "Civitas Akademika"), ENT_QUOTES, "UTF-8") ?></span>
                                            </div>
                                        </div>
                                        <div class="agenda-status">
                                            <?= renderAgendaBadge((string) ($ag["status"] ?? "pending")) ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- BOTTOM QUICK FILTER CARDS GRID -->
                <div class="quick-filter-grid">
                    <?php foreach ($quickFilters as $qf): ?>
                        <?php
                            $isQfActive = (strcasecmp($quickFilter, $qf) === 0);
                            $nextQf = $isQfActive ? "" : $qf;
                            $qfUrl = "jadwal.php?tgl=" . urlencode($selectedDate) . "&q=" . urlencode($searchLab) . ($nextQf !== "" ? "&filter=" . urlencode($nextQf) : "");
                        ?>
                        <a href="<?= htmlspecialchars($qfUrl, ENT_QUOTES, "UTF-8") ?>" class="filter-card <?= $isQfActive ? "active" : "" ?>">
                            <i class="fa-regular fa-square"></i>
                            <span><?= htmlspecialchars($qf, ENT_QUOTES, "UTF-8") ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">
                    Sistem Informasi Manajemen Laboratorium © 2026 Fakultas Sains dan Teknologi UIN SAIZU
                </div>
                <div class="footer-right">
                    <a href="lab_list.php">Panduan</a>
                    <a href="status_booking.php">Bantuan</a>
                    <a href="kondisi_lab.php">Kontak</a>
                </div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>