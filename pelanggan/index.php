<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

$isLogin = isset($_SESSION["id_user"]) &&
    ($_SESSION["role"] ?? "") === "pelanggan";

// Fungsi untuk mengambil jumlah data
function ambilTotal($conn, $sql)
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        die("Query statistik gagal: " . mysqli_error($conn));
    }

    $data = mysqli_fetch_assoc($result);
    return (int) ($data["total"] ?? 0);
}

// 1. Jumlah kendaraan aktif
$jumlahKendaraan = ambilTotal($conn, "
    SELECT COUNT(*) AS total
    FROM kendaraan
    WHERE status_kendaraan <> 'nonaktif'
");

// 2. Jumlah pelanggan aktif
$jumlahPelanggan = ambilTotal($conn, "
    SELECT COUNT(*) AS total
    FROM pelanggan p
    JOIN users u ON p.id_user = u.id_user
    WHERE u.role = 'pelanggan'
      AND u.status_akun = 'aktif'
");

// 3. Jumlah perjalanan
$jumlahPerjalanan = ambilTotal($conn, "
    SELECT COUNT(*) AS total
    FROM rental
    WHERE status_rental <> 'dibatalkan'
");

// 4. Jumlah booking selesai
$jumlahSelesai = ambilTotal($conn, "
    SELECT COUNT(*) AS total
    FROM rental
    WHERE status_rental = 'selesai'
");
// Mengambil data kendaraan beserta jenisnya
$queryDaftarKendaraan = mysqli_query($conn, "
    SELECT
        k.id_kendaraan,
        k.nama_kendaraan,
        k.merek,
        k.model,
        k.harga_sewa_per_hari,
        k.deskripsi,
        k.foto,
        k.status_kendaraan,
        j.nama_jenis
    FROM kendaraan k
    JOIN jenis_kendaraan j ON k.id_jenis = j.id_jenis
    WHERE k.status_kendaraan != 'nonaktif'
    ORDER BY k.dibuat_pada DESC
");

$daftarKendaraan = [];

while ($row = mysqli_fetch_assoc($queryDaftarKendaraan)) {
    $daftarKendaraan[] = $row;
}

// Mengambil daftar kategori kendaraan
$queryJenis = mysqli_query($conn, "
    SELECT DISTINCT j.nama_jenis
    FROM jenis_kendaraan j
    JOIN kendaraan k ON j.id_jenis = k.id_jenis
    WHERE k.status_kendaraan != 'nonaktif'
    ORDER BY j.nama_jenis ASC
");

$daftarJenis = [];

while ($jenis = mysqli_fetch_assoc($queryJenis)) {
    $daftarJenis[] = $jenis['nama_jenis'];
}

function urlFotoKendaraan($foto)
{
    $foto = trim((string) $foto);

    if ($foto === '') {
        return 'https://placehold.co/1000x600?text=Foto+Kendaraan';
    }

    $foto = str_replace('\\', '/', $foto);
    $foto = ltrim($foto, '/');

    // Jika database hanya menyimpan nama file
    if (strpos($foto, 'uploads/') !== 0) {
        $foto = 'uploads/kendaraan/' . $foto;
    }

    // Sesuaikan jika halaman berada di folder pelanggan
    $prefix = (strpos($_SERVER['SCRIPT_NAME'], '/pelanggan/') !== false)
        ? '../'
        : '';

    return $prefix . $foto;
}
?>



<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="RentalKu menyediakan layanan sewa kendaraan untuk kebutuhan pribadi dan perusahaan.">
    <title>RentalKu — Sewa Kendaraan Terpercaya</title>
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="#beranda"><span class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA
                        KENDARAAN TERPERCAYA</small></span></a>
            <button class="menu-toggle" id="menuToggle" aria-label="Buka menu">☰</button>
            <nav class="main-nav" id="mainNav">
                <a class="active" href="#beranda">Beranda</a>
                <a href="#layanan">Layanan</a>
                <a href="kendaraan.php">Kendaraan</a>
                <a href="#tentang">Tentang Kami</a>
                <a href="#kontak">Kontak</a>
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

    <main>
        <section class="hero" id="beranda">
            <div class="hero-shade"></div>
            <div class="container hero-content">
                <div class="hero-copy">
                    <span class="eyebrow"><i></i> PARTNER PERJALANAN ANDA</span>
                    <h1>Sewa Mobil<br>Lebih Mudah<br><span>Bersama RentalKu.</span></h1>
                    <p>Perjalanan lebih nyaman, aman, dan fleksibel. Temukan kendaraan terbaik dengan layanan
                        profesional dan harga transparan.</p>
                    <div class="hero-buttons">
                        <a class="btn" href="#kendaraan">Jelajahi Kendaraan <span>↗</span></a>
                        <a class="btn btn-ghost" href="#layanan">Lihat Layanan</a>
                    </div>
                </div>
                <div class="hero-note"><span class="live-dot"></span> Armada pilihan, siap menemani perjalanan Anda
                </div>

                <div class="hero-stats">

                    <div>
                        <strong>
                            <span class="count" data-target="<?= $jumlahKendaraan ?>">0</span>+
                        </strong>
                        <small>UNIT KENDARAAN</small>
                    </div>

                    <div>
                        <strong>
                            <span class="count" data-target="<?= $jumlahPelanggan ?>">0</span>+
                        </strong>
                        <small>PELANGGAN</small>
                    </div>

                    <div>
                        <strong>
                            <span class="count" data-target="<?= $jumlahPerjalanan ?>">0</span>+
                        </strong>
                        <small>PERJALANAN</small>
                    </div>

                    <div>
                        <strong>
                            <span class="count" data-target="<?= $jumlahSelesai ?>">0</span>+
                        </strong>
                        <small>BOOKING SELESAI</small>
                    </div>

                    <div>
                        <strong>24/7</strong>
                        <small>LAYANAN BANTUAN</small>
                    </div>

                </div>

            </div>
        </section>

        <section class="services section-light" id="layanan">
            <div class="container">
                <div class="section-kicker">LAYANAN RENTALKU</div>
                <div class="section-heading-row">
                    <div>
                        <h2>Layanan sewa mobil<br><span>untuk setiap kebutuhan.</span></h2>
                    </div>
                    <p>Kami menyediakan solusi transportasi yang fleksibel untuk perjalanan bisnis, kebutuhan keluarga,
                        hingga operasional perusahaan.</p>
                </div>
                <div class="service-grid">
                    <article class="service-card service-card-large">
                        <img src="https://images.unsplash.com/photo-1511919884226-fd3cad34687c?auto=format&fit=crop&w=900&q=85"
                            alt="Mobil untuk perjalanan panjang">
                        <div class="service-icon">▣</div>
                        <div class="service-caption"><span>01 / PERJALANAN</span>
                            <h3>Sewa Mobil Jangka Panjang</h3>
                            <p>Solusi kendaraan untuk kebutuhan pribadi maupun operasional perusahaan.</p>
                        </div>
                    </article>
                    <article class="service-card">
                        <img src="https://images.unsplash.com/photo-1493238792000-8113da705763?auto=format&fit=crop&w=800&q=85"
                            alt="Mobil untuk perjalanan pendek">
                        <div class="service-icon">◷</div>
                        <div class="service-caption"><span>02 / FLEKSIBEL</span>
                            <h3>Sewa Mobil Jangka Pendek</h3>
                            <p>Mobilitas harian yang praktis, mudah, dan nyaman.</p>
                        </div>
                    </article>
                    <article class="service-card">
                        <img src="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=800&q=85"
                            alt="Layanan pengemudi">
                        <div class="service-icon">♙</div>
                        <div class="service-caption"><span>03 / PENGEMUDI</span>
                            <h3>Layanan Pengemudi</h3>
                            <p>Perjalanan lebih santai bersama pengemudi profesional.</p>
                        </div>
                    </article>
                    <article class="service-card">
                        <img src="https://images.unsplash.com/photo-1551830820-330a71b99659?auto=format&fit=crop&w=800&q=85"
                            alt="Manajemen armada">
                        <div class="service-icon">▤</div>
                        <div class="service-caption"><span>04 / BISNIS</span>
                            <h3>Manajemen Armada</h3>
                            <p>Kelola kebutuhan kendaraan bisnis secara efisien.</p>
                        </div>
                    </article>
                    <article class="service-card">
                        <img src="https://images.unsplash.com/photo-1486262715619-67b85e0b08d3?auto=format&fit=crop&w=800&q=85"
                            alt="Perawatan kendaraan">
                        <div class="service-icon">✓</div>
                        <div class="service-caption"><span>05 / PERAWATAN</span>
                            <h3>Car Maintenance Program</h3>
                            <p>Dukungan perawatan armada agar kendaraan selalu prima.</p>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="fleet-section" id="kendaraan">
            <div class="container">
                <div class="fleet-top">
                    <div>
                        <div class="section-kicker">ARMADA KAMI</div>
                        <h2>Pilihan mobil sewa untuk<br>setiap kebutuhan bisnis.</h2>
                    </div>
                    <p>Beragam pilihan kendaraan dengan kondisi prima, harga kompetitif, dan layanan yang siap mendukung
                        setiap perjalanan Anda.</p>
                </div>

                <div class="fleet-filters" role="group" aria-label="Filter kendaraan">

                    <button class="filter active" data-filter="Semua">
                        Semua
                    </button>

                    <?php foreach ($daftarJenis as $jenis): ?>
                        <button
                            class="filter"
                            data-filter="<?= htmlspecialchars($jenis) ?>">
                            <?= htmlspecialchars($jenis) ?>
                        </button>
                    <?php endforeach; ?>

                </div>


                <?php if (!empty($daftarKendaraan)): ?>

                    <?php $mobilUtama = $daftarKendaraan[0]; ?>

                    <div class="featured-car" id="featuredCar">

                        <div class="featured-copy">

                            <span class="availability" id="featuredStatus">
                                <i></i>
                                <?= strtoupper($mobilUtama['status_kendaraan']) ?>
                            </span>

                            <span class="car-category" id="featuredCategory">
                                <?= htmlspecialchars($mobilUtama['nama_jenis']) ?>
                            </span>

                            <h3 id="featuredName">
                                <?= htmlspecialchars($mobilUtama['nama_kendaraan']) ?>
                            </h3>

                            <p id="featuredDescription">
                                <?= htmlspecialchars($mobilUtama['deskripsi'] ?? 'Kendaraan pilihan RentalKu.') ?>
                            </p>

                            <div class="featured-price" id="featuredPrice">
                                Rp <?= number_format($mobilUtama['harga_sewa_per_hari'], 0, ',', '.') ?>
                                <small>/ hari</small>
                            </div>

                        </div>

                        <?php
                        $fotoUtama = !empty($mobilUtama['foto'])
                            ? "../" . ltrim($mobilUtama['foto'], "/")
                            : "https://placehold.co/1000x600?text=Foto+Kendaraan";
                        ?>

                        <img
                            id="featuredImage"
                            src="<?= htmlspecialchars(urlFotoKendaraan($mobilUtama['foto'])) ?>"
                            alt="<?= htmlspecialchars($mobilUtama['nama_kendaraan'], ENT_QUOTES, 'UTF-8') ?>">

                        <div class="featured-actions">

                            <button class="btn" id="prevCar" aria-label="Mobil sebelumnya">
                                ‹
                            </button>

                            <button class="btn" id="nextCar" aria-label="Mobil berikutnya">
                                ›
                            </button>

                            <a class="btn" id="detailCar"
                                href="kendaraan.php?id=<?= $mobilUtama['id_kendaraan'] ?>">
                                Lihat Detail
                            </a>

                            <a class="btn" id="bookingCar"
                                href="<?= $isLogin ? 'booking.php?id=' . $mobilUtama['id_kendaraan'] : 'login.php' ?>">
                                Booking Sekarang ↗
                            </a>

                        </div>

                    </div>

                <?php else: ?>

                    <div class="featured-car">
                        <div class="featured-copy">
                            <h3>Belum Ada Kendaraan</h3>
                            <p>Saat ini belum ada kendaraan yang tersedia di RentalKu.</p>
                        </div>
                    </div>

                <?php endif; ?>


                <div class="car-thumbnails" id="carThumbnails">

                    <?php foreach ($daftarKendaraan as $index => $mobil): ?>

                        <button
                            class="car-thumb <?= $index === 0 ? 'active' : '' ?>"
                            data-index="<?= $index ?>">

                            <img src="<?= htmlspecialchars(urlFotoKendaraan($mobil['foto'])) ?>">

                            <span>
                                <?= htmlspecialchars($mobil['nama_kendaraan']) ?>
                            </span>

                        </button>

                    <?php endforeach; ?>

                </div>

                <div class="fleet-bottom">
                    <p>Butuh kendaraan lain? Kami siap membantu menemukan armada yang sesuai kebutuhan Anda.</p><a
                        class="text-link" href="kendaraan.php">Lihat semua kendaraan ↗</a>
                </div>
            </div>
        </section>

        <section class="support-section section-light" id="tentang">
            <div class="container">
                <div class="section-kicker">LAYANAN PENDUKUNG SEWA MOBIL</div>
                <div class="support-heading">
                    <h2>Satu kontrak sewa mobil,<br>semua urusan kendaraan kami tangani.</h2>
                    <p>RentalKu hadir sebagai partner perjalanan yang membantu kebutuhan transportasi Anda dari awal
                        hingga akhir.</p>
                </div>
                <div class="support-grid">
                    <article class="support-feature"><img
                            src="https://images.unsplash.com/photo-1551830820-330a71b99659?auto=format&fit=crop&w=1000&q=85"
                            alt="Customer service RentalKu">
                        <div class="support-feature-content"><span>LAYANAN PRIORITAS</span>
                            <h3>Layanan Darurat 24 Jam</h3>
                            <p>Tim kami siap membantu ketika Anda membutuhkan dukungan di perjalanan.</p><a
                                class="pill-link" href="#kontak">☎ Hubungi Kami</a>
                        </div>
                    </article>
                    <article class="support-card"><b>♧</b><span>01 / KEMUDAHAN</span>
                        <h3>Mobil Pengganti</h3>
                        <p>Solusi kendaraan pengganti untuk menjaga perjalanan tetap berjalan.</p>
                    </article>
                    <article class="support-card"><b>▧</b><span>02 / PERLINDUNGAN</span>
                        <h3>Perlindungan Perjalanan</h3>
                        <p>Dukungan layanan untuk memberikan rasa aman selama masa sewa.</p>
                    </article>
                    <article class="support-card"><b>♙</b><span>03 / PENGEMUDI</span>
                        <h3>Pengemudi Siap Antar</h3>
                        <p>Pengemudi profesional untuk kebutuhan perjalanan Anda.</p>
                    </article>
                    <article class="support-card"><b>✓</b><span>04 / KUALITAS</span>
                        <h3>Armada Terawat</h3>
                        <p>Pengecekan berkala untuk menjaga kendaraan tetap prima.</p>
                    </article>
                    <article class="support-wide"><b>▣</b>
                        <div><span>05 / ADMINISTRASI</span>
                            <h3>Pengajuan STNK, KIR</h3>
                            <p>Bantuan administrasi kendaraan untuk kebutuhan operasional perusahaan.</p>
                        </div><a href="#kontak">Pelajari lebih lanjut ↗</a>
                    </article>
                </div>
            </div>
        </section>

        <section class="coverage-section">
            <div class="container">
                <div class="section-kicker">JARINGAN SEWA MOBIL RENTALKU</div>
                <div class="coverage-heading">
                    <div>
                        <h2>Sewa mobil di berbagai kota Indonesia,<br><span>didukung titik layanan di setiap
                                wilayah.</span></h2>
                    </div>
                    <p>Jangkauan layanan RentalKu terus berkembang untuk membantu kebutuhan transportasi Anda di
                        berbagai kota.</p>
                </div>
                <div class="map-panel">
                    <div class="map-grid"></div>
                    <div class="map-dots"></div>
                    <svg class="indonesia-map" viewBox="0 0 900 300" role="img"
                        aria-label="Ilustrasi peta jaringan layanan Indonesia">
                        <g fill="#174568" stroke="#2a7296" stroke-width="1.2">
                            <path
                                d="M55 110l30-20 55 4 34 23-12 18-50 4-35-10z M185 145l30-12 30 8 20 24-35 15-39-12z M300 150l50-18 60 10 42 25-28 20-73-3-45-14z M445 165l28-16 28 10-8 24-35 4z M530 170l65-20 75 12 36 28-33 19-75-5-58-16z M695 190l34-16 42 13 8 22-37 12-40-12z M790 110l26-14 30 10-6 20-35 5z" />
                            <path
                                d="M110 180l15 10-5 35-13 20-8-27z M230 200l16 10-3 35-13 12-8-28z M390 220l15 5-5 35-15 8-5-28z M610 225l18 8-4 30-16 8-8-28z" />
                        </g>
                        <g stroke="#36b8ed" stroke-width="1.4" stroke-dasharray="4 6" fill="none" opacity=".8">
                            <path d="M105 125Q260 35 365 160T620 175T810 125" />
                            <path d="M365 160Q470 80 550 175T730 195" />
                        </g>
                        <g fill="#49c7ff" stroke="#d8f5ff" stroke-width="3">
                            <circle cx="105" cy="125" r="6" />
                            <circle cx="365" cy="160" r="7" />
                            <circle cx="550" cy="175" r="6" />
                            <circle cx="730" cy="195" r="6" />
                            <circle cx="810" cy="125" r="5" />
                        </g>
                    </svg>
                    <div class="map-label"><i></i> JARINGAN RENTALKU INDONESIA</div>
                </div>
                <div class="city-filters"><button class="active">Semua Kota</button><button>Jawa &
                        Bali</button><button>Sumatera</button><button>Kalimantan</button><button>Sulawesi</button><button
                        class="city-search">⌕ Cari kota atau wilayah</button></div>
                <div class="city-grid">
                    <article class="city-card city-featured"><span class="city-tag">KANTOR UTAMA</span><small>01 / JAWA
                            BARAT</small>
                        <h3>Jakarta</h3>
                        <p>Jl. Sudirman No. 123, Jakarta Pusat. Melayani kebutuhan sewa kendaraan area Jabodetabek.</p>
                        <div class="city-contact">✉ info@rentalku.id</div><a href="#kontak">Hubungi cabang ↗</a>
                    </article>
                    <article class="city-card"><small>02 / JAWA TIMUR</small>
                        <h3>Surabaya</h3>
                        <p>Layanan kendaraan untuk kebutuhan bisnis dan perjalanan.</p>
                        <div class="city-contact">☎ 0812-3456-7890</div><a href="#kontak">Detail cabang ↗</a>
                    </article>
                    <article class="city-card"><small>03 / JAWA TENGAH</small>
                        <h3>Semarang</h3>
                        <p>Armada pilihan untuk perjalanan dalam dan luar kota.</p>
                        <div class="city-contact">☎ 0812-3456-7890</div><a href="#kontak">Detail cabang ↗</a>
                    </article>
                    <article class="city-card"><small>04 / JAWA BARAT</small>
                        <h3>Bandung</h3>
                        <p>Solusi sewa kendaraan untuk aktivitas harian dan bisnis.</p>
                        <div class="city-contact">☎ 0812-3456-7890</div><a href="#kontak">Detail cabang ↗</a>
                    </article>
                </div>
            </div>
        </section>

        <section class="contact-cta" id="kontak">
            <div class="container contact-inner">
                <div class="contact-copy">
                    <div class="section-kicker">KONTAK KAMI</div>
                    <h2>Hubungi Kami<br>untuk Penawaran<br>Sewa Mobil Terbaik!</h2>
                    <p>Tim RentalKu siap membantu menemukan solusi kendaraan yang sesuai dengan kebutuhan Anda.
                        Konsultasikan kebutuhan sewa Anda sekarang.</p>
                    <div class="contact-points"><span>✓ Tim layanan siap membantu</span><span>✓ Layanan pelanggan
                            responsif</span></div>
                </div>
                <div class="contact-actions"><a href="https://wa.me/6281234567890"
                        class="contact-method"><b>◉</b><span><small>WHATSAPP</small><strong>Chat 0812 3456
                                7890</strong></span><i>↗</i></a><a href="tel:02198767777"
                        class="contact-method"><b>☎</b><span><small>TELEPON</small><strong>021 9876
                                7777</strong></span><i>↗</i></a><a href="mailto:info@rentalku.id"
                        class="contact-method"><b>✉</b><span><small>EMAIL</small><strong>info@rentalku.id</strong></span><i>↗</i></a>
                </div>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-topline"><span>✓ Armada terawat dan siap jalan</span><span>✓ Layanan pelanggan
                    responsif</span><span>✓ Harga transparan</span></div>
            <div class="footer-grid">
                <div class="footer-about"><a class="brand footer-brand" href="#beranda"><span
                            class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA KENDARAAN
                                TERPERCAYA</small></span></a>
                    <p>RentalKu merupakan layanan penyewaan kendaraan yang mengutamakan kenyamanan, keamanan, dan
                        kemudahan untuk setiap perjalanan.</p>
                </div>
                <div>
                    <h4>PERUSAHAAN</h4><a href="#tentang">Tentang Kami</a><a href="#layanan">Layanan</a><a
                        href="#kontak">Hubungi Kami</a>
                </div>
                <div>
                    <h4>LAYANAN</h4><a href="#kendaraan">Sewa Mobil Harian</a><a href="#kendaraan">Sewa Mobil
                        Bulanan</a><a href="#layanan">Layanan Pengemudi</a>
                </div>
                <div>
                    <h4>BANTUAN</h4><a href="#cara">Cara Sewa</a><a href="#kontak">Pusat Bantuan</a><a
                        href="#kontak">Pertanyaan Umum</a>
                </div>
                <div>
                    <h4>IKUTI KAMI</h4>
                    <div class="social-links">
                        <a href="#" aria-label="Instagram">
                            <i class="fa-brands fa-instagram"></i>
                        </a>

                        <a href="#" aria-label="Facebook">
                            <i class="fa-brands fa-facebook-f"></i>
                        </a>

                        <a href="#" aria-label="LinkedIn">
                            <i class="fa-brands fa-linkedin-in"></i>
                        </a>
                    </div>
                    <p class="footer-email">info@rentalku.id</p>
                </div>
            </div>
            <div class="footer-bottom"><span>© 2026 RentalKu. Seluruh hak cipta dilindungi.</span><span>Privasi &nbsp; ·
                    &nbsp; Syarat dan Ketentuan</span></div>
        </div>
    </footer>

    <script>
        const fleet = <?= json_encode(
                            $daftarKendaraan,
                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                        ) ?>;

        const isLogin = <?= $isLogin ? 'true' : 'false' ?>;
    </script>

    <script src="../pelanggan/js/index.js"></script>
</body>

</html>