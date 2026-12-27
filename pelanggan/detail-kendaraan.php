<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

// Cek login pelanggan
$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

// Ambil ID kendaraan dari URL
$idKendaraan = isset($_GET["id"]) ? (int) $_GET["id"] : 0;

if ($idKendaraan <= 0) {
    header("Location: kendaraan.php");
    exit;
}

// Ambil detail kendaraan dari database
$stmt = mysqli_prepare($conn, "
    SELECT
        k.id_kendaraan,
        k.nama_kendaraan,
        k.merek,
        k.model,
        k.nomor_polisi,
        k.tahun,
        k.warna,
        k.transmisi,
        k.kapasitas_penumpang,
        k.harga_sewa_per_hari,
        k.deskripsi,
        k.foto,
        k.status_kendaraan,
        j.nama_jenis
    FROM kendaraan k
    JOIN jenis_kendaraan j
        ON k.id_jenis = j.id_jenis
    WHERE k.id_kendaraan = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $idKendaraan);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$kendaraan = mysqli_fetch_assoc($result);

if (!$kendaraan) {
    header("Location: kendaraan.php");
    exit;
}

// Tentukan status kendaraan
$status = $kendaraan["status_kendaraan"];

$daftarStatus = [
    "tersedia" => "Tersedia",
    "disewa" => "Sedang Disewa",
    "perawatan" => "Dalam Perawatan",
    "nonaktif" => "Tidak Tersedia"
];

$namaStatus = $daftarStatus[$status] ?? ucfirst($status);

// Format harga
$harga = number_format(
    (float) $kendaraan["harga_sewa_per_hari"],
    0,
    ",",
    "."
);

// Link booking
$linkBooking = $isLogin
    ? "booking.php?id=" . $kendaraan["id_kendaraan"]
    : "login.php";

function urlFotoKendaraan($foto)
{
    $foto = trim((string) $foto);

    if ($foto === "") {
        return "";
    }

    if (preg_match('~^https?://~i', $foto)) {
        return $foto;
    }

    $foto = str_replace("\\", "/", $foto);

    while (strpos($foto, "../") === 0) {
        $foto = substr($foto, 3);
    }

    if (strpos($foto, "uploads/") === 0) {
        return "../" . $foto;
    }

    return "../uploads/kendaraan/" . basename($foto);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Detail Kendaraan pelanggan RentalKu.">
    <title>Detail Kendaraan — RentalKu</title>
    <link rel="stylesheet" href="css/detail-kendaraan.css">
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
            <h1>Detail Kendaraan</h1>
            <p>Kenali spesifikasi kendaraan sebelum mengajukan booking.</p>
        </div>
    </section>

    <main class="page-content">
        <div class="container">

            <div class="form-layout">

                <!-- INFORMASI KENDARAAN -->
                <section class="content-panel">

                    <?php if (!empty($kendaraan["foto"])): ?>

                        <img
                            src="<?= htmlspecialchars(urlFotoKendaraan($kendaraan["foto"])) ?>"
                            alt="<?= htmlspecialchars($kendaraan["nama_kendaraan"]) ?>"
                            class="detail-vehicle-image">

                    <?php else: ?>

                        <div class="vehicle-placeholder"
                            style="height:300px;font-size:90px;border-radius:9px">
                            🚙
                        </div>

                    <?php endif; ?>

                    <div style="margin-top:24px">

                        <div class="section-kicker">
                            <?= htmlspecialchars($kendaraan["nama_jenis"]) ?>
                            • ARMADA RENTALKU
                        </div>

                        <h2 style="font:600 30px 'Playfair Display',serif;margin:8px 0">
                            <?= htmlspecialchars(
                                $kendaraan["merek"] . " " . $kendaraan["nama_kendaraan"]
                            ) ?>
                        </h2>

                        <p class="muted-text" style="line-height:1.8">
                            <?= !empty($kendaraan["deskripsi"])
                                ? nl2br(htmlspecialchars($kendaraan["deskripsi"]))
                                : "Belum ada deskripsi kendaraan." ?>
                        </p>

                        <div class="customer-grid"
                            style="grid-template-columns:repeat(2,1fr);margin-top:20px">

                            <div class="info-note">
                                Kapasitas<br>
                                <b>
                                    <?= (int) $kendaraan["kapasitas_penumpang"] ?>
                                    penumpang
                                </b>
                            </div>

                            <div class="info-note">
                                Transmisi<br>
                                <b>
                                    <?= htmlspecialchars(ucfirst($kendaraan["transmisi"])) ?>
                                </b>
                            </div>

                            <div class="info-note">
                                Tahun<br>
                                <b>
                                    <?= htmlspecialchars($kendaraan["tahun"]) ?>
                                </b>
                            </div>

                            <div class="info-note">
                                Warna<br>
                                <b>
                                    <?= htmlspecialchars($kendaraan["warna"]) ?>
                                </b>
                            </div>

                            <div class="info-note">
                                Model<br>
                                <b>
                                    <?= htmlspecialchars($kendaraan["model"]) ?>
                                </b>
                            </div>

                            <div class="info-note">
                                Nomor Polisi<br>
                                <b>
                                    <?= htmlspecialchars($kendaraan["nomor_polisi"]) ?>
                                </b>
                            </div>

                        </div>

                    </div>

                </section>

                <!-- RINGKASAN HARGA DAN BOOKING -->
                <aside class="summary-box">

                    <span class="status <?= htmlspecialchars($status) ?>">
                        <?= htmlspecialchars($namaStatus) ?>
                    </span>

                    <h3 style="margin-top:15px">
                        <?= htmlspecialchars(
                            $kendaraan["merek"] . " " . $kendaraan["nama_kendaraan"]
                        ) ?>
                    </h3>

                    <p>Harga sewa kendaraan</p>

                    <div class="summary-price">
                        Rp <?= $harga ?>
                        <small style="font-size:11px">/ hari</small>
                    </div>

                    <p>
                        Harga sewa dihitung berdasarkan durasi pemesanan
                        dan akan mengikuti konfirmasi booking.
                    </p>

                    <div class="form-actions">

                        <?php if ($status === "tersedia"): ?>

                            <a class="btn-secondary" style="width: 100%;" href="booking.php?id=<?= (int) $kendaraan["id_kendaraan"] ?>">
                                Booking Sekarang
                            </a>

                        <?php else: ?>

                            <button class="btn"
                                type="button"
                                disabled
                                style="width:100%;opacity:.5;cursor:not-allowed">
                                Kendaraan Tidak Tersedia
                            </button>

                        <?php endif; ?>

                        <a class="btn-secondary"
                            href="kendaraan.php"
                            style="width:100%">
                            Kembali ke Kendaraan
                        </a>

                    </div>

                </aside>

            </div>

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
    <script src="js/detail-kendaraan.js"></script>
</body>

</html>