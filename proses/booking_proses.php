
<?php
error_reporting(E_ALL);
ini_set("display_errors", "1");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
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

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../pelanggan/kendaraan.php");
    exit;
}


$idUser = (int) $_SESSION["id_user"];

// Ambil ID pelanggan
$stmtPelanggan = mysqli_prepare(
    $conn,
    "SELECT id_pelanggan FROM pelanggan WHERE id_user = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmtPelanggan, "i", $idUser);
mysqli_stmt_execute($stmtPelanggan);
$resultPelanggan = mysqli_stmt_get_result($stmtPelanggan);
$dataPelanggan = mysqli_fetch_assoc($resultPelanggan);

if (!$dataPelanggan) {
    $_SESSION["pesan_booking"] = "Data pelanggan tidak ditemukan.";
    $_SESSION["jenis_pesan_booking"] = "error";
    header("Location: ../pelanggan/booking.php");
    exit;
}

$idPelanggan = (int) $dataPelanggan["id_pelanggan"];

// Ambil data formulir
$idKendaraan = (int) ($_POST["id_kendaraan"] ?? 0);
$tanggalMulai = $_POST["tanggal_mulai"] ?? "";
$tanggalSelesai = $_POST["tanggal_selesai"] ?? "";
$lokasi = trim($_POST["lokasi_pengambilan"] ?? "");
$catatan = trim($_POST["catatan"] ?? "");

// Fungsi untuk kembali dengan pesan
function kembaliBooking($pesan, $idKendaraan = 0)
{
    $_SESSION["pesan_booking"] = $pesan;
    $_SESSION["jenis_pesan_booking"] = "error";

    $url = "../pelanggan/booking.php";
    if ($idKendaraan > 0) {
        $url .= "?id=" . $idKendaraan;
    }

    header("Location: " . $url);
    exit;
}

// Validasi input
if (
    $idKendaraan <= 0 ||
    $tanggalMulai === "" ||
    $tanggalSelesai === "" ||
    $lokasi === ""
) {
    kembaliBooking("Mohon lengkapi semua data yang wajib diisi.", $idKendaraan);
}

// Validasi format tanggal
$mulai = DateTime::createFromFormat("!Y-m-d", $tanggalMulai);
$selesai = DateTime::createFromFormat("!Y-m-d", $tanggalSelesai);
$hariIni = new DateTime("today");

if (
    !$mulai ||
    !$selesai ||
    $mulai->format("Y-m-d") !== $tanggalMulai ||
    $selesai->format("Y-m-d") !== $tanggalSelesai
) {
    kembaliBooking("Format tanggal tidak valid.", $idKendaraan);
}

if ($mulai < $hariIni) {
    kembaliBooking("Tanggal mulai tidak boleh sebelum hari ini.", $idKendaraan);
}

if ($selesai < $mulai) {
    kembaliBooking("Tanggal selesai tidak boleh sebelum tanggal mulai.", $idKendaraan);
}

if (mb_strlen($lokasi) > 255) {
    kembaliBooking("Lokasi pengambilan terlalu panjang.", $idKendaraan);
}

// Hitung durasi sewa (tanggal mulai dan selesai dihitung)
$jumlahHari = (int) $mulai->diff($selesai)->days + 1;

// Pastikan kendaraan tersedia dan ambil harga terbaru dari database
$stmtKendaraan = mysqli_prepare(
    $conn,
    "SELECT harga_sewa_per_hari, status_kendaraan
     FROM kendaraan
     WHERE id_kendaraan = ?
     LIMIT 1"
);
mysqli_stmt_bind_param($stmtKendaraan, "i", $idKendaraan);
mysqli_stmt_execute($stmtKendaraan);
$resultKendaraan = mysqli_stmt_get_result($stmtKendaraan);
$kendaraan = mysqli_fetch_assoc($resultKendaraan);

if (!$kendaraan || $kendaraan["status_kendaraan"] !== "tersedia") {
    kembaliBooking("Kendaraan tidak tersedia. Silakan pilih kendaraan lain.", $idKendaraan);
}

$hargaPerHari = (float) $kendaraan["harga_sewa_per_hari"];
$subtotal = $hargaPerHari * $jumlahHari;

// Cek bentrok tanggal dengan booking yang belum dibatalkan
$stmtCek = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS jumlah
     FROM detail_rental d
     JOIN rental r ON d.id_rental = r.id_rental
     WHERE d.id_kendaraan = ?
       AND r.status_rental IN ('menunggu', 'dikonfirmasi', 'berjalan')
       AND r.tanggal_mulai <= ?
       AND r.tanggal_selesai >= ?"
);

mysqli_stmt_bind_param(
    $stmtCek,
    "iss",
    $idKendaraan,
    $tanggalSelesai,
    $tanggalMulai
);
mysqli_stmt_execute($stmtCek);
$resultCek = mysqli_stmt_get_result($stmtCek);
$dataCek = mysqli_fetch_assoc($resultCek);

if ((int) $dataCek["jumlah"] > 0) {
    kembaliBooking(
        "Kendaraan sudah memiliki booking pada rentang tanggal tersebut. Silakan pilih tanggal lain.",
        $idKendaraan
    );
}

// Simpan rental dan detail rental dalam satu transaksi database
mysqli_begin_transaction($conn);

try {
    $kodeRental = "RNT-" . date("Ymd") . "-" . strtoupper(bin2hex(random_bytes(3)));

    // id_petugas dikosongkan dahulu karena booking dibuat oleh pelanggan
    $stmtRental = mysqli_prepare(
        $conn,
        "INSERT INTO rental
         (kode_rental, id_pelanggan, id_petugas,
          tanggal_booking, tanggal_mulai, tanggal_selesai,
          lokasi_pengambilan, catatan, total_harga, status_rental)
         VALUES (?, ?, NULL, CURDATE(), ?, ?, ?, ?, ?, 'menunggu')"
    );

    mysqli_stmt_bind_param(
        $stmtRental,
        "sissssd",
        $kodeRental,
        $idPelanggan,
        $tanggalMulai,
        $tanggalSelesai,
        $lokasi,
        $catatan,
        $subtotal
    );

    if (!mysqli_stmt_execute($stmtRental)) {
        throw new Exception("Gagal menyimpan data booking.");
    }

    $idRental = mysqli_insert_id($conn);

    $stmtDetail = mysqli_prepare(
        $conn,
        "INSERT INTO detail_rental
         (id_rental, id_kendaraan, harga_per_hari, jumlah_hari, subtotal)
         VALUES (?, ?, ?, ?, ?)"
    );

    mysqli_stmt_bind_param(
        $stmtDetail,
        "iidid",
        $idRental,
        $idKendaraan,
        $hargaPerHari,
        $jumlahHari,
        $subtotal
    );

    if (!mysqli_stmt_execute($stmtDetail)) {
        throw new Exception("Gagal menyimpan detail booking.");
    }

    mysqli_commit($conn);

    header("Location: ../pelanggan/pembayaran.php?id_rental=" . $idRental);
    exit;
} catch (Throwable $error) {
    mysqli_rollback($conn);

    die(
        "ERROR BOOKING: " .
        htmlspecialchars($error->getMessage())
    );
}