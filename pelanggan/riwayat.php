<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

$idUser = (int) $_SESSION["id_user"];

// Ambil ID pelanggan
$queryPelanggan = mysqli_query($conn, "
    SELECT id_pelanggan
    FROM pelanggan
    WHERE id_user = $idUser
    LIMIT 1
");

if (!$queryPelanggan) {
    die("Gagal mengambil data pelanggan: " . mysqli_error($conn));
}

$dataPelanggan = mysqli_fetch_assoc($queryPelanggan);

if (!$dataPelanggan) {
    die("Data pelanggan tidak ditemukan.");
}

$idPelanggan = (int) $dataPelanggan["id_pelanggan"];

// Ambil riwayat rental yang sudah selesai atau dibatalkan
$queryRiwayat = mysqli_query($conn, "
    SELECT
        r.id_rental,
        r.kode_rental,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.total_harga,
        r.status_rental,
        GROUP_CONCAT(
            DISTINCT CONCAT(k.merek, ' ', k.nama_kendaraan)
            SEPARATOR ', '
        ) AS daftar_kendaraan,
        COALESCE(
            SUM(DISTINCT d.jumlah_hari),
            DATEDIFF(r.tanggal_selesai, r.tanggal_mulai)
        ) AS durasi
    FROM rental r
    LEFT JOIN detail_rental d
        ON r.id_rental = d.id_rental
    LEFT JOIN kendaraan k
        ON d.id_kendaraan = k.id_kendaraan
    WHERE r.id_pelanggan = $idPelanggan
      AND r.status_rental IN ('selesai', 'dibatalkan')
    GROUP BY
        r.id_rental,
        r.kode_rental,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.total_harga,
        r.status_rental
    ORDER BY r.dibuat_pada DESC
");

if (!$queryRiwayat) {
    die("Gagal mengambil riwayat rental: " . mysqli_error($conn));
}

// Format tanggal
function formatTanggalRiwayat($tanggal)
{
    return date("d-m-Y", strtotime($tanggal));
}

// Format status
function formatStatusRiwayat($status)
{
    $daftarStatus = [
        "selesai" => "Selesai",
        "dibatalkan" => "Dibatalkan"
    ];

    return $daftarStatus[$status] ?? ucfirst($status);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Riwayat pelanggan RentalKu.">
    <title>Riwayat — RentalKu</title>
    <link rel="stylesheet" href="css/riwayat.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="index.php"><span class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA
                        KENDARAAN TERPERCAYA</small></span></a>
            <button aria-label="Buka menu" class="menu-toggle" id="menuToggle">☰</button>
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
            <h1>Riwayat Rental</h1>
            <p>Lihat catatan penyewaan kendaraan yang pernah Anda lakukan.</p>
        </div>
    </section>
    <main class="page-content">
        <div class="container">
            <section class="content-panel">
                <div class="page-title-row">
                    <div>
                        <h2>Riwayat Rental</h2>
                        <p>Informasi contoh untuk pratinjau tampilan pelanggan.</p>
                    </div>
                </div>
                <div class="table-scroll">
                    <table class="customer-table">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Kendaraan</th>
                                <th>Tanggal Sewa</th>
                                <th>Durasi</th>
                                <th>Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (mysqli_num_rows($queryRiwayat) > 0): ?>

                                <?php $nomor = 1; ?>

                                <?php while ($riwayat = mysqli_fetch_assoc($queryRiwayat)): ?>

                                    <tr>
                                        <td>
                                            <?= str_pad($nomor++, 2, "0", STR_PAD_LEFT) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $riwayat["daftar_kendaraan"] ?: "Belum ada kendaraan"
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= formatTanggalRiwayat($riwayat["tanggal_mulai"]) ?>
                                            –
                                            <?= formatTanggalRiwayat($riwayat["tanggal_selesai"]) ?>
                                        </td>

                                        <td>
                                            <?= max(0, (int) $riwayat["durasi"]) ?> hari
                                        </td>

                                        <td>
                                            Rp <?= number_format(
                                                    (float) $riwayat["total_harga"],
                                                    0,
                                                    ",",
                                                    "."
                                                ) ?>
                                        </td>

                                        <td>
                                            <span class="status <?= htmlspecialchars($riwayat["status_rental"]) ?>">
                                                <?= htmlspecialchars(
                                                    formatStatusRiwayat($riwayat["status_rental"])
                                                ) ?>
                                            </span>
                                        </td>
                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="6" style="text-align:center; padding:30px;">
                                        Belum ada riwayat rental.
                                        <br><br>
                                        <a href="kendaraan.php" class="btn-lihat-kendaraan">
                                            Lihat Kendaraan
                                        </a>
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
            <div class="footer-topline"><span>✓ Armada terawat dan siap jalan</span><span>✓ Layanan pelanggan
                    responsif</span><span>✓ Harga transparan</span></div>
            <div class="footer-grid">
                <div class="footer-about"><a class="brand footer-brand" href="index.html"><span
                            class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA KENDARAAN
                                TERPERCAYA</small></span></a>
                    <p>RentalKu merupakan layanan penyewaan kendaraan yang mengutamakan kenyamanan, keamanan, dan
                        kemudahan untuk setiap perjalanan.</p>
                </div>
                <div>
                    <h4>PERUSAHAAN</h4><a href="index.html#tentang">Tentang Kami</a><a
                        href="index.html#layanan">Layanan</a><a href="index.html#kontak">Hubungi Kami</a>
                </div>
                <div>
                    <h4>LAYANAN</h4><a href="kendaraan.html">Sewa Mobil Harian</a><a href="kendaraan.html">Sewa Mobil
                        Bulanan</a><a href="index.html#layanan">Layanan Pengemudi</a>
                </div>
                <div>
                    <h4>BANTUAN</h4><a href="index.html#cara">Cara Sewa</a><a href="index.html#kontak">Pusat
                        Bantuan</a><a href="index.html#kontak">Pertanyaan Umum</a>
                </div>
                <div>
                    <h4>IKUTI KAMI</h4>
                    <div class="social-links">
                        <a aria-label="Instagram" href="#">
                            <i class="fa-brands fa-instagram"></i>
                        </a>
                        <a aria-label="Facebook" href="#">
                            <i class="fa-brands fa-facebook-f"></i>
                        </a>
                        <a aria-label="LinkedIn" href="#">
                            <i class="fa-brands fa-linkedin-in"></i>
                        </a>
                    </div>
                    <p class="footer-email">info@rentalku.id</p>
                </div>
            </div>
            <div class="footer-bottom"><span>© 2026 RentalKu. Seluruh hak cipta dilindungi.</span><span>Privasi   ·
                      Syarat dan Ketentuan</span></div>
        </div>
    </footer>
    <script src="js/riwayat.js"></script>
</body>

</html>