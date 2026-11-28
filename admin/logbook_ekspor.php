<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function eksportTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function eksportColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    if (eksportTableExists($conn, $table)) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

function eksportLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            actor_name VARCHAR(120) NOT NULL,
            aktivitas TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $uParam = $actorId > 0 ? $actorId : null;
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, actor_name, aktivitas) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("iss", $uParam, $actorName, $aktivitas);
        $stmt->execute();
        $stmt->close();
    }
}

function buildUserReportRows(mysqli $conn): array
{
    $rows = [];
    $bCols = eksportColsSet($conn, "bookings");
    if (!empty($bCols)) {
        $uCols = eksportColsSet($conn, "users");
        $lCols = eksportColsSet($conn, "labs");
        $joinU = (isset($bCols["user_id"]) && !empty($uCols)) ? "LEFT JOIN users u ON b.user_id = u.id" : "";
        $joinL = (isset($bCols["lab_id"]) && !empty($lCols)) ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";

        $kodeExpr = isset($bCols["kode_booking"]) ? "COALESCE(NULLIF(b.kode_booking, ''), CONCAT('BKG-', b.id))" : "CONCAT('BKG-', b.id)";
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
        $stExpr = isset($bCols["status"]) ? "COALESCE(b.status, 'pending')" : "'pending'";

        $sql = "
            SELECT
                {$kodeExpr} AS kode,
                {$tglExpr} AS tanggal,
                {$jmExpr} AS jam_mulai,
                {$jsExpr} AS jam_selesai,
                {$pemohonExpr} AS pengguna,
                {$nimExpr} AS nim_nip,
                {$labExpr} AS lab,
                {$kegExpr} AS kegiatan,
                {$stExpr} AS status_booking
            FROM bookings b
            {$joinU}
            {$joinL}
            ORDER BY b.id DESC
            LIMIT 500
        ";
        $res = $conn->query($sql);
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $jamRange = substr((string) ($r["jam_mulai"] ?? "08:00:00"), 0, 5) . " - " . substr((string) ($r["jam_selesai"] ?? "10:00:00"), 0, 5);
                $rows[] = [
                    "kode" => (string) ($r["kode"] ?? "-"),
                    "tanggal" => (string) ($r["tanggal"] ?? "-"),
                    "jam" => $jamRange,
                    "pengguna" => (string) ($r["pengguna"] ?? "-"),
                    "nim_nip" => (string) ($r["nim_nip"] ?? "-"),
                    "lab" => (string) ($r["lab"] ?? "-"),
                    "kegiatan" => (string) ($r["kegiatan"] ?? "-"),
                    "status" => strtoupper((string) ($r["status_booking"] ?? "PENDING")),
                ];
            }
        }
    }
    return $rows;
}

function buildAdminReportRows(mysqli $conn): array
{
    $rows = buildUserReportRows($conn);
    foreach ($rows as &$r) {
        $r["tipe"] = "USER";
        $r["catatan"] = "-";
    }
    unset($r);

    if (eksportTableExists($conn, "activity_logs")) {
        $res = $conn->query("SELECT id, actor_name, aktivitas, created_at FROM activity_logs ORDER BY id DESC LIMIT 500");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $idNum = (int) ($r["id"] ?? 0);
                $createdRaw = (string) ($r["created_at"] ?? date("Y-m-d H:i:s"));
                $ts = strtotime($createdRaw) ?: time();
                $rows[] = [
                    "kode" => "LOG-" . str_pad((string) $idNum, 4, "0", STR_PAD_LEFT),
                    "tanggal" => date("Y-m-d", $ts),
                    "jam" => date("H:i", $ts),
                    "pengguna" => (string) ($r["actor_name"] ?? "Admin"),
                    "nim_nip" => "-",
                    "lab" => "Semua Lab",
                    "kegiatan" => (string) ($r["aktivitas"] ?? "-"),
                    "status" => "TERCATAT",
                    "tipe" => "ADMIN",
                    "catatan" => "Log sistem/admin",
                ];
            }
        }
    }

    if (eksportTableExists($conn, "logbook_notes")) {
        $resN = $conn->query("SELECT id, ref_code, kategori, catatan, visibilitas, admin_name, created_at FROM logbook_notes ORDER BY id DESC LIMIT 300");
        if ($resN) {
            while ($nr = $resN->fetch_assoc()) {
                $tsN = strtotime((string) ($nr["created_at"] ?? date("Y-m-d H:i:s"))) ?: time();
                $rows[] = [
                    "kode" => "CAT-" . (int) ($nr["id"] ?? 0),
                    "tanggal" => date("Y-m-d", $tsN),
                    "jam" => date("H:i", $tsN),
                    "pengguna" => (string) ($nr["admin_name"] ?? "Admin"),
                    "nim_nip" => (string) ($nr["ref_code"] ?? "-"),
                    "lab" => "Catatan Admin",
                    "kegiatan" => "[" . ($nr["kategori"] ?? "Catatan") . "] " . ($nr["catatan"] ?? ""),
                    "status" => strtoupper((string) ($nr["visibilitas"] ?? "hanya_admin")),
                    "tipe" => "ADMIN",
                    "catatan" => (string) ($nr["catatan"] ?? ""),
                ];
            }
        }
    }

    return $rows;
}

if (isset($conn) && $conn instanceof mysqli) {
    $uCols = eksportColsSet($conn, "users");
    if ($adminId > 0 && !empty($uCols)) {
        $stA = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if ($stA) {
            $stA->bind_param("i", $adminId);
            $stA->execute();
            $rA = $stA->get_result()->fetch_assoc();
            $stA->close();
            if ($rA) {
                $adminName = (string) ($rA["nama"] ?? $rA["nama_lengkap"] ?? $rA["name"] ?? $adminName);
            }
        }
    }

    $dlType = strtolower(trim($_GET["download"] ?? ""));
    $dlFormat = strtolower(trim($_GET["format"] ?? "excel"));

    if (in_array($dlType, ["user", "admin"], true) && $dlFormat === "excel") {
        $filename = "laporan_" . $dlType . "_" . date("Ymd_His") . ".csv";
        eksportLogActivity($conn, $adminId, $adminName, "Mengunduh laporan {$dlType} format Excel/CSV ({$filename})");

        header("Content-Type: text/csv; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
        header("Pragma: no-cache");
        header("Expires: 0");

        $out = fopen("php://output", "w");
        fwrite($out, "\xEF\xBB\xBF");

        if ($dlType === "user") {
            fputcsv($out, ["Kode", "Tanggal", "Jam", "Pengguna", "NIM/NIP", "Laboratorium", "Kegiatan", "Status"]);
            foreach (buildUserReportRows($conn) as $row) {
                fputcsv($out, [
                    $row["kode"],
                    $row["tanggal"],
                    $row["jam"],
                    $row["pengguna"],
                    $row["nim_nip"],
                    $row["lab"],
                    $row["kegiatan"],
                    $row["status"],
                ]);
            }
        } else {
            fputcsv($out, ["Kode", "Tanggal", "Jam", "Pengguna/Aktor", "Referensi/NIM", "Laboratorium", "Aktivitas/Kegiatan", "Tipe", "Status"]);
            foreach (buildAdminReportRows($conn) as $row) {
                fputcsv($out, [
                    $row["kode"],
                    $row["tanggal"],
                    $row["jam"],
                    $row["pengguna"],
                    $row["nim_nip"],
                    $row["lab"],
                    $row["kegiatan"],
                    $row["tipe"] ?? "ADMIN",
                    $row["status"],
                ]);
            }
        }
        fclose($out);
        exit;
    }

    if (in_array($dlType, ["user", "admin"], true) && $dlFormat === "pdf") {
        $filename = "laporan_" . $dlType . "_" . date("Ymd_His") . ".pdf";
        eksportLogActivity($conn, $adminId, $adminName, "Menyiapkan laporan cetak/PDF {$dlType} ({$filename})");

        $printRows = $dlType === "user" ? buildUserReportRows($conn) : buildAdminReportRows($conn);
        $reportTitle = $dlType === "user" ? "Laporan Aktivitas & Peminjaman User" : "Laporan Logbook & Audit Admin";
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <title><?= htmlspecialchars($reportTitle, ENT_QUOTES, "UTF-8") ?> - SIMLAB SAINTEK</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 28px; color: #111827; font-size: 12px; }
                h1 { font-size: 18px; margin: 0 0 4px; }
                .meta { color: #6b7280; font-size: 11px; margin-bottom: 18px; }
                table { width: 100%; border-collapse: collapse; }
                th, td { border: 1px solid #d1d5db; padding: 8px 10px; text-align: left; vertical-align: top; }
                th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; }
                .no-print { margin-bottom: 16px; }
                @media print { .no-print { display: none; } }
            </style>
        </head>
        <body>
            <div class="no-print">
                <button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
                <a href="logbook_ekspor.php">Kembali ke Halaman Ekspor</a>
            </div>
            <h1><?= htmlspecialchars($reportTitle, ENT_QUOTES, "UTF-8") ?></h1>
            <div class="meta">SIMLAB SAINTEK UIN SAIZU &bull; Dicetak oleh <?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?> &bull; <?= date("d M Y H:i") ?> WIB</div>
            <table>
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Tanggal &amp; Jam</th>
                        <th>Pengguna / Aktor</th>
                        <th>Lab</th>
                        <th>Kegiatan / Catatan</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($printRows)): ?>
                        <?php foreach ($printRows as $pr): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) $pr["kode"], ENT_QUOTES, "UTF-8") ?></td>
                                <td><?= htmlspecialchars((string) $pr["tanggal"] . " " . (string) $pr["jam"], ENT_QUOTES, "UTF-8") ?></td>
                                <td><?= htmlspecialchars((string) $pr["pengguna"], ENT_QUOTES, "UTF-8") ?></td>
                                <td><?= htmlspecialchars((string) $pr["lab"], ENT_QUOTES, "UTF-8") ?></td>
                                <td><?= htmlspecialchars((string) $pr["kegiatan"], ENT_QUOTES, "UTF-8") ?></td>
                                <td><?= htmlspecialchars((string) $pr["status"], ENT_QUOTES, "UTF-8") ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6">Belum ada data untuk diekspor.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
        </body>
        </html>
        <?php
        exit;
    }
}

$totalEntriExport = 0;
$lastExportInfo = "Belum ada riwayat ekspor tercatat pada sesi/database.";

if (isset($conn) && $conn instanceof mysqli) {
    $totalEntriExport = count(buildAdminReportRows($conn));
    if (eksportTableExists($conn, "activity_logs")) {
        $stLast = $conn->query("SELECT actor_name, aktivitas, created_at FROM activity_logs WHERE aktivitas LIKE '%laporan%' OR aktivitas LIKE '%ekspor%' OR aktivitas LIKE '%unduh%' ORDER BY id DESC LIMIT 1");
        if ($stLast && ($lastRow = $stLast->fetch_assoc())) {
            $tsL = strtotime((string) ($lastRow["created_at"] ?? "")) ?: time();
            $lastExportInfo = "Ekspor terakhir: " . date("d M Y, H.i", $tsL) . " oleh " . ($lastRow["actor_name"] ?? "Admin") . " · " . ($lastRow["aktivitas"] ?? "");
        }
    }
}

$active_menu = "logbook";
$breadcrumb_parent = [
    "Dashboard Admin" => "dashboard.php",
    "Logbook Admin" => "logbook.php",
];
$breadcrumb_current = "Ekspor";
$search_action = "logbook.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ekspor Laporan - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook-ekspor.css">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Ekspor Laporan</h2>
                        <p>Pilih jenis laporan yang ingin diunduh.</p>
                    </div>
                    <a href="logbook.php" class="btn-cancel-top">Batal</a>
                </div>

                <!-- 2 COLUMNS EXPORT CARDS GRID -->
                <div class="export-cards-grid">
                    <!-- CARD 1: LAPORAN UNTUK USER -->
                    <div class="export-card" data-export-type="user" data-format="excel">
                        <div class="card-avatar-badge badge-blue">U</div>
                        <h3 class="export-title">Laporan untuk User</h3>
                        <p class="export-desc">Ringkasan aktivitas dan status peminjaman milik satu pengguna.</p>

                        <ul class="export-feature-list">
                            <li><span class="bullet-dot"></span> Riwayat booking &amp; e-ticket</li>
                            <li><span class="bullet-dot"></span> Tanpa catatan internal admin</li>
                            <li><span class="bullet-dot"></span> Cocok untuk lampiran pengajuan</li>
                        </ul>

                        <div class="format-chips-group">
                            <button type="button" class="format-chip" data-format="pdf">PDF</button>
                            <button type="button" class="format-chip active" data-format="excel">Excel</button>
                        </div>

                        <button type="button" class="btn-export-outline btn-trigger-export" data-type="user">Unduh Laporan User</button>
                    </div>

                    <!-- CARD 2: LAPORAN UNTUK ADMIN -->
                    <div class="export-card" data-export-type="admin" data-format="excel">
                        <div class="card-avatar-badge badge-yellow">A</div>
                        <h3 class="export-title">Laporan untuk Admin</h3>
                        <p class="export-desc">Logbook lengkap seluruh laboratorium beserta catatan internal admin.</p>

                        <ul class="export-feature-list">
                            <li><span class="bullet-dot"></span> Semua catatan admin &amp; tindak lanjut</li>
                            <li><span class="bullet-dot"></span> Rekap jam operasional dan utilisasi</li>
                            <li><span class="bullet-dot"></span> Cocok untuk audit internal</li>
                        </ul>

                        <div class="format-chips-group">
                            <button type="button" class="format-chip" data-format="pdf">PDF</button>
                            <button type="button" class="format-chip active" data-format="excel">Excel</button>
                        </div>

                        <button type="button" class="btn-export-yellow btn-trigger-export" data-type="admin">Unduh Laporan Admin</button>
                    </div>
                </div>

                <div class="export-info-banner">
                    <strong>Laporan dibuat langsung dari data terbaru sistem SIMLAB SAINTEK.</strong>
                    <p>Total <?= number_format($totalEntriExport, 0, ",", ".") ?> entri siap diekspor ke format Excel (CSV) atau cetak PDF.</p>
                </div>

                <p class="last-export-note">
                    <?= htmlspecialchars($lastExportInfo, ENT_QUOTES, "UTF-8") ?>
                </p>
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
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.export-card').forEach(function (card) {
                const chips = card.querySelectorAll('.format-chip');
                const btnExport = card.querySelector('.btn-trigger-export');
                const exportType = card.getAttribute('data-export-type') || 'admin';

                chips.forEach(function (chip) {
                    chip.addEventListener('click', function () {
                        chips.forEach(function (c) { c.classList.remove('active'); });
                        chip.classList.add('active');
                        card.setAttribute('data-format', chip.getAttribute('data-format') || 'excel');
                    });
                });

                if (btnExport) {
                    btnExport.addEventListener('click', function () {
                        const fmt = card.getAttribute('data-format') || 'excel';
                        const url = 'logbook_ekspor.php?download=' + encodeURIComponent(exportType) + '&format=' + encodeURIComponent(fmt);
                        if (fmt === 'pdf') {
                            window.open(url, '_blank', 'noopener');
                        } else {
                            window.location.href = url;
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>