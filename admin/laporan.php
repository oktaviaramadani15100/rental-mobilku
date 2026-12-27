<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Laporan";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// PERIODE LAPORAN
$tanggalAwal = $_GET["mulai"] ?? date("Y-m-01");
$tanggalAkhir = $_GET["sampai"] ?? date("Y-m-d");

$validAwal = DateTime::createFromFormat("Y-m-d", $tanggalAwal);
$validAkhir = DateTime::createFromFormat("Y-m-d", $tanggalAkhir);

if (
    !$validAwal || $validAwal->format("Y-m-d") !== $tanggalAwal ||
    !$validAkhir || $validAkhir->format("Y-m-d") !== $tanggalAkhir ||
    $tanggalAwal > $tanggalAkhir
) {
    $tanggalAwal = date("Y-m-01");
    $tanggalAkhir = date("Y-m-d");
}

// SUBQUERY AGREGASI AGAR SATU RENTAL TIDAK BERULANG
$fromSql = "
    FROM rental r
    JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
    JOIN users u ON pl.id_user = u.id_user

    LEFT JOIN (
        SELECT
            id_rental,
            SUM(CASE WHEN status_pembayaran = 'berhasil'
                THEN jumlah_bayar ELSE 0 END) AS total_bayar,
            GROUP_CONCAT(DISTINCT status_pembayaran SEPARATOR ', ') AS status_bayar
        FROM pembayaran
        GROUP BY id_rental
    ) pb ON r.id_rental = pb.id_rental

    LEFT JOIN (
        SELECT
            dr.id_rental,
            GROUP_CONCAT(DISTINCT k.nama_kendaraan SEPARATOR ', ') AS daftar_kendaraan
        FROM detail_rental dr
        JOIN kendaraan k ON dr.id_kendaraan = k.id_kendaraan
        GROUP BY dr.id_rental
    ) vk ON r.id_rental = vk.id_rental

    LEFT JOIN (
        SELECT
            p.id_rental,
            SUM(d.jumlah_denda) AS total_denda
        FROM pengembalian p
        JOIN denda d ON p.id_pengembalian = d.id_pengembalian
        WHERE d.status_denda <> 'dibatalkan'
        GROUP BY p.id_rental
    ) dn ON r.id_rental = dn.id_rental

    WHERE DATE(r.tanggal_booking) BETWEEN ? AND ?
";

// AMBIL DATA TRANSAKSI
$sqlData = "
    SELECT
        r.id_rental,
        r.kode_rental,
        r.tanggal_booking,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.total_harga,
        r.status_rental,
        u.nama AS nama_pelanggan,
        u.email,
        COALESCE(vk.daftar_kendaraan, '-') AS daftar_kendaraan,
        COALESCE(pb.total_bayar, 0) AS total_bayar,
        COALESCE(pb.status_bayar, '-') AS status_bayar,
        COALESCE(dn.total_denda, 0) AS total_denda
    $fromSql
    ORDER BY r.tanggal_booking DESC, r.id_rental DESC
";

$stmtData = mysqli_prepare($conn, $sqlData);
mysqli_stmt_bind_param($stmtData, "ss", $tanggalAwal, $tanggalAkhir);
mysqli_stmt_execute($stmtData);
$resultData = mysqli_stmt_get_result($stmtData);

$dataLaporan = [];
while ($row = mysqli_fetch_assoc($resultData)) {
    $dataLaporan[] = $row;
}
mysqli_stmt_close($stmtData);

// HITUNG STATISTIK
$sqlStat = "
    SELECT
        COUNT(*) AS total_booking,
        COALESCE(SUM(r.total_harga), 0) AS nilai_booking,
        COALESCE(SUM(pb.total_bayar), 0) AS total_pemasukan,
        COALESCE(SUM(dn.total_denda), 0) AS total_denda,
        SUM(CASE WHEN r.status_rental = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN r.status_rental = 'dikonfirmasi' THEN 1 ELSE 0 END) AS dikonfirmasi,
        SUM(CASE WHEN r.status_rental = 'berjalan' THEN 1 ELSE 0 END) AS berjalan,
        SUM(CASE WHEN r.status_rental = 'selesai' THEN 1 ELSE 0 END) AS selesai,
        SUM(CASE WHEN r.status_rental = 'dibatalkan' THEN 1 ELSE 0 END) AS dibatalkan
    $fromSql
";

$stmtStat = mysqli_prepare($conn, $sqlStat);
mysqli_stmt_bind_param($stmtStat, "ss", $tanggalAwal, $tanggalAkhir);
mysqli_stmt_execute($stmtStat);
$resultStat = mysqli_stmt_get_result($stmtStat);
$stat = mysqli_fetch_assoc($resultStat);
mysqli_stmt_close($stmtStat);

// FORMAT RUPIAH
function rupiah($angka)
{
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

// DOWNLOAD EXCEL DALAM FORMAT CSV
// Susunan dibuat per baris agar informasi masuk ke sel A1, A2, B2, dan seterusnya.
if (isset($_GET["download"]) && $_GET["download"] === "excel") {
    $namaFile = "laporan-rentalku-" . $tanggalAwal . "-sampai-" . $tanggalAkhir . ".csv";

    header("Content-Type: text/csv; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"" . $namaFile . "\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    $output = fopen("php://output", "w");

    // BOM agar karakter Indonesia terbaca dengan baik di Excel
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // JUDUL DAN INFORMASI LAPORAN
    fputcsv($output, ["LAPORAN RENTAL MOBIL RENTALKU"], ";");
    fputcsv($output, ["Periode", $tanggalAwal . " s/d " . $tanggalAkhir], ";");
    fputcsv($output, ["Tanggal Cetak", date("d-m-Y H:i:s")], ";");
    fputcsv($output, [], ";");

    // RINGKASAN
    fputcsv($output, ["RINGKASAN LAPORAN"], ";");
    fputcsv($output, ["Total Booking", (int)$stat["total_booking"]], ";");
    fputcsv($output, ["Nilai Total Booking", (float)$stat["nilai_booking"]], ";");
    fputcsv($output, ["Total Pembayaran Berhasil", (float)$stat["total_pemasukan"]], ";");
    fputcsv($output, ["Total Denda Aktif", (float)$stat["total_denda"]], ";");
    fputcsv($output, ["Booking Menunggu", (int)$stat["menunggu"]], ";");
    fputcsv($output, ["Booking Dikonfirmasi", (int)$stat["dikonfirmasi"]], ";");
    fputcsv($output, ["Booking Berjalan", (int)$stat["berjalan"]], ";");
    fputcsv($output, ["Booking Selesai", (int)$stat["selesai"]], ";");
    fputcsv($output, ["Booking Dibatalkan", (int)$stat["dibatalkan"]], ";");
    fputcsv($output, [], ";");

    // HEADER TABEL DETAIL
    fputcsv($output, [
        "No",
        "Kode Rental",
        "Tanggal Booking",
        "Nama Pelanggan",
        "Email",
        "Kendaraan",
        "Tanggal Mulai",
        "Tanggal Selesai",
        "Total Booking",
        "Pembayaran Berhasil",
        "Status Pembayaran",
        "Total Denda",
        "Status Rental"
    ], ";");

    // DATA DETAIL
    foreach ($dataLaporan as $index => $row) {
        fputcsv($output, [
            $index + 1,
            $row["kode_rental"],
            $row["tanggal_booking"],
            $row["nama_pelanggan"],
            $row["email"],
            $row["daftar_kendaraan"],
            $row["tanggal_mulai"],
            $row["tanggal_selesai"],
            (float)$row["total_harga"],
            (float)$row["total_bayar"],
            $row["status_bayar"],
            (float)$row["total_denda"],
            $row["status_rental"]
        ], ";");
    }

    fclose($output);
    exit;
}

// LABEL STATUS
$statusLabel = [
    "menunggu" => "Menunggu",
    "dikonfirmasi" => "Dikonfirmasi",
    "berjalan" => "Berjalan",
    "selesai" => "Selesai",
    "dibatalkan" => "Dibatalkan"
];

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/laporan.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>

<body>
    <div class="layout">

        <aside class="sidebar">
            <a class="brand" href="#beranda"><span class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA
                        KENDARAAN TERPERCAYA</small></span></a>
            <div class="role">ADMINISTRATOR</div>

            <nav class="nav">
                <a href="index.php"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
                <a href="kendaraan.php"><i class="fa-solid fa-car-side"></i> Kendaraan</a>
                <a href="jenis-kendaraan.php"><i class="fa-solid fa-layer-group"></i> Jenis Kendaraan</a>
                <a href="pelanggan.php"><i class="fa-solid fa-users"></i> Pelanggan</a>
                <a href="petugas.php"><i class="fa-solid fa-user-tie"></i> Petugas</a>
                <a href="booking.php"><i class="fa-solid fa-calendar-check"></i> Booking</a>
                <a href="pembayaran.php"><i class="fa-solid fa-wallet"></i> Pembayaran</a>
                <a href="pengembalian.php"><i class="fa-solid fa-arrow-rotate-left"></i> Pengembalian</a>
                <a href="denda.php"><i class="fa-solid fa-file-invoice-dollar"></i> Denda</a>
                <a class="active" href="laporan.php"><i class="fa-solid fa-chart-column"></i> Laporan</a>
            </nav>
            <div class="side-bottom">
                <a href="../proses/logout.php">↪ Keluar</a>
            </div>
        </aside>

        <main class="main">
           <header class="topbar">
                <div class="topbar-title">
                    <div class="topbar-icon">
                        <i class="fa-solid fa-chart-column"></i>
                    </div>
                    <div>
                        <h2>Laporan</h2>
                        <p>Kelola dan verifikasi transaksi pelanggan</p>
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
                <div class="eyebrow">MODUL ADMIN</div>
                <h1 class="heading">Laporan Rental</h1>

                <!-- FILTER PERIODE -->
                <div class="report-filter-panel">
                    <form method="GET" class="report-filter-form">
                        <div class="report-field">
                            <label for="mulai">Tanggal Mulai</label>
                            <input type="date" id="mulai" name="mulai" value="<?= e($tanggalAwal) ?>" required>
                        </div>

                        <div class="report-field">
                            <label for="sampai">Tanggal Selesai</label>
                            <input type="date" id="sampai" name="sampai" value="<?= e($tanggalAkhir) ?>" required>
                        </div>

                        <button type="submit" class="report-btn primary">
                            <i class="fa-solid fa-filter"></i> Tampilkan
                        </button>

                        <a
                            href="laporan.php?mulai=<?= e($tanggalAwal) ?>&sampai=<?= e($tanggalAkhir) ?>&download=excel"
                            class="report-btn excel">
                            <i class="fa-solid fa-file-excel"></i> Download Excel
                        </a>

                        <button type="button" onclick="window.print()" class="report-btn pdf">
                            <i class="fa-solid fa-file-pdf"></i> Cetak / PDF
                        </button>
                    </form>
                </div>

                <!-- RINGKASAN -->
                <div class="report-heading">
                    <div>
                        <h2>Ringkasan Statistik</h2>
                        <p>Periode <?= date("d M Y", strtotime($tanggalAwal)) ?> sampai <?= date("d M Y", strtotime($tanggalAkhir)) ?></p>
                    </div>
                </div>

                <div class="report-stats">
                    <div class="report-stat">
                        <div class="report-icon blue"><i class="fa-solid fa-calendar-check"></i></div>
                        <div>
                            <small>Total Booking</small>
                            <strong><?= number_format((int)$stat["total_booking"]) ?></strong>
                        </div>
                    </div>

                    <div class="report-stat">
                        <div class="report-icon green"><i class="fa-solid fa-money-bill-wave"></i></div>
                        <div>
                            <small>Pembayaran Berhasil</small>
                            <strong><?= rupiah($stat["total_pemasukan"]) ?></strong>
                        </div>
                    </div>

                    <div class="report-stat">
                        <div class="report-icon orange"><i class="fa-solid fa-receipt"></i></div>
                        <div>
                            <small>Nilai Booking</small>
                            <strong><?= rupiah($stat["nilai_booking"]) ?></strong>
                        </div>
                    </div>

                    <div class="report-stat">
                        <div class="report-icon purple"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                        <div>
                            <small>Total Denda Aktif</small>
                            <strong><?= rupiah($stat["total_denda"]) ?></strong>
                        </div>
                    </div>
                </div>

                <!-- STATUS BOOKING -->
                <div class="report-panel">
                    <div class="report-panel-title">
                        <h2>Status Booking</h2>
                        <span>Jumlah transaksi per status</span>
                    </div>

                    <div class="report-status-grid">
                        <?php foreach ($statusLabel as $key => $label): ?>
                            <div class="report-status-item">
                                <span><?= e($label) ?></span>
                                <strong><?= number_format((int)$stat[$key]) ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- DETAIL LAPORAN -->
                <div class="report-panel report-detail">
                    <div class="report-panel-title">
                        <div>
                            <h2>Detail Transaksi Rental</h2>
                            <span><?= count($dataLaporan) ?> transaksi ditemukan</span>
                        </div>
                    </div>

                    <div class="report-table-wrap">
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Kode Rental</th>
                                    <th>Pelanggan</th>
                                    <th>Kendaraan</th>
                                    <th>Tanggal Booking</th>
                                    <th>Total Booking</th>
                                    <th>Pembayaran</th>
                                    <th>Denda</th>
                                    <th>Status</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (count($dataLaporan) > 0): ?>
                                    <?php foreach ($dataLaporan as $i => $row): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><strong><?= e($row["kode_rental"]) ?></strong></td>
                                            <td>
                                                <strong><?= e($row["nama_pelanggan"]) ?></strong>
                                                <small><?= e($row["email"]) ?></small>
                                            </td>
                                            <td><?= e($row["daftar_kendaraan"]) ?></td>
                                            <td><?= date("d/m/Y", strtotime($row["tanggal_booking"])) ?></td>
                                            <td><?= rupiah($row["total_harga"]) ?></td>
                                            <td><?= rupiah($row["total_bayar"]) ?></td>
                                            <td><?= rupiah($row["total_denda"]) ?></td>
                                            <td>
                                                <span class="report-badge <?= e($row["status_rental"]) ?>">
                                                    <?= e($statusLabel[$row["status_rental"]] ?? $row["status_rental"]) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="report-empty">
                                            <i class="fa-solid fa-folder-open"></i>
                                            <p>Tidak ada transaksi pada periode ini.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="report-footnote">
                    <i class="fa-solid fa-circle-info"></i>
                    Laporan disusun berdasarkan tanggal booking. Pemasukan hanya menghitung pembayaran dengan status berhasil.
                </div>
            </section>
        </main>
    </div>
</body>

</html>