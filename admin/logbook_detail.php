<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

function ldTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function ldColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    if (ldTableExists($conn, $table)) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

function ldCoalesceExpr(array $candidates, array $bCols, array $uCols, array $lCols, string $fallback = "'-'"): string
{
    $parts = [];
    foreach ($candidates as $cand) {
        if (preg_match('/^([bul])\.([a-z0-9_]+)$/i', $cand, $m)) {
            $alias = strtolower($m[1]);
            $col = strtolower($m[2]);
            $map = $alias === "b" ? $bCols : ($alias === "u" ? $uCols : $lCols);
            if (isset($map[$col])) {
                $parts[] = "NULLIF({$alias}.`{$col}`, '')";
            }
        } elseif (str_starts_with(trim($cand), "'") && str_ends_with(trim($cand), "'")) {
            $parts[] = $cand;
        }
    }
    $parts[] = $fallback;
    return "COALESCE(" . implode(", ", $parts) . ")";
}

function ldInitials(string $name): string
{
    $clean = trim($name);
    if ($clean === "") {
        return "LB";
    }
    $parts = preg_split('/\s+/', $clean) ?: [];
    $ini = "";
    foreach (array_slice($parts, 0, 2) as $p) {
        $ini .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $ini !== "" ? $ini : "LB";
}

$reqIdRaw = trim($_GET["id"] ?? ($_GET["kode"] ?? ""));
$reqCode = $reqIdRaw !== "" ? $reqIdRaw : "L06-005";
$numericId = 0;
if (preg_match('/^LOG-0*(\d+)$/i', $reqCode, $mLog)) {
    $numericId = (int) $mLog[1];
} elseif (preg_match('/^BKG-.*?(\d+)$/i', $reqCode, $mBkg)) {
    $numericId = (int) $mBkg[1];
} elseif (ctype_digit($reqCode)) {
    $numericId = (int) $reqCode;
}

$activity = [
    "code" => $reqCode,
    "status_label" => "Selesai",
    "pengguna" => "Rina Kartika",
    "nim_role" => "2141101099 · Mahasiswa",
    "lab" => "Lab Bioteknologi",
    "jadwal" => "22 Mei 2024 · 10.00 – 14.00",
    "kegiatan" => "Uji DNA Rekombinan",
    "peserta" => "6 peserta",
    "footer_info" => "Check-in 08.02 · Check-out 11.58 · Diverifikasi Admin Lab",
    "is_admin_log" => false,
];

$notesList = [];

if (isset($conn) && $conn instanceof mysqli) {
    $uCols = ldColsSet($conn, "users");
    $lCols = ldColsSet($conn, "labs");
    $bCols = ldColsSet($conn, "bookings");
    $alCols = ldColsSet($conn, "activity_logs");

    $matchedFromDb = false;

    // 1. Cek di tabel bookings jika kode cocok atau BKG-
    if (!empty($bCols) && (stripos($reqCode, "BKG") === 0 || (!str_starts_with(strtoupper($reqCode), "L06-") && !str_starts_with(strtoupper($reqCode), "LOG-")))) {
        $joinU = (isset($bCols["user_id"]) && !empty($uCols)) ? "LEFT JOIN users u ON b.`user_id` = u.`id`" : "";
        $joinL = (isset($bCols["lab_id"]) && !empty($lCols)) ? "LEFT JOIN labs l ON b.`lab_id` = l.`id`" : "";

        $kodeExpr = isset($bCols["kode_booking"])
            ? "COALESCE(NULLIF(b.`kode_booking`, ''), CONCAT('BKG-', b.`id`))"
            : "CONCAT('BKG-', b.`id`)";
        $pemohonExpr = ldCoalesceExpr(["b.nama_peminjam", "b.peminjam", "b.nama_mitra", "u.nama", "u.nama_lengkap", "u.name"], $bCols, $uCols, $lCols, "'Civitas Akademika'");
        $nimExpr = ldCoalesceExpr(["b.nim_nip", "u.nim", "u.nim_nip"], $bCols, $uCols, $lCols, "'-'");
        $roleExpr = ldCoalesceExpr(["u.role"], $bCols, $uCols, $lCols, "'Pengguna'");
        $labExpr = ldCoalesceExpr(["l.nama_lab", "l.nama", "b.lab_nama"], $bCols, $uCols, $lCols, "'Laboratorium'");
        $kegExpr = ldCoalesceExpr(["b.keperluan", "b.kegiatan", "b.tujuan"], $bCols, $uCols, $lCols, "'Peminjaman Laboratorium'");
        $tglExpr = isset($bCols["tanggal_booking"]) ? "b.`tanggal_booking`" : (isset($bCols["tanggal_mulai"]) ? "b.`tanggal_mulai`" : "CURDATE()");
        $jmExpr = isset($bCols["jam_mulai"]) ? "COALESCE(b.`jam_mulai`, '08:00:00')" : "'08:00:00'";
        $jsExpr = isset($bCols["jam_selesai"]) ? "COALESCE(b.`jam_selesai`, '10:00:00')" : "'10:00:00'";
        $pesertaExpr = isset($bCols["jumlah_peserta"]) ? "COALESCE(b.`jumlah_peserta`, 1)" : (isset($bCols["peserta"]) ? "COALESCE(b.`peserta`, 1)" : "1");
        $stExpr = isset($bCols["status"]) ? "COALESCE(b.`status`, 'selesai')" : "'selesai'";

        $whereB = "";
        if (isset($bCols["kode_booking"]) && stripos($reqCode, "BKG") === 0) {
            $whereB = "WHERE b.`kode_booking` = '" . $conn->real_escape_string($reqCode) . "'";
        } elseif ($numericId > 0 && isset($bCols["id"])) {
            $whereB = "WHERE b.`id` = " . (int) $numericId;
        }

        if ($whereB !== "") {
            try {
                $resB = $conn->query("
                    SELECT {$kodeExpr} AS kode_ref, {$pemohonExpr} AS pengguna, {$nimExpr} AS nim_nip,
                           {$roleExpr} AS role_lbl, {$labExpr} AS lab_nama, {$kegExpr} AS kegiatan,
                           {$tglExpr} AS tgl_pakai, {$jmExpr} AS jam_mulai, {$jsExpr} AS jam_selesai,
                           {$pesertaExpr} AS peserta, {$stExpr} AS st_val
                    FROM bookings b {$joinU} {$joinL} {$whereB} LIMIT 1
                ");
                if ($resB && ($rb = $resB->fetch_assoc())) {
                    $matchedFromDb = true;
                    $tsT = !empty($rb["tgl_pakai"]) ? strtotime((string) $rb["tgl_pakai"]) : time();
                    $j1 = substr((string) ($rb["jam_mulai"] ?? "08:00:00"), 0, 5);
                    $j2 = substr((string) ($rb["jam_selesai"] ?? "10:00:00"), 0, 5);
                    $activity = [
                        "code" => (string) ($rb["kode_ref"] ?? $reqCode),
                        "status_label" => ucfirst(strtolower((string) ($rb["st_val"] ?? "Selesai"))),
                        "pengguna" => (string) ($rb["pengguna"] ?? "-"),
                        "nim_role" => (string) ($rb["nim_nip"] ?? "-") . " · " . ucfirst((string) ($rb["role_lbl"] ?? "Pengguna")),
                        "lab" => (string) ($rb["lab_nama"] ?? "-"),
                        "jadwal" => date("d M Y", $tsT ?: time()) . " · {$j1} – {$j2}",
                        "kegiatan" => (string) ($rb["kegiatan"] ?? "-"),
                        "peserta" => (int) ($rb["peserta"] ?? 1) . " peserta",
                        "footer_info" => "Tercatat pada sistem booking SIMLAB SAINTEK",
                        "is_admin_log" => false,
                    ];
                }
            } catch (mysqli_sql_exception $e) {
                // fallback aman
            }
        }
    }

    // 2. Cek di tabel activity_logs jika cocok atau belum ketemu
    if (!$matchedFromDb && !empty($alCols) && $numericId > 0 && isset($alCols["id"])) {
        $joinU = (isset($alCols["user_id"]) && !empty($uCols)) ? "LEFT JOIN users u ON al.`user_id` = u.`id`" : "";
        $nimExpr = (isset($uCols["nim"]) || isset($uCols["nim_nip"]))
            ? "COALESCE(" . (isset($uCols["nim"]) ? "NULLIF(u.`nim`, '')" : "NULL") . ", " . (isset($uCols["nim_nip"]) ? "NULLIF(u.`nim_nip`, '')" : "NULL") . ", '-')"
            : "'-'";
        $roleExpr = isset($uCols["role"]) ? "COALESCE(NULLIF(u.`role`, ''), 'Admin')" : "'Admin'";

        try {
            $resAl = $conn->query("
                SELECT al.`id`, al.`actor_name`, al.`aktivitas`, al.`created_at`, {$nimExpr} AS nim_nip, {$roleExpr} AS role_lbl
                FROM activity_logs al {$joinU} WHERE al.`id` = " . (int) $numericId . " LIMIT 1
            ");
            if ($resAl && ($ra = $resAl->fetch_assoc())) {
                $matchedFromDb = true;
                $tsL = !empty($ra["created_at"]) ? strtotime((string) $ra["created_at"]) : time();
                $actor = (string) ($ra["actor_name"] ?? "Admin");
                $roleVal = (string) ($ra["role_lbl"] ?? "Admin");
                $isAdm = stripos($roleVal, "admin") !== false || stripos($actor, "admin") !== false;
                $aktStr = (string) ($ra["aktivitas"] ?? "-");

                $labFound = "Laboratorium Saintek";
                if (!empty($lCols)) {
                    $rL = $conn->query("SELECT * FROM labs ORDER BY id ASC LIMIT 50");
                    if ($rL) {
                        while ($lr = $rL->fetch_assoc()) {
                            $ln = (string) ($lr["nama_lab"] ?? $lr["nama"] ?? "");
                            if ($ln !== "" && stripos($aktStr, $ln) !== false) {
                                $labFound = $ln;
                                break;
                            }
                        }
                    }
                }

                $activity = [
                    "code" => "LOG-" . str_pad((string) ($ra["id"] ?? $numericId), 4, "0", STR_PAD_LEFT),
                    "status_label" => "Tercatat",
                    "pengguna" => $actor,
                    "nim_role" => (string) ($ra["nim_nip"] ?? "-") . " · " . ucfirst($roleVal),
                    "lab" => $labFound,
                    "jadwal" => date("d M Y", $tsL ?: time()) . " · " . date("H.i", $tsL ?: time()) . " WIB",
                    "kegiatan" => $aktStr,
                    "peserta" => "1 aktor",
                    "footer_info" => "Tercatat otomatis di logbook sistem · " . date("d M Y, H.i", $tsL ?: time()),
                    "is_admin_log" => $isAdm,
                ];
            }
        } catch (mysqli_sql_exception $e) {
            // fallback aman
        }
    }

    // 3. Ambil catatan terkait di tabel logbook_notes
    if (ldTableExists($conn, "logbook_notes")) {
        try {
            $stN = $conn->prepare("
                SELECT id, ref_code, kategori, catatan, visibilitas, lampiran_path, admin_name, created_at
                FROM logbook_notes
                WHERE ref_code = ?
                ORDER BY id DESC
            ");
            if ($stN) {
                $stN->bind_param("s", $activity["code"]);
                $stN->execute();
                $resN = $stN->get_result();
                while ($nr = $resN->fetch_assoc()) {
                    $tsN = !empty($nr["created_at"]) ? strtotime((string) $nr["created_at"]) : time();
                    $visRaw = (string) ($nr["visibilitas"] ?? "hanya_admin");
                    $isPublicToUser = $visRaw === "dapat_dilihat_user";
                    $authorStr = (string) ($nr["admin_name"] ?? "Admin");
                    $notesList[] = [
                        "author" => $authorStr,
                        "initials" => ldInitials($authorStr),
                        "role_label" => "Admin",
                        "is_admin" => true,
                        "date_fmt" => date("d M Y", $tsN ?: time()) . " · " . date("H.i", $tsN ?: time()),
                        "visibility_label" => $isPublicToUser ? "Terlihat user" : "Hanya admin",
                        "is_public" => $isPublicToUser,
                        "kategori" => (string) ($nr["kategori"] ?? "Catatan"),
                        "body" => (string) ($nr["catatan"] ?? ""),
                        "lampiran" => (string) ($nr["lampiran_path"] ?? ""),
                    ];
                }
                $stN->close();
            }
        } catch (mysqli_sql_exception $e) {
            // abaikan jika struktur belum lengkap
        }
    }
}

if (empty($notesList)) {
    $notesList[] = [
        "author" => $activity["pengguna"],
        "initials" => ldInitials((string) $activity["pengguna"]),
        "role_label" => $activity["is_admin_log"] ? "Admin" : "User",
        "is_admin" => (bool) $activity["is_admin_log"],
        "date_fmt" => "24 Mei 2024 · 12.15",
        "visibility_label" => "Terlihat admin",
        "is_public" => false,
        "kategori" => "Catatan aktivitas",
        "body" => "Aktivitas (" . (string) $activity["kegiatan"] . ") tercatat pada " . (string) $activity["lab"] . " sesuai prosedur operasional laboratorium.",
        "lampiran" => "",
    ];
}

$active_menu = "logbook";
$breadcrumb_parent = [
    "Dashboard Admin" => "dashboard.php",
    "Logbook Admin" => "logbook.php",
];
$breadcrumb_current = "Detail";
$search_action = "logbook.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Catatan Logbook - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook-detail.css">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Detail Catatan Logbook</h2>
                        <p>Catatan untuk aktivitas <?= htmlspecialchars((string) $activity["code"], ENT_QUOTES, "UTF-8") ?>.</p>
                    </div>
                    <div class="top-actions-group">
                        <a href="logbook.php" class="btn-back">Kembali</a>
                        <a href="logbook_input.php?ref=<?= urlencode((string) $activity["code"]) ?>" class="btn-add-note">Tambah Catatan</a>
                    </div>
                </div>

                <!-- CARD 1: INFORMASI AKTIVITAS UTAMA -->
                <div class="activity-summary-card">
                    <div class="card-top-tags">
                        <span class="id-tag-gray"><?= htmlspecialchars((string) $activity["code"], ENT_QUOTES, "UTF-8") ?></span>
                        <span class="status-tag-green"><i class="fa-solid fa-check"></i> <?= htmlspecialchars((string) $activity["status_label"], ENT_QUOTES, "UTF-8") ?></span>
                    </div>

                    <div class="activity-info-grid">
                        <div class="info-col">
                            <span class="info-label">PENGGUNA</span>
                            <strong class="info-title"><?= htmlspecialchars((string) $activity["pengguna"], ENT_QUOTES, "UTF-8") ?></strong>
                            <span class="info-subtext"><?= htmlspecialchars((string) $activity["nim_role"], ENT_QUOTES, "UTF-8") ?></span>
                        </div>
                        <div class="info-col">
                            <span class="info-label">LABORATORIUM</span>
                            <strong class="info-title"><?= htmlspecialchars((string) $activity["lab"], ENT_QUOTES, "UTF-8") ?></strong>
                            <span class="info-subtext"><?= htmlspecialchars((string) $activity["jadwal"], ENT_QUOTES, "UTF-8") ?></span>
                        </div>
                        <div class="info-col">
                            <span class="info-label">KEGIATAN</span>
                            <strong class="info-title"><?= htmlspecialchars((string) $activity["kegiatan"], ENT_QUOTES, "UTF-8") ?></strong>
                            <span class="info-subtext"><?= htmlspecialchars((string) $activity["peserta"], ENT_QUOTES, "UTF-8") ?></span>
                        </div>
                    </div>

                    <div class="card-footer-info">
                        <?= htmlspecialchars((string) $activity["footer_info"], ENT_QUOTES, "UTF-8") ?>
                    </div>
                </div>

                <!-- CARD 2: DAFTAR CATATAN LOGBOOK -->
                <div class="notes-section-card">
                    <div class="section-card-head">
                        <h3>Catatan</h3>
                        <span class="count-badge-gray"><?= count($notesList) ?> catatan</span>
                    </div>

                    <?php foreach ($notesList as $note): ?>
                        <?php
                        $lines = preg_split('/\r\n|\r|\n/', (string) $note["body"]) ?: [(string) $note["body"]];
                        $visClass = ((bool) $note["is_public"]) ? "visibility-tag-green" : "visibility-tag-amber";
                        $roleClass = ((bool) $note["is_admin"]) ? "role-tag-amber" : "role-tag-blue";
                        ?>
                        <div class="note-item-box">
                            <div class="note-item-header">
                                <div class="author-info-group">
                                    <div class="author-avatar"><?= htmlspecialchars((string) $note["initials"], ENT_QUOTES, "UTF-8") ?></div>
                                    <div class="author-text">
                                        <div class="author-name-row">
                                            <strong><?= htmlspecialchars((string) $note["author"], ENT_QUOTES, "UTF-8") ?></strong>
                                            <span class="<?= $roleClass ?>"><?= htmlspecialchars((string) $note["role_label"], ENT_QUOTES, "UTF-8") ?></span>
                                            <span class="category-pill-muted"><?= htmlspecialchars((string) $note["kategori"], ENT_QUOTES, "UTF-8") ?></span>
                                        </div>
                                        <span class="note-date"><?= htmlspecialchars((string) $note["date_fmt"], ENT_QUOTES, "UTF-8") ?></span>
                                    </div>
                                </div>
                                <span class="<?= $visClass ?>"><?= htmlspecialchars((string) $note["visibility_label"], ENT_QUOTES, "UTF-8") ?></span>
                            </div>

                            <div class="note-item-body">
                                <?php foreach ($lines as $ln): ?>
                                    <?php if (trim($ln) !== ""): ?>
                                        <p><?= htmlspecialchars(trim($ln), ENT_QUOTES, "UTF-8") ?></p>
                                    <?php endif; ?>
                                <?php endforeach; ?>

                                <?php if (!empty($note["lampiran"])): ?>
                                    <div class="note-attachment-link">
                                        <i class="fa-solid fa-paperclip"></i>
                                        <a href="../<?= htmlspecialchars((string) $note["lampiran"], ENT_QUOTES, "UTF-8") ?>" target="_blank" rel="noopener">Lihat Lampiran</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <p class="notes-footer-note">
                        Catatan ini terhubung dengan logbook <?= htmlspecialchars((string) $activity["code"], ENT_QUOTES, "UTF-8") ?>.
                    </p>
                </div>

                <!-- CARD 3: NOTICE BANNER HAK AKSES CATATAN -->
                <div class="admin-notice-banner">
                    <strong>Hanya admin yang dapat melihat catatan bertanda &ldquo;Hanya admin&rdquo;.</strong>
                    <p>Catatan &ldquo;Terlihat user&rdquo; tampil pada halaman status peminjaman pengguna.</p>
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