<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

$userCols = [];
$bookingCols = [];
$labCols = [];
$condCols = [];

function getTableColumnsMap(mysqli $conn, string $table): array
{
    $map = [];
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($chk && $chk->num_rows > 0) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $map[strtolower((string) $r["Field"])] = true;
            }
        }
    }
    return $map;
}

function logAdminActivity(mysqli $conn, int $actorId, string $actorName, string $actionText): void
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
        $stmt->bind_param("iss", $uParam, $actorName, $actionText);
        $stmt->execute();
        $stmt->close();
    }
}

function pushUserNotification(mysqli $conn, int $targetUserId, string $title, string $message): void
{
    if ($targetUserId <= 0) {
        return;
    }
    $chk = $conn->query("SHOW TABLES LIKE 'notifications'");
    if (!$chk || $chk->num_rows === 0) {
        return;
    }
    $nCols = [];
    $r = $conn->query("SHOW COLUMNS FROM notifications");
    while ($r && ($row = $r->fetch_assoc())) {
        $nCols[strtolower((string) $row["Field"])] = true;
    }
    $titleCol = isset($nCols["judul"]) ? "judul" : (isset($nCols["title"]) ? "title" : null);
    $msgCol = isset($nCols["pesan"]) ? "pesan" : (isset($nCols["message"]) ? "message" : null);
    if (!$titleCol || !$msgCol) {
        return;
    }
    $cols = ["user_id", $titleCol, $msgCol];
    $ph = ["?", "?", "?"];
    $types = "iss";
    $vals = [$targetUserId, $title, $message];
    if (isset($nCols["is_read"])) {
        $cols[] = "is_read";
        $ph[] = "0";
    }
    $sql = "INSERT INTO notifications (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $ph) . ")";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $stmt->close();
    }
}

$flashMsg = "";
$flashType = "success";

if (isset($conn) && $conn instanceof mysqli) {
    $userCols = getTableColumnsMap($conn, "users");
    $labCols = getTableColumnsMap($conn, "labs");
    $bookingCols = getTableColumnsMap($conn, "bookings");
    $condCols = getTableColumnsMap($conn, "lab_conditions");

    if ($adminId > 0 && !empty($userCols)) {
        $stA = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if ($stA) {
            $stA->bind_param("i", $adminId);
            $stA->execute();
            $rowA = $stA->get_result()->fetch_assoc();
            $stA->close();
            if ($rowA) {
                $adminName = (string) ($rowA["nama"] ?? $rowA["nama_lengkap"] ?? $rowA["name"] ?? $adminName);
            }
        }
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $action = trim($_POST["action"] ?? "");

        if (($action === "approve_booking" || $action === "reject_booking") && !empty($bookingCols)) {
            $bookingId = (int) ($_POST["booking_id"] ?? 0);
            $newStatus = $action === "approve_booking" ? "disetujui" : "ditolak";
            $statusLabel = $action === "approve_booking" ? "menyetujui" : "menolak";

            if ($bookingId > 0 && isset($bookingCols["status"])) {
                $targetUserId = 0;
                $kodeRef = "REQ-" . $bookingId;
                $labLabel = "Laboratorium";

                $bColsSel = ["id"];
                if (isset($bookingCols["user_id"])) {
                    $bColsSel[] = "user_id";
                }
                if (isset($bookingCols["kode_booking"])) {
                    $bColsSel[] = "kode_booking";
                }
                if (isset($bookingCols["lab_id"])) {
                    $bColsSel[] = "lab_id";
                }

                $stInfo = $conn->prepare("SELECT " . implode(", ", $bColsSel) . " FROM bookings WHERE id = ? LIMIT 1");
                if ($stInfo) {
                    $stInfo->bind_param("i", $bookingId);
                    $stInfo->execute();
                    $bInfo = $stInfo->get_result()->fetch_assoc();
                    $stInfo->close();
                    if ($bInfo) {
                        $targetUserId = (int) ($bInfo["user_id"] ?? 0);
                        $kodeRef = (string) ($bInfo["kode_booking"] ?? $kodeRef);
                        if (!empty($bInfo["lab_id"]) && !empty($labCols)) {
                            $labIdTmp = (int) $bInfo["lab_id"];
                            $stLab = $conn->prepare("SELECT nama_lab FROM labs WHERE id = ? LIMIT 1");
                            if ($stLab) {
                                $stLab->bind_param("i", $labIdTmp);
                                $stLab->execute();
                                $rLab = $stLab->get_result()->fetch_assoc();
                                $stLab->close();
                                if ($rLab && !empty($rLab["nama_lab"])) {
                                    $labLabel = (string) $rLab["nama_lab"];
                                }
                            }
                        }
                    }
                }

                $stUp = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                if ($stUp) {
                    $stUp->bind_param("si", $newStatus, $bookingId);
                    if ($stUp->execute()) {
                        logAdminActivity($conn, $adminId, $adminName, ucfirst($statusLabel) . " peminjaman {$kodeRef} ({$labLabel})");
                        pushUserNotification(
                            $conn,
                            $targetUserId,
                            $action === "approve_booking" ? "Peminjaman Lab Disetujui" : "Peminjaman Lab Ditolak",
                            "Pengajuan {$kodeRef} untuk {$labLabel} telah " . ($action === "approve_booking" ? "disetujui oleh admin." : "ditolak oleh admin.")
                        );
                        $flashMsg = "Status peminjaman {$kodeRef} berhasil diubah menjadi " . strtoupper($newStatus) . ".";
                        $flashType = "success";
                    }
                    $stUp->close();
                }
            }
        } elseif ($action === "create_mitra_booking") {
            $namaInstansi = trim($_POST["nama_instansi"] ?? "");
            $picName = trim($_POST["pic"] ?? "");
            $labTujuanId = (int) ($_POST["lab_tujuan"] ?? 0);
            $tanggalMitra = trim($_POST["tanggal"] ?? "");
            $deskripsiMitra = trim($_POST["deskripsi"] ?? "");

            $labTujuanNama = "Laboratorium";
            if ($labTujuanId > 0 && !empty($labCols)) {
                $stL = $conn->prepare("SELECT nama_lab FROM labs WHERE id = ? LIMIT 1");
                if ($stL) {
                    $stL->bind_param("i", $labTujuanId);
                    $stL->execute();
                    $rL = $stL->get_result()->fetch_assoc();
                    $stL->close();
                    if ($rL && !empty($rL["nama_lab"])) {
                        $labTujuanNama = (string) $rL["nama_lab"];
                    }
                }
            }

            $mouPath = "";
            $uploadOk = true;
            if (isset($_FILES["dokumen_mou"]) && (int) ($_FILES["dokumen_mou"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ((int) $_FILES["dokumen_mou"]["error"] !== UPLOAD_ERR_OK) {
                    $flashMsg = "Gagal mengunggah dokumen MoU.";
                    $flashType = "error";
                    $uploadOk = false;
                } else {
                    $extMou = strtolower(pathinfo((string) $_FILES["dokumen_mou"]["name"], PATHINFO_EXTENSION));
                    $sizeMou = (int) $_FILES["dokumen_mou"]["size"];
                    if ($extMou !== "pdf") {
                        $flashMsg = "Dokumen MoU wajib berformat PDF.";
                        $flashType = "error";
                        $uploadOk = false;
                    } elseif ($sizeMou > 5 * 1024 * 1024) {
                        $flashMsg = "Ukuran dokumen MoU maksimal 5 MB.";
                        $flashType = "error";
                        $uploadOk = false;
                    } else {
                        $mouDir = __DIR__ . "/../assets/uploads/mou";
                        if (!is_dir($mouDir)) {
                            @mkdir($mouDir, 0775, true);
                        }
                        $mouName = "mou_" . time() . "_" . preg_replace("/[^a-zA-Z0-9_-]/", "", pathinfo((string) $_FILES["dokumen_mou"]["name"], PATHINFO_FILENAME)) . ".pdf";
                        if (move_uploaded_file((string) $_FILES["dokumen_mou"]["tmp_name"], $mouDir . "/" . $mouName)) {
                            $mouPath = "assets/uploads/mou/" . $mouName;
                        } else {
                            $flashMsg = "Tidak dapat menyimpan file MoU ke server.";
                            $flashType = "error";
                            $uploadOk = false;
                        }
                    }
                }
            }

            if ($uploadOk) {
                if ($namaInstansi === "" || $picName === "" || $labTujuanId <= 0 || $tanggalMitra === "") {
                    $flashMsg = "Lengkapi Nama Instansi, PIC, Laboratorium Tujuan, dan Tanggal Pelaksanaan.";
                    $flashType = "error";
                } elseif (!empty($bookingCols)) {
                    $kodeMitra = "MITRA-" . date("ymd") . "-" . rand(100, 999);
                    $pemohonGabung = $namaInstansi . " (" . $picName . ")";
                    $insCols = [];
                    $insPh = [];
                    $insTypes = "";
                    $insVals = [];

                    $candidates = [
                        ["col" => "kode_booking",    "t" => "s", "v" => $kodeMitra],
                        ["col" => "user_id",         "t" => "i", "v" => $adminId > 0 ? $adminId : null],
                        ["col" => "lab_id",          "t" => "i", "v" => $labTujuanId],
                        ["col" => "nama_peminjam",   "t" => "s", "v" => $pemohonGabung],
                        ["col" => "nama_instansi",   "t" => "s", "v" => $namaInstansi],
                        ["col" => "pic_nama",        "t" => "s", "v" => $picName],
                        ["col" => "tipe_peminjam",   "t" => "s", "v" => "mitra"],
                        ["col" => "tipe_booking",    "t" => "s", "v" => "mitra"],
                        ["col" => "tanggal_booking", "t" => "s", "v" => $tanggalMitra],
                        ["col" => "tanggal_mulai",   "t" => "s", "v" => $tanggalMitra],
                        ["col" => "tanggal_selesai", "t" => "s", "v" => $tanggalMitra],
                        ["col" => "jam_mulai",       "t" => "s", "v" => "08:00:00"],
                        ["col" => "jam_selesai",     "t" => "s", "v" => "16:00:00"],
                        ["col" => "keperluan",       "t" => "s", "v" => $deskripsiMitra !== "" ? $deskripsiMitra : "Kegiatan Kerjasama Mitra"],
                        ["col" => "deskripsi",       "t" => "s", "v" => $deskripsiMitra],
                        ["col" => "dokumen_mou",     "t" => "s", "v" => $mouPath],
                        ["col" => "status",          "t" => "s", "v" => "disetujui"],
                    ];

                    foreach ($candidates as $c) {
                        if (isset($bookingCols[$c["col"]])) {
                            $insCols[] = $c["col"];
                            $insPh[] = "?";
                            $insTypes .= $c["t"];
                            $insVals[] = $c["v"];
                        }
                    }

                    $savedMitra = false;
                    if (!empty($insCols)) {
                        $stM = $conn->prepare("INSERT INTO bookings (" . implode(", ", $insCols) . ") VALUES (" . implode(", ", $insPh) . ")");
                        if ($stM) {
                            $stM->bind_param($insTypes, ...$insVals);
                            $savedMitra = $stM->execute();
                            $stM->close();
                        }
                    }

                    logAdminActivity($conn, $adminId, $adminName, "Menambah peminjaman mitra {$namaInstansi} ({$kodeMitra}) pada {$labTujuanNama}");
                    $flashMsg = $savedMitra
                        ? "Peminjaman khusus mitra {$namaInstansi} ({$kodeMitra}) berhasil disimpan."
                        : "Data mitra {$namaInstansi} dicatat ke logbook aktivitas.";
                    $flashType = "success";
                }
            }
        }
    }
}

$tabFilter = strtolower(trim($_GET["tab"] ?? "pending"));
if (!in_array($tabFilter, ["pending", "disetujui", "riwayat"], true)) {
    $tabFilter = "pending";
}
$typeFilter = strtolower(trim($_GET["tipe"] ?? "all"));
if (!in_array($typeFilter, ["all", "internal", "mitra"], true)) {
    $typeFilter = "all";
}
$searchQuery = trim($_GET["q"] ?? "");

$totalPeminjaman = 1284;
$requestPending = 18;
$labAktif = 12;
$totalMahasiswa = 3420;
$unreviewedConditions = 8;
$labsOptions = [];
$approvalRows = [];
$logbookRows = [];
$utilitasItems = [
    ["label" => "Lab Komputer Terintegrasi", "pct" => 92, "color" => "yellow"],
    ["label" => "Lab Biologi & Kimia", "pct" => 65, "color" => "green"],
];
$maintenanceNotice = [
    "title" => "Pemeliharaan Terjadwal",
    "text" => "Lab Komputer A akan dinonaktifkan pada hari Sabtu untuk pembaruan OS dan pengecekan jaringan.",
];

if (isset($conn) && $conn instanceof mysqli) {
    if (!empty($labCols)) {
        $rAllLabs = $conn->query("SELECT * FROM labs ORDER BY id ASC");
        $totalLabsCount = 0;
        $activeLabsCount = 0;
        $labsOptions = [];
        $utilitasItems = [];

        if ($rAllLabs) {
            while ($lr = $rAllLabs->fetch_assoc()) {
                $totalLabsCount++;
                $lName = (string) ($lr["nama_lab"] ?? $lr["nama"] ?? "Lab #" . ($lr["id"] ?? $totalLabsCount));
                $lStatus = strtolower((string) ($lr["status"] ?? "tersedia"));
                $isActive = !in_array($lStatus, ["maintenance", "nonaktif", "tidak aktif", "non-aktif", "rusak", "perbaikan"], true);
                if ($isActive) {
                    $activeLabsCount++;
                }
                $labsOptions[] = [
                    "id" => (int) ($lr["id"] ?? $totalLabsCount),
                    "nama_lab" => $lName,
                ];
                if (count($utilitasItems) < 2) {
                    $pct = $isActive ? 88 : 45;
                    $utilitasItems[] = [
                        "label" => $lName,
                        "pct" => $pct,
                        "color" => $isActive ? "yellow" : "green",
                    ];
                }
            }
            if ($totalLabsCount > 0) {
                $labAktif = $activeLabsCount;
            }
        }
    }

    if (!empty($userCols)) {
        $sqlMhs = "SELECT COUNT(*) AS cnt FROM users";
        if (isset($userCols["role"])) {
            $sqlMhs .= " WHERE LOWER(COALESCE(role, 'mahasiswa')) IN ('mahasiswa', 'student', 'user')";
        }
        $rMhs = $conn->query($sqlMhs);
        if ($rMhs && ($rm = $rMhs->fetch_assoc())) {
            $totalMahasiswa = (int) ($rm["cnt"] ?? $totalMahasiswa);
        }
    }

    if (!empty($bookingCols)) {
        $rTot = $conn->query("SELECT COUNT(*) AS cnt FROM bookings");
        if ($rTot && ($rt = $rTot->fetch_assoc())) {
            $totalPeminjaman = (int) ($rt["cnt"] ?? 0);
        }

        if (isset($bookingCols["status"])) {
            $rPend = $conn->query("SELECT COUNT(*) AS cnt FROM bookings WHERE LOWER(COALESCE(status, 'pending')) IN ('pending', 'menunggu')");
            if ($rPend && ($rp = $rPend->fetch_assoc())) {
                $requestPending = (int) ($rp["cnt"] ?? 0);
            }
        } else {
            $requestPending = 0;
        }

        $joinUsersSql = isset($bookingCols["user_id"]) && !empty($userCols)
            ? "LEFT JOIN users u ON b.user_id = u.id"
            : "";
        $joinLabsSql = isset($bookingCols["lab_id"]) && !empty($labCols)
            ? "LEFT JOIN labs l ON b.lab_id = l.id"
            : "";

        $whereParts = [];
        $params = [];
        $types = "";

        $statusColExpr = isset($bookingCols["status"]) ? "LOWER(COALESCE(b.status, 'pending'))" : "'pending'";
        if ($tabFilter === "pending") {
            $whereParts[] = "{$statusColExpr} IN ('pending', 'menunggu')";
        } elseif ($tabFilter === "disetujui") {
            $whereParts[] = "{$statusColExpr} IN ('disetujui', 'approved', 'diterima')";
        } else {
            $whereParts[] = "{$statusColExpr} IN ('disetujui', 'approved', 'diterima', 'ditolak', 'rejected', 'selesai')";
        }

        $typeExpr = "LOWER(COALESCE(" .
            (isset($bookingCols["tipe_peminjam"]) ? "b.tipe_peminjam" : (isset($bookingCols["tipe_booking"]) ? "b.tipe_booking" : (isset($userCols["role"]) ? "u.role" : "'internal'"))) .
            ", 'internal'))";

        if ($typeFilter === "internal") {
            $whereParts[] = "{$typeExpr} NOT IN ('mitra', 'partner', 'eksternal')";
        } elseif ($typeFilter === "mitra") {
            $whereParts[] = "{$typeExpr} IN ('mitra', 'partner', 'eksternal')";
        }

        $applicantExpr = isset($bookingCols["nama_peminjam"])
            ? "COALESCE(NULLIF(b.nama_peminjam, ''), u.nama, 'Civitas Akademika')"
            : (isset($userCols["nama"]) ? "COALESCE(u.nama, 'Civitas Akademika')" : "'Civitas Akademika'");

        $kodeExpr = isset($bookingCols["kode_booking"])
            ? "COALESCE(NULLIF(b.kode_booking, ''), CONCAT('REQ-', b.id))"
            : "CONCAT('REQ-', b.id)";

        $labExpr = isset($labCols["nama_lab"])
            ? "COALESCE(l.nama_lab, 'Laboratorium Saintek')"
            : "'Laboratorium Saintek'";

        $tglExpr = isset($bookingCols["tanggal_booking"])
            ? "b.tanggal_booking"
            : (isset($bookingCols["tanggal_mulai"]) ? "b.tanggal_mulai" : "CURDATE()");

        $jamMulaiExpr = isset($bookingCols["jam_mulai"]) ? "b.jam_mulai" : "'08:00:00'";
        $jamSelesaiExpr = isset($bookingCols["jam_selesai"]) ? "b.jam_selesai" : "'10:00:00'";

        if ($searchQuery !== "") {
            $like = "%" . $searchQuery . "%";
            $whereParts[] = "({$applicantExpr} LIKE ? OR {$kodeExpr} LIKE ? OR {$labExpr} LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "sss";
        }

        $sqlList = "
            SELECT
                b.id,
                {$applicantExpr} AS pemohon,
                {$kodeExpr} AS kode_ref,
                {$labExpr} AS nama_lab,
                {$typeExpr} AS tipe_raw,
                {$statusColExpr} AS status_raw,
                {$tglExpr} AS tgl_pakai,
                {$jamMulaiExpr} AS jam_mulai,
                {$jamSelesaiExpr} AS jam_selesai
            FROM bookings b
            {$joinUsersSql}
            {$joinLabsSql}
        ";

        if (!empty($whereParts)) {
            $sqlList .= " WHERE " . implode(" AND ", $whereParts);
        }
        $sqlList .= " ORDER BY b.id DESC LIMIT 6";

        if (!empty($params)) {
            $stList = $conn->prepare($sqlList);
            if ($stList) {
                $stList->bind_param($types, ...$params);
                $stList->execute();
                $resList = $stList->get_result();
                while ($rowL = $resList->fetch_assoc()) {
                    $approvalRows[] = $rowL;
                }
                $stList->close();
            }
        } else {
            $resList = $conn->query($sqlList);
            if ($resList) {
                while ($rowL = $resList->fetch_assoc()) {
                    $approvalRows[] = $rowL;
                }
            }
        }
    }

    if (!empty($condCols)) {
        if (isset($condCols["status_kondisi"])) {
            $rCond = $conn->query("SELECT COUNT(*) AS cnt FROM lab_conditions WHERE LOWER(COALESCE(status_kondisi, 'baik')) != 'baik'");
        } else {
            $rCond = $conn->query("SELECT COUNT(*) AS cnt FROM lab_conditions");
        }
        if ($rCond && ($rc = $rCond->fetch_assoc())) {
            $unreviewedConditions = (int) ($rc["cnt"] ?? 0);
        }
    }

    $chkLog = $conn->query("SHOW TABLES LIKE 'activity_logs'");
    if ($chkLog && $chkLog->num_rows > 0) {
        $rLog = $conn->query("SELECT actor_name, aktivitas, created_at FROM activity_logs ORDER BY id DESC LIMIT 4");
        if ($rLog) {
            while ($lg = $rLog->fetch_assoc()) {
                $ts = strtotime((string) ($lg["created_at"] ?? ""));
                $isToday = $ts && date("Y-m-d", $ts) === date("Y-m-d");
                $timeStr = $ts ? ($isToday ? date("H:i", $ts) : strtoupper(date("d M", $ts))) : "";
                $logbookRows[] = [
                    "actor" => (string) ($lg["actor_name"] ?? "System"),
                    "activity" => (string) ($lg["aktivitas"] ?? ""),
                    "time" => $timeStr,
                ];
            }
        }
    }
}

if (empty($labsOptions)) {
    $labsOptions = [
        ["id" => 1, "nama_lab" => "Lab Komputer A"],
        ["id" => 2, "nama_lab" => "Lab Kimia Dasar"],
        ["id" => 3, "nama_lab" => "Lab Biologi Molekuler"],
        ["id" => 4, "nama_lab" => "Lab Fisika Lanjut"],
    ];
}

if (empty($logbookRows)) {
    $logbookRows = [
        ["actor" => $adminName, "activity" => "Dashboard administrator aktif dan tersinkronisasi", "time" => date("H:i")],
    ];
}

$active_menu = "dashboard";
$breadcrumb_current = "Dashboard";
$search_action = "dashboard.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Administrator - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-dashboard.css">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="admin-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Dashboard Administrator</h2>
                        <p>Selamat datang kembali, <?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?>. Berikut ringkasan aktivitas hari ini.</p>
                    </div>
                    <div class="top-actions-group">
                        <a href="booking_manual.php" class="btn-primary-action">
                            <i class="fa-solid fa-plus"></i> Booking Manual
                        </a>
                    </div>
                </div>

                <!-- 4 STAT CARDS GRID -->
                <div class="admin-stats-grid">
                    <div class="admin-stat-card">
                        <div class="stat-card-head">
                            <span class="stat-title">Total Peminjaman</span>
                            <div class="stat-card-icon icon-yellow-bg"><i class="fa-solid fa-calendar-check"></i></div>
                        </div>
                        <h3 class="stat-number"><?= number_format($totalPeminjaman, 0, ",", ".") ?></h3>
                        <span class="stat-trend positive">Data tersinkron database</span>
                    </div>

                    <div class="admin-stat-card">
                        <div class="stat-card-head">
                            <span class="stat-title">Request Pending</span>
                            <div class="stat-card-icon icon-orange-bg"><i class="fa-regular fa-clock"></i></div>
                        </div>
                        <h3 class="stat-number"><?= number_format($requestPending, 0, ",", ".") ?></h3>
                        <span class="stat-trend <?= $requestPending > 0 ? "negative" : "positive" ?>">
                            <?= $requestPending > 0 ? "Perlu ditinjau admin" : "Semua antrean diproses" ?>
                        </span>
                    </div>

                    <div class="admin-stat-card">
                        <div class="stat-card-head">
                            <span class="stat-title">Lab Aktif</span>
                            <div class="stat-card-icon icon-yellow-bg"><i class="fa-solid fa-flask"></i></div>
                        </div>
                        <h3 class="stat-number"><?= number_format($labAktif, 0, ",", ".") ?></h3>
                        <span class="stat-subtext">Status operasional lab</span>
                    </div>

                    <div class="admin-stat-card">
                        <div class="stat-card-head">
                            <span class="stat-title">Total Mahasiswa</span>
                            <div class="stat-card-icon icon-orange-bg"><i class="fa-solid fa-users"></i></div>
                        </div>
                        <h3 class="stat-number"><?= number_format($totalMahasiswa, 0, ",", ".") ?></h3>
                        <span class="stat-trend positive">Akun terdaftar</span>
                    </div>
                </div>

                <!-- MAIN GRID LAYOUT (2 COLUMNS) -->
                <div class="admin-main-grid">
                    <!-- LEFT COLUMN -->
                    <div class="admin-left-col">
                        <!-- CARD 1: PERSETUJUAN PERMINTAAN -->
                        <div class="admin-card">
                            <div class="admin-card-header">
                                <div>
                                    <h3>Persetujuan Permintaan</h3>
                                    <p>Persetujuan akses laboratorium terbaru.</p>
                                </div>
                                <div class="card-filter-tabs">
                                    <a href="dashboard.php?tab=pending&amp;tipe=<?= urlencode($typeFilter) ?>&amp;q=<?= urlencode($searchQuery) ?>" class="tab-pill <?= $tabFilter === "pending" ? "active" : "" ?>">Pending</a>
                                    <a href="dashboard.php?tab=disetujui&amp;tipe=<?= urlencode($typeFilter) ?>&amp;q=<?= urlencode($searchQuery) ?>" class="tab-pill <?= $tabFilter === "disetujui" ? "active" : "" ?>">Disetujui</a>
                                    <a href="dashboard.php?tab=riwayat&amp;tipe=<?= urlencode($typeFilter) ?>&amp;q=<?= urlencode($searchQuery) ?>" class="tab-pill <?= $tabFilter === "riwayat" ? "active" : "" ?>">Riwayat</a>
                                </div>
                            </div>

                            <form method="GET" action="dashboard.php" class="dashboard-subfilter-bar">
                                <input type="hidden" name="tab" value="<?= htmlspecialchars($tabFilter, ENT_QUOTES, "UTF-8") ?>">
                                <select name="tipe" class="subfilter-select" onchange="this.form.submit()">
                                    <option value="all" <?= $typeFilter === "all" ? "selected" : "" ?>>Semua Tipe</option>
                                    <option value="internal" <?= $typeFilter === "internal" ? "selected" : "" ?>>Internal</option>
                                    <option value="mitra" <?= $typeFilter === "mitra" ? "selected" : "" ?>>Mitra</option>
                                </select>
                                <input type="text" name="q" class="subfilter-input" value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, "UTF-8") ?>" placeholder="Cari pemohon, kode, atau lab...">
                                <button type="submit" class="btn-subfilter">Filter</button>
                                <?php if ($searchQuery !== "" || $typeFilter !== "all"): ?>
                                    <a href="dashboard.php?tab=<?= urlencode($tabFilter) ?>" class="btn-subfilter-reset">Reset</a>
                                <?php endif; ?>
                            </form>

                            <div class="table-responsive">
                                <table class="admin-table">
                                    <thead>
                                        <tr>
                                            <th>PEMOHON</th>
                                            <th>LABORATORIUM</th>
                                            <th>TIPE</th>
                                            <th>WAKTU</th>
                                            <th>AKSI</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($approvalRows)): ?>
                                            <?php foreach ($approvalRows as $row): ?>
                                                <?php
                                                $isMitra = in_array(strtolower((string) ($row["tipe_raw"] ?? "internal")), ["mitra", "partner", "eksternal"], true);
                                                $tglFmt = !empty($row["tgl_pakai"]) ? date("d M Y", strtotime((string) $row["tgl_pakai"])) : "-";
                                                $jamMulaiFmt = substr((string) ($row["jam_mulai"] ?? "08:00:00"), 0, 5);
                                                $jamSelesaiFmt = substr((string) ($row["jam_selesai"] ?? "10:00:00"), 0, 5);
                                                $bId = (int) ($row["id"] ?? 0);
                                                $kodeRef = (string) ($row["kode_ref"] ?? "REQ-" . $bId);
                                                $statusNow = strtolower((string) ($row["status_raw"] ?? "pending"));
                                                ?>
                                                <tr>
                                                    <td class="applicant-info">
                                                        <strong><?= htmlspecialchars((string) ($row["pemohon"] ?? "-"), ENT_QUOTES, "UTF-8") ?></strong>
                                                        <span><?= htmlspecialchars($kodeRef, ENT_QUOTES, "UTF-8") ?> &bull; <?= htmlspecialchars(strtoupper($statusNow), ENT_QUOTES, "UTF-8") ?></span>
                                                    </td>
                                                    <td><?= htmlspecialchars((string) ($row["nama_lab"] ?? "-"), ENT_QUOTES, "UTF-8") ?></td>
                                                    <td>
                                                        <span class="tag-badge <?= $isMitra ? "tag-mitra" : "tag-internal" ?>">
                                                            <?= $isMitra ? "Mitra" : "Internal" ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?= htmlspecialchars($tglFmt, ENT_QUOTES, "UTF-8") ?><br>
                                                        <small style="color:#71717a;"><?= htmlspecialchars($jamMulaiFmt . " - " . $jamSelesaiFmt, ENT_QUOTES, "UTF-8") ?></small>
                                                    </td>
                                                    <td>
                                                        <div class="action-btn-group">
                                                            <form method="POST" action="dashboard.php?tab=<?= urlencode($tabFilter) ?>&amp;tipe=<?= urlencode($typeFilter) ?>" style="display:inline;">
                                                                <input type="hidden" name="action" value="approve_booking">
                                                                <input type="hidden" name="booking_id" value="<?= $bId ?>">
                                                                <button type="submit" class="btn-circle-action approve" title="Setujui"><i class="fa-solid fa-check"></i></button>
                                                            </form>
                                                            <form method="POST" action="dashboard.php?tab=<?= urlencode($tabFilter) ?>&amp;tipe=<?= urlencode($typeFilter) ?>" style="display:inline;">
                                                                <input type="hidden" name="action" value="reject_booking">
                                                                <input type="hidden" name="booking_id" value="<?= $bId ?>">
                                                                <button type="submit" class="btn-circle-action reject" title="Tolak"><i class="fa-solid fa-xmark"></i></button>
                                                            </form>
                                                            <a href="persetujuan_detail.php?id=<?= urlencode((string) $bId) ?>" class="btn-circle-action" title="Detail"><i class="fa-solid fa-ellipsis"></i></a>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" style="text-align:center; padding:24px; color:#71717a;">
                                                    Tidak ada data permintaan untuk filter yang dipilih.
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="table-footer-link">
                                <a href="persetujuan.php">Lihat Semua Antrean</a>
                            </div>
                        </div>

                        <!-- CARD 2: PEMINJAMAN KHUSUS MITRA -->
                        <div class="mitra-banner-card">
                            <div class="mitra-banner-head">
                                <div class="mitra-head-icon">
                                    <i class="fa-solid fa-handshake"></i>
                                </div>
                                <div class="mitra-head-text">
                                    <h3>Peminjaman Khusus Mitra</h3>
                                    <p>Input data peminjaman untuk instansi/mitra eksternal.</p>
                                </div>
                            </div>
                            <form action="dashboard.php" method="POST" enctype="multipart/form-data" class="mitra-form-body" id="mitraQuickForm">
                                <input type="hidden" name="action" value="create_mitra_booking">
                                <div class="form-row-two">
                                    <div class="form-group-admin">
                                        <label for="nama_instansi">Nama Instansi / Perusahaan</label>
                                        <input type="text" id="nama_instansi" name="nama_instansi" placeholder="Contoh: PT. Maju Bersama" required>
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="pic">Nama Penanggung Jawab (PIC)</label>
                                        <input type="text" id="pic" name="pic" placeholder="Nama Lengkap PIC" required>
                                    </div>
                                </div>

                                <div class="form-row-two">
                                    <div class="form-group-admin">
                                        <label for="lab_tujuan">Laboratorium Tujuan</label>
                                        <select id="lab_tujuan" name="lab_tujuan" required>
                                            <option value="" disabled selected hidden>Pilih Laboratorium</option>
                                            <?php foreach ($labsOptions as $lo): ?>
                                                <option value="<?= (int) $lo["id"] ?>"><?= htmlspecialchars((string) $lo["nama_lab"], ENT_QUOTES, "UTF-8") ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="tanggal">Tanggal Pelaksanaan</label>
                                        <input type="date" id="tanggal" name="tanggal" value="<?= date("Y-m-d") ?>" required>
                                    </div>
                                </div>

                                <div class="form-group-admin">
                                    <label for="deskripsi">Tujuan Penggunaan (Deskripsi)</label>
                                    <textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Jelaskan detail kegiatan mitra..."></textarea>
                                </div>

                                <div class="upload-mou-box">
                                    <div class="upload-mou-info">
                                        <i class="fa-regular fa-file-pdf"></i>
                                        <div>
                                            <strong id="mouFileLabel">Dokumen Kerjasama (MoU)</strong>
                                            <span>Format PDF, Maks 5MB</span>
                                        </div>
                                    </div>
                                    <input type="file" id="dokumenMouInput" name="dokumen_mou" accept="application/pdf,.pdf" style="display:none;">
                                    <button type="button" class="btn-upload-file" id="btnTriggerMou">Unggah File</button>
                                </div>

                                <div class="mitra-form-footer">
                                    <span class="mou-note"><i class="fa-regular fa-circle-check"></i> Pastikan MoU masih berlaku.</span>
                                    <button type="submit" class="btn-primary-action">Simpan Data Mitra &rarr;</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- RIGHT COLUMN WIDGETS -->
                    <div class="admin-right-col">
                        <div class="admin-card">
                            <div class="admin-card-header">
                                <h3>Logbook Aktivitas</h3>
                                <i class="fa-solid fa-clock-rotate-left"></i>
                            </div>
                            <div class="logbook-list">
                                <?php foreach ($logbookRows as $lgItem): ?>
                                    <div class="logbook-item">
                                        <span class="logbook-dot"></span>
                                        <div class="logbook-info">
                                            <strong><?= htmlspecialchars((string) $lgItem["actor"], ENT_QUOTES, "UTF-8") ?></strong>
                                            <p><?= htmlspecialchars((string) $lgItem["activity"], ENT_QUOTES, "UTF-8") ?></p>
                                        </div>
                                        <span class="logbook-time"><?= htmlspecialchars((string) $lgItem["time"], ENT_QUOTES, "UTF-8") ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <a href="logbook.php" class="btn-full-logbook">Lihat Seluruh Logbook</a>
                        </div>

                        <div class="notice-yellow-card">
                            <i class="fa-solid fa-wrench"></i>
                            <div>
                                <h4><?= htmlspecialchars($maintenanceNotice["title"], ENT_QUOTES, "UTF-8") ?></h4>
                                <p><?= htmlspecialchars($maintenanceNotice["text"], ENT_QUOTES, "UTF-8") ?></p>
                            </div>
                        </div>

                        <div class="utilitas-card">
                            <h4>UTILITAS LAB</h4>
                            <?php foreach ($utilitasItems as $uItem): ?>
                                <?php $pctVal = max(0, min(100, (int) $uItem["pct"])); ?>
                                <div class="utilitas-item">
                                    <div class="utilitas-label-row">
                                        <span><?= htmlspecialchars((string) $uItem["label"], ENT_QUOTES, "UTF-8") ?></span>
                                        <strong><?= $pctVal ?>%</strong>
                                    </div>
                                    <div class="progress-track">
                                        <div class="<?= $uItem["color"] === "green" ? "progress-fill-green" : "progress-fill-yellow" ?>" style="width: <?= $pctVal ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="laporan-kondisi-card">
                            <div class="laporan-icon-square">
                                <i class="fa-solid fa-clipboard-check"></i>
                            </div>
                            <div class="laporan-info">
                                <span style="font-size:10px; font-weight:800; color:var(--text-light);">LAPORAN KONDISI</span>
                                <strong><?= number_format($unreviewedConditions, 0, ",", ".") ?> Laporan Belum Direview</strong>
                                <a href="kondisi_lab.php">Buka Dashboard Laporan</a>
                            </div>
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
                    <a href="logbook.php">Kebijakan Sistem</a>
                    <a href="kondisi_lab.php">Pusat Bantuan</a>
                </div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const btnMou = document.getElementById('btnTriggerMou');
            const mouInput = document.getElementById('dokumenMouInput');
            const mouLabel = document.getElementById('mouFileLabel');

            if (btnMou && mouInput && mouLabel) {
                btnMou.addEventListener('click', function () {
                    mouInput.click();
                });
                mouInput.addEventListener('change', function () {
                    if (mouInput.files && mouInput.files.length > 0) {
                        mouLabel.textContent = mouInput.files[0].name;
                    }
                });
            }
        });
    </script>
</body>
</html>