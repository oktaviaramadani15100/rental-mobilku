<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

if (!$isLogin) {
    header("Location: login.php");
    exit;
}

$idUser = (int) $_SESSION["id_user"];
$query = "
    SELECT
        d.id_denda,
        d.jenis_denda,
        d.keterangan,
        d.jumlah_denda,
        d.status_denda,
        d.dibuat_pada,
        r.kode_rental,
        GROUP_CONCAT(k.nama_kendaraan SEPARATOR ', ') AS nama_kendaraan
    FROM denda d
    JOIN pengembalian pg ON d.id_pengembalian = pg.id_pengembalian
    JOIN rental r ON pg.id_rental = r.id_rental
    JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
    LEFT JOIN detail_rental dr ON r.id_rental = dr.id_rental
    LEFT JOIN kendaraan k ON dr.id_kendaraan = k.id_kendaraan
    WHERE pl.id_user = ?
    GROUP BY
        d.id_denda,
        d.jenis_denda,
        d.keterangan,
        d.jumlah_denda,
        d.status_denda,
        d.dibuat_pada,
        r.kode_rental
    ORDER BY d.dibuat_pada DESC
";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$daftarDenda = [];

while ($row = mysqli_fetch_assoc($result)) {
    $daftarDenda[] = $row;
}

function eDenda($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function labelJenisDenda($jenis)
{
    $labels = [
        "terlambat" => "Keterlambatan",
        "kerusakan" => "Kerusakan Kendaraan",
        "lainnya" => "Lainnya"
    ];

    return $labels[$jenis] ?? "Tidak diketahui";
}

function labelStatusDenda($status)
{
    $labels = [
        "belum_dibayar" => "Belum Dibayar",
        "menunggu_verifikasi" => "Menunggu Verifikasi",
        "lunas" => "Lunas"
    ];

    return $labels[$status] ?? ucwords(str_replace("_", " ", $status));
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Denda pelanggan RentalKu.">
    <title>Denda — RentalKu</title>
    <link rel="stylesheet" href="css/denda.css">
    <link rel="stylesheet" href="css/style.css">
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
            <h1>Informasi Denda</h1>
            <p>Lihat rincian denda yang tercatat pada transaksi rental Anda.</p>
        </div>
    </section>
    <main class="page-content">
        <div class="container">
            <section class="content-panel">
                <div class="page-title-row">
                    <div>
                        <h2>Informasi Denda</h2>
                        <p>Informasi seluruh denda dari transaksi rental Anda.</p>
                    </div>
                </div>

                <?php if (!empty($_SESSION["pesan_denda"])): ?>
                    <div class="info-note" style="margin:15px 0;">
                        <?= eDenda($_SESSION["pesan_denda"]) ?>
                    </div>
                    <?php unset($_SESSION["pesan_denda"]); ?>
                <?php endif; ?>
                <div class="table-scroll">
                    <table class="customer-table">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Kode Rental</th>
                                <th>Keterangan Denda</th>
                                <th>Tanggal</th>
                                <th>Jumlah</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($daftarDenda) > 0): ?>
                                <?php $no = 1; ?>

                                <?php foreach ($daftarDenda as $data): ?>
                                    <tr>
                                        <td><?= $no++ ?></td>

                                        <td>
                                            <?= eDenda($data["kode_rental"]) ?>
                                            <br>
                                            <small>
                                                <?= eDenda($data["nama_kendaraan"] ?: "Kendaraan") ?>
                                            </small>
                                        </td>

                                        <td>
                                            <?= eDenda(labelJenisDenda($data["jenis_denda"])) ?>
                                            <br>
                                            <small>
                                                <?= eDenda($data["keterangan"] ?: "-") ?>
                                            </small>
                                        </td>

                                        <td>
                                            <?= date("d-m-Y", strtotime($data["dibuat_pada"])) ?>
                                        </td>

                                        <td>
                                            Rp <?= number_format(
                                                    (float) $data["jumlah_denda"],
                                                    0,
                                                    ",",
                                                    "."
                                                ) ?>
                                        </td>

                                        <td>
                                            <span class="status-badge">
                                                <?= eDenda(labelStatusDenda($data["status_denda"])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?php if ($data["status_denda"] === "belum_dibayar"): ?>

                                                <a
                                                    href="bayar-denda.php?id_denda=<?= (int) $data["id_denda"] ?>"
                                                    class="btn-bayar-denda">
                                                    <i class="fa-solid fa-wallet"></i>
                                                    Bayar Denda
                                                </a>

                                            <?php elseif ($data["status_denda"] === "menunggu_verifikasi"): ?>

                                                <span class="status-menunggu">
                                                    Menunggu Verifikasi
                                                </span>

                                            <?php elseif ($data["status_denda"] === "lunas"): ?>

                                                <span class="status-lunas">
                                                    <i class="fa-solid fa-circle-check"></i>
                                                    Lunas
                                                </span>

                                            <?php else: ?>

                                                <span>-</span>

                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align:center; padding:25px;">
                                        Belum ada data denda.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>

                    </table>
                </div>
                <div class="info-note">Denda final ditentukan berdasarkan hasil pemeriksaan petugas RentalKu.</div>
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
    <script src="js/denda.js"></script>
</body>

</html>