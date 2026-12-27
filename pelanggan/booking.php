<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

// Ambil ID pelanggan
$idUser = (int) $_SESSION["id_user"];

$stmtPelanggan = mysqli_prepare(
    $conn,
    "SELECT id_pelanggan FROM pelanggan WHERE id_user = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmtPelanggan, "i", $idUser);
mysqli_stmt_execute($stmtPelanggan);
$resultPelanggan = mysqli_stmt_get_result($stmtPelanggan);
$dataPelanggan = mysqli_fetch_assoc($resultPelanggan);

if (!$dataPelanggan) {
    die("Data pelanggan tidak ditemukan.");
}

$idPelanggan = (int) $dataPelanggan["id_pelanggan"];

// Ambil kendaraan yang tersedia
$queryKendaraan = mysqli_query($conn, "
    SELECT id_kendaraan, nama_kendaraan, merek,
           harga_sewa_per_hari
    FROM kendaraan
    WHERE status_kendaraan = 'tersedia'
    ORDER BY merek ASC, nama_kendaraan ASC
");

$daftarKendaraan = [];
while ($row = mysqli_fetch_assoc($queryKendaraan)) {
    $daftarKendaraan[] = $row;
}

// Kendaraan yang dipilih dari halaman sebelumnya
$idPilihan = isset($_GET["id"]) ? (int) $_GET["id"] : 0;

// Pesan dari proses booking
$pesan = $_SESSION["pesan_booking"] ?? "";
$jenisPesan = $_SESSION["jenis_pesan_booking"] ?? "";
unset($_SESSION["pesan_booking"], $_SESSION["jenis_pesan_booking"]);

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
    <meta name="description" content="Booking Kendaraan pelanggan RentalKu.">
    <title>Booking Kendaraan — RentalKu</title>
    <link rel="stylesheet" href="css/booking.css">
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
            <h1>Booking Kendaraan</h1>
            <p>Lengkapi informasi penyewaan untuk mengajukan pemesanan kendaraan.</p>
        </div>
    </section>

    <main class="page-content">
        <div class="container">
            <div class="form-layout">

                <form class="content-panel demo-form"
                    action="../proses/booking_proses.php"
                    method="POST">

                    <h2>Form Pengajuan Booking</h2>
                    <p class="muted-text" style="margin-bottom:22px">
                        Isi data penyewaan dengan benar.
                    </p>

                    <?php if ($pesan !== ""): ?>
                        <div class="info-note">
                            <?= e($pesan) ?>
                        </div>
                    <?php endif; ?>

                    <div class="form-grid">

                        <div class="form-field full">
                            <label for="id_kendaraan">PILIH KENDARAAN</label>
                            <select name="id_kendaraan" id="id_kendaraan" required>
                                <option value="">Pilih kendaraan</option>

                                <?php foreach ($daftarKendaraan as $mobil): ?>
                                    <option
                                        value="<?= (int) $mobil["id_kendaraan"] ?>"
                                        data-harga="<?= (float) $mobil["harga_sewa_per_hari"] ?>"
                                        <?= $idPilihan === (int) $mobil["id_kendaraan"] ? "selected" : "" ?>>
                                        <?= e($mobil["merek"] . " " . $mobil["nama_kendaraan"]) ?>
                                        — Rp <?= number_format((float) $mobil["harga_sewa_per_hari"], 0, ",", ".") ?>/hari
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <?php if (count($daftarKendaraan) === 0): ?>
                                <small>Belum ada kendaraan yang tersedia saat ini.</small>
                            <?php endif; ?>
                        </div>

                        <div class="form-field">
                            <label for="tanggal_mulai">TANGGAL MULAI</label>
                            <input type="date" name="tanggal_mulai"
                                id="tanggal_mulai" min="<?= date("Y-m-d") ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="tanggal_selesai">TANGGAL SELESAI</label>
                            <input type="date" name="tanggal_selesai"
                                id="tanggal_selesai" min="<?= date("Y-m-d") ?>" required>
                        </div>

                        <div class="form-field full">
                            <label for="lokasi_pengambilan">LOKASI PENGAMBILAN</label>
                            <input type="text" name="lokasi_pengambilan"
                                id="lokasi_pengambilan"
                                placeholder="Masukkan lokasi pengambilan"
                                maxlength="255" required>
                        </div>

                        <div class="form-field full">
                            <label for="catatan">CATATAN TAMBAHAN</label>
                            <textarea name="catatan" id="catatan" rows="3"
                                placeholder="Catatan (opsional)"></textarea>
                        </div>
                    </div>

                    <div class="info-note">
                        Pengajuan booking akan diperiksa dan dikonfirmasi oleh petugas RentalKu.
                        Total harga akan dihitung berdasarkan tanggal penyewaan.
                    </div>

                    <div class="form-field full">
                        <label>ESTIMASI TOTAL HARGA</label>
                        <h3 id="totalHarga">Rp 0</h3>
                        <small id="infoDurasi">Pilih kendaraan dan tanggal sewa.</small>
                    </div>

                    <div class="form-actions">
                        <button class="btn" type="submit"
                            <?= count($daftarKendaraan) === 0 ? "disabled" : "" ?>>
                            Kirim Pengajuan ↗
                        </button>
                        <a class="btn-secondary" href="kendaraan.php">
                            Pilih Kendaraan Lain
                        </a>
                    </div>
                </form>

                <aside class="summary-box">
                    <h3>Alur Penyewaan</h3>
                    <p>01 — Pilih kendaraan dan tanggal sewa.</p>
                    <p>02 — Kirim pengajuan booking.</p>
                    <p>03 — Tunggu konfirmasi petugas.</p>
                    <p>04 — Selesaikan pembayaran sesuai instruksi.</p>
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
                    <p>RentalKu merupakan layanan penyewaan kendaraan yang mengutamakan kenyamanan,
                        keamanan, dan kemudahan untuk setiap perjalanan.</p>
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
        const pilihanKendaraan = document.getElementById("id_kendaraan");
        const tanggalMulai = document.getElementById("tanggal_mulai");
        const tanggalSelesai = document.getElementById("tanggal_selesai");
        const totalHarga = document.getElementById("totalHarga");
        const infoDurasi = document.getElementById("infoDurasi");

        function hitungTotal() {
            const option = pilihanKendaraan.options[pilihanKendaraan.selectedIndex];
            const harga = Number(option?.dataset?.harga || 0);

            if (!tanggalMulai.value || !tanggalSelesai.value || harga <= 0) {
                totalHarga.textContent = "Rp 0";
                infoDurasi.textContent = "Pilih kendaraan dan tanggal sewa.";
                return;
            }

            const mulai = new Date(tanggalMulai.value + "T00:00:00");
            const selesai = new Date(tanggalSelesai.value + "T00:00:00");
            const selisih = Math.round((selesai - mulai) / 86400000);

            if (selisih < 0) {
                totalHarga.textContent = "Tanggal tidak valid";
                infoDurasi.textContent = "Tanggal selesai tidak boleh sebelum tanggal mulai.";
                return;
            }

            const jumlahHari = selisih + 1;
            const total = harga * jumlahHari;

            totalHarga.textContent = "Rp " + total.toLocaleString("id-ID");
            infoDurasi.textContent = jumlahHari + " hari × Rp " +
                harga.toLocaleString("id-ID") + " per hari";
        }

        pilihanKendaraan.addEventListener("change", hitungTotal);
        tanggalMulai.addEventListener("change", () => {
            tanggalSelesai.min = tanggalMulai.value;
            hitungTotal();
        });
        tanggalSelesai.addEventListener("change", hitungTotal);

        hitungTotal();
    </script>
    <script src="js/booking.js"></script>
</body>

</html>