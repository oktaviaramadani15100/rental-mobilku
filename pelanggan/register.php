<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Daftar pelanggan RentalKu.">
    <title>Daftar — RentalKu</title>
    <link rel="stylesheet" href="css/register.css">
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
                <a class="login-link" href="login.php">Masuk</a>
                <a class="btn btn-small" href="register.php">Daftar <span>↗</span></a>
            </div>
        </div>
    </header>
    <main class="auth-area">

        <?php
        $error = $_GET["error"] ?? "";

        $pesan = [
            "data" => "Data pendaftaran belum lengkap atau email tidak valid.",
            "password" => "Password minimal 8 karakter.",
            "konfirmasi" => "Konfirmasi password tidak cocok.",
            "email" => "Email sudah terdaftar.",
            "gagal" => "Pendaftaran gagal. Silakan coba lagi."
        ];

        if (isset($pesan[$error])) {
            echo "<p>" . htmlspecialchars($pesan[$error]) . "</p>";
        }
        ?>

        <form action="../proses/register_proses.php" method="POST" class="auth-box demo-form">
            <a class="brand" href="index.html">
                <span
                    class="brand-symbol">R</span>
                <span>Rental<span>Ku</span><small>SEWA KENDARAAN
                        TERPERCAYA</small>
                </span>
            </a>
            <div class="section-kicker">GABUNG RENTALKU</div>
            <h1>Buat Akun Pelanggan</h1>
            <p>Daftarkan diri Anda untuk menikmati layanan RentalKu.</p>
            <div class="form-field">
                <label>NAMA LENGKAP</label>
                <input type="text" name="nama" placeholder="Nama lengkap" required>
            </div>
            <div class="form-field">
                <label>EMAIL</label>
                <input type="email" name="email" placeholder="nama@email.com" required>
            </div>
            <div class="form-field">
                <label>NOMOR TELEPON</label>
                <input type="tel" name="no_hp" placeholder="08xxxxxxxxxx" required>
            </div>
            <div class="form-field">
                <label>PASSWORD</label>
                <input type="password" name="password" placeholder="Buat password" required>
            </div>
            <div class="form-field">
                <label>KONFIRMASI PASSWORD</label>
                <input type="password" name="konfirmasi_password" placeholder="Ulangi password" required>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Daftar Akun ↗</button>
            </div>
            <div class="auth-switch">
                Sudah punya akun?
                <a href="login.html">Masuk</a>
            </div>
            <div class="auth-switch">
                <a href="index.html">← Kembali ke Beranda</a>
            </div>
        </form>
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
    <script src="js/register.js"></script>
</body>

</html>