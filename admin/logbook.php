<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

function logbookTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function logbookColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    if (logbookTableExists($conn, $table)) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

$entries = [];
$labOptions = [];
$uniqueUsers = [];
$labActivityCounts = [];

if (isset($conn) && $conn instanceof mysqli) {
    $lCols = logbookColsSet($conn, "labs");
    if (!empty($lCols)) {
        $rLabs = $conn->query("SELECT * FROM labs ORDER BY id ASC");
        if ($rLabs) {
            while ($lr = $rLabs->fetch_assoc()) {
                $lname = (string) ($lr["nama_lab"] ?? $lr["nama"] ?? "");
                if ($lname !== "" && !in_array($lname, $labOptions, true)) {
                    $labOptions[] = $lname;
                }
            }
        }
    }

    if (logbookTableExists($conn, "activity_logs")) {
        $uCols = logbookColsSet($conn, "users");
        $hasUid = logbookColsSet($conn, "activity_logs")["user_id"] ?? false;
        $joinU = ($hasUid && !empty($uCols)) ? "LEFT JOIN users u ON al.user_id = u.id" : "";
        $nimExpr = (isset($uCols["nim"]) || isset($uCols["nim_nip"]))
            ? "COALESCE(" . (isset($uCols["nim"]) ? "u.nim" : "NULL") . ", " . (isset($uCols["nim_nip"]) ? "u.nim_nip" : "NULL") . ", '-')"
            : "'-'";
        $roleExpr = isset($uCols["role"]) ? "COALESCE(u.role, 'admin')" : "'admin'";

        $sqlLogs = "
            SELECT
                al.id,
                al.user_id,
                al.actor_name,
                al.aktivitas,
                al.created_at,
                {$nimExpr} AS nim_nip,
                {$roleExpr} AS user_role
            FROM activity_logs al
            {$joinU}
            ORDER BY al.id DESC
            LIMIT 300
        ";
        $rLogs = $conn->query($sqlLogs);
        if ($rLogs) {
            while ($row = $rLogs->fetch_assoc()) {
                $idNum = (int) ($row["id"] ?? 0);
                $code = "LOG-" . str_pad((string) $idNum, 4, "0", STR_PAD_LEFT);
                $createdRaw = (string) ($row["created_at"] ?? date("Y-m-d H:i:s"));
                $ts = strtotime($createdRaw) ?: time();
                $tglFmt = date("d M Y", $ts);
                $jamFmt = date("H:i", $ts);
                $actor = (string) ($row["actor_name"] ?? "Admin");
                $nim = (string) ($row["nim_nip"] ?? "-");
                $aktivitas = (string) ($row["aktivitas"] ?? "-");
                $roleLower = strtolower((string) ($row["user_role"] ?? "admin"));
                $isAdminNote = in_array($roleLower, ["admin", "administrator"], true) || stripos($actor, "admin") !== false;

                $matchedLab = "-";
                foreach ($labOptions as $lo) {
                    if ($lo !== "" && stripos($aktivitas, $lo) !== false) {
                        $matchedLab = $lo;
                        break;
                    }
                }
                if ($matchedLab === "-" && preg_match("/\b(Lab(?:oratorium)?\s+[A-Za-z0-9\s]+)/i", $aktivitas, $mLab)) {
                    $matchedLab = trim($mLab[1]);
                }

                $entries[] = [
                    "id" => $idNum,
                    "code" => $code,
                    "tanggal" => $tglFmt,
                    "jam" => $jamFmt,
                    "pengguna" => $actor,
                    "nim_nip" => $nim,
                    "lab" => $matchedLab,
                    "kegiatan" => $aktivitas,
                    "is_admin" => $isAdminNote,
                    "status_label" => $isAdminNote ? "Admin" : "User",
                ];

                $uniqueUsers[strtolower($actor . "|" . $nim)] = true;
                if ($matchedLab !== "-") {
                    $labActivityCounts[$matchedLab] = ($labActivityCounts[$matchedLab] ?? 0) + 1;
                }
            }
        }
    }

    $bCols = logbookColsSet($conn, "bookings");
    if (!empty($bCols)) {
        $uCols = logbookColsSet($conn, "users");
        $lCols = logbookColsSet($conn, "labs");
        $joinU = (isset($bCols["user_id"]) && !empty($uCols)) ? "LEFT JOIN users u ON b.user_id = u.id" : "";
        $joinL = (isset($bCols["lab_id"]) && !empty($lCols)) ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";

        $pemohonExpr = isset($bCols["nama_peminjam"])
            ? "COALESCE(NULLIF(b.nama_peminjam, ''), u.nama, 'Civitas Akademika')"
            : (isset($uCols["nama"]) ? "COALESCE(u.nama, 'Civitas Akademika')" : "'Civitas Akademika'");
        $nimExpr = isset($bCols["nim_nip"])
            ? "COALESCE(NULLIF(b.nim_nip, ''), u.nim, '-')"
            : (isset($uCols["nim"]) ? "COALESCE(u.nim, '-')" : "'-'");
        $labExpr = isset($lCols["nama_lab"]) ? "COALESCE(l.nama_lab, 'Laboratorium')" : "'Laboratorium'";
        $kegExpr = isset($bCols["keperluan"])
            ? "COALESCE(NULLIF(b.keperluan, ''), 'Peminjaman Lab')"
            : (isset($bCols["kegiatan"]) ? "COALESCE(NULLIF(b.kegiatan, ''), 'Peminjaman Lab')" : "'Peminjaman Lab'");
        $tglExpr = isset($bCols["tanggal_booking"]) ? "b.tanggal_booking" : (isset($bCols["tanggal_mulai"]) ? "b.tanggal_mulai" : "CURDATE()");
        $jmExpr = isset($bCols["jam_mulai"]) ? "b.jam_mulai" : "'08:00:00'";
        $jsExpr = isset($bCols["jam_selesai"]) ? "b.jam_selesai" : "'10:00:00'";
        $kodeExpr = isset($bCols["kode_booking"]) ? "COALESCE(NULLIF(b.kode_booking, ''), CONCAT('BKG-', b.id))" : "CONCAT('BKG-', b.id)";

        $sqlB = "
            SELECT
                b.id,
                {$kodeExpr} AS kode_ref,
                {$pemohonExpr} AS pemohon,
                {$nimExpr} AS nim_nip,
                {$labExpr} AS nama_lab,
                {$kegExpr} AS kegiatan,
                {$tglExpr} AS tgl_pakai,
                {$jmExpr} AS jam_mulai,
                {$jsExpr} AS jam_selesai
            FROM bookings b
            {$joinU}
            {$joinL}
            ORDER BY b.id DESC
            LIMIT 100
        ";
        $rB = $conn->query($sqlB);
        if ($rB) {
            while ($br = $rB->fetch_assoc()) {
                $bId = (int) ($br["id"] ?? 0);
                $bKode = (string) ($br["kode_ref"] ?? "BKG-" . $bId);
                $bTgl = !empty($br["tgl_pakai"]) ? date("d M Y", strtotime((string) $br["tgl_pakai"])) : "-";
                $bJam = substr((string) ($br["jam_mulai"] ?? "08:00:00"), 0, 5) . " - " . substr((string) ($br["jam_selesai"] ?? "10:00:00"), 0, 5);
                $bUser = (string) ($br["pemohon"] ?? "Civitas Akademika");
                $bNim = (string) ($br["nim_nip"] ?? "-");
                $bLab = (string) ($br["nama_lab"] ?? "Laboratorium");
                $bKeg = (string) ($br["kegiatan"] ?? "Peminjaman Lab");

                $entries[] = [
                    "id" => $bId,
                    "code" => $bKode,
                    "tanggal" => $bTgl,
                    "jam" => $bJam,
                    "pengguna" => $bUser,
                    "nim_nip" => $bNim,
                    "lab" => $bLab,
                    "kegiatan" => $bKeg,
                    "is_admin" => false,
                    "status_label" => "User",
                ];

                $uniqueUsers[strtolower($bUser . "|" . $bNim)] = true;
                if ($bLab !== "-") {
                    $labActivityCounts[$bLab] = ($labActivityCounts[$bLab] ?? 0) + 1;
                    if (!in_array($bLab, $labOptions, true)) {
                        $labOptions[] = $bLab;
                    }
                }
            }
        }
    }
}

$searchQ = trim($_GET["q"] ?? "");
$labFilter = trim($_GET["lab"] ?? "");
$statusFilter = strtolower(trim($_GET["status"] ?? ""));
if (!in_array($statusFilter, ["", "user", "admin"], true)) {
    $statusFilter = "";
}
$pageNum = max(1, (int) ($_GET["page"] ?? 1));
$perPage = 10;

$filteredEntries = array_values(array_filter($entries, function (array $item) use ($searchQ, $labFilter, $statusFilter): bool {
    if ($labFilter !== "" && strcasecmp((string) $item["lab"], $labFilter) !== 0) {
        return false;
    }
    if ($statusFilter !== "") {
        $isAdm = (bool) $item["is_admin"];
        if ($statusFilter === "admin" && !$isAdm) {
            return false;
        }
        if ($statusFilter === "user" && $isAdm) {
            return false;
        }
    }
    if ($searchQ !== "") {
        $haystack = ($item["code"] ?? "") . " " . ($item["pengguna"] ?? "") . " " . ($item["nim_nip"] ?? "") . " " . ($item["kegiatan"] ?? "") . " " . ($item["lab"] ?? "");
        if (stripos($haystack, $searchQ) === false) {
            return false;
        }
    }
    return true;
}));

$totalFiltered = count($filteredEntries);
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));
if ($pageNum > $totalPages) {
    $pageNum = $totalPages;
}
$offset = ($pageNum - 1) * $perPage;
$pagedEntries = array_slice($filteredEntries, $offset, $perPage);

$totalAktivitasStat = count($entries);
$topLabName = "-";
$topLabCount = 0;
if (!empty($labActivityCounts)) {
    arsort($labActivityCounts);
    $topLabName = (string) array_key_first($labActivityCounts);
    $topLabCount = (int) current($labActivityCounts);
} elseif (!empty($labOptions)) {
    $topLabName = $labOptions[0];
}
$penggunaAktifStat = count($uniqueUsers);

$active_menu = "logbook";
$breadcrumb_parent = [
    "Dashboard" => "dashboard.php",
    "Lab Saya" => "#",
];
$breadcrumb_current = "Logbook Admin";
$search_action = "logbook.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Logbook Aktivitas Lab - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook.css">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Logbook Aktivitas Lab</h2>
                        <p>Pantau dan kelola seluruh rekaman aktivitas penggunaan laboratorium di lingkungan Fakultas Sains dan Teknologi UIN SAIZU.</p>
                    </div>
                    <div class="top-actions-group">
                        <a href="logbook_input.php" class="btn-secondary-action">
                            <i class="fa-solid fa-plus"></i> Input Laporan
                        </a>
                        <a href="logbook_ekspor.php" class="btn-secondary-action">
                            <i class="fa-solid fa-arrow-down"></i> Ekspor Laporan
                        </a>
                    </div>
                </div>

                <!-- 4 STAT CARDS GRID -->
                <div class="logbook-stats-grid">
                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-icon-square icon-yellow">+</div>
                            <span class="stat-top-info">Tercatat sistem</span>
                        </div>
                        <span class="stat-label">TOTAL AKTIVITAS</span>
                        <h3 class="stat-value"><?= number_format($totalAktivitasStat, 0, ",", ".") ?></h3>
                    </div>

                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-icon-square icon-orange">
                                <i class="fa-regular fa-square"></i>
                            </div>
                            <span class="stat-top-info"><?= number_format($topLabCount, 0, ",", ".") ?> Aktivitas</span>
                        </div>
                        <span class="stat-label">LAB PALING AKTIF</span>
                        <h3 class="stat-value"><?= htmlspecialchars($topLabName, ENT_QUOTES, "UTF-8") ?></h3>
                    </div>

                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-icon-square icon-orange">
                                <i class="fa-regular fa-circle"></i>
                            </div>
                            <span class="stat-top-info">Dosen, Mahasiswa &amp; Admin</span>
                        </div>
                        <span class="stat-label">PENGGUNA AKTIF</span>
                        <h3 class="stat-value"><?= number_format($penggunaAktifStat, 0, ",", ".") ?></h3>
                    </div>

                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-icon-square icon-orange">
                                <i class="fa-regular fa-circle"></i>
                            </div>
                            <span class="stat-top-info">Senin &ndash; Sabtu</span>
                        </div>
                        <span class="stat-label">JAM OPERASIONAL</span>
                        <h3 class="stat-value">08:00 &ndash; 21:00</h3>
                    </div>
                </div>

                <!-- MAIN LOGBOOK CONTAINER CARD -->
                <div class="logbook-main-card">
                    <form method="GET" action="logbook.php" class="logbook-card-header" id="logbookFilterForm">
                        <div class="header-left">
                            <h3>Daftar Riwayat Aktivitas</h3>
                            <p>Menampilkan logbook terbaru untuk seluruh laboratorium.</p>
                        </div>
                        <div class="header-filters">
                            <div class="filter-search-input">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, "UTF-8") ?>" placeholder="Cari pengguna, NIM, atau kegiatan...">
                            </div>
                            <select name="lab" class="filter-select" onchange="this.form.submit()">
                                <option value="">Semua Lab</option>
                                <?php foreach ($labOptions as $lo): ?>
                                    <option value="<?= htmlspecialchars($lo, ENT_QUOTES, "UTF-8") ?>" <?= strcasecmp($labFilter, $lo) === 0 ? "selected" : "" ?>>
                                        <?= htmlspecialchars($lo, ENT_QUOTES, "UTF-8") ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="status" class="filter-select" onchange="this.form.submit()">
                                <option value="" <?= $statusFilter === "" ? "selected" : "" ?>>Status Catatan</option>
                                <option value="user" <?= $statusFilter === "user" ? "selected" : "" ?>>User</option>
                                <option value="admin" <?= $statusFilter === "admin" ? "selected" : "" ?>>Admin</option>
                            </select>
                            <button type="submit" class="btn-logbook-apply">Terapkan</button>
                            <?php if ($searchQ !== "" || $labFilter !== "" || $statusFilter !== ""): ?>
                                <a href="logbook.php" class="btn-logbook-reset">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="logbook-table">
                            <thead>
                                <tr>
                                    <th>ID LOG</th>
                                    <th>WAKTU &amp; TANGGAL</th>
                                    <th>PENGGUNA</th>
                                    <th>LABORATORIUM</th>
                                    <th>KEGIATAN</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($pagedEntries)): ?>
                                    <?php foreach ($pagedEntries as $ent): ?>
                                        <?php
                                        $detailHref = "logbook_detail.php?id=" . urlencode((string) ($ent["code"] ?: $ent["id"]));
                                        $isAdm = (bool) $ent["is_admin"];
                                        ?>
                                        <tr>
                                            <td class="log-id"><?= htmlspecialchars((string) $ent["code"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td>
                                                <div class="time-cell">
                                                    <span><i class="fa-regular fa-calendar"></i> <?= htmlspecialchars((string) $ent["tanggal"], ENT_QUOTES, "UTF-8") ?></span>
                                                    <span><i class="fa-regular fa-clock"></i> <?= htmlspecialchars((string) $ent["jam"], ENT_QUOTES, "UTF-8") ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="user-cell">
                                                    <strong><?= htmlspecialchars((string) $ent["pengguna"], ENT_QUOTES, "UTF-8") ?></strong>
                                                    <span><?= htmlspecialchars((string) $ent["nim_nip"], ENT_QUOTES, "UTF-8") ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ((string) $ent["lab"] !== "-"): ?>
                                                    <span class="lab-pill-tag"><?= htmlspecialchars((string) $ent["lab"], ENT_QUOTES, "UTF-8") ?></span>
                                                <?php else: ?>
                                                    <span class="empty-dash">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="activity-text"><?= htmlspecialchars((string) $ent["kegiatan"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td>
                                                <?php if ($isAdm): ?>
                                                    <span class="badge-status status-admin">Admin</span>
                                                <?php else: ?>
                                                    <span class="badge-status status-user"><i class="fa-solid fa-check"></i> User</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><a href="<?= htmlspecialchars($detailHref, ENT_QUOTES, "UTF-8") ?>" class="btn-detail-link">Detail</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" style="text-align:center; padding:24px; color:var(--text-muted);">
                                            Belum ada entri logbook yang sesuai dengan filter.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="logbook-card-footer">
                        <?php
                        $fromEntry = $totalFiltered > 0 ? ($offset + 1) : 0;
                        $toEntry = min($totalFiltered, $offset + count($pagedEntries));
                        $baseQuery = http_build_query(array_filter([
                            "q" => $searchQ,
                            "lab" => $labFilter,
                            "status" => $statusFilter,
                        ], fn($v) => $v !== ""));
                        $sepQ = $baseQuery !== "" ? $baseQuery . "&" : "";
                        ?>
                        <span class="footer-entries-info">
                            Menampilkan <?= $fromEntry ?> &ndash; <?= $toEntry ?> dari <?= number_format($totalFiltered, 0, ",", ".") ?> entri
                        </span>
                        <div class="pagination-buttons">
                            <?php if ($pageNum > 1): ?>
                                <a href="logbook.php?<?= $sepQ ?>page=<?= $pageNum - 1 ?>" class="page-btn nav-btn" title="Sebelumnya">&lsaquo;</a>
                            <?php else: ?>
                                <span class="page-btn nav-btn" aria-disabled="true">&lsaquo;</span>
                            <?php endif; ?>

                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <a href="logbook.php?<?= $sepQ ?>page=<?= $p ?>" class="page-btn <?= $p === $pageNum ? "active" : "" ?>"><?= $p ?></a>
                            <?php endfor; ?>

                            <?php if ($pageNum < $totalPages): ?>
                                <a href="logbook.php?<?= $sepQ ?>page=<?= $pageNum + 1 ?>" class="page-btn nav-btn" title="Berikutnya">&rsaquo;</a>
                            <?php else: ?>
                                <span class="page-btn nav-btn" aria-disabled="true">&rsaquo;</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- BOTTOM INFORMATION GRID (2 COLUMNS) -->
                <div class="logbook-bottom-grid">
                    <div class="info-card">
                        <div class="info-card-header">
                            <i class="fa-solid fa-asterisk icon-asterisk"></i>
                            <h4>Prinsip Integritas Data</h4>
                        </div>
                        <p class="info-card-desc">
                            &ldquo;Seluruh log aktivitas laboratorium dicatat secara otomatis oleh sistem melalui proses check-in/check-out dan pencatatan admin. Admin bertanggung jawab untuk memverifikasi ketepatan data dan memastikan penggunaan fasilitas sesuai dengan standar operasional prosedur (SOP) yang berlaku di Fakultas Sains dan Teknologi UIN SAIZU.&rdquo;
                        </p>
                    </div>

                    <div class="info-card">
                        <div class="info-card-header">
                            <i class="fa-solid fa-circle-exclamation icon-alert"></i>
                            <h4>Pusat Bantuan Admin</h4>
                        </div>
                        <p class="info-card-desc">
                            Butuh bantuan teknis terkait data logbook? Input laporan manual baru atau ekspor rekap aktivitas laboratorium.
                        </p>
                        <div class="info-card-links">
                            <a href="logbook_input.php" class="link-yellow">Input Laporan Baru</a>
                            <a href="logbook_ekspor.php" class="link-yellow">Ekspor Laporan</a>
                        </div>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">
                    &copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu
                </div>
                <div class="footer-right">
                    <a href="dashboard.php">Panduan Administrator</a>
                    <a href="logbook.php">Kebijakan Privasi</a>
                </div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>