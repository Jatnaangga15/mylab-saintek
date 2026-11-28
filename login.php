<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika sudah login, langsung ke dashboard sesuai role
if (!empty($_SESSION["id"]) || !empty($_SESSION["user_id"])) {
    $role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
    header("Location: " . ($role === "admin" ? "admin/dashboard.php" : "user/dashboard.php"));
    exit;
}

$errorMsg = $_SESSION["login_error"] ?? "";
unset($_SESSION["login_error"]);

$hasLoginImg = file_exists(__DIR__ . "/assets/img/login_img.png");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <style>
        .auth-hero {
            position: relative;
            overflow: hidden;
        }
        .hero-bg-photo {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            z-index: 0;
        }
        .hero-scrim {
            position: absolute;
            inset: 0;
            background: linear-gradient(
                180deg,
                rgba(15, 23, 42, 0.52) 0%,
                rgba(15, 23, 42, 0.72) 55%,
                rgba(15, 23, 42, 0.90) 100%
            );
            z-index: 1;
        }
        .auth-hero .hero-content {
            position: relative;
            z-index: 2;
        }
    </style>
</head>
<body>

    <div class="auth-wrapper">

        <!-- SIDEBAR KIRI: HERO BANNER -->
        <div class="auth-hero">
            <?php if ($hasLoginImg): ?>
                <img src="assets/img/login_img.png" alt="Suasana Laboratorium Fakultas Saintek UIN SAIZU" class="hero-bg-photo">
                <div class="hero-scrim" aria-hidden="true"></div>
            <?php else: ?>
                <div class="hero-image-placeholder">
                    <div class="hero-icon-box">
                        <i class="fa-regular fa-square"></i>
                    </div>
                    <span>FOTO HERO — SUASANA LABORATORIUM</span>
                </div>
            <?php endif; ?>

            <div class="hero-content">
                <div class="badge-tag">
                    <span class="badge-dot"></span>
                    <span>SISTEM MANAJEMEN LABORATORIUM</span>
                </div>

                <h1 class="hero-title">
                    Optimalkan Riset &amp; Pembelajaran <br>
                    <span class="text-accent">di Fakultas Saintek</span>
                </h1>

                <p class="hero-description">
                    Akses cepat untuk peminjaman alat, penjadwalan laboratorium, dan pelaporan kondisi fasilitas secara digital.
                </p>

                <div class="hero-cards">
                    <div class="feature-card">
                        <div class="card-icon warning">!</div>
                        <div class="card-text">
                            <strong>Keamanan Data</strong>
                            <span>Tersertifikasi UIN</span>
                        </div>
                    </div>
                    <div class="feature-card">
                        <div class="card-icon info">+</div>
                        <div class="card-text">
                            <strong>Lab Terintegrasi</strong>
                            <span>Laboratorium Saintek</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SIDEBAR KANAN: FORM LOGIN -->
        <div class="auth-form-container">
            <div class="auth-form-box">

                <!-- BRAND LOGO -->
                <div class="brand-logo">
                    <div class="logo-icon">S</div>
                    <span class="logo-text">SIMLAB SAINTEK</span>
                </div>

                <!-- FORM HEADER -->
                <div class="form-header">
                    <h2>Selamat Datang</h2>
                    <p>Silakan masuk ke akun Anda untuk mengelola aktivitas laboratorium.</p>
                </div>

                <?php if ($errorMsg !== ""): ?>
                    <div class="auth-alert" role="alert">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span><?= htmlspecialchars($errorMsg, ENT_QUOTES, "UTF-8") ?></span>
                    </div>
                <?php endif; ?>

                <!-- ROLE TOGGLE SWITCH (Pengguna / Administrator) -->
                <div class="role-switch" role="tablist" aria-label="Pilih Jenis Akun">
                    <button type="button" class="role-btn active" id="btn-user" onclick="switchRole('user')">
                        <span class="radio-indicator"></span> Pengguna
                    </button>
                    <button type="button" class="role-btn" id="btn-admin" onclick="switchRole('admin')">
                        <span class="radio-indicator"></span> Administrator
                    </button>
                </div>

                <!-- FORM LOGIN -->
                <form action="proses_login.php" method="POST" id="loginForm">
                    <input type="hidden" name="role" id="input-role" value="user">

                    <div class="form-group">
                        <label for="email">Email Institusi</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="nama@uinsaizu.ac.id"
                            autocomplete="email"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="credential" id="label-credential">NIM / NIP</label>
                        <input
                            type="password"
                            id="credential"
                            name="credential"
                            placeholder="Masukkan NIM / NIP"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn-submit">
                        Masuk Sekarang <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </form>

                <!-- FOOTER INFO -->
                <div class="auth-footer">
                    <p class="help-text">
                        Belum memiliki akses atau peminjaman mitra? Hubungi <a href="user/dashboard.php">Admin Laboratorium</a>
                    </p>
                    <ul class="footer-links">
                        <li><a href="user/dashboard.php">Panduan Pengguna</a></li>
                        <li>•</li>
                        <li><a href="#">Kebijakan Privasi</a></li>
                        <li>•</li>
                        <li><a href="#">Bantuan</a></li>
                    </ul>
                    <p class="copyright">© 2026 UIN PROF. K.H. SAIFUDDIN ZUHRI PURWOKERTO</p>
                </div>

            </div>
        </div>

    </div>

    <script>
        function switchRole(role) {
            const btnUser = document.getElementById('btn-user');
            const btnAdmin = document.getElementById('btn-admin');
            const inputRole = document.getElementById('input-role');
            const labelCred = document.getElementById('label-credential');
            const inputCred = document.getElementById('credential');

            if (role === 'admin') {
                btnAdmin.classList.add('active');
                btnUser.classList.remove('active');
                inputRole.value = 'admin';
                labelCred.textContent = 'Password';
                inputCred.placeholder = 'Masukkan password admin';
            } else {
                btnUser.classList.add('active');
                btnAdmin.classList.remove('active');
                inputRole.value = 'user';
                labelCred.textContent = 'NIM / NIP';
                inputCred.placeholder = 'Masukkan NIM / NIP';
            }
        }
    </script>
</body>
</html>