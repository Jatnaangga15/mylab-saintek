<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function settingsTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function settingsColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    if (settingsTableExists($conn, $table)) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

function settingsLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

$defaultConfig = [
    "durasi_maksimal" => "4",
    "batas_approval" => "24",
    "booking_maks" => "30 hari",
    "kuota_per_bulan" => "8",
    "minimal_peserta" => "5",
    "batas_pembatalan" => "12",
    "jam_senin_kamis" => "08.00 - 17.00",
    "status_senin_kamis" => "Normal",
    "jam_jumat" => "08.00 - 16.30",
    "status_jumat" => "Normal",
    "jam_sabtu" => "09.00 - 12.00",
    "status_sabtu" => "Terbatas",
    "jam_minggu" => "Tutup",
    "status_minggu" => "Tutup",
    "holidays" => ["17 Agu 2026", "25 Des 2026", "1 Jan 2027"],
];

$config = $defaultConfig;
$targetSettingsTable = null;

if (isset($conn) && $conn instanceof mysqli) {
    $uCols = settingsColsSet($conn, "users");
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

    if (settingsTableExists($conn, "system_settings")) {
        $targetSettingsTable = "system_settings";
    } elseif (settingsTableExists($conn, "settings")) {
        $targetSettingsTable = "settings";
    } else {
        $conn->query("
            CREATE TABLE IF NOT EXISTS system_settings (
                setting_key VARCHAR(100) PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $targetSettingsTable = "system_settings";
    }

    if ($targetSettingsTable !== null) {
        $sCols = settingsColsSet($conn, $targetSettingsTable);
        if (isset($sCols["setting_key"]) && isset($sCols["setting_value"])) {
            $resS = $conn->query("SELECT setting_key, setting_value FROM `" . $conn->real_escape_string($targetSettingsTable) . "`");
            if ($resS) {
                while ($sr = $resS->fetch_assoc()) {
                    $k = (string) ($sr["setting_key"] ?? "");
                    $v = (string) ($sr["setting_value"] ?? "");
                    if ($k === "holidays_json") {
                        $decoded = json_decode($v, true);
                        if (is_array($decoded)) {
                            $config["holidays"] = array_values(array_filter(array_map("strval", $decoded)));
                        }
                    } elseif (array_key_exists($k, $config) && $k !== "holidays") {
                        $config[$k] = $v;
                    }
                }
            }
        } elseif (isset($sCols["key_name"]) && isset($sCols["val"])) {
            $resS = $conn->query("SELECT key_name, val FROM `" . $conn->real_escape_string($targetSettingsTable) . "`");
            if ($resS) {
                while ($sr = $resS->fetch_assoc()) {
                    $k = (string) ($sr["key_name"] ?? "");
                    $v = (string) ($sr["val"] ?? "");
                    if ($k === "holidays_json") {
                        $decoded = json_decode($v, true);
                        if (is_array($decoded)) {
                            $config["holidays"] = array_values(array_filter(array_map("strval", $decoded)));
                        }
                    } elseif (array_key_exists($k, $config) && $k !== "holidays") {
                        $config[$k] = $v;
                    }
                }
            }
        }
    }
}

$flashMsg = "";
$flashType = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "save_settings");

    if ($postAction === "add_holiday") {
        $newHoliday = trim($_POST["new_holiday"] ?? "");
        if ($newHoliday !== "") {
            if (!in_array($newHoliday, $config["holidays"], true)) {
                $config["holidays"][] = $newHoliday;
            }
        }
    } elseif ($postAction === "remove_holiday") {
        $remIdx = (int) ($_POST["holiday_index"] ?? -1);
        if ($remIdx >= 0 && isset($config["holidays"][$remIdx])) {
            unset($config["holidays"][$remIdx]);
            $config["holidays"] = array_values($config["holidays"]);
        }
    }

    $fieldsToSave = [
        "durasi_maksimal" => trim($_POST["durasi_maksimal"] ?? $config["durasi_maksimal"]),
        "batas_approval" => trim($_POST["batas_approval"] ?? $config["batas_approval"]),
        "booking_maks" => trim($_POST["booking_maks"] ?? $config["booking_maks"]),
        "kuota_per_bulan" => trim($_POST["kuota_per_bulan"] ?? $config["kuota_per_bulan"]),
        "minimal_peserta" => trim($_POST["minimal_peserta"] ?? $config["minimal_peserta"]),
        "batas_pembatalan" => trim($_POST["batas_pembatalan"] ?? $config["batas_pembatalan"]),
        "jam_senin_kamis" => trim($_POST["jam_senin_kamis"] ?? $config["jam_senin_kamis"]),
        "status_senin_kamis" => trim($_POST["status_senin_kamis"] ?? $config["status_senin_kamis"]),
        "jam_jumat" => trim($_POST["jam_jumat"] ?? $config["jam_jumat"]),
        "status_jumat" => trim($_POST["status_jumat"] ?? $config["status_jumat"]),
        "jam_sabtu" => trim($_POST["jam_sabtu"] ?? $config["jam_sabtu"]),
        "status_sabtu" => trim($_POST["status_sabtu"] ?? $config["status_sabtu"]),
        "jam_minggu" => trim($_POST["jam_minggu"] ?? $config["jam_minggu"]),
        "status_minggu" => trim($_POST["status_minggu"] ?? $config["status_minggu"]),
    ];

    foreach ($fieldsToSave as $fk => $fv) {
        if ($fv !== "") {
            $config[$fk] = $fv;
        }
    }

    if (isset($conn) && $conn instanceof mysqli && $targetSettingsTable !== null) {
        $sCols = settingsColsSet($conn, $targetSettingsTable);
        $toPersist = $fieldsToSave;
        $toPersist["holidays_json"] = json_encode($config["holidays"], JSON_UNESCAPED_UNICODE);

        if (isset($sCols["setting_key"]) && isset($sCols["setting_value"])) {
            $stUp = $conn->prepare("
                INSERT INTO `" . $conn->real_escape_string($targetSettingsTable) . "` (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            if ($stUp) {
                foreach ($toPersist as $pk => $pv) {
                    $stUp->bind_param("ss", $pk, $pv);
                    $stUp->execute();
                }
                $stUp->close();
            }
        } elseif (isset($sCols["key_name"]) && isset($sCols["val"])) {
            $stUp = $conn->prepare("
                INSERT INTO `" . $conn->real_escape_string($targetSettingsTable) . "` (key_name, val)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE val = VALUES(val)
            ");
            if ($stUp) {
                foreach ($toPersist as $pk => $pv) {
                    $stUp->bind_param("ss", $pk, $pv);
                    $stUp->execute();
                }
                $stUp->close();
            }
        }

        settingsLogActivity($conn, $adminId, $adminName, "Memperbarui konfigurasi pengaturan sistem laboratorium");
        $flashMsg = "Pengaturan sistem berhasil disimpan ke database.";
        $flashType = "success";
    }
}

$active_menu = "pengaturan";
$breadcrumb_parent = [
    "Dashboard Admin" => "dashboard.php",
];
$breadcrumb_current = "Pengaturan";
$search_action = "dashboard.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Sistem - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-pengaturan.css">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="settings-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <form action="pengaturan.php" method="POST" class="settings-form" id="settingsMainForm">
                    <input type="hidden" name="action" id="settingsFormAction" value="save_settings">
                    <input type="hidden" name="holiday_index" id="holidayIndexInput" value="-1">

                    <div class="page-header-row">
                        <div class="header-text">
                            <h2>Pengaturan Sistem</h2>
                            <p>Konfigurasi operasional, aturan booking, dan hak akses.</p>
                        </div>
                        <button type="submit" class="btn-save-settings">
                            Simpan Pengaturan
                        </button>
                    </div>

                    <div class="settings-main-grid">
                        <!-- LEFT COLUMN: JAM OPERASIONAL & ATURAN PEMINJAMAN -->
                        <div class="left-settings-column">
                            <!-- CARD 1: JAM OPERASIONAL -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Jam Operasional</h3>
                                    <p>Berlaku untuk seluruh laboratorium kecuali diatur khusus.</p>
                                </div>

                                <div class="operating-hours-list">
                                    <div class="hours-row">
                                        <span class="day-label">Senin - Kamis</span>
                                        <input type="text" name="jam_senin_kamis" class="hours-inline-input" value="<?= htmlspecialchars((string) $config["jam_senin_kamis"], ENT_QUOTES, "UTF-8") ?>">
                                        <select name="status_senin_kamis" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_senin_kamis"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="hours-row">
                                        <span class="day-label">Jumat</span>
                                        <input type="text" name="jam_jumat" class="hours-inline-input" value="<?= htmlspecialchars((string) $config["jam_jumat"], ENT_QUOTES, "UTF-8") ?>">
                                        <select name="status_jumat" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_jumat"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="hours-row">
                                        <span class="day-label">Sabtu</span>
                                        <input type="text" name="jam_sabtu" class="hours-inline-input" value="<?= htmlspecialchars((string) $config["jam_sabtu"], ENT_QUOTES, "UTF-8") ?>">
                                        <select name="status_sabtu" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_sabtu"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="hours-row">
                                        <span class="day-label">Minggu / Libur</span>
                                        <input type="text" name="jam_minggu" class="hours-inline-input" value="<?= htmlspecialchars((string) $config["jam_minggu"], ENT_QUOTES, "UTF-8") ?>">
                                        <select name="status_minggu" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_minggu"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- CARD 2: ATURAN PEMINJAMAN -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Aturan Peminjaman</h3>
                                    <p>Batas dan SLA yang dipakai sistem.</p>
                                </div>

                                <div class="form-grid-two">
                                    <div class="form-group-admin">
                                        <label for="durasi_maksimal">Durasi maksimal (jam)</label>
                                        <input type="text" id="durasi_maksimal" name="durasi_maksimal" value="<?= htmlspecialchars((string) $config["durasi_maksimal"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="batas_approval">Batas approval (jam)</label>
                                        <input type="text" id="batas_approval" name="batas_approval" value="<?= htmlspecialchars((string) $config["batas_approval"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="booking_maks">Booking maks. ke depan</label>
                                        <input type="text" id="booking_maks" name="booking_maks" value="<?= htmlspecialchars((string) $config["booking_maks"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="kuota_per_bulan">Kuota per pengguna / bulan</label>
                                        <input type="text" id="kuota_per_bulan" name="kuota_per_bulan" value="<?= htmlspecialchars((string) $config["kuota_per_bulan"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="minimal_peserta">Minimal peserta</label>
                                        <input type="text" id="minimal_peserta" name="minimal_peserta" value="<?= htmlspecialchars((string) $config["minimal_peserta"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                    <div class="form-group-admin">
                                        <label for="batas_pembatalan">Batas pembatalan (jam)</label>
                                        <input type="text" id="batas_pembatalan" name="batas_pembatalan" value="<?= htmlspecialchars((string) $config["batas_pembatalan"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- RIGHT COLUMN: HARI LIBUR, PERAN & SESI AKUN -->
                        <div class="right-settings-column">
                            <!-- CARD 1: HARI LIBUR AKADEMIK -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Hari Libur Akademik</h3>
                                    <p>Tanggal yang otomatis menutup semua slot.</p>
                                </div>

                                <div class="holiday-chips-wrapper">
                                    <?php foreach ($config["holidays"] as $idx => $hDate): ?>
                                        <span class="holiday-chip">
                                            <span><?= htmlspecialchars((string) $hDate, ENT_QUOTES, "UTF-8") ?></span>
                                            <button type="button" class="btn-remove-holiday" data-idx="<?= (int) $idx ?>" title="Hapus tanggal">&times;</button>
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <div class="holiday-add-row">
                                    <input type="text" name="new_holiday" id="newHolidayInput" placeholder="Contoh: 1 Mei 2027">
                                    <button type="button" class="btn-add-holiday" id="btnAddHoliday">+ Tambah</button>
                                </div>
                            </div>

                            <!-- CARD 2: PERAN & HAK AKSES -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Peran &amp; Hak Akses</h3>
                                </div>

                                <div class="roles-permission-list">
                                    <div class="role-item">
                                        <strong class="role-name">Administrator</strong>
                                        <span class="role-access">Akses penuh</span>
                                    </div>
                                    <div class="role-item">
                                        <strong class="role-name">Koordinator Lab</strong>
                                        <span class="role-access">Approval &amp; laporan</span>
                                    </div>
                                    <div class="role-item">
                                        <strong class="role-name">Mahasiswa / Dosen</strong>
                                        <span class="role-access">Booking &amp; logbook</span>
                                    </div>
                                </div>
                            </div>

                            <!-- CARD 3: SESI AKUN / LOGOUT -->
                            <div class="settings-card logout-settings-card">
                                <div class="logout-text-box">
                                    <h3>Sesi Akun</h3>
                                    <p>Keluar dari akun administrator.</p>
                                </div>
                                <a href="../logout.php" class="btn-logout-yellow">Logout</a>
                            </div>
                        </div>
                    </div>
                </form>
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
            const form = document.getElementById('settingsMainForm');
            const actionInput = document.getElementById('settingsFormAction');
            const holidayIdxInput = document.getElementById('holidayIndexInput');
            const newHolidayInput = document.getElementById('newHolidayInput');
            const btnAddHoliday = document.getElementById('btnAddHoliday');

            if (btnAddHoliday && form && actionInput && newHolidayInput) {
                btnAddHoliday.addEventListener('click', function () {
                    if (newHolidayInput.value.trim() === '') {
                        newHolidayInput.focus();
                        return;
                    }
                    actionInput.value = 'add_holiday';
                    form.submit();
                });
            }

            document.querySelectorAll('.btn-remove-holiday').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!form || !actionInput || !holidayIdxInput) return;
                    holidayIdxInput.value = btn.getAttribute('data-idx') || '-1';
                    actionInput.value = 'remove_holiday';
                    form.submit();
                });
            });
        });
    </script>
</body>
</html>