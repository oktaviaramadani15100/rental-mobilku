
<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../pelanggan/register.php");
    exit;
}

$nama = trim($_POST["nama"] ?? "");
$email = trim($_POST["email"] ?? "");
$no_hp = trim($_POST["no_hp"] ?? "");
$alamat = trim($_POST["alamat"] ?? "");
$password = $_POST["password"] ?? "";
$konfirmasi = $_POST["konfirmasi_password"] ?? "";

if (
    $nama === "" ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $password === ""
) {
    header("Location: ../pelanggan/register.php?error=data");
    exit;
}

if (strlen($password) < 8) {
    header("Location: ../pelanggan/register.php?error=password");
    exit;
}

if ($password !== $konfirmasi) {
    header("Location: ../pelanggan/register.php?error=konfirmasi");
    exit;
}

// Periksa apakah email sudah terdaftar
$stmt = mysqli_prepare(
    $conn,
    "SELECT id_user FROM users WHERE email = ?"
);
mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) > 0) {
    header("Location: ../pelanggan/register.php?error=email");
    exit;
}

$hashPassword = password_hash($password, PASSWORD_DEFAULT);

mysqli_begin_transaction($conn);

try {
    // Simpan akun pengguna
    $stmtUser = mysqli_prepare(
        $conn,
        "INSERT INTO users (nama, email, password, no_hp, role)
         VALUES (?, ?, ?, ?, 'pelanggan')"
    );

    mysqli_stmt_bind_param(
        $stmtUser,
        "ssss",
        $nama,
        $email,
        $hashPassword,
        $no_hp
    );

    mysqli_stmt_execute($stmtUser);

    $id_user = mysqli_insert_id($conn);

    // Simpan profil pelanggan
    $stmtPelanggan = mysqli_prepare(
        $conn,
        "INSERT INTO pelanggan (id_user, alamat)
         VALUES (?, ?)"
    );

    mysqli_stmt_bind_param(
        $stmtPelanggan,
        "is",
        $id_user,
        $alamat
    );

    mysqli_stmt_execute($stmtPelanggan);

    mysqli_commit($conn);

    header("Location: ../pelanggan/login.php?success=register");
    exit;
} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log($e->getMessage());

    header("Location: ../pelanggan/register.php?error=gagal");
    exit;
}
