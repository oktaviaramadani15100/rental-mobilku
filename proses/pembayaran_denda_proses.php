
<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

function kembaliKeDenda($pesan)
{
    $_SESSION["pesan_denda"] = $pesan;
    header("Location: ../pelanggan/denda.php");
    exit;
}

/* Pastikan pelanggan login */
if (
    !isset($_SESSION["id_user"]) ||
    ($_SESSION["role"] ?? "") !== "pelanggan"
) {
    header("Location: ../pelanggan/login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../pelanggan/denda.php");
    exit;
}

$idUser = (int) $_SESSION["id_user"];
$idDenda = filter_input(INPUT_POST, "id_denda", FILTER_VALIDATE_INT);
$metode = $_POST["metode_pembayaran"] ?? "";
$csrf = $_POST["csrf_token"] ?? "";

/* Periksa token CSRF */
if (
    empty($_SESSION["csrf_denda"]) ||
    !hash_equals($_SESSION["csrf_denda"], $csrf)
) {
    kembaliKeDenda("Permintaan tidak valid. Silakan coba kembali.");
}

/* Validasi input */
if (!$idDenda || $idDenda <= 0) {
    kembaliKeDenda("Data denda tidak valid.");
}

if (!in_array($metode, ["transfer", "tunai"], true)) {
    kembaliKeDenda("Metode pembayaran tidak tersedia. QRIS belum aktif.");
}

/* Upload bukti hanya untuk transfer */
$namaFile = null;
$lokasiFile = null;

if ($metode === "transfer") {
    if (
        !isset($_FILES["bukti_pembayaran"]) ||
        $_FILES["bukti_pembayaran"]["error"] !== UPLOAD_ERR_OK
    ) {
        kembaliKeDenda("Silakan upload bukti transfer terlebih dahulu.");
    }

    $file = $_FILES["bukti_pembayaran"];

    if ($file["size"] > 2 * 1024 * 1024) {
        kembaliKeDenda("Ukuran bukti pembayaran maksimal 2 MB.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);

    $daftarMime = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp",
        "application/pdf" => "pdf"
    ];

    if (!isset($daftarMime[$mime])) {
        kembaliKeDenda("Format bukti harus JPG, PNG, WEBP, atau PDF.");
    }

    $ekstensi = $daftarMime[$mime];
    $namaFile = "denda_" . bin2hex(random_bytes(16)) . "." . $ekstensi;

    $folderUpload = dirname(__DIR__) . "/uploads/pembayaran_denda/";

    if (
        !is_dir($folderUpload) &&
        !mkdir($folderUpload, 0755, true)
    ) {
        kembaliKeDenda("Folder upload bukti pembayaran gagal dibuat.");
    }

    $lokasiFile = $folderUpload . $namaFile;
}

/* Proses penyimpanan */
$fileTersimpan = false;

try {
    mysqli_begin_transaction($conn);

    /*
     * Pastikan denda milik pelanggan yang login
     * dan belum pernah diajukan pembayarannya.
     */
    $stmtCek = mysqli_prepare(
        $conn,
        "SELECT d.id_denda
         FROM denda d
         INNER JOIN pengembalian pg
            ON d.id_pengembalian = pg.id_pengembalian
         INNER JOIN rental r
            ON pg.id_rental = r.id_rental
         INNER JOIN pelanggan pl
            ON r.id_pelanggan = pl.id_pelanggan
         WHERE d.id_denda = ?
           AND pl.id_user = ?
           AND d.status_denda = 'belum_dibayar'
         LIMIT 1
         FOR UPDATE"
    );

    if (!$stmtCek) {
        throw new Exception("Gagal memeriksa data denda.");
    }

    mysqli_stmt_bind_param($stmtCek, "ii", $idDenda, $idUser);
    mysqli_stmt_execute($stmtCek);

    $dataDenda = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmtCek)
    );

    if (!$dataDenda) {
        throw new Exception(
            "Denda tidak ditemukan, bukan milik Anda, atau sudah diajukan."
        );
    }

    /* Simpan bukti transfer */
    if ($metode === "transfer") {
        if (!move_uploaded_file($file["tmp_name"], $lokasiFile)) {
            throw new Exception("Gagal menyimpan bukti transfer.");
        }

        $fileTersimpan = true;

        $pathDatabase = "uploads/pembayaran_denda/" . $namaFile;
    } else {
        $pathDatabase = null;
    }

    /* Ajukan pembayaran dan tunggu verifikasi petugas */
    $stmtUpdate = mysqli_prepare(
        $conn,
        "UPDATE denda
         SET metode_pembayaran = ?,
             bukti_pembayaran = ?,
             tanggal_pembayaran = NOW(),
             status_denda = 'menunggu_verifikasi'
         WHERE id_denda = ?
           AND status_denda = 'belum_dibayar'"
    );

    if (!$stmtUpdate) {
        throw new Exception("Gagal menyiapkan penyimpanan pembayaran.");
    }

    mysqli_stmt_bind_param(
        $stmtUpdate,
        "ssi",
        $metode,
        $pathDatabase,
        $idDenda
    );

    if (!mysqli_stmt_execute($stmtUpdate)) {
        throw new Exception("Gagal menyimpan pembayaran denda.");
    }

    if (mysqli_stmt_affected_rows($stmtUpdate) !== 1) {
        throw new Exception("Pembayaran tidak berhasil disimpan.");
    }

    mysqli_commit($conn);

    unset($_SESSION["csrf_denda"]);

    kembaliKeDenda(
        "Pengajuan pembayaran denda berhasil. Menunggu verifikasi petugas."
    );

} catch (Throwable $e) {
    mysqli_rollback($conn);

    if ($fileTersimpan && $lokasiFile && file_exists($lokasiFile)) {
        unlink($lokasiFile);
    }

    error_log("Pembayaran denda: " . $e->getMessage());

    kembaliKeDenda($e->getMessage());
}
