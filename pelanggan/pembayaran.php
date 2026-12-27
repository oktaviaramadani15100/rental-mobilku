<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";
    
$bankTujuan = "BANK CENTRAL ASIA";
$nomorRekening = "3338907865";
$atasNama = "RENTALKU";

$qrisImage = "../pelanggan/img/qris.jpg";

$idUser = (int) $_SESSION["id_user"];
$idRental = isset($_GET["id_rental"]) ? (int) $_GET["id_rental"] : 0;

// Pesan notifikasi
$pesan = $_SESSION["pesan_pembayaran"] ?? "";
$jenisPesan = $_SESSION["jenis_pesan_pembayaran"] ?? "";
unset($_SESSION["pesan_pembayaran"], $_SESSION["jenis_pesan_pembayaran"]);

// Ambil ID pelanggan
$stmt = mysqli_prepare(
    $conn,
    "SELECT id_pelanggan FROM pelanggan WHERE id_user = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$dataPelanggan = mysqli_fetch_assoc($result);

if (!$dataPelanggan) {
    die("Data pelanggan tidak ditemukan.");
}

$idPelanggan = (int) $dataPelanggan["id_pelanggan"];

// Detail booking yang sedang dibayar
$booking = null;
$pembayaran = null;

if ($idRental > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            r.id_rental,
            r.kode_rental,
            r.tanggal_mulai,
            r.tanggal_selesai,
            r.total_harga,
            r.status_rental,
            k.nama_kendaraan,
            k.merek
         FROM rental r
         JOIN detail_rental dr ON r.id_rental = dr.id_rental
         JOIN kendaraan k ON dr.id_kendaraan = k.id_kendaraan
         WHERE r.id_rental = ?
           AND r.id_pelanggan = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "ii", $idRental, $idPelanggan);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $booking = mysqli_fetch_assoc($result);

    if (!$booking) {
        die("Booking tidak ditemukan atau bukan milik akun Anda.");
    }

    // Ambil pembayaran terakhir
    $stmt = mysqli_prepare(
        $conn,
        "SELECT *
         FROM pembayaran
         WHERE id_rental = ?
         ORDER BY id_pembayaran DESC
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $idRental);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $pembayaran = mysqli_fetch_assoc($result);
}

// Daftar booking pelanggan beserta pembayaran terakhirnya
$stmtDaftar = mysqli_prepare(
    $conn,
    "SELECT
        r.id_rental,
        r.kode_rental,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.total_harga,
        r.status_rental,
        k.nama_kendaraan,
        k.merek,
        p.status_pembayaran,
        p.metode_pembayaran
     FROM rental r
     JOIN detail_rental dr ON r.id_rental = dr.id_rental
     JOIN kendaraan k ON dr.id_kendaraan = k.id_kendaraan
     LEFT JOIN pembayaran p
        ON p.id_pembayaran = (
            SELECT MAX(p2.id_pembayaran)
            FROM pembayaran p2
            WHERE p2.id_rental = r.id_rental
        )
     WHERE r.id_pelanggan = ?
     ORDER BY r.id_rental DESC"
);

mysqli_stmt_bind_param($stmtDaftar, "i", $idPelanggan);
mysqli_stmt_execute($stmtDaftar);
$resultDaftar = mysqli_stmt_get_result($stmtDaftar);

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Pembayaran pelanggan RentalKu.">
    <title>Pembayaran - RentalKu</title>

    <link rel="stylesheet" href="css/pembayaran.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

    <header class="site-header">
        <div class="container nav-wrap">

            <a class="brand" href="index.php">
                <span class="brand-symbol">R</span>
                <span>Rental<span>Ku</span>
                    <small>SEWA KENDARAAN TERPERCAYA</small>
                </span>
            </a>

            <button aria-label="Buka menu" class="menu-toggle" id="menuToggle">
                ☰
            </button>

            <nav class="main-nav" id="mainNav">
                <a href="index.php">Beranda</a>
                <a href="index.php#layanan">Layanan</a>
                <a href="kendaraan.php">Kendaraan</a>
                <a href="index.php#tentang">Tentang Kami</a>
                <a href="index.php#kontak">Kontak</a>
            </nav>

            <div class="nav-actions">

                <?php if ($isLogin): ?>

                    <details class="menu-saya">
                        <summary>
                            <i class="fa-solid fa-user-circle"></i>
                            Menu Saya
                            <i class="fa-solid fa-chevron-down"></i>
                        </summary>

                        <div class="menu-saya-dropdown">
                            <a href="booking-saya.php">
                                <i class="fa-solid fa-calendar-check"></i>
                                Booking Saya
                            </a>

                            <a href="pembayaran.php">
                                <i class="fa-solid fa-wallet"></i>
                                Pembayaran
                            </a>

                            <a href="pengembalian.php">
                                <i class="fa-solid fa-car"></i>
                                Pengembalian
                            </a>

                            <a href="denda.php">
                                <i class="fa-solid fa-file-invoice-dollar"></i>
                                Denda
                            </a>

                            <a href="transaksi.php">
                                <i class="fa-solid fa-receipt"></i>
                                Transaksi
                            </a>

                            <a href="riwayat.php">
                                <i class="fa-solid fa-clock-rotate-left"></i>
                                Riwayat
                            </a>

                            <div class="dropdown-divider"></div>

                            <a href="profil.php">
                                <i class="fa-solid fa-user"></i>
                                Profil Saya
                            </a>

                            <a href="../proses/logout.php" class="logout-link">
                                <i class="fa-solid fa-right-from-bracket"></i>
                                Logout
                            </a>
                        </div>
                    </details>

                <?php else: ?>

                    <a class="login-link" href="login.php">Masuk</a>

                    <a class="btn btn-small" href="register.php">
                        Daftar <span>↗</span>
                    </a>

                <?php endif; ?>

            </div>
        </div>
    </header>

    <section class="page-hero">
        <div class="container">
            <div class="section-kicker">AREA PELANGGAN RENTALKU</div>
            <h1>Pembayaran</h1>
            <p>Periksa tagihan dan selesaikan pembayaran rental kendaraan Anda.</p>
        </div>
    </section>

    <main class="page-content">
        <div class="container">

            <?php if ($pesan !== ""): ?>
                <div class="payment-alert <?= e($jenisPesan) ?>">
                    <?= e($pesan) ?>
                </div>
            <?php endif; ?>

            <?php if ($booking): ?>

                <section class="content-panel payment-panel">

                    <div class="panel-heading">
                        <div>
                            <span class="section-kicker">TAGIHAN RENTAL</span>
                            <h2>Detail Pembayaran</h2>
                            <p>Periksa kembali informasi booking Anda.</p>
                        </div>

                        <span class="payment-code">
                            <?= e($booking["kode_rental"]) ?>
                        </span>
                    </div>

                    <div class="booking-summary">

                        <div class="summary-item">
                            <span>Kendaraan</span>
                            <strong>
                                <?= e($booking["merek"] . " " . $booking["nama_kendaraan"]) ?>
                            </strong>
                        </div>

                        <div class="summary-item">
                            <span>Tanggal Mulai</span>
                            <strong><?= e($booking["tanggal_mulai"]) ?></strong>
                        </div>

                        <div class="summary-item">
                            <span>Tanggal Selesai</span>
                            <strong><?= e($booking["tanggal_selesai"]) ?></strong>
                        </div>

                        <div class="summary-item">
                            <span>Status Booking</span>
                            <strong><?= e(ucfirst($booking["status_rental"])) ?></strong>
                        </div>

                    </div>

                    <div class="total-payment">
                        <div>
                            <span>Total yang harus dibayar</span>
                            <strong>
                                Rp <?= number_format((float) $booking["total_harga"], 0, ",", ".") ?>
                            </strong>
                        </div>
                        <i class="fa-solid fa-receipt"></i>
                    </div>

                    <?php if (
                        $booking["status_rental"] === "dibatalkan" ||
                        $booking["status_rental"] === "selesai"
                    ): ?>

                        <div class="payment-status-box">
                            <i class="fa-solid fa-circle-info"></i>
                            <div>
                                <strong>Booking tidak dapat dibayar</strong>
                                <p>Booking ini sudah dibatalkan atau diselesaikan.</p>
                            </div>
                        </div>

                    <?php elseif (
                        $pembayaran &&
                        $pembayaran["status_pembayaran"] !== "ditolak"
                    ): ?>

                        <div class="payment-status-box">
                            <i class="fa-solid fa-clock"></i>
                            <div>
                                <strong>Status Pembayaran</strong>
                                <p>
                                    Kode pembayaran:
                                    <?= e($pembayaran["kode_pembayaran"]) ?>
                                </p>
                                <p>
                                    Metode:
                                    <?= e(strtoupper($pembayaran["metode_pembayaran"])) ?>
                                </p>
                                <p>
                                    Status:
                                    <strong><?= e($pembayaran["status_pembayaran"]) ?></strong>
                                </p>

                                <?php if ($pembayaran["status_pembayaran"] === "berhasil"): ?>
                                    <p>Pembayaran Anda telah dikonfirmasi oleh petugas.</p>
                                <?php elseif ($pembayaran["status_pembayaran"] === "menunggu_verifikasi"): ?>
                                    <p>Pembayaran telah dikirim. Silakan tunggu pemeriksaan petugas.</p>
                                <?php elseif ($pembayaran["status_pembayaran"] === "menunggu"): ?>
                                    <p>Pembayaran Anda sedang menunggu proses selanjutnya.</p>
                                <?php elseif ($pembayaran["status_pembayaran"] === "dikembalikan"): ?>
                                    <p>Pembayaran ini telah dikembalikan. Silakan hubungi petugas.</p>
                                <?php endif; ?>
                            </div>
                        </div>

                    <?php else: ?>

                        <?php if (
                            $pembayaran &&
                            $pembayaran["status_pembayaran"] === "ditolak"
                        ): ?>

                            <div class="payment-alert error">
                                Pembayaran sebelumnya ditolak.
                                Silakan periksa kembali dan kirim pembayaran baru.
                            </div>

                        <?php endif; ?>

                        <div class="form-heading">
                            <h3>Pilih Metode Pembayaran</h3>
                            <p>Pilih salah satu metode pembayaran yang tersedia.</p>
                        </div>

                        <form action="../proses/pembayaran_proses.php"
                            method="POST"
                            enctype="multipart/form-data"
                            id="formPembayaran">

                            <input type="hidden" name="id_rental"
                                value="<?= (int) $booking["id_rental"] ?>">

                            <div class="payment-methods">

                                <label class="method-option">
                                    <input type="radio"
                                        name="metode_pembayaran"
                                        value="transfer"
                                        required>
                                    <span class="method-card">
                                        <i class="fa-solid fa-building-columns"></i>
                                        <strong>Transfer Bank</strong>
                                        <small>Bayar melalui rekening bank</small>
                                    </span>
                                </label>

                                <label class="method-option">
                                    <input type="radio"
                                        name="metode_pembayaran"
                                        value="qris"
                                        required>
                                    <span class="method-card">
                                        <i class="fa-solid fa-qrcode"></i>
                                        <strong>QRIS</strong>
                                        <small>Bayar dengan scan QRIS</small>
                                    </span>
                                </label>

                                <label class="method-option">
                                    <input type="radio"
                                        name="metode_pembayaran"
                                        value="tunai"
                                        required>
                                    <span class="method-card">
                                        <i class="fa-solid fa-money-bill-wave"></i>
                                        <strong>Tunai</strong>
                                        <small>Bayar langsung kepada petugas</small>
                                    </span>
                                </label>

                            </div>

                            <!-- INSTRUKSI PEMBAYARAN -->
                            <div id="instruksiPembayaran" class="payment-instruction">
                                <i class="fa-solid fa-circle-info"></i>
                                <p>Silakan pilih metode pembayaran terlebih dahulu.</p>
                            </div>

                            <!-- DETAIL TRANSFER BANK -->
                            <div id="detailTransfer" class="payment-instruction" hidden>

                                <h3>
                                    <i class="fa-solid fa-building-columns"></i>
                                    Rekening Transfer RentalKu
                                </h3>

                                <div class="payment-account-detail">

                                    <div>
                                        <span>Nama Bank</span>
                                        <strong><?= e($bankTujuan) ?></strong>
                                    </div>

                                    <div>
                                        <span>Nomor Rekening</span>
                                        <strong class="account-number">
                                            <?= e($nomorRekening) ?>
                                        </strong>
                                    </div>

                                    <div>
                                        <span>Atas Nama</span>
                                        <strong><?= e($atasNama) ?></strong>
                                    </div>

                                </div>

                                <p>
                                    Silakan transfer sesuai jumlah tagihan RentalKu.
                                    Setelah transfer berhasil, unggah bukti transaksi.
                                </p>

                            </div>

                            <!-- DETAIL QRIS -->
                            <div id="detailQris" class="payment-instruction" hidden>

                                <h3>
                                    <i class="fa-solid fa-qrcode"></i>
                                    Pembayaran QRIS RentalKu
                                </h3>

                                <?php if (
                                    is_file(__DIR__ . "../pelanggan/img/qris.jpg")
                                ): ?>

                                    <img
                                        src="<?= e($qrisImage) ?>"
                                        alt="QRIS resmi RentalKu"
                                        style="
                                        display:block;
                                        width:260px;
                                        max-width:100%;
                                        height:auto;
                                        margin:15px auto;
                                        border-radius:12px;
                                        background:white;
                                        padding:10px;
                                    ">

                                    <p>
                                        Scan kode QRIS menggunakan aplikasi pembayaran
                                        yang mendukung QRIS. Pastikan nominal pembayaran
                                        sesuai dengan total tagihan.
                                    </p>

                                    <p>
                                        Setelah pembayaran berhasil, unggah bukti transaksi.
                                    </p>

                                <?php else: ?>

                                    <p>
                                        <strong>QRIS belum tersedia.</strong>
                                        Admin RentalKu perlu memasang gambar QRIS resmi
                                        terlebih dahulu.
                                    </p>

                                <?php endif; ?>

                            </div>

                            <div id="uploadArea" class="upload-area" hidden>

                                <label for="bukti_pembayaran">
                                    <i class="fa-solid fa-cloud-arrow-up"></i>
                                    <strong>Unggah Bukti Pembayaran</strong>
                                    <span>Pilih screenshot atau foto bukti transaksi.</span>
                                </label>

                                <input type="file"
                                    name="bukti_pembayaran"
                                    id="bukti_pembayaran"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf">

                                <small>
                                    Format JPG, JPEG, PNG, WEBP, atau PDF.
                                    Ukuran maksimal 2 MB.
                                </small>

                                <div id="namaFile" class="selected-file"></div>
                            </div>

                            <div class="payment-confirmation">
                                <i class="fa-solid fa-shield-halved"></i>
                                <p>
                                    Pastikan jumlah pembayaran sesuai tagihan.
                                    Pembayaran akan diperiksa oleh petugas RentalKu.
                                </p>
                            </div>

                            <button type="submit" class="btn-pay" id="btnBayar">
                                <i class="fa-solid fa-paper-plane"></i>
                                Kirim Pembayaran
                            </button>

                        </form>

                    <?php endif; ?>

                </section>

            <?php endif; ?>

            <section class="content-panel history-panel">
                <div class="panel-heading">
                    <div>
                        <h2>Daftar Booking dan Pembayaran</h2>
                        <p>Pantau pembayaran dari seluruh booking Anda.</p>
                    </div>
                    <i class="fa-solid fa-clock-rotate-left history-icon"></i>
                </div>

                <div class="table-responsive">
                    <table class="payment-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kode Booking</th>
                                <th>Kendaraan</th>
                                <th>Total</th>
                                <th>Status Pembayaran</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (mysqli_num_rows($resultDaftar) > 0): ?>
                                <?php $no = 1; ?>
                                <?php while ($row = mysqli_fetch_assoc($resultDaftar)): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>

                                        <td>
                                            <strong><?= e($row["kode_rental"]) ?></strong>
                                        </td>

                                        <td>
                                            <?= e($row["merek"] . " " . $row["nama_kendaraan"]) ?>
                                        </td>

                                        <td>
                                            Rp <?= number_format((float) $row["total_harga"], 0, ",", ".") ?>
                                        </td>

                                        <td>
                                            <?php if ($row["status_pembayaran"] === "berhasil"): ?>
                                                <span class="status-badge success">Berhasil</span>
                                            <?php elseif ($row["status_pembayaran"] === "menunggu_verifikasi"): ?>
                                                <span class="status-badge pending">Menunggu Verifikasi</span>
                                            <?php elseif ($row["status_pembayaran"] === "ditolak"): ?>
                                                <span class="status-badge rejected">Ditolak</span>
                                            <?php elseif ($row["status_pembayaran"] === "dikembalikan"): ?>
                                                <span class="status-badge rejected">Dikembalikan</span>
                                            <?php elseif ($row["status_pembayaran"] === "menunggu"): ?>
                                                <span class="status-badge pending">Menunggu</span>
                                            <?php else: ?>
                                                <span class="status-badge neutral">Belum Bayar</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php if (
                                                $row["status_rental"] !== "dibatalkan" &&
                                                $row["status_rental"] !== "selesai" &&
                                                (
                                                    !$row["status_pembayaran"] ||
                                                    $row["status_pembayaran"] === "ditolak"
                                                )
                                            ): ?>
                                                <a class="btn-small"
                                                    href="pembayaran.php?id_rental=<?= (int) $row["id_rental"] ?>">
                                                    Bayar Sekarang
                                                </a>
                                            <?php else: ?>
                                                <a class="btn-small secondary"
                                                    href="pembayaran.php?id_rental=<?= (int) $row["id_rental"] ?>">
                                                    Lihat Detail
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>

                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="empty-row">
                                        Belum ada data booking.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-topline">
                <span>✓ Armada terawat dan siap jalan</span>
                <span>✓ Layanan pelanggan responsif</span>
                <span>✓ Harga transparan</span>
            </div>

            <div class="footer-grid">
                <div class="footer-about">
                    <a class="brand footer-brand" href="index.php">
                        <span class="brand-symbol">R</span>
                        <span>Rental<span>Ku</span>
                            <small>SEWA KENDARAAN TERPERCAYA</small>
                        </span>
                    </a>
                    <p>
                        RentalKu merupakan layanan penyewaan kendaraan yang
                        mengutamakan kenyamanan, keamanan, dan kemudahan
                        untuk setiap perjalanan.
                    </p>
                </div>

                <div>
                    <h4>PERUSAHAAN</h4>
                    <a href="index.php#tentang">Tentang Kami</a>
                    <a href="index.php#layanan">Layanan</a>
                    <a href="index.php#kontak">Hubungi Kami</a>
                </div>

                <div>
                    <h4>LAYANAN</h4>
                    <a href="kendaraan.php">Sewa Mobil Harian</a>
                    <a href="kendaraan.php">Sewa Mobil Bulanan</a>
                    <a href="index.php#layanan">Layanan Pengemudi</a>
                </div>

                <div>
                    <h4>BANTUAN</h4>
                    <a href="index.php#cara">Cara Sewa</a>
                    <a href="index.php#kontak">Pusat Bantuan</a>
                    <a href="index.php#kontak">Pertanyaan Umum</a>
                </div>

                <div>
                    <h4>IKUTI KAMI</h4>
                    <div class="social-links">
                        <a aria-label="Instagram" href="#"><i class="fa-brands fa-instagram"></i></a>
                        <a aria-label="Facebook" href="#"><i class="fa-brands fa-facebook-f"></i></a>
                        <a aria-label="LinkedIn" href="#"><i class="fa-brands fa-linkedin-in"></i></a>
                    </div>
                    <p class="footer-email">info@rentalku.id</p>
                </div>
            </div>

            <div class="footer-bottom">
                <span>© 2026 RentalKu. Seluruh hak cipta dilindungi.</span>
                <span>Privasi · Syarat dan Ketentuan</span>
            </div>
        </div>
    </footer>


    <script>
        const pilihanMetode = document.querySelectorAll(
            'input[name="metode_pembayaran"]'
        );

        const instruksi = document.getElementById("instruksiPembayaran");
        const detailTransfer = document.getElementById("detailTransfer");
        const detailQris = document.getElementById("detailQris");

        const uploadArea = document.getElementById("uploadArea");
        const inputBukti = document.getElementById("bukti_pembayaran");
        const namaFile = document.getElementById("namaFile");

        // Mengatur tampilan metode pembayaran
        function aturMetodePembayaran(metode) {

            // Sembunyikan semua detail terlebih dahulu
            detailTransfer.hidden = true;
            detailQris.hidden = true;
            uploadArea.hidden = true;

            if (metode === "transfer") {

                instruksi.innerHTML =
                    '<i class="fa-solid fa-building-columns"></i>' +
                    '<p><strong>Transfer Bank</strong><br>' +
                    'Silakan transfer ke rekening resmi RentalKu.</p>';

                detailTransfer.hidden = false;
                uploadArea.hidden = false;
                inputBukti.required = true;

            } else if (metode === "qris") {

                instruksi.innerHTML =
                    '<i class="fa-solid fa-qrcode"></i>' +
                    '<p><strong>Pembayaran QRIS</strong><br>' +
                    'Silakan scan kode QRIS resmi RentalKu.</p>';

                detailQris.hidden = false;
                uploadArea.hidden = false;
                inputBukti.required = true;

            } else if (metode === "tunai") {

                instruksi.innerHTML =
                    '<i class="fa-solid fa-money-bill-wave"></i>' +
                    '<p><strong>Pembayaran Tunai</strong><br>' +
                    'Pembayaran dilakukan langsung kepada petugas RentalKu.</p>';

                inputBukti.required = false;
                inputBukti.value = "";
                namaFile.textContent = "";
            }
        }

        // Jalankan ketika pelanggan memilih metode
        pilihanMetode.forEach(function(radio) {

            radio.addEventListener("change", function() {
                aturMetodePembayaran(this.value);
            });

        });

        // Tampilkan nama file bukti pembayaran
        inputBukti.addEventListener("change", function() {

            if (this.files.length > 0) {
                namaFile.textContent =
                    "File dipilih: " + this.files[0].name;
            } else {
                namaFile.textContent = "";
            }

        });

        // Validasi sebelum mengirim pembayaran
        const formPembayaran = document.getElementById("formPembayaran");

        if (formPembayaran) {

            formPembayaran.addEventListener("submit", function(event) {

                const terpilih = document.querySelector(
                    'input[name="metode_pembayaran"]:checked'
                );

                if (!terpilih) {
                    event.preventDefault();
                    alert("Silakan pilih metode pembayaran.");
                    return;
                }

                if (
                    terpilih.value !== "tunai" &&
                    inputBukti.files.length === 0
                ) {
                    event.preventDefault();
                    alert("Silakan unggah bukti pembayaran.");
                    return;
                }

            });

        }
    </script>

    <script src="js/pembayaran.js"></script>

</body>

</html>