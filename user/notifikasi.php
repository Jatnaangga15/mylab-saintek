<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

$hasDbNotif = false;
if (isset($conn) && $conn instanceof mysqli) {
    $conn->query("
        CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            booking_id INT NULL,
            tipe VARCHAR(40) NOT NULL DEFAULT 'info',
            judul VARCHAR(180) NOT NULL,
            pesan TEXT NOT NULL,
            link_url VARCHAR(255) NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $existingCols = [];
    $colRes = $conn->query("SHOW COLUMNS FROM notifications");
    if ($colRes) {
        while ($c = $colRes->fetch_assoc()) {
            $existingCols[strtolower((string) $c["Field"])] = true;
        }
    }

    $alterCols = [
        "user_id"    => "ALTER TABLE notifications ADD COLUMN user_id INT NULL AFTER id",
        "booking_id" => "ALTER TABLE notifications ADD COLUMN booking_id INT NULL",
        "tipe"       => "ALTER TABLE notifications ADD COLUMN tipe VARCHAR(40) NOT NULL DEFAULT 'info'",
        "judul"      => "ALTER TABLE notifications ADD COLUMN judul VARCHAR(180) NOT NULL DEFAULT ''",
        "pesan"      => "ALTER TABLE notifications ADD COLUMN pesan TEXT NULL",
        "link_url"   => "ALTER TABLE notifications ADD COLUMN link_url VARCHAR(255) NULL",
        "is_read"    => "ALTER TABLE notifications ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0",
        "created_at" => "ALTER TABLE notifications ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
    ];
    foreach ($alterCols as $colName => $sqlAlt) {
        if (!isset($existingCols[$colName])) {
            $conn->query($sqlAlt);
            $existingCols[$colName] = true;
        }
    }

    // Hapus otomatis notifikasi lebih dari 30 hari
    $conn->query("DELETE FROM notifications WHERE created_at < (NOW() - INTERVAL 30 DAY)");

    // Sinkronisasi status booking (ACC / Ditolak) ke notifications agar user selalu menerima pemberitahuan
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0 && isset($existingCols["booking_id"], $existingCols["judul"], $existingCols["pesan"])) {
        $bColsRes = $conn->query("SHOW COLUMNS FROM bookings");
        $bCols = [];
        while ($bc = $bColsRes->fetch_assoc()) {
            $bCols[strtolower((string) $bc["Field"])] = true;
        }

        if (isset($bCols["id"], $bCols["status"])) {
            $hasBUser = isset($bCols["user_id"]);
            $hasBLab  = isset($bCols["lab_id"]);
            $joinLab  = $hasBLab ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";
            $selLab   = $hasBLab ? "COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab" : "'Laboratorium Saintek' AS nama_lab";
            $selKeperluan = isset($bCols["keperluan"]) ? "COALESCE(b.keperluan, 'Peminjaman Lab') AS keperluan" : "'Peminjaman Lab' AS keperluan";
            $selTgl   = isset($bCols["tanggal_booking"]) ? "b.tanggal_booking" : "CURDATE() AS tanggal_booking";
            $selUser  = $hasBUser ? "COALESCE(b.user_id, 0) AS b_user_id" : ($userId > 0 ? "{$userId} AS b_user_id" : "0 AS b_user_id");

            $sqlB = "
                SELECT b.id AS booking_id, {$selUser}, b.status, {$selKeperluan}, {$selTgl}, {$selLab}
                FROM bookings b
                {$joinLab}
                WHERE LOWER(TRIM(b.status)) IN ('disetujui', 'approved', 'ditolak', 'rejected')
            ";
            if ($userId > 0 && $hasBUser) {
                $sqlB .= " AND b.user_id = " . (int) $userId;
            }

            $resB = $conn->query($sqlB);
            if ($resB) {
                while ($bRow = $resB->fetch_assoc()) {
                    $bId = (int) ($bRow["booking_id"] ?? 0);
                    $bUid = (int) ($bRow["b_user_id"] ?? 0);
                    $bSt = strtolower(trim((string) ($bRow["status"] ?? "")));
                    $isAcc = in_array($bSt, ["disetujui", "approved"], true);
                    $tipeNotif = $isAcc ? "approved" : "rejected";
                    $judulNotif = $isAcc ? "Peminjaman Lab Disetujui (ACC)" : "Peminjaman Lab Ditolak";
                    $labN = (string) ($bRow["nama_lab"] ?? "Laboratorium Saintek");
                    $kegN = (string) ($bRow["keperluan"] ?? "Peminjaman Lab");
                    $tglN = (string) ($bRow["tanggal_booking"] ?? "");
                    $pesanNotif = $isAcc
                        ? "Pengajuan peminjaman {$labN} untuk {$kegN} pada {$tglN} telah disetujui (ACC) oleh Admin."
                        : "Mohon maaf, pengajuan peminjaman {$labN} untuk {$kegN} pada {$tglN} ditolak oleh Admin.";
                    $linkNotif = "detail_status.php?id=" . $bId;

                    $chkSql = "SELECT id FROM notifications WHERE booking_id = ? AND tipe = ?";
                    if ($bUid > 0) {
                        $chkSql .= " AND user_id = ?";
                    }
                    $chkSql .= " LIMIT 1";
                    $stmtChk = $conn->prepare($chkSql);
                    $alreadyExists = false;
                    if ($stmtChk) {
                        if ($bUid > 0) {
                            $stmtChk->bind_param("isi", $bId, $tipeNotif, $bUid);
                        } else {
                            $stmtChk->bind_param("is", $bId, $tipeNotif);
                        }
                        $stmtChk->execute();
                        if ($stmtChk->get_result()->fetch_assoc()) {
                            $alreadyExists = true;
                        }
                        $stmtChk->close();
                    }

                    if (!$alreadyExists) {
                        $stmtInsN = $conn->prepare("
                            INSERT INTO notifications (user_id, booking_id, tipe, judul, pesan, link_url, is_read)
                            VALUES (?, ?, ?, ?, ?, ?, 0)
                        ");
                        if ($stmtInsN) {
                            $uParam = $bUid > 0 ? $bUid : ($userId > 0 ? $userId : null);
                            $stmtInsN->bind_param("iissss", $uParam, $bId, $tipeNotif, $judulNotif, $pesanNotif, $linkNotif);
                            $stmtInsN->execute();
                            $stmtInsN->close();
                        }
                    }
                }
            }
        }
    }

    // Tangani aksi POST (mark_read, mark_all_read, ajax_poll)
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $act = trim($_POST["action"] ?? "");

        if ($act === "mark_read" && isset($existingCols["is_read"])) {
            $nid = (int) ($_POST["notif_id"] ?? 0);
            if ($nid > 0) {
                if ($userId > 0 && isset($existingCols["user_id"])) {
                    $stR = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
                    if ($stR) {
                        $stR->bind_param("ii", $nid, $userId);
                        $stR->execute();
                        $stR->close();
                    }
                } else {
                    $stR = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
                    if ($stR) {
                        $stR->bind_param("i", $nid);
                        $stR->execute();
                        $stR->close();
                    }
                }
            }
        } elseif ($act === "mark_all_read" && isset($existingCols["is_read"])) {
            if ($userId > 0 && isset($existingCols["user_id"])) {
                $stAll = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
                if ($stAll) {
                    $stAll->bind_param("i", $userId);
                    $stAll->execute();
                    $stAll->close();
                }
            } else {
                $conn->query("UPDATE notifications SET is_read = 1");
            }
        }
    }
}

$notifications = [];
if (isset($conn) && $conn instanceof mysqli) {
    $sqlGet = "SELECT * FROM notifications";
    if ($userId > 0) {
        $sqlGet .= " WHERE user_id = " . (int) $userId . " OR user_id IS NULL";
    }
    $sqlGet .= " ORDER BY created_at DESC, id DESC";
    $resGet = $conn->query($sqlGet);
    if ($resGet) {
        while ($rowN = $resGet->fetch_assoc()) {
            $hasDbNotif = true;
            $notifications[] = $rowN;
        }
    }
}

if (!$hasDbNotif && empty($notifications)) {
    $notifications = [
        [
            "id" => 1,
            "tipe" => "approved",
            "judul" => "Peminjaman Lab Disetujui",
            "pesan" => "Pengajuan peminjaman Lab Kimia Dasar untuk Praktikum Kimia Organik pada 25 Mei 2024 telah disetujui oleh Admin.",
            "link_url" => "status_booking.php",
            "is_read" => 0,
            "created_at" => date("Y-m-d H:i:s", strtotime("-10 minutes")),
        ],
        [
            "id" => 2,
            "tipe" => "reminder",
            "judul" => "Pemeliharaan Sistem Terjadwal",
            "pesan" => "Sistem SIMLAB akan melakukan maintenance pada hari Sabtu, 20 Mei 2024 pukul 23.00 WIB. Layanan booking tidak tersedia selama 2 jam.",
            "link_url" => "",
            "is_read" => 0,
            "created_at" => date("Y-m-d H:i:s", strtotime("-2 hours")),
        ],
        [
            "id" => 3,
            "tipe" => "reminder",
            "judul" => "Pengingat: Pengembalian Alat",
            "pesan" => "Mohon segera lakukan pelaporan kondisi lab dan pastikan semua alat di Lab Biologi telah dibersihkan setelah penggunaan hari ini.",
            "link_url" => "kondisi_lab.php",
            "is_read" => 1,
            "created_at" => date("Y-m-d H:i:s", strtotime("-5 hours")),
        ],
        [
            "id" => 4,
            "tipe" => "rejected",
            "judul" => "Peminjaman Lab Ditolak",
            "pesan" => "Mohon maaf, pengajuan Lab Komputer 1 pada 22 Mei ditolak karena bentrok dengan jadwal ujian fakultas.",
            "link_url" => "status_booking.php",
            "is_read" => 1,
            "created_at" => date("Y-m-d H:i:s", strtotime("-1 day")),
        ],
        [
            "id" => 5,
            "tipe" => "info",
            "judul" => "Verifikasi Akun Berhasil",
            "pesan" => "Selamat! Akun Mahasiswa Anda telah terverifikasi. Anda sekarang dapat melakukan booking laboratorium secara mandiri.",
            "link_url" => "",
            "is_read" => 1,
            "created_at" => date("Y-m-d H:i:s", strtotime("-2 days")),
        ],
    ];
}

$unreadCount = 0;
foreach ($notifications as $nItem) {
    if ((int) ($nItem["is_read"] ?? 0) === 0) {
        $unreadCount++;
    }
}

function formatWaktuRelatif(?string $tsStr): string
{
    if (!$tsStr) {
        return "Baru saja";
    }
    $ts = strtotime($tsStr);
    if (!$ts) {
        return $tsStr;
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return "Baru saja";
    }
    if ($diff < 3600) {
        return floor($diff / 60) . " menit yang lalu";
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . " jam yang lalu";
    }
    if ($diff < 172800) {
        return "Kemarin, " . date("H:i", $ts);
    }
    return floor($diff / 86400) . " hari yang lalu";
}

$active_menu = "notifikasi";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Lab Saya" => "lab_list.php"];
$breadcrumb_current = "Notifikasi";
$search_action = "lab_list.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/notifikasi.css">
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <div class="notif-header-row">
                    <div class="header-title-box">
                        <div class="title-with-badge">
                            <h2>Notifikasi</h2>
                            <span class="badge-new-count" id="badgeNewCount" <?= $unreadCount <= 0 ? 'style="display:none;"' : "" ?>>
                                <?= (int) $unreadCount ?> BARU
                            </span>
                        </div>
                        <p>Pusat informasi pembaruan status booking laboratorium dan pengumuman resmi dari Admin SIMLAB SAINTEK.</p>
                    </div>

                    <div class="header-actions">
                        <button type="button" class="btn-device-notify" id="btnEnableDeviceNotify" title="Aktifkan notifikasi di perangkat Anda">
                            <i class="fa-solid fa-bell"></i> <span id="deviceNotifyLabel">Notifikasi Perangkat</span>
                        </button>

                        <form method="POST" action="notifikasi.php" id="markAllReadForm" style="display:inline;">
                            <input type="hidden" name="action" value="mark_all_read">
                            <button type="submit" class="btn-mark-all-read" id="btnMarkAllRead">
                                <i class="fa-solid fa-check"></i> Tandai Semua Sudah Baca
                            </button>
                        </form>

                        <a href="pengaturan.php" class="btn-settings-icon" title="Pengaturan Notifikasi">
                            <i class="fa-solid fa-gear"></i>
                        </a>
                    </div>
                </div>

                <div class="notif-card-panel">
                    <div class="notif-filter-bar">
                        <div class="filter-tabs" id="notifFilterTabs">
                            <button type="button" class="tab-btn active" data-tab="semua">Semua</button>
                            <button type="button" class="tab-btn" data-tab="unread">Belum Dibaca</button>
                            <button type="button" class="tab-btn" data-tab="approved">Disetujui</button>
                            <button type="button" class="tab-btn" data-tab="rejected">Ditolak</button>
                        </div>

                        <div class="filter-controls-right">
                            <div class="notif-search-box">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="notifSearchInput" placeholder="Cari notifikasi...">
                            </div>
                            <button type="button" class="btn-filter-icon" id="btnToggleNotifSort" data-order="desc" title="Urutkan Waktu">
                                <i class="fa-solid fa-sliders"></i>
                            </button>
                        </div>
                    </div>

                    <div class="notif-list" id="notifList">
                        <?php foreach ($notifications as $n): ?>
                            <?php
                                $nid = (int) ($n["id"] ?? 0);
                                $isUnread = ((int) ($n["is_read"] ?? 0) === 0);
                                $tipeRaw = strtolower(trim((string) ($n["tipe"] ?? "info")));
                                $judulStr = (string) ($n["judul"] ?? "Notifikasi SIMLAB");
                                $pesanStr = (string) ($n["pesan"] ?? "");
                                $linkStr = trim((string) ($n["link_url"] ?? ""));
                                $tsRaw = (string) ($n["created_at"] ?? "");
                                $tsUnix = strtotime($tsRaw) ?: time();

                                if ($tipeRaw === "approved" || stripos($judulStr, "disetujui") !== false || stripos($judulStr, "acc") !== false) {
                                    $catType = "approved";
                                    $iconClass = "icon-green";
                                    $iconHtml = '<i class="fa-solid fa-check"></i>';
                                } elseif ($tipeRaw === "rejected" || stripos($judulStr, "ditolak") !== false) {
                                    $catType = "rejected";
                                    $iconClass = "icon-red";
                                    $iconHtml = '<i class="fa-solid fa-xmark"></i>';
                                } elseif ($tipeRaw === "reminder" || stripos($judulStr, "pengingat") !== false || stripos($judulStr, "pemeliharaan") !== false) {
                                    $catType = "reminder";
                                    $iconClass = "icon-orange";
                                    $iconHtml = '<i class="fa-regular fa-circle"></i>';
                                } else {
                                    $catType = "info";
                                    $iconClass = "icon-grey";
                                    $iconHtml = '<i class="fa-solid fa-circle-info"></i>';
                                }

                                $searchText = strtolower($judulStr . " " . $pesanStr . " " . $catType);
                            ?>
                            <div
                                class="notif-item <?= $isUnread ? "unread" : "" ?>"
                                data-id="<?= $nid ?>"
                                data-unread="<?= $isUnread ? "1" : "0" ?>"
                                data-type="<?= htmlspecialchars($catType, ENT_QUOTES, "UTF-8") ?>"
                                data-ts="<?= $tsUnix ?>"
                                data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, "UTF-8") ?>"
                                data-title="<?= htmlspecialchars($judulStr, ENT_QUOTES, "UTF-8") ?>"
                                data-body="<?= htmlspecialchars($pesanStr, ENT_QUOTES, "UTF-8") ?>"
                            >
                                <div class="notif-icon-box <?= $iconClass ?>">
                                    <?= $iconHtml ?>
                                </div>
                                <div class="notif-content">
                                    <div class="notif-item-header">
                                        <h4 class="notif-title"><?= htmlspecialchars($judulStr, ENT_QUOTES, "UTF-8") ?></h4>
                                        <span class="notif-time"><?= htmlspecialchars(formatWaktuRelatif($tsRaw), ENT_QUOTES, "UTF-8") ?></span>
                                    </div>
                                    <p class="notif-desc"><?= htmlspecialchars($pesanStr, ENT_QUOTES, "UTF-8") ?></p>
                                    <?php if ($linkStr !== ""): ?>
                                        <a href="<?= htmlspecialchars($linkStr, ENT_QUOTES, "UTF-8") ?>" class="notif-link">Lihat Detail &rarr;</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="notif-footer-info" id="notifFooterInfo">
                    Menampilkan <?= count($notifications) ?> dari <?= count($notifications) ?> notifikasi total &bull; Notifikasi lama akan dihapus secara otomatis setelah 30 hari.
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
            const tabButtons = Array.from(document.querySelectorAll('#notifFilterTabs .tab-btn'));
            const notifList = document.getElementById('notifList');
            const notifItems = Array.from(document.querySelectorAll('#notifList .notif-item'));
            const searchInput = document.getElementById('notifSearchInput');
            const sortBtn = document.getElementById('btnToggleNotifSort');
            const badgeCount = document.getElementById('badgeNewCount');
            const footerInfo = document.getElementById('notifFooterInfo');
            const btnDeviceNotify = document.getElementById('btnEnableDeviceNotify');
            const deviceNotifyLabel = document.getElementById('deviceNotifyLabel');

            let activeTab = 'semua';
            let searchQuery = '';
            let sortDesc = true;

            function applyNotifFilters() {
                const ordered = notifItems.slice().sort((a, b) => {
                    const ta = Number(a.getAttribute('data-ts') || 0);
                    const tb = Number(b.getAttribute('data-ts') || 0);
                    return sortDesc ? (tb - ta) : (ta - tb);
                });

                let visibleCount = 0;
                ordered.forEach((item) => {
                    notifList.appendChild(item);
                    const isUnread = item.getAttribute('data-unread') === '1';
                    const typeVal = (item.getAttribute('data-type') || '').toLowerCase();
                    const blob = (item.getAttribute('data-search') || '').toLowerCase();

                    let tabMatch = true;
                    if (activeTab === 'unread') {
                        tabMatch = isUnread;
                    } else if (activeTab === 'approved') {
                        tabMatch = (typeVal === 'approved');
                    } else if (activeTab === 'rejected') {
                        tabMatch = (typeVal === 'rejected');
                    }

                    const queryMatch = (searchQuery === '') || blob.includes(searchQuery);
                    if (tabMatch && queryMatch) {
                        item.style.display = 'flex';
                        visibleCount++;
                    } else {
                        item.style.display = 'none';
                    }
                });

                if (footerInfo) {
                    footerInfo.innerHTML = `Menampilkan ${visibleCount} dari ${notifItems.length} notifikasi total &bull; Notifikasi lama akan dihapus secara otomatis setelah 30 hari.`;
                }
            }

            tabButtons.forEach((btn) => {
                btn.addEventListener('click', function () {
                    tabButtons.forEach((b) => b.classList.remove('active'));
                    btn.classList.add('active');
                    activeTab = (btn.getAttribute('data-tab') || 'semua').toLowerCase();
                    applyNotifFilters();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    searchQuery = searchInput.value.trim().toLowerCase();
                    applyNotifFilters();
                });
            }

            if (sortBtn) {
                sortBtn.addEventListener('click', function () {
                    sortDesc = !sortDesc;
                    applyNotifFilters();
                });
            }

            // Tandai satuan dibaca saat diklik & simpan ke database
            notifItems.forEach((item) => {
                item.addEventListener('click', function () {
                    if (item.getAttribute('data-unread') === '1') {
                        item.classList.remove('unread');
                        item.setAttribute('data-unread', '0');

                        const remaining = notifItems.filter((el) => el.getAttribute('data-unread') === '1').length;
                        if (badgeCount) {
                            if (remaining > 0) {
                                badgeCount.textContent = `${remaining} BARU`;
                                badgeCount.style.display = 'inline-block';
                            } else {
                                badgeCount.style.display = 'none';
                            }
                        }

                        const nid = item.getAttribute('data-id');
                        if (nid) {
                            const fd = new FormData();
                            fd.append('action', 'mark_read');
                            fd.append('notif_id', nid);
                            fetch('notifikasi.php', { method: 'POST', body: fd }).catch(() => {});
                        }
                    }
                });
            });

            // Kirim notifikasi ke device / OS user
            function triggerDeviceNotifications() {
                if (!('Notification' in window)) return;
                if (Notification.permission !== 'granted') return;

                const notifiedKey = 'simlab_device_notified_ids';
                let seenIds = [];
                try {
                    seenIds = JSON.parse(localStorage.getItem(notifiedKey) || '[]');
                } catch (e) {
                    seenIds = [];
                }

                const unreadStatusItems = notifItems.filter((el) => {
                    const st = el.getAttribute('data-type');
                    const isUn = el.getAttribute('data-unread') === '1';
                    const idVal = String(el.getAttribute('data-id') || '');
                    return isUn && (st === 'approved' || st === 'rejected') && !seenIds.includes(idVal);
                });

                unreadStatusItems.slice(0, 3).forEach((el) => {
                    const idVal = String(el.getAttribute('data-id') || '');
                    const title = el.getAttribute('data-title') || 'Pembaruan Status Booking';
                    const body = el.getAttribute('data-body') || '';
                    const n = new Notification(title, {
                        body: body,
                        tag: 'simlab-notif-' + idVal
                    });
                    n.onclick = function () {
                        window.focus();
                        const link = el.querySelector('.notif-link');
                        if (link && link.href) window.location.href = link.href;
                    };
                    if (idVal) seenIds.push(idVal);
                });

                try {
                    localStorage.setItem(notifiedKey, JSON.stringify(seenIds.slice(-50)));
                } catch (e) {}
            }

            function updateDeviceButtonLabel() {
                if (!('Notification' in window) || !deviceNotifyLabel) return;
                if (Notification.permission === 'granted') {
                    deviceNotifyLabel.textContent = 'Notifikasi Perangkat Aktif';
                } else if (Notification.permission === 'denied') {
                    deviceNotifyLabel.textContent = 'Notifikasi Diblokir Browser';
                } else {
                    deviceNotifyLabel.textContent = 'Aktifkan Notifikasi Perangkat';
                }
            }

            if (btnDeviceNotify) {
                btnDeviceNotify.addEventListener('click', function () {
                    if (!('Notification' in window)) {
                        alert('Browser pada perangkat ini belum mendukung notifikasi perangkat.');
                        return;
                    }
                    if (Notification.permission === 'granted') {
                        new Notification('SIMLAB SAINTEK UIN SAIZU', {
                            body: 'Notifikasi status booking (ACC / Ditolak) aktif di perangkat Anda.'
                        });
                        updateDeviceButtonLabel();
                    } else {
                        Notification.requestPermission().then(function (perm) {
                            updateDeviceButtonLabel();
                            if (perm === 'granted') {
                                triggerDeviceNotifications();
                            }
                        });
                    }
                });
            }

            updateDeviceButtonLabel();
            triggerDeviceNotifications();
            applyNotifFilters();
        });
    </script>
</body>
</html>