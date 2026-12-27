<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

$idUser = (int) $_SESSION["id_user"];

// Ambil data profil dari database
$stmt = mysqli_prepare($conn, "
    SELECT
        u.nama,
        u.email,
        u.no_hp,
        p.alamat,
        p.no_identitas
    FROM users u
    LEFT JOIN pelanggan p ON u.id_user = p.id_user
    WHERE u.id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$profil = mysqli_fetch_assoc($result);

if (!$profil) {
    die("Data profil tidak ditemukan.");
}

// Ambil pesan dari proses penyimpanan
$pesan = $_SESSION["pesan_profil"] ?? "";
$jenisPesan = $_SESSION["jenis_pesan_profil"] ?? "";

unset($_SESSION["pesan_profil"], $_SESSION["jenis_pesan_profil"]);

function e($nilai)
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Profil Saya pelanggan RentalKu.">
    <title>Profil Saya — RentalKu</title>
    <link rel="stylesheet" href="css/profil.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>

    <header class="site-header">
        <div class="container nav-wrap">

            <a class="brand" href="index.php">
                <span class="brand-symbol">R</span>
                <span>Rental<span>Ku</span><small>SEWA KENDARAAN TERPERCAYA</small></span>
            </a>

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
            <h1>Profil Saya</h1>
            <p>Kelola informasi akun dan data pribadi Anda.</p>
        </div>
    </section>

    <main class="page-content">
        <div class="container">

            <?php if ($pesan !== ""): ?>
                <div class="info-note">
                    <?= e($pesan) ?>
                </div>
            <?php endif; ?>

            <div class="form-layout">

                <form class="content-panel demo-form"
                    action="../proses/profil_proses.php"
                    method="POST">

                    <div class="profile-head">
                        <div class="profile-avatar">♙</div>

                        <div>
                            <h2 style="font:600 24px 'Playfair Display',serif;margin:0">
                                Informasi Profil
                            </h2>
                            <p class="muted-text">
                                Perbarui informasi kontak Anda.
                            </p>
                        </div>
                    </div>

                    <div class="form-grid">

                        <div class="form-field">
                            <label for="nama">NAMA LENGKAP</label>
                            <input
                                type="text"
                                id="nama"
                                name="nama"
                                value="<?= e($profil["nama"]) ?>"
                                maxlength="100"
                                required>
                        </div>

                        <div class="form-field">
                            <label for="email">EMAIL</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="<?= e($profil["email"]) ?>"
                                maxlength="150"
                                required>
                        </div>

                        <div class="form-field">
                            <label for="no_hp">NOMOR TELEPON</label>
                            <input
                                type="tel"
                                id="no_hp"
                                name="no_hp"
                                value="<?= e($profil["no_hp"]) ?>"
                                maxlength="20"
                                placeholder="08xxxxxxxxxx">
                        </div>

                        <div class="form-field">
                            <label for="no_identitas">NOMOR IDENTITAS</label>
                            <input
                                type="text"
                                id="no_identitas"
                                name="no_identitas"
                                value="<?= e($profil["no_identitas"]) ?>"
                                maxlength="50"
                                placeholder="Masukkan nomor identitas">
                        </div>

                        <div class="form-field full">
                            <label for="alamat">ALAMAT</label>
                            <textarea
                                id="alamat"
                                name="alamat"
                                rows="3"
                                placeholder="Alamat lengkap"><?= e($profil["alamat"]) ?></textarea>
                        </div>

                    </div>

                    <div class="form-actions">
                        <button class="btn" type="submit">
                            Simpan Perubahan ↗
                        </button>
                    </div>

                </form>

                <aside class="summary-box">
                    <h3>Keamanan Akun</h3>

                    <p>
                        Jaga kerahasiaan kata sandi dan informasi akun Anda.
                        Jangan membagikan data login kepada orang lain.
                    </p>

                    <a class="btn"
                        href="../proses/logout.php"
                        style="background:#fff;color:#087ac4;width:100%">
                        Keluar dari Akun
                    </a>
                </aside>

            </div>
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
                        <span>Rental<span>Ku</span><small>SEWA KENDARAAN TERPERCAYA</small></span>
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

            <div class="footer-bottom">
                <span>© 2026 RentalKu. Seluruh hak cipta dilindungi.</span>
                <span>Privasi · Syarat dan Ketentuan</span>
            </div>

        </div>
    </footer>

    <script src="js/profil.js"></script>

</body>

</html>