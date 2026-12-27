
<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

// Pastikan pelanggan sudah login
if (
    !isset($_SESSION["id_user"]) ||
    ($_SESSION["role"] ?? "") !== "pelanggan"
) {
    header("Location: ../pelanggan/login.php");
    exit;
}

// Proses hanya menerima POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../pelanggan/profil.php");
    exit;
}

$idUser = (int) $_SESSION["id_user"];

// Ambil data dari formulir
$nama = trim($_POST["nama"] ?? "");
$email = trim($_POST["email"] ?? "");
$noHp = trim($_POST["no_hp"] ?? "");
$noIdentitas = trim($_POST["no_identitas"] ?? "");
$alamat = trim($_POST["alamat"] ?? "");

// Fungsi pesan dan redirect
function kembaliProfil($pesan)
{
    $_SESSION["pesan_profil"] = $pesan;
    header("Location: ../pelanggan/profil.php");
    exit;
}

// Validasi
if ($nama === "" || $email === "") {
    kembaliProfil("Nama dan email wajib diisi.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    kembaliProfil("Format email tidak valid.");
}

if (
    mb_strlen($nama) > 100 ||
    mb_strlen($email) > 150 ||
    mb_strlen($noHp) > 20 ||
    mb_strlen($noIdentitas) > 50
) {
    kembaliProfil("Ada data yang melebihi batas karakter.");
}

// Periksa apakah email sudah digunakan akun lain
$stmtCek = mysqli_prepare(
    $conn,
    "SELECT id_user FROM users WHERE email = ? AND id_user != ? LIMIT 1"
);

mysqli_stmt_bind_param($stmtCek, "si", $email, $idUser);
mysqli_stmt_execute($stmtCek);

$resultCek = mysqli_stmt_get_result($stmtCek);

if (mysqli_num_rows($resultCek) > 0) {
    kembaliProfil("Email tersebut sudah digunakan akun lain.");
}

// Simpan perubahan ke database
mysqli_begin_transaction($conn);

try {
    $stmtUser = mysqli_prepare(
        $conn,
        "UPDATE users
         SET nama = ?, email = ?, no_hp = ?
         WHERE id_user = ?"
    );

    mysqli_stmt_bind_param(
        $stmtUser,
        "sssi",
        $nama,
        $email,
        $noHp,
        $idUser
    );

    if (!mysqli_stmt_execute($stmtUser)) {
        throw new Exception("Gagal memperbarui akun.");
    }

    $stmtPelanggan = mysqli_prepare(
        $conn,
        "UPDATE pelanggan
         SET alamat = ?, no_identitas = ?
         WHERE id_user = ?"
    );

    mysqli_stmt_bind_param(
        $stmtPelanggan,
        "ssi",
        $alamat,
        $noIdentitas,
        $idUser
    );

    if (!mysqli_stmt_execute($stmtPelanggan)) {
        throw new Exception("Gagal memperbarui data pelanggan.");
    }

    mysqli_commit($conn);

    // Perbarui session agar nama terbaru langsung digunakan
    $_SESSION["nama"] = $nama;
    $_SESSION["email"] = $email;

    $_SESSION["pesan_profil"] = "Profil berhasil diperbarui.";

    header("Location: ../pelanggan/profil.php");
    exit;
} catch (Throwable $error) {
    mysqli_rollback($conn);

    error_log("Profil update error: " . $error->getMessage());

    kembaliProfil("Profil gagal diperbarui. Silakan coba kembali.");
}
