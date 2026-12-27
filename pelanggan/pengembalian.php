<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

$query = "
    SELECT
        pg.id_pengembalian,
        pg.tanggal_kembali_rencana,
        pg.tanggal_kembali_aktual,
        pg.kondisi_kendaraan,
        pg.catatan,
        pg.status_pengembalian,
        r.kode_rental,
        GROUP_CONCAT(k.nama_kendaraan SEPARATOR ', ') AS nama_kendaraan
    FROM pengembalian pg
    JOIN rental r ON pg.id_rental = r.id_rental
    JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
    LEFT JOIN detail_rental dr ON r.id_rental = dr.id_rental
    LEFT JOIN kendaraan k ON dr.id_kendaraan = k.id_kendaraan
    WHERE pl.id_user = ?
    GROUP BY
        pg.id_pengembalian,
        pg.tanggal_kembali_rencana,
        pg.tanggal_kembali_aktual,
        pg.kondisi_kendaraan,
        pg.catatan,
        pg.status_pengembalian,
        r.kode_rental
    ORDER BY pg.dibuat_pada DESC
";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$daftarPengembalian = [];

while ($row = mysqli_fetch_assoc($result)) {
    $daftarPengembalian[] = $row;
}

function ePengembalian($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function labelStatusPengembalian($status)
{
    $labels = [
        "belum_dikembalikan" => "Belum Dikembalikan",
        "menunggu_pemeriksaan" => "Menunggu Pemeriksaan",
        "selesai" => "Selesai"
    ];

    return $labels[$status] ?? "Tidak diketahui";
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Pengembalian pelanggan RentalKu.">
    <title>Pengembalian — RentalKu</title>
    <link rel="stylesheet" href="css/pengembalian.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="index.html"><span class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA
                        KENDARAAN TERPERCAYA</small></span></a>
            <button aria-label="Buka menu" class="menu-toggle" id="menuToggle">☰</button>
            <nav class="main-nav" id="mainNav">
                <a href="index.html">Beranda</a>
                <a href="index.html#layanan">Layanan</a>
                <a href="kendaraan.html">Kendaraan</a>
                <a href="index.html#tentang">Tentang Kami</a>
                <a href="index.html#kontak">Kontak</a>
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
            <h1>Pengembalian Kendaraan</h1>
            <p>Pantau jadwal dan status pengembalian kendaraan.</p>
        </div>
    </section>
    <main class="page-content">
        <div class="container">
            <section class="content-panel">
                <div class="page-title-row">
                    <div>
                        <h2>Pengembalian Kendaraan</h2>
                        <p>Informasi contoh untuk pratinjau tampilan pelanggan.</p>
                    </div>
                </div>
                <div class="table-scroll">
                    <table class="customer-table">
                        <thead>
                            <tr>
                                <th>Kendaraan</th>
                                <th>Jadwal Kembali</th>
                                <th>Lokasi</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($daftarPengembalian) > 0): ?>
                                <?php $no = 1; ?>
                                <?php foreach ($daftarPengembalian as $data): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>

                                        <td>
                                            <?= ePengembalian($data["nama_kendaraan"] ?: "Kendaraan") ?>
                                            <br>
                                            <small><?= ePengembalian($data["kode_rental"]) ?></small>
                                        </td>

                                        <td>
                                            <?= date("d-m-Y", strtotime($data["tanggal_kembali_rencana"])) ?>
                                        </td>

                                        <td>
                                            <?= $data["tanggal_kembali_aktual"]
                                                ? date("d-m-Y H:i", strtotime($data["tanggal_kembali_aktual"]))
                                                : "-" ?>
                                        </td>

                                        <td>
                                            <?= ePengembalian($data["kondisi_kendaraan"] ?: "-") ?>
                                        </td>

                                        <td>
                                            <span class="status-badge">
                                                <?= ePengembalian(labelStatusPengembalian($data["status_pengembalian"])) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; padding:25px;">
                                        Belum ada data pengembalian.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>

                    </table>
                </div>
                <div class="info-note">Pemeriksaan kondisi kendaraan dan konfirmasi pengembalian dilakukan oleh petugas
                    RentalKu.</div>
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
    <script src="js/pengembalian.js"></script>
</body>

</html>