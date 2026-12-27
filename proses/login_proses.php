<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../pelanggan/login.php");
    exit;
}

$email = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === "") {
    header("Location: ../pelanggan/login.php?error=kosong");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT id_user, nama, email, password, role, status_akun
     FROM users WHERE email = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);

if (!$user || !password_verify($password, $user["password"])) {
    header("Location: ../pelanggan/login.php?error=salah");
    exit;
}

if ($user["status_akun"] !== "aktif") {
    header("Location: ../pelanggan/login.php?error=nonaktif");
    exit;
}

session_regenerate_id(true);
$_SESSION["id_user"] = (int) $user["id_user"];
$_SESSION["nama"] = $user["nama"];
$_SESSION["email"] = $user["email"];
$_SESSION["role"] = $user["role"];

if ($user["role"] === "admin") {
    header("Location: ../admin/index.php");
} elseif ($user["role"] === "petugas") {
    header("Location: ../petugas/index.php");
} else {
    header("Location: ../pelanggan/index.php");
}
exit;
