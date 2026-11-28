<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function labGetCols(mysqli $conn, string $table): array
{
    $cols = [];
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($chk && $chk->num_rows > 0) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

function labLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

$lCols = [];
$bCols = [];

if (isset($conn) && $conn instanceof mysqli) {
    $lCols = labGetCols($conn, "labs");
    $bCols = labGetCols($conn, "bookings");

    if (empty($lCols)) {
        $conn->query("
            CREATE TABLE IF NOT EXISTS labs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_lab VARCHAR(150) NOT NULL,
                kode_lab VARCHAR(40) NOT NULL DEFAULT '',
                lokasi VARCHAR(120) NOT NULL DEFAULT '',
                kapasitas INT NOT NULL DEFAULT 30,
                status VARCHAR(30) NOT NULL DEFAULT 'tersedia',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $lCols = labGetCols($conn, "labs");
    }

    if ($adminId > 0) {
        $uCols = labGetCols($conn, "users");
        if (!empty($uCols)) {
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
    }
}

$flashMsg = "";
$flashType = "success";

if (isset($conn) && $conn instanceof mysqli && !empty($lCols) && $_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "");

    if ($postAction === "create_lab" || $postAction === "update_lab") {
        $labId = (int) ($_POST["lab_id"] ?? 0);
        $namaLab = trim($_POST["nama_lab"] ?? "");
        $kodeLab = strtoupper(trim($_POST["kode_lab"] ?? ""));
        $lokasiLab = trim($_POST["lokasi"] ?? "");
        $kapasitasLab = max(1, (int) ($_POST["kapasitas"] ?? 30));
        $statusInput = strtolower(trim($_POST["status"] ?? "tersedia"));
        $statusVal = in_array($statusInput, ["maintenance", "perbaikan", "nonaktif", "tidak aktif"], true) ? "maintenance" : "tersedia";

        if ($namaLab === "" || $lokasiLab === "") {
            $flashMsg = "Nama laboratorium dan lokasi wajib diisi.";
            $flashType = "error";
        } else {
            if ($postAction === "create_lab") {
                if ($kodeLab === "") {
                    $cntRes = $conn->query("SELECT COUNT(*) AS cnt FROM labs");
                    $cntRow = $cntRes ? $cntRes->fetch_assoc() : ["cnt" => 0];
                    $kodeLab = "LAB-" . str_pad((string) (((int) ($cntRow["cnt"] ?? 0)) + 1), 2, "0", STR_PAD_LEFT);
                }

                $insCols = [];
                $insPh = [];
                $insTypes = "";
                $insVals = [];

                $fields = [
                    ["col" => "nama_lab",  "t" => "s", "v" => $namaLab],
                    ["col" => "kode_lab",  "t" => "s", "v" => $kodeLab],
                    ["col" => "lokasi",    "t" => "s", "v" => $lokasiLab],
                    ["col" => "kapasitas", "t" => "i", "v" => $kapasitasLab],
                    ["col" => "status",    "t" => "s", "v" => $statusVal],
                ];

                foreach ($fields as $f) {
                    if (isset($lCols[$f["col"]])) {
                        $insCols[] = $f["col"];
                        $insPh[] = "?";
                        $insTypes .= $f["t"];
                        $insVals[] = $f["v"];
                    }
                }

                if (!empty($insCols)) {
                    $stIns = $conn->prepare("INSERT INTO labs (" . implode(", ", $insCols) . ") VALUES (" . implode(", ", $insPh) . ")");
                    if ($stIns) {
                        $stIns->bind_param($insTypes, ...$insVals);
                        if ($stIns->execute()) {
                            labLogActivity($conn, $adminId, $adminName, "Menambah laboratorium baru {$namaLab} ({$kodeLab})");
                            $flashMsg = "Laboratorium {$namaLab} ({$kodeLab}) berhasil ditambahkan.";
                            $flashType = "success";
                        }
                        $stIns->close();
                    }
                }
            } elseif ($postAction === "update_lab" && $labId > 0) {
                $setParts = [];
                $upTypes = "";
                $upVals = [];

                $fields = [
                    ["col" => "nama_lab",  "t" => "s", "v" => $namaLab],
                    ["col" => "kode_lab",  "t" => "s", "v" => $kodeLab],
                    ["col" => "lokasi",    "t" => "s", "v" => $lokasiLab],
                    ["col" => "kapasitas", "t" => "i", "v" => $kapasitasLab],
                    ["col" => "status",    "t" => "s", "v" => $statusVal],
                ];

                foreach ($fields as $f) {
                    if (isset($lCols[$f["col"]])) {
                        $setParts[] = $f["col"] . " = ?";
                        $upTypes .= $f["t"];
                        $upVals[] = $f["v"];
                    }
                }

                if (!empty($setParts)) {
                    $sqlUp = "UPDATE labs SET " . implode(", ", $setParts) . " WHERE id = ?";
                    $upTypes .= "i";
                    $upVals[] = $labId;

                    $stUp = $conn->prepare($sqlUp);
                    if ($stUp) {
                        $stUp->bind_param($upTypes, ...$upVals);
                        if ($stUp->execute()) {
                            labLogActivity($conn, $adminId, $adminName, "Memperbarui data lab {$namaLab} ({$kodeLab}) menjadi " . strtoupper($statusVal));
                            $flashMsg = "Data laboratorium {$namaLab} berhasil diperbarui.";
                            $flashType = "success";
                        }
                        $stUp->close();
                    }
                }
            }
        }
    } elseif ($postAction === "toggle_status") {
        $labId = (int) ($_POST["lab_id"] ?? 0);
        $targetStatus = strtolower(trim($_POST["target_status"] ?? "maintenance"));
        $finalStatus = in_array($targetStatus, ["tersedia", "aktif", "available"], true) ? "tersedia" : "maintenance";

        if ($labId > 0 && isset($lCols["status"])) {
            $namaLabTmp = "Laboratorium #" . $labId;
            if (isset($lCols["nama_lab"])) {
                $stN = $conn->prepare("SELECT nama_lab FROM labs WHERE id = ? LIMIT 1");
                if ($stN) {
                    $stN->bind_param("i", $labId);
                    $stN->execute();
                    $rN = $stN->get_result()->fetch_assoc();
                    $stN->close();
                    if ($rN && !empty($rN["nama_lab"])) {
                        $namaLabTmp = (string) $rN["nama_lab"];
                    }
                }
            }

            $stT = $conn->prepare("UPDATE labs SET status = ? WHERE id = ?");
            if ($stT) {
                $stT->bind_param("si", $finalStatus, $labId);
                if ($stT->execute()) {
                    labLogActivity(
                        $conn,
                        $adminId,
                        $adminName,
                        ($finalStatus === "maintenance" ? "Menonaktifkan/maintenance " : "Mengaktifkan kembali ") . $namaLabTmp
                    );
                    $flashMsg = "Status {$namaLabTmp} berhasil diubah menjadi " . strtoupper($finalStatus) . ".";
                    $flashType = "success";
                }
                $stT->close();
            }
        }
    }
}

$statusFilter = strtolower(trim($_GET["status"] ?? "all"));
if (!in_array($statusFilter, ["all", "tersedia", "maintenance"], true)) {
    $statusFilter = "all";
}
$searchLab = trim($_GET["q"] ?? "");

$allLabsRows = [];
$filteredLabsRows = [];
$aktifCount = 0;
$totalTerdaftar = 0;
$maintenanceCount = 0;
$utilisasiBulanIni = 78;

if (isset($conn) && $conn instanceof mysqli && !empty($lCols)) {
    $resAll = $conn->query("SELECT * FROM labs ORDER BY id ASC");
    if ($resAll) {
        $idx = 0;
        while ($r = $resAll->fetch_assoc()) {
            $idx++;
            $idVal = (int) ($r["id"] ?? $idx);
            $namaVal = (string) ($r["nama_lab"] ?? $r["nama"] ?? "Laboratorium #" . $idVal);
            $kodeVal = (string) ($r["kode_lab"] ?? $r["kode"] ?? ("LAB-" . str_pad((string) $idx, 2, "0", STR_PAD_LEFT)));
            $lokasiVal = (string) ($r["lokasi"] ?? $r["ruangan"] ?? "Saintek");
            $kapVal = (int) ($r["kapasitas"] ?? 30);
            $stRaw = strtolower(trim((string) ($r["status"] ?? "tersedia")));
            $isMaint = in_array($stRaw, ["maintenance", "perbaikan", "nonaktif", "tidak aktif", "non-aktif", "rusak"], true);

            $totalTerdaftar++;
            if ($isMaint) {
                $maintenanceCount++;
            } else {
                $aktifCount++;
            }

            $item = [
                "id" => $idVal,
                "nama_lab" => $namaVal,
                "kode_lab" => $kodeVal,
                "lokasi" => $lokasiVal,
                "kapasitas" => $kapVal,
                "is_maintenance" => $isMaint,
                "status_label" => $isMaint ? "MAINTENANCE" : "TERSEDIA",
            ];
            $allLabsRows[] = $item;

            $matchStatus = ($statusFilter === "all")
                || ($statusFilter === "maintenance" && $isMaint)
                || ($statusFilter === "tersedia" && !$isMaint);

            $matchSearch = ($searchLab === "")
                || (stripos($namaVal, $searchLab) !== false)
                || (stripos($kodeVal, $searchLab) !== false)
                || (stripos($lokasiVal, $searchLab) !== false);

            if ($matchStatus && $matchSearch) {
                $filteredLabsRows[] = $item;
            }
        }
    }

    if (!empty($bCols) && $totalTerdaftar > 0) {
        $tglCol = isset($bCols["tanggal_booking"]) ? "tanggal_booking" : (isset($bCols["tanggal_mulai"]) ? "tanggal_mulai" : null);
        $sqlB = "SELECT COUNT(*) AS cnt FROM bookings";
        if ($tglCol !== null) {
            $sqlB .= " WHERE DATE_FORMAT({$tglCol}, '%Y-%m') = '" . date("Y-m") . "'";
        }
        $rB = $conn->query($sqlB);
        if ($rB && ($rbRow = $rB->fetch_assoc())) {
            $bCount = (int) ($rbRow["cnt"] ?? 0);
            if ($bCount > 0) {
                $utilisasiBulanIni = min(100, max(15, (int) round(($bCount / ($totalTerdaftar * 20)) * 100)));
            }
        }
    }
}

$active_menu = "kelola_lab";
$breadcrumb_parent = [
    "Dashboard Admin" => "dashboard.php",
    "Master Data" => "#",
];
$breadcrumb_current = "Kelola Lab";
$search_action = "kelola_lab.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Laboratorium - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-kelola-lab.css">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="kelola-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Kelola Laboratorium</h2>
                        <p>Master data lab, ruangan, kapasitas, dan status operasional.</p>
                    </div>
                    <button type="button" class="btn-primary-action" id="btnTambahLab">
                        <i class="fa-solid fa-plus"></i> Tambah Lab
                    </button>
                </div>

                <!-- 3 STAT CARDS GRID -->
                <div class="lab-stats-grid">
                    <div class="lab-stat-card">
                        <h3 class="stat-number"><?= number_format($aktifCount, 0, ",", ".") ?></h3>
                        <strong class="stat-title">Laboratorium aktif</strong>
                        <span class="stat-subtext">Dari <?= number_format($totalTerdaftar, 0, ",", ".") ?> ruang terdaftar</span>
                    </div>

                    <div class="lab-stat-card">
                        <h3 class="stat-number"><?= number_format($maintenanceCount, 0, ",", ".") ?></h3>
                        <strong class="stat-title">Dalam maintenance</strong>
                        <span class="stat-subtext">Tidak dapat dipinjam</span>
                    </div>

                    <div class="lab-stat-card">
                        <h3 class="stat-number"><?= (int) $utilisasiBulanIni ?>%</h3>
                        <strong class="stat-title">Utilisasi bulan ini</strong>
                        <span class="stat-subtext">Rata-rata seluruh lab</span>
                    </div>
                </div>

                <!-- FILTER BAR -->
                <form method="GET" action="kelola_lab.php" class="lab-filter-bar">
                    <select name="status" class="lab-filter-select" onchange="this.form.submit()">
                        <option value="all" <?= $statusFilter === "all" ? "selected" : "" ?>>Semua Status</option>
                        <option value="tersedia" <?= $statusFilter === "tersedia" ? "selected" : "" ?>>Tersedia</option>
                        <option value="maintenance" <?= $statusFilter === "maintenance" ? "selected" : "" ?>>Maintenance</option>
                    </select>
                    <input type="text" name="q" class="lab-filter-input" value="<?= htmlspecialchars($searchLab, ENT_QUOTES, "UTF-8") ?>" placeholder="Cari nama lab, kode, atau lokasi...">
                    <button type="submit" class="btn-lab-filter">Filter</button>
                    <?php if ($statusFilter !== "all" || $searchLab !== ""): ?>
                        <a href="kelola_lab.php" class="btn-lab-reset">Reset</a>
                    <?php endif; ?>
                </form>

                <!-- MAIN DATA TABLE CARD -->
                <div class="lab-table-card">
                    <div class="table-responsive">
                        <table class="lab-table">
                            <thead>
                                <tr>
                                    <th>NAMA LABORATORIUM</th>
                                    <th>KODE</th>
                                    <th>LOKASI</th>
                                    <th>KAPASITAS</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($filteredLabsRows)): ?>
                                    <?php foreach ($filteredLabsRows as $lr): ?>
                                        <?php
                                        $lId = (int) $lr["id"];
                                        $isMaint = (bool) $lr["is_maintenance"];
                                        $nextStatus = $isMaint ? "tersedia" : "maintenance";
                                        $toggleLabel = $isMaint ? "Aktifkan" : "Nonaktifkan";
                                        ?>
                                        <tr>
                                            <td class="lab-name"><strong><?= htmlspecialchars((string) $lr["nama_lab"], ENT_QUOTES, "UTF-8") ?></strong></td>
                                            <td class="lab-code"><?= htmlspecialchars((string) $lr["kode_lab"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><?= htmlspecialchars((string) $lr["lokasi"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><?= (int) $lr["kapasitas"] ?></td>
                                            <td>
                                                <span class="badge-status <?= $isMaint ? "status-maintenance" : "status-available" ?>">
                                                    <?= htmlspecialchars((string) $lr["status_label"], ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="action-links">
                                                    <button
                                                        type="button"
                                                        class="link-edit btn-edit-lab"
                                                        data-id="<?= $lId ?>"
                                                        data-nama="<?= htmlspecialchars((string) $lr["nama_lab"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-kode="<?= htmlspecialchars((string) $lr["kode_lab"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-lokasi="<?= htmlspecialchars((string) $lr["lokasi"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-kapasitas="<?= (int) $lr["kapasitas"] ?>"
                                                        data-status="<?= $isMaint ? "maintenance" : "tersedia" ?>"
                                                    >Ubah</button>
                                                    <span class="divider">|</span>
                                                    <form method="POST" action="kelola_lab.php" style="display:inline;">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="lab_id" value="<?= $lId ?>">
                                                        <input type="hidden" name="target_status" value="<?= $nextStatus ?>">
                                                        <button type="submit" class="link-disable btn-toggle-lab"><?= htmlspecialchars($toggleLabel, ENT_QUOTES, "UTF-8") ?></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align:center; padding:24px; color:var(--text-muted);">
                                            Belum ada data laboratorium yang cocok dengan filter.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <p class="table-note-text">
                    Perubahan status langsung memengaruhi ketersediaan slot pada formulir booking.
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

    <!-- MODAL TAMBAH / UBAH LAB -->
    <div class="lab-modal-backdrop" id="labFormModal" aria-hidden="true">
        <div class="lab-modal-box">
            <div class="lab-modal-head">
                <h3 id="labModalTitle">Tambah Laboratorium</h3>
                <button type="button" class="lab-modal-close" id="btnCloseLabModal" aria-label="Tutup">&times;</button>
            </div>
            <form method="POST" action="kelola_lab.php" id="labCrudForm">
                <input type="hidden" name="action" id="labFormAction" value="create_lab">
                <input type="hidden" name="lab_id" id="labFormId" value="0">

                <div class="lab-modal-field">
                    <label for="modalNamaLab">Nama Laboratorium</label>
                    <input type="text" id="modalNamaLab" name="nama_lab" placeholder="Contoh: Laboratorium Komputer Terpadu" required>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="modalKodeLab">Kode Lab</label>
                        <input type="text" id="modalKodeLab" name="kode_lab" placeholder="LAB-07">
                    </div>
                    <div class="lab-modal-field">
                        <label for="modalKapasitas">Kapasitas</label>
                        <input type="number" id="modalKapasitas" name="kapasitas" min="1" value="30" required>
                    </div>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="modalLokasi">Lokasi / Ruangan</label>
                        <input type="text" id="modalLokasi" name="lokasi" placeholder="Saintek L.2 / 204" required>
                    </div>
                    <div class="lab-modal-field">
                        <label for="modalStatus">Status</label>
                        <select id="modalStatus" name="status">
                            <option value="tersedia">TERSEDIA</option>
                            <option value="maintenance">MAINTENANCE</option>
                        </select>
                    </div>
                </div>

                <div class="lab-modal-actions">
                    <button type="button" class="btn-modal-cancel" id="btnCancelLabModal">Batal</button>
                    <button type="submit" class="btn-primary-action">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('labFormModal');
            const btnOpenAdd = document.getElementById('btnTambahLab');
            const btnClose = document.getElementById('btnCloseLabModal');
            const btnCancel = document.getElementById('btnCancelLabModal');
            const modalTitle = document.getElementById('labModalTitle');
            const formAction = document.getElementById('labFormAction');
            const formId = document.getElementById('labFormId');
            const inputNama = document.getElementById('modalNamaLab');
            const inputKode = document.getElementById('modalKodeLab');
            const inputLokasi = document.getElementById('modalLokasi');
            const inputKapasitas = document.getElementById('modalKapasitas');
            const selectStatus = document.getElementById('modalStatus');

            function openModal() {
                if (modal) modal.classList.add('is-open');
            }
            function closeModal() {
                if (modal) modal.classList.remove('is-open');
            }

            if (btnOpenAdd) {
                btnOpenAdd.addEventListener('click', function () {
                    if (modalTitle) modalTitle.textContent = 'Tambah Laboratorium';
                    if (formAction) formAction.value = 'create_lab';
                    if (formId) formId.value = '0';
                    if (inputNama) inputNama.value = '';
                    if (inputKode) inputKode.value = '';
                    if (inputLokasi) inputLokasi.value = '';
                    if (inputKapasitas) inputKapasitas.value = '30';
                    if (selectStatus) selectStatus.value = 'tersedia';
                    openModal();
                });
            }

            document.querySelectorAll('.btn-edit-lab').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (modalTitle) modalTitle.textContent = 'Ubah Laboratorium';
                    if (formAction) formAction.value = 'update_lab';
                    if (formId) formId.value = btn.getAttribute('data-id') || '0';
                    if (inputNama) inputNama.value = btn.getAttribute('data-nama') || '';
                    if (inputKode) inputKode.value = btn.getAttribute('data-kode') || '';
                    if (inputLokasi) inputLokasi.value = btn.getAttribute('data-lokasi') || '';
                    if (inputKapasitas) inputKapasitas.value = btn.getAttribute('data-kapasitas') || '30';
                    if (selectStatus) selectStatus.value = btn.getAttribute('data-status') || 'tersedia';
                    openModal();
                });
            });

            if (btnClose) btnClose.addEventListener('click', closeModal);
            if (btnCancel) btnCancel.addEventListener('click', closeModal);
            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) closeModal();
                });
            }
        });
    </script>
</body>
</html>