<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Masuk pelanggan RentalKu.">
    <title>Masuk — RentalKu</title>
    <link rel="stylesheet" href="css/login.css">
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
        $pesan = $_GET["error"] ?? "";
        $sukses = $_GET["success"] ?? "";

        if ($pesan === "salah") {
            echo "<p>Email atau password salah.</p>";
        } elseif ($pesan === "kosong") {
            echo "<p>Masukkan email dan password.</p>";
        } elseif ($pesan === "role") {
            echo "<p>Akun ini bukan akun pelanggan.</p>";
        } elseif ($pesan === "nonaktif") {
            echo "<p>Akun kamu sedang dinonaktifkan.</p>";
        }

        if ($sukses === "register") {
            echo "<p>Pendaftaran berhasil! Silakan login.</p>";
        } elseif ($sukses === "logout") {
            echo "<p>Kamu berhasil logout.</p>";
        }
        ?>

        <form action="../proses/login_proses.php" method="POST" class="auth-box demo-form">
            <a class="brand" href="index.html">
                <span class="brand-symbol">R</span>
                <span>Rental<span>Ku</span>
                    <small>SEWA KENDARAAN
                        TERPERCAYA
                    </small>
                </span>
            </a>
            <div class="section-kicker">AREA PELANGGAN</div>
            <h1>Selamat Datang Kembali</h1>
            <p>Masuk ke akun RentalKu untuk mengelola booking dan perjalanan Anda.</p>
            <div class="form-field">
                <label for="email">EMAIL</label>
                <input id="email" name="email" type="email" placeholder="Masukan email" required>
            </div>
            <div class="form-field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" placeholder="Masukkan password" required>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">
                    Masuk ke Akun ↗
                </button>
            </div>

            <div class="auth-switch">Belum memiliki akun? <a href="register.php">Daftar sekarang</a></div>
            <div class="auth-switch"><a href="index.php">← Kembali ke Beranda</a></div>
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
                    <h4>BANTUAN</h4><a href="index.php#cara">Cara Sewa</a><a href="index.html#kontak">Pusat
                        Bantuan</a><a href="index.php#kontak">Pertanyaan Umum</a>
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
    <script src="js/login.js"></script>
    <script src="js/auth.js"></script>
</body>

</html>