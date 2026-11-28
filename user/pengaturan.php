<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

$userData = [
    "id"          => $userId,
    "nama"        => (string) ($_SESSION["nama"] ?? $_SESSION["name"] ?? "Jatna Angga Pratama"),
    "nim"         => (string) ($_SESSION["nim"] ?? $_SESSION["identity_number"] ?? "244110601130"),
    "email"       => (string) ($_SESSION["email"] ?? "jatna.angga@mhs.uinsaizu.ac.id"),
    "whatsapp"    => (string) ($_SESSION["no_hp"] ?? $_SESSION["whatsapp"] ?? "081234567890"),
    "prodi"       => (string) ($_SESSION["prodi"] ?? "Informatika"),
    "kelas"       => (string) ($_SESSION["kelas"] ?? "5 Informatika C"),
    "role"        => (string) ($_SESSION["role"] ?? "Mahasiswa"),
    "foto_profil" => (string) ($_SESSION["foto_profil"] ?? ""),
];

$userCols = [];
if (isset($conn) && $conn instanceof mysqli) {
    $checkUsers = $conn->query("SHOW TABLES LIKE 'users'");
    if ($checkUsers && $checkUsers->num_rows > 0) {
        $cRes = $conn->query("SHOW COLUMNS FROM users");
        if ($cRes) {
            while ($cRow = $cRes->fetch_assoc()) {
                $userCols[strtolower((string) $cRow["Field"])] = true;
            }
        }

        if ($userId > 0) {
            $stU = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
            if ($stU) {
                $stU->bind_param("i", $userId);
                $stU->execute();
                $rowU = $stU->get_result()->fetch_assoc();
                $stU->close();

                if ($rowU) {
                    $userData["nama"] = (string) ($rowU["nama"] ?? $rowU["nama_lengkap"] ?? $userData["nama"]);
                    $userData["nim"] = (string) ($rowU["nim"] ?? $rowU["nim_nip"] ?? $rowU["identity_number"] ?? $userData["nim"]);
                    $userData["email"] = (string) ($rowU["email"] ?? $userData["email"]);
                    $userData["whatsapp"] = (string) ($rowU["no_hp"] ?? $rowU["whatsapp"] ?? $rowU["telepon"] ?? $userData["whatsapp"]);
                    $userData["prodi"] = (string) ($rowU["prodi"] ?? $rowU["program_studi"] ?? $userData["prodi"]);
                    $userData["kelas"] = (string) ($rowU["kelas"] ?? $userData["kelas"]);
                    $userData["role"] = ucfirst(strtolower((string) ($rowU["role"] ?? $userData["role"])));
                    $userData["foto_profil"] = (string) ($rowU["foto_profil"] ?? $rowU["avatar"] ?? $userData["foto_profil"]);
                }
            }
        }
    }
}

$prefs = [
    "email_reminder" => 1,
    "booking_status" => 1,
    "lab_announcement" => 0,
];

if (isset($conn) && $conn instanceof mysqli) {
    $conn->query("
        CREATE TABLE IF NOT EXISTS user_preferences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            email_reminder TINYINT(1) NOT NULL DEFAULT 1,
            booking_status TINYINT(1) NOT NULL DEFAULT 1,
            lab_announcement TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if ($userId > 0) {
        $stP = $conn->prepare("SELECT email_reminder, booking_status, lab_announcement FROM user_preferences WHERE user_id = ? LIMIT 1");
        if ($stP) {
            $stP->bind_param("i", $userId);
            $stP->execute();
            $rowP = $stP->get_result()->fetch_assoc();
            $stP->close();
            if ($rowP) {
                $prefs["email_reminder"] = (int) ($rowP["email_reminder"] ?? 1);
                $prefs["booking_status"] = (int) ($rowP["booking_status"] ?? 1);
                $prefs["lab_announcement"] = (int) ($rowP["lab_announcement"] ?? 0);
            }
        }
    } elseif (isset($_SESSION["simlab_prefs"]) && is_array($_SESSION["simlab_prefs"])) {
        $prefs = array_merge($prefs, $_SESSION["simlab_prefs"]);
    }
}

$flashMsg = "";
$flashType = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "");

    if ($postAction === "update_profile_prefs") {
        $waInput = trim($_POST["whatsapp"] ?? $userData["whatsapp"]);
        $emailRem = isset($_POST["email_reminder"]) ? 1 : 0;
        $bookStat = isset($_POST["booking_status"]) ? 1 : 0;
        $labAnn   = isset($_POST["lab_announcement"]) ? 1 : 0;

        $userData["whatsapp"] = $waInput;
        $prefs["email_reminder"] = $emailRem;
        $prefs["booking_status"] = $bookStat;
        $prefs["lab_announcement"] = $labAnn;
        $_SESSION["simlab_prefs"] = $prefs;
        $_SESSION["no_hp"] = $waInput;

        if (isset($conn) && $conn instanceof mysqli && $userId > 0) {
            foreach (["no_hp", "whatsapp"] as $waCol) {
                if (isset($userCols[$waCol])) {
                    $stWa = $conn->prepare("UPDATE users SET {$waCol} = ? WHERE id = ?");
                    if ($stWa) {
                        $stWa->bind_param("si", $waInput, $userId);
                        $stWa->execute();
                        $stWa->close();
                    }
                    break;
                }
            }

            $stUpP = $conn->prepare("
                INSERT INTO user_preferences (user_id, email_reminder, booking_status, lab_announcement)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    email_reminder = VALUES(email_reminder),
                    booking_status = VALUES(booking_status),
                    lab_announcement = VALUES(lab_announcement)
            ");
            if ($stUpP) {
                $stUpP->bind_param("iiii", $userId, $emailRem, $bookStat, $labAnn);
                $stUpP->execute();
                $stUpP->close();
            }
        }

        $flashMsg = "Perubahan kontak dan preferensi notifikasi berhasil disimpan.";
        $flashType = "success";
    } elseif ($postAction === "change_password") {
        $passBaru = (string) ($_POST["password_baru"] ?? "");
        $passKonf = (string) ($_POST["konfirmasi_password"] ?? "");

        if ($passBaru === "" || strlen($passBaru) < 6) {
            $flashMsg = "Password baru minimal 6 karakter.";
            $flashType = "error";
        } elseif ($passBaru !== $passKonf) {
            $flashMsg = "Konfirmasi password tidak cocok dengan password baru.";
            $flashType = "error";
        } else {
            $updatedPass = false;
            if (isset($conn) && $conn instanceof mysqli && $userId > 0) {
                $hash = password_hash($passBaru, PASSWORD_BCRYPT);
                foreach (["password", "password_hash"] as $pCol) {
                    if (isset($userCols[$pCol])) {
                        $stPw = $conn->prepare("UPDATE users SET {$pCol} = ? WHERE id = ?");
                        if ($stPw) {
                            $stPw->bind_param("si", $hash, $userId);
                            if ($stPw->execute()) {
                                $updatedPass = true;
                            }
                            $stPw->close();
                        }
                        break;
                    }
                }
            }

            if ($updatedPass || $userId === 0) {
                $flashMsg = "Password akun berhasil diperbarui.";
                $flashType = "success";
            } else {
                $flashMsg = "Password divalidasi. Pastikan kolom password tersedia pada tabel users.";
                $flashType = "info";
            }
        }
    } elseif ($postAction === "upload_avatar") {
        if (!isset($_FILES["foto_profil"]) || (int) ($_FILES["foto_profil"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $flashMsg = "Silakan pilih file gambar (JPG, PNG, atau WEBP) terlebih dahulu.";
            $flashType = "error";
        } else {
            $tmpPath = (string) $_FILES["foto_profil"]["tmp_name"];
            $origName = (string) $_FILES["foto_profil"]["name"];
            $sizeBytes = (int) $_FILES["foto_profil"]["size"];
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExt = ["jpg", "jpeg", "png", "webp"];

            if (!in_array($ext, $allowedExt, true)) {
                $flashMsg = "Format foto harus JPG, JPEG, PNG, atau WEBP.";
                $flashType = "error";
            } elseif ($sizeBytes > 2 * 1024 * 1024) {
                $flashMsg = "Ukuran foto maksimal 2 MB.";
                $flashType = "error";
            } else {
                $uploadDir = __DIR__ . "/../assets/uploads/avatars";
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0775, true);
                }

                $newFileName = "avatar_" . ($userId > 0 ? $userId : "guest") . "_" . time() . "." . $ext;
                $destPath = $uploadDir . "/" . $newFileName;
                $relPath = "../assets/uploads/avatars/" . $newFileName;

                if (move_uploaded_file($tmpPath, $destPath)) {
                    $userData["foto_profil"] = $relPath;
                    $_SESSION["foto_profil"] = $relPath;

                    if (isset($conn) && $conn instanceof mysqli && $userId > 0) {
                        if (!isset($userCols["foto_profil"])) {
                            $conn->query("ALTER TABLE users ADD COLUMN foto_profil VARCHAR(255) NULL");
                            $userCols["foto_profil"] = true;
                        }
                        $stAv = $conn->prepare("UPDATE users SET foto_profil = ? WHERE id = ?");
                        if ($stAv) {
                            $stAv->bind_param("si", $relPath, $userId);
                            $stAv->execute();
                            $stAv->close();
                        }
                    }

                    $flashMsg = "Foto profil berhasil diperbarui.";
                    $flashType = "success";
                } else {
                    $flashMsg = "Gagal mengunggah file foto profil.";
                    $flashType = "error";
                }
            }
        }
    }
}

$words = preg_split('/\s+/', trim((string) $userData["nama"]));
$initials = "JA";
if ($words && count($words) >= 2) {
    $initials = strtoupper(substr($words[0], 0, 1) . substr($words[count($words) - 1], 0, 1));
} elseif ($words && !empty($words[0])) {
    $initials = strtoupper(substr($words[0], 0, 2));
}

$active_menu = "pengaturan";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Akun Saya" => "pengaturan.php"];
$breadcrumb_current = "Profil";
$search_action = "lab_list.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil &amp; Pengaturan Akun - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/pengaturan.css">
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="pengaturan-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Profil &amp; Pengaturan Akun</h2>
                        <p>Kelola data pribadi, keamanan, dan preferensi notifikasi.</p>
                    </div>
                </div>

                <div class="profile-layout-grid">
                    <div class="left-profile-column">
                        <!-- CARD 1: PROFIL PENGGUNA -->
                        <div class="settings-card">
                            <div class="card-title-box">
                                <h3>Profil Pengguna</h3>
                                <p>Data ini tersinkron dengan sistem akademik kampus.</p>
                            </div>

                            <form action="pengaturan.php" method="POST" class="profile-form" id="profilePrefsForm">
                                <input type="hidden" name="action" value="update_profile_prefs">
                                <div class="form-grid-two">
                                    <div class="form-group">
                                        <label for="nama_lengkap">Nama Lengkap</label>
                                        <input type="text" id="nama_lengkap" name="nama_lengkap" value="<?= htmlspecialchars($userData["nama"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                    <div class="form-group">
                                        <label for="nim">NIM</label>
                                        <input type="text" id="nim" name="nim" value="<?= htmlspecialchars($userData["nim"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                    <div class="form-group">
                                        <label for="email">Email Institusi</label>
                                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($userData["email"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                    <div class="form-group">
                                        <label for="whatsapp">Nomor WhatsApp</label>
                                        <input type="text" id="whatsapp" name="whatsapp" value="<?= htmlspecialchars($userData["whatsapp"], ENT_QUOTES, "UTF-8") ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="prodi">Program Studi</label>
                                        <input type="text" id="prodi" name="prodi" value="<?= htmlspecialchars($userData["prodi"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                    <div class="form-group">
                                        <label for="kelas">Kelas</label>
                                        <input type="text" id="kelas" name="kelas" value="<?= htmlspecialchars($userData["kelas"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- CARD 2: KEAMANAN AKUN -->
                        <div class="settings-card">
                            <div class="card-title-box">
                                <h3>Keamanan Akun</h3>
                                <p>Ganti password secara berkala.</p>
                            </div>

                            <form action="pengaturan.php" method="POST" class="security-form">
                                <input type="hidden" name="action" value="change_password">
                                <div class="form-grid-two">
                                    <div class="form-group">
                                        <label for="password_baru">Password Baru</label>
                                        <input type="password" id="password_baru" name="password_baru" placeholder="Masukkan password baru">
                                    </div>
                                    <div class="form-group">
                                        <label for="konfirmasi_password">Konfirmasi Password</label>
                                        <input type="password" id="konfirmasi_password" name="konfirmasi_password" placeholder="Ulangi password baru">
                                    </div>
                                </div>

                                <div class="form-action-right">
                                    <button type="submit" class="btn-save">Simpan</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="right-profile-column">
                        <!-- CARD 1: FOTO PROFIL -->
                        <div class="settings-card text-center">
                            <?php if ($userData["foto_profil"] !== ""): ?>
                                <img src="<?= htmlspecialchars($userData["foto_profil"], ENT_QUOTES, "UTF-8") ?>" alt="Foto Profil" class="avatar-large-img">
                            <?php else: ?>
                                <div class="avatar-large-circle"><?= htmlspecialchars($initials, ENT_QUOTES, "UTF-8") ?></div>
                            <?php endif; ?>

                            <h3 class="user-display-name"><?= htmlspecialchars($userData["nama"], ENT_QUOTES, "UTF-8") ?></h3>
                            <span class="user-display-role"><?= htmlspecialchars($userData["role"] . " | " . $userData["prodi"], ENT_QUOTES, "UTF-8") ?></span>

                            <form action="pengaturan.php" method="POST" enctype="multipart/form-data" id="avatarUploadForm">
                                <input type="hidden" name="action" value="upload_avatar">
                                <input type="file" id="fotoProfilInput" name="foto_profil" accept="image/jpeg,image/png,image/webp" style="display:none;">
                                <button type="button" class="btn-change-photo" id="btnPickPhoto">Ganti Foto Profil</button>
                            </form>
                        </div>

                        <!-- CARD 2: PREFERENSI NOTIFIKASI -->
                        <div class="settings-card">
                            <h3 class="card-subtitle">Preferensi Notifikasi</h3>
                            <div class="toggle-list">
                                <div class="toggle-item">
                                    <span class="toggle-label">Email pengingat jadwal</span>
                                    <label class="switch">
                                        <input type="checkbox" name="email_reminder" form="profilePrefsForm" value="1" <?= (int) $prefs["email_reminder"] === 1 ? "checked" : "" ?>>
                                        <span class="slider"></span>
                                    </label>
                                </div>
                                <div class="toggle-item">
                                    <span class="toggle-label">Notifikasi status booking</span>
                                    <label class="switch">
                                        <input type="checkbox" name="booking_status" form="profilePrefsForm" value="1" <?= (int) $prefs["booking_status"] === 1 ? "checked" : "" ?>>
                                        <span class="slider"></span>
                                    </label>
                                </div>
                                <div class="toggle-item">
                                    <span class="toggle-label">Pengumuman laboratorium</span>
                                    <label class="switch">
                                        <input type="checkbox" name="lab_announcement" form="profilePrefsForm" value="1" <?= (int) $prefs["lab_announcement"] === 1 ? "checked" : "" ?>>
                                        <span class="slider"></span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-action-right" style="margin-top: 18px;">
                                <button type="submit" form="profilePrefsForm" class="btn-save-pref">Simpan Preferensi</button>
                            </div>
                        </div>

                        <!-- CARD 3: NOTICE LOCK AKADEMIK -->
                        <div class="notice-lock-card">
                            <i class="fa-solid fa-lock icon-lock"></i>
                            <span>Data akademik terkunci oleh admin.</span>
                        </div>

                        <!-- CARD 4: SESI AKUN / LOGOUT -->
                        <div class="settings-card logout-card">
                            <div class="logout-text-box">
                                <h3>Sesi Akun</h3>
                                <p>Keluar dari akun ini.</p>
                            </div>
                            <a href="../logout.php" class="btn-logout">Logout</a>
                        </div>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">
                    &copy; 2026 SIMLAB SAINTEK UIN SAIZU. All rights reserved.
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
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const btnPickPhoto = document.getElementById('btnPickPhoto');
            const fotoInput = document.getElementById('fotoProfilInput');
            const avatarForm = document.getElementById('avatarUploadForm');

            if (btnPickPhoto && fotoInput && avatarForm) {
                btnPickPhoto.addEventListener('click', function () {
                    fotoInput.click();
                });
                fotoInput.addEventListener('change', function () {
                    if (fotoInput.files && fotoInput.files.length > 0) {
                        avatarForm.submit();
                    }
                });
            }
        });
    </script>
</body>
</html>