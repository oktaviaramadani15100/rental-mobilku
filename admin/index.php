<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}
function totalData($conn, $sql)
{
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return (int)($row["total"] ?? 0);
}
$jumlahKendaraan = totalData($conn, "SELECT COUNT(*) total FROM kendaraan WHERE status_kendaraan <> 'nonaktif'");
$jumlahPelanggan = totalData($conn, "SELECT COUNT(*) total FROM users WHERE role='pelanggan'");
$jumlahPetugas = totalData($conn, "SELECT COUNT(*) total FROM users WHERE role='petugas'");
$bookingMenunggu = totalData($conn, "SELECT COUNT(*) total FROM rental WHERE status_rental='menunggu'");
$jumlahRental = totalData($conn, "SELECT COUNT(*) total FROM rental");
$pembayaranMenunggu = totalData($conn, "SELECT COUNT(*) total FROM pembayaran WHERE status_pembayaran IN ('menunggu','menunggu_verifikasi')");

$bulanLabel = [];
$bulanData = [];

for ($i = 5; $i >= 0; $i--) {
    $tanggal = new DateTime("first day of -$i month");
    $key = $tanggal->format("Y-m");

    $bulanLabel[] = $tanggal->format("M Y");
    $bulanData[$key] = 0;
}

$queryGrafik = "
    SELECT DATE_FORMAT(dibuat_pada, '%Y-%m') AS bulan,
           COUNT(*) AS total
    FROM rental
    WHERE dibuat_pada >= DATE_FORMAT(
        DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01'
    )
    GROUP BY DATE_FORMAT(dibuat_pada, '%Y-%m')
    ORDER BY bulan ASC
";

$resultGrafik = mysqli_query($conn, $queryGrafik);

if ($resultGrafik) {
    while ($row = mysqli_fetch_assoc($resultGrafik)) {
        if (isset($bulanData[$row["bulan"]])) {
            $bulanData[$row["bulan"]] = (int) $row["total"];
        }
    }
}

$dataGrafikBooking = array_values($bulanData);

// Grafik status booking
$statusBooking = [
    "menunggu" => 0,
    "dikonfirmasi" => 0,
    "berjalan" => 0,
    "selesai" => 0,
    "dibatalkan" => 0
];

$queryStatus = "
    SELECT status_rental, COUNT(*) AS total
    FROM rental
    GROUP BY status_rental
";

$resultStatus = mysqli_query($conn, $queryStatus);

if ($resultStatus) {
    while ($row = mysqli_fetch_assoc($resultStatus)) {
        if (isset($statusBooking[$row["status_rental"]])) {
            $statusBooking[$row["status_rental"]] = (int) $row["total"];
        }
    }
}

// Booking terbaru
$queryTerbaru = "
    SELECT
        r.kode_rental,
        u.nama AS nama_pelanggan,
        r.tanggal_booking,
        r.total_harga,
        r.status_rental
    FROM rental r
    JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
    JOIN users u ON pl.id_user = u.id_user
    ORDER BY r.dibuat_pada DESC
    LIMIT 6
";

$resultTerbaru = mysqli_query($conn, $queryTerbaru);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Dashboard Admin | RentalKu</title>
    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
    <div class="layout">
        <aside class="sidebar"> <a class="brand" href="#beranda"><span class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA
                        KENDARAAN TERPERCAYA</small></span></a>
            <div class="role">ADMINISTRATOR</div>

            <nav class="nav">
                <a class="active" href="index.php">
                    <i class="fa-solid fa-gauge-high"></i>
                    <span>Dashboard</span>
                </a>

                <a href="kendaraan.php">
                    <i class="fa-solid fa-car-side"></i>
                    <span>Data Kendaraan</span>
                </a>

                <a href="jenis-kendaraan.php">
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Jenis Kendaraan</span>
                </a>

                <a href="pelanggan.php">
                    <i class="fa-solid fa-users"></i>
                    <span>Data Pelanggan</span>
                </a>

                <a href="petugas.php">
                    <i class="fa-solid fa-user-tie"></i>
                    <span>Data Petugas</span>
                </a>

                <a href="booking.php">
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>Data Booking</span>
                </a>

                <a href="pembayaran.php">
                    <i class="fa-solid fa-wallet"></i>
                    <span>Pembayaran</span>
                </a>

                <a href="pengembalian.php">
                    <i class="fa-solid fa-arrow-rotate-left"></i>
                    <span>Pengembalian</span>
                </a>

                <a href="denda.php">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span>Denda</span>
                </a>

                <a href="laporan.php">
                    <i class="fa-solid fa-chart-column"></i>
                    <span>Laporan</span>
                </a>
            </nav>

            <div class="side-bottom"><a href="../proses/logout.php">↪ Keluar</a></div>
        </aside>
        <main class="main">

            <header class="topbar">
                <div class="topbar-title">
                    <div class="topbar-icon">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h2>Dashboard Admin</h2>
                        <p>Selamat datang di panel operasional RentalKu</p>
                    </div>
                </div>

                <div class="topbar-actions">
                    <a href="profil.php" class="topbar-user" style="text-decoration: none; color: inherit; cursor: pointer;">
                        <div class="user-avatar">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <div class="user-details">
                            <strong><?= e($_SESSION["nama"]) ?></strong>
                            <small>Administrator</small>
                        </div>
                    </a>
                </div>
            </header>

            <section class="content">
                <div class="eyebrow">OVERVIEW</div>
                <h1 class="heading">Selamat datang, <?= htmlspecialchars($_SESSION["nama"], ENT_QUOTES, "UTF-8") ?>!</h1>
                <p class="sub">Pantau dan kelola seluruh aktivitas penyewaan kendaraan dari satu tempat.</p>

                <div class="cards">

                    <div class="stat stat-blue">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-car-side"></i>
                            </div>
                            <span class="stat-tag">Armada</span>
                        </div>
                        <div class="stat-label">Kendaraan Aktif</div>
                        <strong><?= number_format($jumlahKendaraan) ?></strong>
                        <div class="stat-bottom">
                            <i class="fa-solid fa-circle-check"></i>
                            <small>Armada selain nonaktif</small>
                        </div>
                    </div>

                    <div class="stat stat-purple">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-users"></i>
                            </div>
                            <span class="stat-tag">Pelanggan</span>
                        </div>
                        <div class="stat-label">Total Pelanggan</div>
                        <strong><?= number_format($jumlahPelanggan) ?></strong>
                        <div class="stat-bottom">
                            <i class="fa-solid fa-user-check"></i>
                            <small>Akun pelanggan terdaftar</small>
                        </div>
                    </div>

                    <div class="stat stat-orange">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-user-tie"></i>
                            </div>
                            <span class="stat-tag">Tim</span>
                        </div>
                        <div class="stat-label">Total Petugas</div>
                        <strong><?= number_format($jumlahPetugas) ?></strong>
                        <div class="stat-bottom">
                            <i class="fa-solid fa-id-badge"></i>
                            <small>Akun petugas terdaftar</small>
                        </div>
                    </div>

                    <div class="stat stat-green">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-calendar-check"></i>
                            </div>
                            <span class="stat-tag">Rental</span>
                        </div>
                        <div class="stat-label">Total Booking</div>
                        <strong><?= number_format($jumlahRental) ?></strong>
                        <div class="stat-bottom">
                            <i class="fa-solid fa-chart-line"></i>
                            <small>Seluruh status booking</small>
                        </div>
                    </div>

                    <div class="stat stat-yellow">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-clock"></i>
                            </div>
                            <span class="stat-tag">Perhatian</span>
                        </div>
                        <div class="stat-label">Booking Menunggu</div>
                        <strong><?= number_format($bookingMenunggu) ?></strong>
                        <div class="stat-bottom">
                            <i class="fa-solid fa-hourglass-half"></i>
                            <small>Perlu ditindaklanjuti</small>
                        </div>
                    </div>

                    <div class="stat stat-red">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-money-check-dollar"></i>
                            </div>
                            <span class="stat-tag">Verifikasi</span>
                        </div>
                        <div class="stat-label">Pembayaran Perlu Dicek</div>
                        <strong><?= number_format($pembayaranMenunggu) ?></strong>
                        <div class="stat-bottom">
                            <i class="fa-solid fa-receipt"></i>
                            <small>Menunggu verifikasi pembayaran</small>
                        </div>
                    </div>

                </div>

                <div class="dashboard-charts">

                    <div class="chart-panel">
                        <div class="chart-heading">
                            <div>
                                <h2>Statistik Booking</h2>
                                <p>Jumlah booking selama 6 bulan terakhir</p>
                            </div>
                            <span class="chart-icon">▥</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="bookingChart"></canvas>
                        </div>
                    </div>

                    <div class="chart-panel">
                        <div class="chart-heading">
                            <div>
                                <h2>Status Booking</h2>
                                <p>Ringkasan status penyewaan</p>
                            </div>
                            <span class="chart-icon">◉</span>
                        </div>
                        <div class="chart-container">
                            <canvas id="statusChart"></canvas>
                        </div>
                    </div>

                </div>

                <div class="panel recent-panel">
                    <div class="recent-heading">
                        <div>
                            <h2>Booking Terbaru</h2>
                            <p>Enam aktivitas booking terakhir pelanggan</p>
                        </div>
                        <a href="booking.php">Lihat Semua →</a>
                    </div>

                    <div class="table-responsive">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Kode Booking</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Tanggal Booking</th>
                                    <th>Total Harga</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($resultTerbaru && mysqli_num_rows($resultTerbaru) > 0): ?>
                                    <?php while ($booking = mysqli_fetch_assoc($resultTerbaru)): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($booking["kode_rental"]) ?></strong>
                                            </td>
                                            <td><?= htmlspecialchars($booking["nama_pelanggan"]) ?></td>
                                            <td><?= date("d-m-Y", strtotime($booking["tanggal_booking"])) ?></td>
                                            <td>
                                                Rp <?= number_format((float)$booking["total_harga"], 0, ",", ".") ?>
                                            </td>
                                            <td>
                                                <span class="booking-status <?= htmlspecialchars($booking["status_rental"]) ?>">
                                                    <?= htmlspecialchars(ucwords(str_replace("_", " ", $booking["status_rental"]))) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="empty-table">
                                            Belum ada data booking.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>


            </section>
        </main>
    </div>
</body>


<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    const bulanLabel = <?= json_encode($bulanLabel) ?>;
    const dataBooking = <?= json_encode($dataGrafikBooking) ?>;

    const statusLabel = [
        "Menunggu",
        "Dikonfirmasi",
        "Berjalan",
        "Selesai",
        "Dibatalkan"
    ];

    const statusData = <?= json_encode(array_values($statusBooking)) ?>;

    // Grafik booking bulanan
    new Chart(document.getElementById("bookingChart"), {
        type: "line",
        data: {
            labels: bulanLabel,
            datasets: [{
                label: "Jumlah Booking",
                data: dataBooking,
                borderColor: "#087ac4",
                backgroundColor: "rgba(8, 122, 196, 0.12)",
                fill: true,
                tension: 0.4,
                borderWidth: 3,
                pointRadius: 4,
                pointBackgroundColor: "#087ac4"
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    }
                }
            }
        }
    });

    // Grafik status booking
    new Chart(document.getElementById("statusChart"), {
        type: "doughnut",
        data: {
            labels: statusLabel,
            datasets: [{
                data: statusData,
                backgroundColor: [
                    "#f5b942",
                    "#087ac4",
                    "#805ad5",
                    "#20a477",
                    "#e45b65"
                ],
                borderWidth: 0,
                hoverOffset: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: "65%",
            plugins: {
                legend: {
                    position: "bottom",
                    labels: {
                        usePointStyle: true,
                        padding: 16
                    }
                }
            }
        }
    });
</script>


</html>