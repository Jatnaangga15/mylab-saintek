<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/koneksi.php";

$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);
$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));

if ($isLoggedIn) {
    if ($role === "admin") {
        header("Location: admin/dashboard.php");
        exit;
    }
    header("Location: user/dashboard.php");
    exit;
}

header("Location: login.php");
exit;