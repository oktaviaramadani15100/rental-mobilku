
<?php
session_start();

if (
    !isset($_SESSION["id_user"]) ||
    ($_SESSION["role"] ?? "") !== "pelanggan"
) {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";



mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$idUser = (int) $_SESSION["id_user"];
$idRental = (int) ($_POST["id_rental"] ?? 0);
$metode = $_POST["metode_pembayaran"] ?? "";

function gagalPembayaran($pesan, $idRental = 0)
{
    $_SESSION["pesan_pembayaran"] = $pesan;
    $_SESSION["jenis_pesan_pembayaran"] = "error";

    $url = "../pelanggan/pembayaran.php";

    if ($idRental > 0) {
        $url .= "?id_rental=" . $idRental;
    }

    header("Location: " . $url);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../pelanggan/pembayaran.php");
    exit;
}

if ($idRental <= 0) {
    gagalPembayaran("Data booking tidak valid.");
}

if (!in_array($metode, ["transfer", "qris", "tunai"], true)) {
    gagalPembayaran("Metode pembayaran tidak valid.", $idRental);
}

$namaFile = null;
$folderUpload = null;
$pathBukti = null;
$pathBuktiLama = null;

try {
    // Ambil data pelanggan
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_pelanggan
         FROM pelanggan
         WHERE id_user = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $idUser);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $pelanggan = mysqli_fetch_assoc($result);

    if (!$pelanggan) {
        throw new Exception("Data pelanggan tidak ditemukan.");
    }

    $idPelanggan = (int) $pelanggan["id_pelanggan"];

    // Pastikan booking benar-benar milik pelanggan
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_rental, total_harga, status_rental
         FROM rental
         WHERE id_rental = ?
           AND id_pelanggan = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "ii", $idRental, $idPelanggan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $booking = mysqli_fetch_assoc($result);

    if (!$booking) {
        throw new Exception("Booking tidak ditemukan.");
    }

    if (
        $booking["status_rental"] === "dibatalkan" ||
        $booking["status_rental"] === "selesai"
    ) {
        throw new Exception("Booking ini tidak dapat dibayar.");
    }

    $jumlahBayar = (float) $booking["total_harga"];

    // Periksa pembayaran yang sudah ada
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_pembayaran, status_pembayaran, bukti_pembayaran
         FROM pembayaran
         WHERE id_rental = ?
         ORDER BY id_pembayaran DESC
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $idRental);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $pembayaranLama = mysqli_fetch_assoc($result);

    if (
        $pembayaranLama &&
        $pembayaranLama["status_pembayaran"] !== "ditolak"
    ) {
        throw new Exception(
            "Pembayaran sudah dikirim. Silakan tunggu verifikasi petugas."
        );
    }

    // Upload bukti untuk transfer dan QRIS
    if ($metode === "transfer" || $metode === "qris") {

        if (
            !isset($_FILES["bukti_pembayaran"]) ||
            $_FILES["bukti_pembayaran"]["error"] !== UPLOAD_ERR_OK
        ) {
            throw new Exception("Bukti pembayaran wajib diunggah.");
        }

        $file = $_FILES["bukti_pembayaran"];

        if ($file["size"] > 2 * 1024 * 1024) {
            throw new Exception("Ukuran file maksimal 2 MB.");
        }

        // Validasi MIME file
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file["tmp_name"]);
        finfo_close($finfo);

        $formatDiizinkan = [
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/webp" => "webp",
            "application/pdf" => "pdf"
        ];

        if (!isset($formatDiizinkan[$mime])) {
            throw new Exception(
                "Format file harus JPG, JPEG, PNG, WEBP, atau PDF."
            );
        }

        // Buat folder upload jika belum tersedia
        $folderUpload = __DIR__ . "/../uploads/pembayaran/";

        if (!is_dir($folderUpload)) {
            if (!mkdir($folderUpload, 0775, true) && !is_dir($folderUpload)) {
                throw new Exception("Folder upload gagal dibuat.");
            }
        }

        // Nama file acak agar tidak bentrok
        $namaFile = bin2hex(random_bytes(16)) . "." . $formatDiizinkan[$mime];

        if (!move_uploaded_file(
            $file["tmp_name"],
            $folderUpload . $namaFile
        )) {
            throw new Exception("File bukti pembayaran gagal disimpan.");
        }

        $pathBukti = "uploads/pembayaran/" . $namaFile;
    }

    // Untuk tunai, bukti boleh kosong
    if ($pembayaranLama) {
        $pathBuktiLama = $pembayaranLama["bukti_pembayaran"];
    }

    $kodePembayaran = "BYR-" . date("YmdHis") . "-" .
        strtoupper(bin2hex(random_bytes(2)));

    mysqli_begin_transaction($conn);

    if ($pembayaranLama) {
        // Perbarui pembayaran yang sebelumnya ditolak
        $idPembayaran = (int) $pembayaranLama["id_pembayaran"];

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE pembayaran
             SET kode_pembayaran = ?,
                 tanggal_pembayaran = NOW(),
                 jumlah_bayar = ?,
                 metode_pembayaran = ?,
                 bukti_pembayaran = ?,
                 status_pembayaran = 'menunggu_verifikasi',
                 diverifikasi_oleh = NULL
             WHERE id_pembayaran = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "sdssi",
            $kodePembayaran,
            $jumlahBayar,
            $metode,
            $pathBukti,
            $idPembayaran
        );

    } else {
        // Buat pembayaran baru
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO pembayaran
                (id_rental, kode_pembayaran, tanggal_pembayaran,
                 jumlah_bayar, metode_pembayaran, bukti_pembayaran,
                 status_pembayaran)
             VALUES (?, ?, NOW(), ?, ?, ?, 'menunggu_verifikasi')"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "isdss",
            $idRental,
            $kodePembayaran,
            $jumlahBayar,
            $metode,
            $pathBukti
        );
    }

    mysqli_stmt_execute($stmt);

    mysqli_commit($conn);

    // Hapus bukti lama jika pembayaran ditolak dan bukti diganti
    if (
        $pathBuktiLama &&
        $pathBuktiLama !== $pathBukti
    ) {
        $fileLama = __DIR__ . "/../" . $pathBuktiLama;

        if (is_file($fileLama)) {
            unlink($fileLama);
        }
    }

    $_SESSION["pesan_pembayaran"] =
        "Pembayaran berhasil dikirim. Silakan tunggu verifikasi petugas.";

    $_SESSION["jenis_pesan_pembayaran"] = "success";

    header(
        "Location: ../pelanggan/pembayaran.php?id_rental=" . $idRental
    );
    exit;

} catch (Throwable $error) {

    // Batalkan transaksi jika sudah dimulai
    try {
        mysqli_rollback($conn);
    } catch (Throwable $rollbackError) {
        // Tidak perlu tindakan tambahan
    }

    // Hapus file baru jika penyimpanan database gagal
    if ($namaFile !== null && $folderUpload !== null) {
        $fileBaru = $folderUpload . $namaFile;

        if (is_file($fileBaru)) {
            unlink($fileBaru);
        }
    }

    error_log("Pembayaran RentalKu: " . $error->getMessage());

    gagalPembayaran(
        "Pembayaran gagal diproses. " . $error->getMessage(),
        $idRental
    );
}
