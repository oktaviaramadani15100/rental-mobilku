<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$pageTitle = "Pembayaran";
$idAdmin = (int) $_SESSION["id_user"];

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// ==========================================
// UPDATE / VERIFIKASI PEMBAYARAN
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["verifikasi_pembayaran"])) {
    $idPembayaran = (int)($_POST["id_pembayaran"] ?? 0);
    $statusBaru = $_POST["status_pembayaran"] ?? "";
    $catatan = trim($_POST["catatan"] ?? "");

    $statusValid = [
        "menunggu",
        "menunggu_verifikasi",
        "berhasil",
        "ditolak",
        "dikembalikan"
    ];

    if ($idPembayaran <= 0 || !in_array($statusBaru, $statusValid, true)) {
        header("Location: pembayaran.php?pesan=gagal");
        exit;
    }

    try {
        // Admin dicatat sebagai pemeriksa untuk status hasil verifikasi.
        $diverifikasiOleh = in_array(
            $statusBaru,
            ["berhasil", "ditolak", "dikembalikan"],
            true
        ) ? $idAdmin : null;

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE pembayaran
             SET status_pembayaran = ?,
                 catatan = ?,
                 diverifikasi_oleh = ?
             WHERE id_pembayaran = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "ssii",
            $statusBaru,
            $catatan,
            $diverifikasiOleh,
            $idPembayaran
        );

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        header("Location: pembayaran.php?pesan=berhasil");
        exit;
    } catch (Throwable $err) {
        header("Location: pembayaran.php?pesan=gagal");
        exit;
    }
}

// ==========================================
// NOTIFIKASI
// ==========================================
$pesan = "";
$jenisPesan = "";

if (($_GET["pesan"] ?? "") === "berhasil") {
    $pesan = "Data pembayaran berhasil diperbarui.";
    $jenisPesan = "success";
} elseif (($_GET["pesan"] ?? "") === "gagal") {
    $pesan = "Gagal memperbarui pembayaran. Silakan periksa kembali.";
    $jenisPesan = "error";
}

// ==========================================
// FILTER DAN PENCARIAN
// ==========================================
$cari = trim($_GET["cari"] ?? "");
$filterStatus = $_GET["status"] ?? "";

$statusValid = [
    "menunggu",
    "menunggu_verifikasi",
    "berhasil",
    "ditolak",
    "dikembalikan"
];

if (!in_array($filterStatus, $statusValid, true)) {
    $filterStatus = "";
}

$sql = "SELECT
            p.id_pembayaran,
            p.kode_pembayaran,
            p.tanggal_pembayaran,
            p.jumlah_bayar,
            p.metode_pembayaran,
            p.bukti_pembayaran,
            p.status_pembayaran,
            p.catatan,
            p.diverifikasi_oleh,
            r.kode_rental,
            u.nama AS nama_pelanggan,
            u.email AS email_pelanggan
        FROM pembayaran p
        INNER JOIN rental r ON p.id_rental = r.id_rental
        INNER JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
        INNER JOIN users u ON pl.id_user = u.id_user
        WHERE 1=1";

if ($cari !== "") {
    $sql .= " AND (
        p.kode_pembayaran LIKE ?
        OR r.kode_rental LIKE ?
        OR u.nama LIKE ?
    )";
}

if ($filterStatus !== "") {
    $sql .= " AND p.status_pembayaran = ?";
}

$sql .= " ORDER BY p.id_pembayaran DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($cari !== "" && $filterStatus !== "") {
    $keyword = "%" . $cari . "%";
    mysqli_stmt_bind_param(
        $stmt,
        "ssss",
        $keyword,
        $keyword,
        $keyword,
        $filterStatus
    );
} elseif ($cari !== "") {
    $keyword = "%" . $cari . "%";
    mysqli_stmt_bind_param(
        $stmt,
        "sss",
        $keyword,
        $keyword,
        $keyword
    );
} elseif ($filterStatus !== "") {
    mysqli_stmt_bind_param($stmt, "s", $filterStatus);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// ==========================================
// STATISTIK PEMBAYARAN
// ==========================================
$statQuery = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(status_pembayaran = 'menunggu_verifikasi') AS menunggu,
        SUM(status_pembayaran = 'berhasil') AS berhasil,
        SUM(status_pembayaran = 'ditolak') AS ditolak
     FROM pembayaran"
);

$stat = mysqli_fetch_assoc($statQuery);

$totalPembayaran = (int)($stat["total"] ?? 0);
$totalMenunggu = (int)($stat["menunggu"] ?? 0);
$totalBerhasil = (int)($stat["berhasil"] ?? 0);
$totalDitolak = (int)($stat["ditolak"] ?? 0);

// ==========================================
// DATA PEMBAYARAN UNTUK MODAL VERIFIKASI
// ==========================================
$dataEdit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $stmtEdit = mysqli_prepare(
        $conn,
        "SELECT
            p.id_pembayaran,
            p.kode_pembayaran,
            p.tanggal_pembayaran,
            p.jumlah_bayar,
            p.metode_pembayaran,
            p.bukti_pembayaran,
            p.status_pembayaran,
            p.catatan,
            r.kode_rental,
            u.nama AS nama_pelanggan,
            u.email AS email_pelanggan
         FROM pembayaran p
         INNER JOIN rental r ON p.id_rental = r.id_rental
         INNER JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
         INNER JOIN users u ON pl.id_user = u.id_user
         WHERE p.id_pembayaran = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmtEdit, "i", $idEdit);
    mysqli_stmt_execute($stmtEdit);
    $dataEdit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtEdit));
    mysqli_stmt_close($stmtEdit);
}

function statusLabel($status)
{
    $labels = [
        "menunggu" => "Menunggu",
        "menunggu_verifikasi" => "Menunggu Verifikasi",
        "berhasil" => "Berhasil",
        "ditolak" => "Ditolak",
        "dikembalikan" => "Dikembalikan"
    ];

    return $labels[$status] ?? ucfirst($status);
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/pembayaran.css">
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
                <a href="booking.php"><i class="fa-solid fa-calendar-check"></i> Booking</a>
                <a class="active" href="pembayaran.php"><i class="fa-solid fa-wallet"></i> Pembayaran</a>
                <a href="pengembalian.php"><i class="fa-solid fa-arrow-rotate-left"></i> Pengembalian</a>
                <a href="denda.php"><i class="fa-solid fa-file-invoice-dollar"></i> Denda</a>
                <a href="laporan.php"><i class="fa-solid fa-chart-column"></i> Laporan</a>
            </nav>

            <div class="side-bottom">
                <a href="../proses/logout.php"><i class="fa-solid fa-right-from-bracket"></i> Keluar</a>
            </div>
        </aside>

        <main class="main">

            <header class="topbar">
                <div class="topbar-title">
                    <div class="topbar-icon">
                        <i class="fa-solid fa-wallet"></i>
                    </div>
                    <div>
                        <h2>Pembayaran</h2>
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
                <h1 class="heading">Data Pembayaran</h1>
                <p class="payment-description">
                    Pantau transaksi dan lakukan verifikasi pembayaran dari pelanggan.
                </p>

                <div class="payment-stats">
                    <div class="payment-stat">
                        <div class="payment-stat-icon blue"><i class="fa-solid fa-receipt"></i></div>
                        <div>
                            <small>Total Transaksi</small>
                            <strong><?= number_format($totalPembayaran) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat">
                        <div class="payment-stat-icon orange"><i class="fa-solid fa-clock"></i></div>
                        <div>
                            <small>Menunggu Verifikasi</small>
                            <strong><?= number_format($totalMenunggu) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat">
                        <div class="payment-stat-icon green"><i class="fa-solid fa-circle-check"></i></div>
                        <div>
                            <small>Pembayaran Berhasil</small>
                            <strong><?= number_format($totalBerhasil) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat">
                        <div class="payment-stat-icon red"><i class="fa-solid fa-circle-xmark"></i></div>
                        <div>
                            <small>Pembayaran Ditolak</small>
                            <strong><?= number_format($totalDitolak) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="panel payment-panel">
                    <div class="payment-toolbar">
                        <div>
                            <h2>Daftar Transaksi</h2>
                            <small>Periksa detail dan status pembayaran pelanggan.</small>
                        </div>

                        <form method="GET" class="payment-filter">
                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode transaksi / rental / pelanggan..."
                                value="<?= e($cari) ?>">

                            <select name="status">
                                <option value="">Semua Status</option>
                                <?php foreach ($statusValid as $status): ?>
                                    <option value="<?= e($status) ?>" <?= $filterStatus === $status ? "selected" : "" ?>>
                                        <?= e(statusLabel($status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="payment-btn payment-btn-primary">
                                <i class="fa-solid fa-search"></i> Cari
                            </button>

                            <?php if ($cari !== "" || $filterStatus !== ""): ?>
                                <a href="pembayaran.php" class="payment-btn payment-btn-light">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="payment-table-wrap">
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Kode Pembayaran</th>
                                    <th>Pelanggan</th>
                                    <th>Kode Rental</th>
                                    <th>Tanggal</th>
                                    <th>Jumlah</th>
                                    <th>Metode</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if ($result && mysqli_num_rows($result) > 0): ?>
                                    <?php $no = 1; ?>
                                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                        <tr>
                                            <td><?= $no++ ?></td>

                                            <td>
                                                <strong class="payment-code"><?= e($row["kode_pembayaran"]) ?></strong>
                                            </td>

                                            <td>
                                                <strong class="payment-customer"><?= e($row["nama_pelanggan"]) ?></strong>
                                                <small class="payment-sub"><?= e($row["email_pelanggan"]) ?></small>
                                            </td>

                                            <td><?= e($row["kode_rental"]) ?></td>

                                            <td>
                                                <?= $row["tanggal_pembayaran"]
                                                    ? date("d/m/Y", strtotime($row["tanggal_pembayaran"]))
                                                    : "-" ?>
                                            </td>

                                            <td class="payment-amount">
                                                Rp <?= number_format((float)$row["jumlah_bayar"], 0, ",", ".") ?>
                                            </td>

                                            <td><?= e(strtoupper($row["metode_pembayaran"])) ?></td>

                                            <td>
                                                <span class="payment-status <?= e($row["status_pembayaran"]) ?>">
                                                    <?= e(statusLabel($row["status_pembayaran"])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <a
                                                    href="pembayaran.php?edit=<?= (int)$row["id_pembayaran"] ?>"
                                                    class="payment-action"
                                                    title="Lihat dan verifikasi pembayaran">
                                                    <i class="fa-solid fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="payment-empty">
                                            <i class="fa-solid fa-receipt"></i>
                                            <strong>Data pembayaran belum tersedia</strong>
                                            <span>Transaksi yang sesuai pencarian belum ditemukan.</span>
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

    <?php if ($dataEdit): ?>
        <div class="payment-modal">
            <div class="payment-modal-box">

                <div class="payment-modal-head">
                    <div>
                        <h2><i class="fa-solid fa-file-invoice-dollar"></i> Detail Pembayaran</h2>
                        <small>Periksa informasi sebelum mengubah status transaksi.</small>
                    </div>
                    <a href="pembayaran.php" class="payment-close">&times;</a>
                </div>

                <div class="payment-detail-grid">
                    <div>
                        <small>Kode Pembayaran</small>
                        <strong><?= e($dataEdit["kode_pembayaran"]) ?></strong>
                    </div>
                    <div>
                        <small>Kode Rental</small>
                        <strong><?= e($dataEdit["kode_rental"]) ?></strong>
                    </div>
                    <div>
                        <small>Nama Pelanggan</small>
                        <strong><?= e($dataEdit["nama_pelanggan"]) ?></strong>
                    </div>
                    <div>
                        <small>Email Pelanggan</small>
                        <strong><?= e($dataEdit["email_pelanggan"]) ?></strong>
                    </div>
                    <div>
                        <small>Jumlah Pembayaran</small>
                        <strong>Rp <?= number_format((float)$dataEdit["jumlah_bayar"], 0, ",", ".") ?></strong>
                    </div>
                    <div>
                        <small>Metode Pembayaran</small>
                        <strong><?= e(strtoupper($dataEdit["metode_pembayaran"])) ?></strong>
                    </div>
                    <div>
                        <small>Tanggal Pembayaran</small>
                        <strong>
                            <?= $dataEdit["tanggal_pembayaran"]
                                ? date("d/m/Y", strtotime($dataEdit["tanggal_pembayaran"]))
                                : "-" ?>
                        </strong>
                    </div>
                    <div>
                        <small>Status Saat Ini</small>
                        <strong><?= e(statusLabel($dataEdit["status_pembayaran"])) ?></strong>
                    </div>
                </div>

                <div class="payment-proof">
                    <strong>Bukti Pembayaran</strong>

                    <?php if (!empty($dataEdit["bukti_pembayaran"])): ?>
                        <?php
                        $pathBukti = "../" . ltrim($dataEdit["bukti_pembayaran"], "/");
                        ?>
                        <a href="<?= e($pathBukti) ?>" target="_blank" rel="noopener">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            Lihat bukti pembayaran
                        </a>
                    <?php else: ?>
                        <span class="payment-no-proof">Pelanggan belum mengunggah bukti pembayaran.</span>
                    <?php endif; ?>
                </div>

                <form method="POST" class="payment-verify-form" id="formVerifikasi">
                    <input type="hidden" name="id_pembayaran" value="<?= (int)$dataEdit["id_pembayaran"] ?>">

                    <div class="payment-field">
                        <label for="status_pembayaran">Status Pembayaran</label>
                        <select name="status_pembayaran" id="status_pembayaran" required>
                            <?php foreach ($statusValid as $status): ?>
                                <option
                                    value="<?= e($status) ?>"
                                    <?= $dataEdit["status_pembayaran"] === $status ? "selected" : "" ?>>
                                    <?= e(statusLabel($status)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="payment-field">
                        <label for="catatan">Catatan Verifikasi</label>
                        <textarea
                            name="catatan"
                            id="catatan"
                            rows="3"
                            placeholder="Contoh: Bukti pembayaran sudah sesuai..."><?= e($dataEdit["catatan"]) ?></textarea>
                    </div>

                    <div class="payment-modal-actions">
                        <a href="pembayaran.php" class="payment-btn payment-btn-light">Tutup</a>
                        <button type="submit" name="verifikasi_pembayaran" class="payment-btn payment-btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i> Simpan Verifikasi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php elseif (isset($_GET["edit"])): ?>
        <script>
            Swal.fire("Tidak ditemukan", "Data pembayaran tidak ditemukan.", "warning");
        </script>
    <?php endif; ?>

    <?php if ($pesan !== ""): ?>
        <script>
            Swal.fire({
                icon: <?= json_encode($jenisPesan) ?>,
                title: <?= json_encode($jenisPesan === "success" ? "Berhasil!" : "Gagal!") ?>,
                text: <?= json_encode($pesan) ?>,
                confirmButtonColor: "#2563eb"
            });
        </script>
    <?php endif; ?>

    <script>
        document.getElementById("formVerifikasi")?.addEventListener("submit", function(event) {
            event.preventDefault();

            const form = this;
            const status = document.getElementById("status_pembayaran").value;

            Swal.fire({
                title: "Simpan perubahan?",
                text: "Status pembayaran akan diubah menjadi: " + status.replaceAll("_", " ") + ".",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Ya, simpan",
                cancelButtonText: "Batal",
                confirmButtonColor: "#2563eb"
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    </script>

</body>

</html>