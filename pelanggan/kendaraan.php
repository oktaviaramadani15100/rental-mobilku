<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

// Ambil seluruh kendaraan yang tidak nonaktif
$queryKendaraan = mysqli_query($conn, "
    SELECT
        k.id_kendaraan,
        k.nama_kendaraan,
        k.merek,
        k.model,
        k.harga_sewa_per_hari,
        k.deskripsi,
        k.foto,
        k.status_kendaraan,
        k.kapasitas_penumpang,
        k.transmisi,
        j.nama_jenis
    FROM kendaraan k
    JOIN jenis_kendaraan j ON k.id_jenis = j.id_jenis
    WHERE k.status_kendaraan != 'nonaktif'
    ORDER BY k.dibuat_pada DESC
");

if (!$queryKendaraan) {
    die("Gagal mengambil data kendaraan: " . mysqli_error($conn));
}

$daftarKendaraan = [];

while ($row = mysqli_fetch_assoc($queryKendaraan)) {
    $daftarKendaraan[] = $row;
}

// Ambil kategori kendaraan dari database
$queryKategori = mysqli_query($conn, "
    SELECT DISTINCT j.nama_jenis
    FROM jenis_kendaraan j
    JOIN kendaraan k ON j.id_jenis = k.id_jenis
    WHERE k.status_kendaraan != 'nonaktif'
    ORDER BY j.nama_jenis ASC
");

$daftarKategori = [];

while ($row = mysqli_fetch_assoc($queryKategori)) {
    $daftarKategori[] = $row["nama_jenis"];
}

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
    <meta name="description" content="Kendaraan pelanggan RentalKu.">
    <title>Kendaraan — RentalKu</title>
    <link rel="stylesheet" href="css/kendaraan.css">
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
            <h1>Pilihan Kendaraan</h1>
            <p>Temukan kendaraan yang tepat untuk menemani setiap perjalanan Anda.</p>
        </div>
    </section>
    <main class="page-content">
        <div class="container">
            <div class="page-title-row">
                <div>
                    <h2>Armada RentalKu</h2>
                    <p>Pilihan kendaraan dengan harga transparan dan kondisi terawat.</p>
                </div>
            </div>

            <div class="content-panel" style="margin-bottom:22px">
                <div class="form-grid">

                    <div class="form-field">
                        <label>CARI KENDARAAN</label>
                        <input
                            id="vehicleSearch"
                            type="search"
                            placeholder="Cari nama kendaraan...">
                    </div>

                    <div class="form-field">
                        <label>KATEGORI</label>

                        <select id="vehicleCategory">
                            <option value="Semua">Semua kategori</option>

                            <?php foreach ($daftarKategori as $kategori): ?>
                                <option value="<?= htmlspecialchars($kategori, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($kategori) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                </div>
            </div>


            <div class="customer-grid" id="vehicleGrid">

                <?php if (count($daftarKendaraan) > 0): ?>

                    <?php foreach ($daftarKendaraan as $mobil): ?>

                        <article
                            class="customer-card"
                            data-name="<?= htmlspecialchars(strtolower($mobil['nama_kendaraan']), ENT_QUOTES, 'UTF-8') ?>"
                            data-category="<?= htmlspecialchars($mobil['nama_jenis'], ENT_QUOTES, 'UTF-8') ?>">

                            <?php if (!empty($mobil['foto'])): ?>

                                <img
                                    src="<?= htmlspecialchars(urlFotoKendaraan($mobil['foto'])) ?>"
                                    alt="<?= htmlspecialchars($mobil['nama_kendaraan'], ENT_QUOTES, 'UTF-8') ?>"
                                    class="vehicle-image">

                            <?php else: ?>

                                <div class="vehicle-placeholder">🚙</div>

                            <?php endif; ?>

                            <div class="customer-card-body">

                                <small class="section-kicker">
                                    <?= htmlspecialchars($mobil['nama_jenis']) ?>
                                </small>

                                <h3>
                                    <?= htmlspecialchars($mobil['nama_kendaraan']) ?>
                                </h3>

                                <p>
                                    <?= htmlspecialchars($mobil['deskripsi'] ?: 'Kendaraan pilihan RentalKu.') ?>
                                </p>

                                <p class="muted-text">
                                    <?= $mobil['kapasitas_penumpang']
                                        ? (int)$mobil['kapasitas_penumpang'] . ' Penumpang'
                                        : 'Kapasitas belum diatur' ?>

                                    &bull;

                                    <?= $mobil['transmisi']
                                        ? ucfirst($mobil['transmisi'])
                                        : 'Transmisi belum diatur' ?>
                                </p>

                                <p class="muted-text">
                                    Status:
                                    <?= htmlspecialchars(ucfirst($mobil['status_kendaraan'])) ?>
                                </p>

                                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">

                                    <span class="price">
                                        Rp <?= number_format($mobil['harga_sewa_per_hari'], 0, ',', '.') ?>
                                        <small style="font-size:10px;color:#708395">/ hari</small>
                                    </span>

                                    <a
                                        class="btn btn-small"
                                        href="detail-kendaraan.php?id=<?= (int)$mobil['id_kendaraan'] ?>">
                                        Detail ↗
                                    </a>

                                </div>

                            </div>
                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="content-panel">
                        <h3>Belum Ada Kendaraan</h3>
                        <p>Belum ada kendaraan yang terdaftar di RentalKu.</p>
                    </div>

                <?php endif; ?>

            </div>

            <p id="emptyVehicle" style="display:none; text-align:center; margin-top:25px;">
                Kendaraan yang kamu cari tidak ditemukan.
            </p>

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
    <script src="js/kendaraan.js"></script>
</body>

</html>