<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$pageTitle = "Booking";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka)
{
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

$statusValid = [
    "menunggu",
    "dikonfirmasi",
    "berjalan",
    "selesai",
    "dibatalkan"
];

$pesan = "";
$jenisPesan = "";

// ==========================================
// UPDATE STATUS BOOKING
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["ubah_status"])) {
    $idRental = (int)($_POST["id_rental"] ?? 0);
    $statusBaru = $_POST["status_rental"] ?? "";

    if ($idRental > 0 && in_array($statusBaru, $statusValid, true)) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE rental SET status_rental = ? WHERE id_rental = ?"
        );

        mysqli_stmt_bind_param($stmt, "si", $statusBaru, $idRental);
        mysqli_stmt_execute($stmt);

        $berhasil = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        header("Location: booking.php?pesan=" . ($berhasil >= 0 ? "status" : "gagal"));
        exit;
    }

    header("Location: booking.php?pesan=gagal");
    exit;
}

// ==========================================
// TUGASKAN PETUGAS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["tugaskan_petugas"])) {
    $idRental = (int)($_POST["id_rental"] ?? 0);
    $idPetugas = (int)($_POST["id_petugas"] ?? 0);

    if ($idRental > 0) {
        if ($idPetugas === 0) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE rental SET id_petugas = NULL WHERE id_rental = ?"
            );
            mysqli_stmt_bind_param($stmt, "i", $idRental);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE rental r
                 INNER JOIN petugas p ON p.id_petugas = ?
                 INNER JOIN users u ON u.id_user = p.id_user
                 SET r.id_petugas = p.id_petugas
                 WHERE r.id_rental = ? AND u.status_akun = 'aktif'"
            );
            mysqli_stmt_bind_param($stmt, "ii", $idPetugas, $idRental);
        }

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        header("Location: booking.php?pesan=petugas");
        exit;
    }

    header("Location: booking.php?pesan=gagal");
    exit;
}

// ==========================================
// NOTIFIKASI
// ==========================================
if (isset($_GET["pesan"])) {
    if ($_GET["pesan"] === "status") {
        $pesan = "Status booking berhasil diperbarui.";
        $jenisPesan = "success";
    } elseif ($_GET["pesan"] === "petugas") {
        $pesan = "Petugas booking berhasil diperbarui.";
        $jenisPesan = "success";
    } else {
        $pesan = "Permintaan tidak dapat diproses.";
        $jenisPesan = "error";
    }
}

// ==========================================
// STATISTIK BOOKING
// ==========================================
$statistik = [];

$qStatistik = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(status_rental = 'menunggu') AS menunggu,
        SUM(status_rental = 'dikonfirmasi') AS dikonfirmasi,
        SUM(status_rental = 'berjalan') AS berjalan,
        SUM(status_rental = 'selesai') AS selesai,
        SUM(status_rental = 'dibatalkan') AS dibatalkan
     FROM rental"
);

$statistik = mysqli_fetch_assoc($qStatistik);

// ==========================================
// PENCARIAN DAN FILTER
// ==========================================
$cari = trim($_GET["cari"] ?? "");
$filterStatus = $_GET["status"] ?? "";

$sql = "SELECT
            r.id_rental,
            r.kode_rental,
            r.tanggal_booking,
            r.tanggal_mulai,
            r.tanggal_selesai,
            r.lokasi_pengambilan,
            r.total_harga,
            r.status_rental,
            r.id_petugas,
            u.nama AS nama_pelanggan,
            u.email AS email_pelanggan,
            u.no_hp,
            pu.nama AS nama_petugas,
            (
                SELECT GROUP_CONCAT(
                    CONCAT(k.nama_kendaraan, ' (', d.jumlah_hari, ' hari)')
                    SEPARATOR ', '
                )
                FROM detail_rental d
                INNER JOIN kendaraan k ON d.id_kendaraan = k.id_kendaraan
                WHERE d.id_rental = r.id_rental
            ) AS daftar_kendaraan
        FROM rental r
        INNER JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
        INNER JOIN users u ON pl.id_user = u.id_user
        LEFT JOIN petugas pt ON r.id_petugas = pt.id_petugas
        LEFT JOIN users pu ON pt.id_user = pu.id_user
        WHERE 1=1";

$parameter = [];
$tipe = "";

if ($cari !== "") {
    $sql .= " AND (
        r.kode_rental LIKE ?
        OR u.nama LIKE ?
        OR u.email LIKE ?
        OR u.no_hp LIKE ?
        OR EXISTS (
            SELECT 1
            FROM detail_rental dx
            INNER JOIN kendaraan kx ON dx.id_kendaraan = kx.id_kendaraan
            WHERE dx.id_rental = r.id_rental
            AND kx.nama_kendaraan LIKE ?
        )
    )";

    $keyword = "%" . $cari . "%";

    for ($i = 0; $i < 5; $i++) {
        $parameter[] = $keyword;
        $tipe .= "s";
    }
}

if (in_array($filterStatus, $statusValid, true)) {
    $sql .= " AND r.status_rental = ?";
    $parameter[] = $filterStatus;
    $tipe .= "s";
}

$sql .= " ORDER BY r.id_rental DESC";

$stmt = mysqli_prepare($conn, $sql);

if (!empty($parameter)) {
    mysqli_stmt_bind_param($stmt, $tipe, ...$parameter);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// ==========================================
// DAFTAR PETUGAS AKTIF
// ==========================================
$qPetugas = mysqli_query(
    $conn,
    "SELECT p.id_petugas, p.kode_petugas, u.nama
     FROM petugas p
     INNER JOIN users u ON p.id_user = u.id_user
     WHERE u.status_akun = 'aktif'
     ORDER BY u.nama ASC"
);

$daftarPetugas = [];

while ($petugas = mysqli_fetch_assoc($qPetugas)) {
    $daftarPetugas[] = $petugas;
}

// ==========================================
// DETAIL BOOKING
// ==========================================
$detailBooking = null;
$detailKendaraan = [];

if (isset($_GET["detail"])) {
    $idDetail = (int)$_GET["detail"];

    $stmtDetail = mysqli_prepare(
        $conn,
        "SELECT
            r.*,
            u.nama AS nama_pelanggan,
            u.email AS email_pelanggan,
            u.no_hp,
            pl.alamat AS alamat_pelanggan,
            pu.nama AS nama_petugas
         FROM rental r
         INNER JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
         INNER JOIN users u ON pl.id_user = u.id_user
         LEFT JOIN petugas pt ON r.id_petugas = pt.id_petugas
         LEFT JOIN users pu ON pt.id_user = pu.id_user
         WHERE r.id_rental = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmtDetail, "i", $idDetail);
    mysqli_stmt_execute($stmtDetail);

    $detailBooking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtDetail));
    mysqli_stmt_close($stmtDetail);

    if ($detailBooking) {
        $stmtKendaraan = mysqli_prepare(
            $conn,
            "SELECT
                k.nama_kendaraan,
                k.merek,
                k.nomor_polisi,
                d.harga_per_hari,
                d.jumlah_hari,
                d.subtotal
             FROM detail_rental d
             INNER JOIN kendaraan k ON d.id_kendaraan = k.id_kendaraan
             WHERE d.id_rental = ?"
        );

        mysqli_stmt_bind_param($stmtKendaraan, "i", $idDetail);
        mysqli_stmt_execute($stmtKendaraan);

        $hasilKendaraan = mysqli_stmt_get_result($stmtKendaraan);

        while ($kendaraan = mysqli_fetch_assoc($hasilKendaraan)) {
            $detailKendaraan[] = $kendaraan;
        }

        mysqli_stmt_close($stmtKendaraan);
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/booking.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
                <a class="active" href="booking.php"><i class="fa-solid fa-calendar-check"></i> Booking</a>
                <a href="pembayaran.php"><i class="fa-solid fa-wallet"></i> Pembayaran</a>
                <a href="pengembalian.php"><i class="fa-solid fa-arrow-rotate-left"></i> Pengembalian</a>
                <a href="denda.php"><i class="fa-solid fa-file-invoice-dollar"></i> Denda</a>
                <a href="laporan.php"><i class="fa-solid fa-chart-column"></i> Laporan</a>
            </nav>

            <div class="side-bottom">
                <a href="../proses/logout.php">↪ Keluar</a>
            </div>
        </aside>

        <main class="main">

            <header class="topbar">
                <div class="topbar-title">
                    <div class="topbar-icon">
                        <i class="fa-solid fa-calendar-check"></i>
                    </div>
                    <div>
                        <h2>Booking</h2>
                        <p>Kelola pesanan penyewaan kendaraan RentalKu</p>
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
                <h1 class="heading">Data Booking</h1>

                <div class="booking-stats">
                    <div class="booking-stat">
                        <span class="booking-stat-icon blue"><i class="fa-solid fa-calendar-days"></i></span>
                        <small>Total Booking</small>
                        <strong><?= number_format((int)$statistik["total"]) ?></strong>
                    </div>

                    <div class="booking-stat">
                        <span class="booking-stat-icon orange"><i class="fa-solid fa-clock"></i></span>
                        <small>Menunggu</small>
                        <strong><?= number_format((int)$statistik["menunggu"]) ?></strong>
                    </div>

                    <div class="booking-stat">
                        <span class="booking-stat-icon purple"><i class="fa-solid fa-circle-check"></i></span>
                        <small>Dikonfirmasi</small>
                        <strong><?= number_format((int)$statistik["dikonfirmasi"]) ?></strong>
                    </div>

                    <div class="booking-stat">
                        <span class="booking-stat-icon cyan"><i class="fa-solid fa-car"></i></span>
                        <small>Sedang Berjalan</small>
                        <strong><?= number_format((int)$statistik["berjalan"]) ?></strong>
                    </div>

                    <div class="booking-stat">
                        <span class="booking-stat-icon green"><i class="fa-solid fa-flag-checkered"></i></span>
                        <small>Selesai</small>
                        <strong><?= number_format((int)$statistik["selesai"]) ?></strong>
                    </div>
                </div>

                <div class="booking-panel">

                    <div class="booking-toolbar">
                        <div>
                            <h2>Daftar Penyewaan</h2>
                            <p>Kelola dan pantau seluruh transaksi booking pelanggan.</p>
                        </div>

                        <form method="GET" class="booking-filter">
                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode, pelanggan, kendaraan..."
                                value="<?= e($cari) ?>">

                            <select name="status">
                                <option value="">Semua Status</option>
                                <?php foreach ($statusValid as $status): ?>
                                    <option value="<?= e($status) ?>" <?= $filterStatus === $status ? "selected" : "" ?>>
                                        <?= e(ucfirst($status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="booking-btn booking-btn-primary">
                                <i class="fa-solid fa-search"></i> Cari
                            </button>

                            <?php if ($cari !== "" || $filterStatus !== ""): ?>
                                <a href="booking.php" class="booking-btn booking-btn-light">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="booking-table-wrap">
                        <table class="booking-table">
                            <thead>
                                <tr>
                                    <th>Kode Booking</th>
                                    <th>Pelanggan</th>
                                    <th>Kendaraan</th>
                                    <th>Tanggal Sewa</th>
                                    <th>Total Harga</th>
                                    <th>Petugas</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (mysqli_num_rows($result) > 0): ?>
                                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                        <tr>
                                            <td>
                                                <strong class="booking-code"><?= e($row["kode_rental"]) ?></strong>
                                                <small class="booking-sub">
                                                    <?= $row["tanggal_booking"] ? date("d/m/Y", strtotime($row["tanggal_booking"])) : "-" ?>
                                                </small>
                                            </td>

                                            <td>
                                                <strong class="booking-name"><?= e($row["nama_pelanggan"]) ?></strong>
                                                <small class="booking-sub"><?= e($row["no_hp"] ?: $row["email_pelanggan"]) ?></small>
                                            </td>

                                            <td>
                                                <span class="booking-vehicle">
                                                    <?= e($row["daftar_kendaraan"] ?: "Belum ada kendaraan") ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= date("d/m/Y", strtotime($row["tanggal_mulai"])) ?>
                                                <small class="booking-sub">s/d <?= date("d/m/Y", strtotime($row["tanggal_selesai"])) ?></small>
                                            </td>

                                            <td><strong><?= rupiah($row["total_harga"]) ?></strong></td>

                                            <td><?= e($row["nama_petugas"] ?: "Belum ditugaskan") ?></td>

                                            <td>
                                                <span class="booking-status <?= e($row["status_rental"]) ?>">
                                                    <?= e(ucfirst($row["status_rental"])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <a
                                                    class="booking-detail-btn"
                                                    href="booking.php?detail=<?= (int)$row["id_rental"] ?>"
                                                    title="Lihat detail">
                                                    <i class="fa-solid fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="booking-empty">
                                            <i class="fa-solid fa-calendar-xmark"></i>
                                            <strong>Booking tidak ditemukan</strong>
                                            <span>Belum ada data booking atau pencarian tidak cocok.</span>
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

    <?php if ($detailBooking): ?>
        <div class="booking-modal">
            <div class="booking-modal-box">

                <div class="booking-modal-head">
                    <div>
                        <h2>Detail Booking</h2>
                        <p><?= e($detailBooking["kode_rental"]) ?></p>
                    </div>
                    <a href="booking.php" class="booking-close">&times;</a>
                </div>

                <div class="booking-detail-grid">
                    <div>
                        <small>Nama Pelanggan</small>
                        <strong><?= e($detailBooking["nama_pelanggan"]) ?></strong>
                    </div>
                    <div>
                        <small>Email</small>
                        <strong><?= e($detailBooking["email_pelanggan"]) ?></strong>
                    </div>
                    <div>
                        <small>Nomor HP</small>
                        <strong><?= e($detailBooking["no_hp"] ?: "-") ?></strong>
                    </div>
                    <div>
                        <small>Tanggal Booking</small>
                        <strong><?= date("d/m/Y", strtotime($detailBooking["tanggal_booking"])) ?></strong>
                    </div>
                    <div>
                        <small>Tanggal Mulai</small>
                        <strong><?= date("d/m/Y", strtotime($detailBooking["tanggal_mulai"])) ?></strong>
                    </div>
                    <div>
                        <small>Tanggal Selesai</small>
                        <strong><?= date("d/m/Y", strtotime($detailBooking["tanggal_selesai"])) ?></strong>
                    </div>
                    <div class="full">
                        <small>Lokasi Pengambilan</small>
                        <strong><?= e($detailBooking["lokasi_pengambilan"]) ?></strong>
                    </div>
                    <div class="full">
                        <small>Alamat Pelanggan</small>
                        <strong><?= e($detailBooking["alamat_pelanggan"] ?: "-") ?></strong>
                    </div>
                </div>

                <h3 class="booking-section-title">Kendaraan yang Disewa</h3>

                <div class="booking-detail-vehicles">
                    <?php foreach ($detailKendaraan as $kendaraan): ?>
                        <div class="booking-vehicle-item">
                            <div>
                                <strong><?= e($kendaraan["nama_kendaraan"]) ?></strong>
                                <small>
                                    <?= e($kendaraan["merek"]) ?> · <?= e($kendaraan["nomor_polisi"]) ?>
                                </small>
                                <small>
                                    <?= (int)$kendaraan["jumlah_hari"] ?> hari × <?= rupiah($kendaraan["harga_per_hari"]) ?>
                                </small>
                            </div>
                            <strong><?= rupiah($kendaraan["subtotal"]) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="booking-total">
                    <span>Total Booking</span>
                    <strong><?= rupiah($detailBooking["total_harga"]) ?></strong>
                </div>

                <div class="booking-management">
                    <form method="POST" class="booking-manage-form" id="formStatus">
                        <input type="hidden" name="id_rental" value="<?= (int)$detailBooking["id_rental"] ?>">
                        <input type="hidden" name="ubah_status" value="1">

                        <label>Ubah Status Booking</label>
                        <select name="status_rental" id="statusRental">
                            <?php foreach ($statusValid as $status): ?>
                                <option value="<?= e($status) ?>" <?= $detailBooking["status_rental"] === $status ? "selected" : "" ?>>
                                    <?= e(ucfirst($status)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="booking-btn booking-btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> Simpan Status
                        </button>
                    </form>

                    <form method="POST" class="booking-manage-form" id="formPetugas">
                        <input type="hidden" name="id_rental" value="<?= (int)$detailBooking["id_rental"] ?>">
                        <input type="hidden" name="tugaskan_petugas" value="1">

                        <label>Tugaskan Petugas</label>
                        <select name="id_petugas">
                            <option value="0">Belum ditugaskan</option>
                            <?php foreach ($daftarPetugas as $petugas): ?>
                                <option
                                    value="<?= (int)$petugas["id_petugas"] ?>"
                                    <?= (int)$detailBooking["id_petugas"] === (int)$petugas["id_petugas"] ? "selected" : "" ?>>
                                    <?= e($petugas["nama"]) ?> (<?= e($petugas["kode_petugas"]) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="booking-btn booking-btn-dark">
                            <i class="fa-solid fa-user-check"></i> Simpan Petugas
                        </button>
                    </form>
                </div>

                <div class="booking-modal-footer">
                    <a href="booking.php" class="booking-btn booking-btn-light">Tutup</a>
                </div>

            </div>
        </div>
    <?php elseif (isset($_GET["detail"])): ?>
        <script>
            alert("Data booking tidak ditemukan.");
        </script>
    <?php endif; ?>

    <script>
        <?php if ($pesan !== ""): ?>
            Swal.fire({
                icon: <?= json_encode($jenisPesan) ?>,
                title: <?= json_encode($jenisPesan === "success" ? "Berhasil!" : "Gagal!") ?>,
                text: <?= json_encode($pesan) ?>,
                confirmButtonColor: "#2563eb",
                confirmButtonText: "OK"
            });
        <?php endif; ?>

        document.getElementById("formStatus")?.addEventListener("submit", function(event) {
            event.preventDefault();

            Swal.fire({
                title: "Ubah status booking?",
                text: "Pastikan status booking sudah sesuai dengan proses penyewaan.",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Ya, Simpan",
                cancelButtonText: "Batal",
                confirmButtonColor: "#2563eb",
                cancelButtonColor: "#64748b"
            }).then((hasil) => {
                if (hasil.isConfirmed) {
                    this.submit();
                }
            });
        });

        document.getElementById("formPetugas")?.addEventListener("submit", function(event) {
            event.preventDefault();

            Swal.fire({
                title: "Simpan penugasan petugas?",
                text: "Petugas yang dipilih akan ditugaskan untuk booking ini.",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Ya, Tugaskan",
                cancelButtonText: "Batal",
                confirmButtonColor: "#2563eb",
                cancelButtonColor: "#64748b"
            }).then((hasil) => {
                if (hasil.isConfirmed) {
                    this.submit();
                }
            });
        });
    </script>

</body>

</html>