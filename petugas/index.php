<?php
session_start();

require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "petugas") {
    header("Location: ../pelanggan/login.php");
    exit;
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$idUser = (int) $_SESSION["id_user"];

// Ambil data petugas
$stmt = mysqli_prepare($conn, "
    SELECT id_petugas, kode_petugas, jabatan
    FROM petugas
    WHERE id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);
$petugas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$petugas) {
    http_response_code(403);
    exit("Profil petugas belum tersedia. Hubungi admin.");
}

// Fungsi menghitung data
function totalPetugas($conn, $sql)
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_assoc($result);
    return (int) ($row["total"] ?? 0);
}

// Statistik
$bookingMenunggu = totalPetugas(
    $conn,
    "SELECT COUNT(*) AS total FROM rental WHERE status_rental='menunggu'"
);

$pembayaranMenunggu = totalPetugas(
    $conn,
    "SELECT COUNT(*) AS total FROM pembayaran
     WHERE status_pembayaran IN ('menunggu','menunggu_verifikasi')"
);

$pengembalianAktif = totalPetugas(
    $conn,
    "SELECT COUNT(*) AS total FROM pengembalian
     WHERE status_pengembalian IN ('belum_dikembalikan','menunggu_pemeriksaan')"
);

$dendaBelumLunas = totalPetugas(
    $conn,
    "SELECT COUNT(*) AS total FROM denda
     WHERE status_denda='belum_dibayar'"
);

// Grafik booking 6 bulan terakhir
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
        r.tanggal_booking,
        r.total_harga,
        r.status_rental,
        u.nama AS nama_pelanggan
    FROM rental r
    JOIN pelanggan p ON r.id_pelanggan = p.id_pelanggan
    JOIN users u ON p.id_user = u.id_user
    ORDER BY r.dibuat_pada DESC
    LIMIT 6
";

$resultTerbaru = mysqli_query($conn, $queryTerbaru);

$labelStatus = [
    "menunggu" => "Menunggu",
    "dikonfirmasi" => "Dikonfirmasi",
    "berjalan" => "Berjalan",
    "selesai" => "Selesai",
    "dibatalkan" => "Dibatalkan"
];

$namaJabatan = $petugas["jabatan"] ?: "Petugas Operasional";
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Petugas | RentalKu</title>

    <link rel="stylesheet" href="../petugas/css/dashboard.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>

    <div class="layout">

        <aside class="sidebar">

            <a class="brand" href="index.php">
                <span class="brand-symbol">R</span>
                <span>
                    Rental<span>Ku</span>
                    <small>SEWA KENDARAAN TERPERCAYA</small>
                </span>
            </a>

            <div class="role">AREA PETUGAS</div>

            <nav class="nav">

                <a class="active" href="index.php">
                    <i class="fa-solid fa-gauge-high"></i>
                    <span>Dashboard</span>
                </a>

                <a href="booking.php">
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>Proses Booking</span>
                </a>

                <a href="pembayaran.php">
                    <i class="fa-solid fa-money-bill-wave"></i>
                    <span>Verifikasi Pembayaran</span>
                </a>

                <a href="pengembalian.php">
                    <i class="fa-solid fa-arrow-rotate-left"></i>
                    <span>Pengembalian</span>
                </a>

                <a href="denda.php">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span>Data Denda</span>
                </a>


            </nav>

            <div class="side-bottom">
                <a href="../proses/logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    Keluar
                </a>
            </div>

        </aside>

        <!-- MAIN -->
        <main class="main">

            <!-- TOPBAR -->
            <header class="topbar">
                <div class="topbar-title">
                    <div class="topbar-icon">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h2>Dashboard Petugas</h2>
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

                <div class="eyebrow">OVERVIEW PETUGAS</div>

                <h1 class="heading">
                    Selamat datang, <?= e($_SESSION["nama"] ?? "Petugas") ?>!
                </h1>

                <p class="sub">
                    Pantau dan kelola aktivitas operasional penyewaan kendaraan RentalKu.
                </p>

                <!-- STATISTIK -->
                <div class="cards">

                    <div class="stat stat-blue">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-calendar-check"></i>
                            </div>
                            <span class="stat-tag">Booking</span>
                        </div>

                        <div class="stat-label">Booking Menunggu</div>
                        <strong><?= number_format($bookingMenunggu) ?></strong>

                        <div class="stat-bottom">
                            <i class="fa-solid fa-clock"></i>
                            <small>Pengajuan pelanggan</small>
                        </div>
                    </div>

                    <div class="stat stat-orange">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-money-check-dollar"></i>
                            </div>
                            <span class="stat-tag">Pembayaran</span>
                        </div>

                        <div class="stat-label">Pembayaran Perlu Dicek</div>
                        <strong><?= number_format($pembayaranMenunggu) ?></strong>

                        <div class="stat-bottom">
                            <i class="fa-solid fa-circle-exclamation"></i>
                            <small>Menunggu verifikasi</small>
                        </div>
                    </div>

                    <div class="stat stat-purple">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-car-side"></i>
                            </div>
                            <span class="stat-tag">Pengembalian</span>
                        </div>

                        <div class="stat-label">Pengembalian Aktif</div>
                        <strong><?= number_format($pengembalianAktif) ?></strong>

                        <div class="stat-bottom">
                            <i class="fa-solid fa-rotate-left"></i>
                            <small>Belum selesai diperiksa</small>
                        </div>
                    </div>

                    <div class="stat stat-red">
                        <div class="stat-top">
                            <div class="stat-icon">
                                <i class="fa-solid fa-file-invoice-dollar"></i>
                            </div>
                            <span class="stat-tag">Denda</span>
                        </div>

                        <div class="stat-label">Denda Belum Dibayar</div>
                        <strong><?= number_format($dendaBelumLunas) ?></strong>

                        <div class="stat-bottom">
                            <i class="fa-solid fa-receipt"></i>
                            <small>Perlu tindak lanjut</small>
                        </div>
                    </div>

                </div>

                <!-- GRAFIK -->
                <div class="dashboard-charts">

                    <div class="chart-panel">

                        <div class="chart-heading">
                            <div>
                                <h2>Statistik Booking</h2>
                                <p>Jumlah booking selama 6 bulan terakhir</p>
                            </div>

                            <span class="chart-icon">
                                <i class="fa-solid fa-chart-line"></i>
                            </span>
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

                            <span class="chart-icon">
                                <i class="fa-solid fa-chart-pie"></i>
                            </span>
                        </div>

                        <div class="chart-container">
                            <canvas id="statusChart"></canvas>
                        </div>

                    </div>

                </div>

                <!-- BOOKING TERBARU -->
                <div class="panel recent-panel">

                    <div class="recent-heading">
                        <div>
                            <h2>Booking Terbaru</h2>
                            <p>Enam aktivitas booking terakhir pelanggan</p>
                        </div>

                        <a href="booking.php">
                            Lihat Semua <i class="fa-solid fa-arrow-right"></i>
                        </a>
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
                                                <strong><?= e($booking["kode_rental"]) ?></strong>
                                            </td>

                                            <td><?= e($booking["nama_pelanggan"]) ?></td>

                                            <td>
                                                <?= date("d-m-Y", strtotime($booking["tanggal_booking"])) ?>
                                            </td>

                                            <td>
                                                Rp <?= number_format(
                                                        (float) $booking["total_harga"],
                                                        0,
                                                        ",",
                                                        "."
                                                    ) ?>
                                            </td>

                                            <td>
                                                <span class="booking-status <?= e($booking["status_rental"]) ?>">
                                                    <?= e($labelStatus[$booking["status_rental"]] ?? $booking["status_rental"]) ?>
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

    <script>
        const bulanLabel = <?= json_encode($bulanLabel) ?>;
        const dataBooking = <?= json_encode($dataGrafikBooking) ?>;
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
                labels: [
                    "Menunggu",
                    "Dikonfirmasi",
                    "Berjalan",
                    "Selesai",
                    "Dibatalkan"
                ],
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

</body>

</html>