<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Denda";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$error = "";

// PILIHAN ENUM SESUAI DATABASE
$jenisValid = ["terlambat", "kerusakan", "lainnya"];
$statusValid = ["belum_dibayar", "menunggu_verifikasi", "lunas", "dibatalkan"];

// PROSES TAMBAH / EDIT DENDA
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["simpan_denda"])) {
    $id_denda = (int)($_POST["id_denda"] ?? 0);
    $id_pengembalian = (int)($_POST["id_pengembalian"] ?? 0);
    $jenis_denda = trim($_POST["jenis_denda"] ?? "");
    $keterangan = trim($_POST["keterangan"] ?? "");
    $jumlah_denda = (float)($_POST["jumlah_denda"] ?? 0);
    $status_denda = trim($_POST["status_denda"] ?? "belum_dibayar");

    if (
        $id_pengembalian <= 0 ||
        !in_array($jenis_denda, $jenisValid, true) ||
        !in_array($status_denda, $statusValid, true) ||
        $jumlah_denda <= 0 ||
        !is_finite($jumlah_denda)
    ) {
        $error = "Periksa kembali data denda. Semua pilihan harus valid dan nominal harus lebih dari 0.";
    } else {
        // Pastikan data pengembalian tersedia
        $stmtCek = mysqli_prepare(
            $conn,
            "SELECT id_pengembalian FROM pengembalian WHERE id_pengembalian = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($stmtCek, "i", $id_pengembalian);
        mysqli_stmt_execute($stmtCek);
        $resultCek = mysqli_stmt_get_result($stmtCek);
        $pengembalianAda = mysqli_fetch_assoc($resultCek);
        mysqli_stmt_close($stmtCek);

        if (!$pengembalianAda) {
            $error = "Data pengembalian yang dipilih tidak ditemukan.";
        } else {
            if ($id_denda > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE denda
                     SET id_pengembalian = ?,
                         jenis_denda = ?,
                         keterangan = ?,
                         jumlah_denda = ?,
                         status_denda = ?
                     WHERE id_denda = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "issdsi",
                    $id_pengembalian,
                    $jenis_denda,
                    $keterangan,
                    $jumlah_denda,
                    $status_denda,
                    $id_denda
                );
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO denda
                     (id_pengembalian, jenis_denda, keterangan, jumlah_denda, status_denda)
                     VALUES (?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "issds",
                    $id_pengembalian,
                    $jenis_denda,
                    $keterangan,
                    $jumlah_denda,
                    $status_denda
                );
            }

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header("Location: denda.php?pesan=" . ($id_denda > 0 ? "update" : "tambah"));
                exit;
            } else {
                $error = "Gagal menyimpan data denda.";
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// AMBIL DATA EDIT
$dataEdit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $stmtEdit = mysqli_prepare(
        $conn,
        "SELECT *
         FROM denda
         WHERE id_denda = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmtEdit, "i", $idEdit);
    mysqli_stmt_execute($stmtEdit);
    $resultEdit = mysqli_stmt_get_result($stmtEdit);
    $dataEdit = mysqli_fetch_assoc($resultEdit);
    mysqli_stmt_close($stmtEdit);
}

// DATA PENGEMBALIAN UNTUK PILIHAN FORM
$resultPengembalian = mysqli_query(
    $conn,
    "SELECT
        p.id_pengembalian,
        r.kode_rental,
        u.nama AS nama_pelanggan
     FROM pengembalian p
     JOIN rental r ON p.id_rental = r.id_rental
     JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
     JOIN users u ON pl.id_user = u.id_user
     ORDER BY p.id_pengembalian DESC"
);

// PENCARIAN DAN FILTER
$keyword = trim($_GET["cari"] ?? "");
$filterStatus = trim($_GET["status"] ?? "");

$sql = "
    SELECT
        d.id_denda,
        d.id_pengembalian,
        d.jenis_denda,
        d.keterangan,
        d.jumlah_denda,
        d.status_denda,
        d.dibuat_pada,
        r.kode_rental,
        u.nama AS nama_pelanggan,
        p.tanggal_kembali_aktual,
        p.kondisi_kendaraan
    FROM denda d
    JOIN pengembalian p ON d.id_pengembalian = p.id_pengembalian
    JOIN rental r ON p.id_rental = r.id_rental
    JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
    JOIN users u ON pl.id_user = u.id_user
    WHERE 1=1
";

$params = [];
$types = "";

if ($keyword !== "") {
    $sql .= " AND (r.kode_rental LIKE ? OR u.nama LIKE ? OR d.keterangan LIKE ?)";
    $like = "%" . $keyword . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}

if (in_array($filterStatus, $statusValid, true)) {
    $sql .= " AND d.status_denda = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

$sql .= " ORDER BY d.dibuat_pada DESC, d.id_denda DESC";

$stmtList = mysqli_prepare($conn, $sql);

if ($params) {
    mysqli_stmt_bind_param($stmtList, $types, ...$params);
}

mysqli_stmt_execute($stmtList);
$resultList = mysqli_stmt_get_result($stmtList);

// RINGKASAN DENDA
$resultStat = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status_denda = 'belum_dibayar' THEN 1 ELSE 0 END), 0) AS belum,
        COALESCE(SUM(CASE WHEN status_denda = 'menunggu_verifikasi' THEN 1 ELSE 0 END), 0) AS menunggu,
        COALESCE(SUM(CASE WHEN status_denda = 'lunas' THEN 1 ELSE 0 END), 0) AS lunas
     FROM denda"
);

$stat = mysqli_fetch_assoc($resultStat);

$modalTerbuka = isset($_GET["tambah"]) || $dataEdit || $error !== "";
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/denda.css">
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
                <a href="pembayaran.php"><i class="fa-solid fa-wallet"></i> Pembayaran</a>
                <a href="pengembalian.php"><i class="fa-solid fa-arrow-rotate-left"></i> Pengembalian</a>
                <a class="active" href="denda.php"><i class="fa-solid fa-file-invoice-dollar"></i> Denda</a>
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
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h2>Denda</h2>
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
                <h1 class="heading">Data Denda</h1>

                <div class="fine-stats">
                    <div class="fine-stat">
                        <div class="fine-stat-icon blue"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                        <div>
                            <small>Total Denda</small>
                            <strong><?= (int)($stat["total"] ?? 0) ?></strong>
                        </div>
                    </div>

                    <div class="fine-stat">
                        <div class="fine-stat-icon orange"><i class="fa-solid fa-clock"></i></div>
                        <div>
                            <small>Belum Dibayar</small>
                            <strong><?= (int)($stat["belum"] ?? 0) ?></strong>
                        </div>
                    </div>

                    <div class="fine-stat">
                        <div class="fine-stat-icon purple"><i class="fa-solid fa-hourglass-half"></i></div>
                        <div>
                            <small>Menunggu Verifikasi</small>
                            <strong><?= (int)($stat["menunggu"] ?? 0) ?></strong>
                        </div>
                    </div>

                    <div class="fine-stat">
                        <div class="fine-stat-icon green"><i class="fa-solid fa-circle-check"></i></div>
                        <div>
                            <small>Lunas</small>
                            <strong><?= (int)($stat["lunas"] ?? 0) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="fine-panel">
                    <div class="fine-panel-head">
                        <div>
                            <h2>Daftar Denda</h2>
                            <p>Data denda berdasarkan pengembalian kendaraan</p>
                        </div>

                        <a href="denda.php?tambah=1" class="fine-add-btn">
                            <i class="fa-solid fa-plus"></i> Tambah Denda
                        </a>
                    </div>

                    <form method="GET" class="fine-toolbar">
                        <div class="fine-search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode rental, pelanggan, keterangan..."
                                value="<?= e($keyword) ?>">
                        </div>

                        <select name="status" class="fine-filter">
                            <option value="">Semua Status</option>
                            <option value="belum_dibayar" <?= $filterStatus === "belum_dibayar" ? "selected" : "" ?>>Belum Dibayar</option>
                            <option value="menunggu_verifikasi" <?= $filterStatus === "menunggu_verifikasi" ? "selected" : "" ?>>Menunggu Verifikasi</option>
                            <option value="lunas" <?= $filterStatus === "lunas" ? "selected" : "" ?>>Lunas</option>
                            <option value="dibatalkan" <?= $filterStatus === "dibatalkan" ? "selected" : "" ?>>Dibatalkan</option>
                        </select>

                        <button type="submit" class="fine-filter-btn">
                            <i class="fa-solid fa-filter"></i> Filter
                        </button>

                        <a href="denda.php" class="fine-reset">Reset</a>
                    </form>

                    <div class="fine-table-wrap">
                        <table class="fine-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Kode Rental</th>
                                    <th>Pelanggan</th>
                                    <th>Jenis Denda</th>
                                    <th>Keterangan</th>
                                    <th>Jumlah Denda</th>
                                    <th>Tanggal Dibuat</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (mysqli_num_rows($resultList) > 0): ?>
                                    <?php $no = 1; ?>
                                    <?php while ($row = mysqli_fetch_assoc($resultList)): ?>
                                        <?php
                                        $statusLabel = [
                                            "belum_dibayar" => "Belum Dibayar",
                                            "menunggu_verifikasi" => "Menunggu Verifikasi",
                                            "lunas" => "Lunas",
                                            "dibatalkan" => "Dibatalkan"
                                        ][$row["status_denda"]] ?? $row["status_denda"];
                                        ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td><strong><?= e($row["kode_rental"]) ?></strong></td>
                                            <td><?= e($row["nama_pelanggan"]) ?></td>
                                            <td><?= e(ucwords(str_replace("_", " ", $row["jenis_denda"]))) ?></td>
                                            <td class="fine-note"><?= e($row["keterangan"] ?: "-") ?></td>
                                            <td class="fine-amount">Rp <?= number_format((float)$row["jumlah_denda"], 0, ",", ".") ?></td>
                                            <td>
                                                <?= $row["dibuat_pada"] ? date("d/m/Y", strtotime($row["dibuat_pada"])) : "-" ?>
                                            </td>
                                            <td>
                                                <span class="fine-status <?= e($row["status_denda"]) ?>">
                                                    <?= e($statusLabel) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="denda.php?edit=<?= (int)$row["id_denda"] ?>" class="fine-action">
                                                    <i class="fa-solid fa-pen-to-square"></i> Edit
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="fine-empty">
                                            <i class="fa-solid fa-receipt"></i>
                                            <p>Belum ada data denda.</p>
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

    <?php if ($modalTerbuka): ?>
        <div class="fine-modal" id="modalDenda">
            <div class="fine-modal-box">
                <div class="fine-modal-head">
                    <div>
                        <h2><?= $dataEdit ? "Edit Data Denda" : "Tambah Denda" ?></h2>
                        <p>Lengkapi informasi denda pengembalian kendaraan</p>
                    </div>
                    <a href="denda.php" class="fine-close">&times;</a>
                </div>

                <form method="POST">
                    <input type="hidden" name="id_denda" value="<?= (int)($dataEdit["id_denda"] ?? 0) ?>">

                    <div class="fine-form-group">
                        <label for="id_pengembalian">Data Pengembalian</label>
                        <select name="id_pengembalian" id="id_pengembalian" required>
                            <option value="">Pilih kode rental - pelanggan</option>
                            <?php while ($p = mysqli_fetch_assoc($resultPengembalian)): ?>
                                <option
                                    value="<?= (int)$p["id_pengembalian"] ?>"
                                    <?= (int)($dataEdit["id_pengembalian"] ?? 0) === (int)$p["id_pengembalian"] ? "selected" : "" ?>>
                                    <?= e($p["kode_rental"]) ?> - <?= e($p["nama_pelanggan"]) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="fine-form-group">
                        <label for="jenis_denda">Jenis Denda</label>
                        <select name="jenis_denda" id="jenis_denda" required>
                            <option value="">Pilih jenis denda</option>
                            <option value="terlambat" <?= ($dataEdit["jenis_denda"] ?? "") === "terlambat" ? "selected" : "" ?>>Terlambat</option>
                            <option value="kerusakan" <?= ($dataEdit["jenis_denda"] ?? "") === "kerusakan" ? "selected" : "" ?>>Kerusakan</option>
                            <option value="lainnya" <?= ($dataEdit["jenis_denda"] ?? "") === "lainnya" ? "selected" : "" ?>>Lainnya</option>
                        </select>
                    </div>

                    <div class="fine-form-group">
                        <label for="jumlah_denda">Jumlah Denda (Rp)</label>
                        <input
                            type="number"
                            name="jumlah_denda"
                            id="jumlah_denda"
                            min="1"
                            step="1"
                            placeholder="Contoh: 150000"
                            value="<?= e($dataEdit["jumlah_denda"] ?? "") ?>"
                            required>
                    </div>

                    <div class="fine-form-group">
                        <label for="status_denda">Status Denda</label>
                        <select name="status_denda" id="status_denda" required>
                            <option value="belum_dibayar" <?= ($dataEdit["status_denda"] ?? "belum_dibayar") === "belum_dibayar" ? "selected" : "" ?>>Belum Dibayar</option>
                            <option value="menunggu_verifikasi" <?= ($dataEdit["status_denda"] ?? "") === "menunggu_verifikasi" ? "selected" : "" ?>>Menunggu Verifikasi</option>
                            <option value="lunas" <?= ($dataEdit["status_denda"] ?? "") === "lunas" ? "selected" : "" ?>>Lunas</option>
                            <option value="dibatalkan" <?= ($dataEdit["status_denda"] ?? "") === "dibatalkan" ? "selected" : "" ?>>Dibatalkan</option>
                        </select>
                    </div>

                    <div class="fine-form-group">
                        <label for="keterangan">Keterangan</label>
                        <textarea
                            name="keterangan"
                            id="keterangan"
                            rows="3"
                            placeholder="Jelaskan alasan atau detail denda..."><?= e($dataEdit["keterangan"] ?? "") ?></textarea>
                    </div>

                    <div class="fine-modal-actions">
                        <a href="denda.php" class="fine-cancel">Batal</a>
                        <button type="submit" name="simpan_denda" class="fine-save">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Simpan Denda
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <script>
        <?php if (isset($_GET["pesan"])): ?>
            const pesanDenda = <?= json_encode($_GET["pesan"]) ?>;

            if (pesanDenda === "tambah" || pesanDenda === "update") {
                Swal.fire({
                    icon: "success",
                    title: "Berhasil!",
                    text: pesanDenda === "tambah" ?
                        "Data denda berhasil ditambahkan." : "Data denda berhasil diperbarui.",
                    confirmButtonColor: "#087ac4"
                });
            }
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            Swal.fire({
                icon: "error",
                title: "Gagal!",
                text: <?= json_encode($error) ?>,
                confirmButtonColor: "#087ac4"
            });
        <?php endif; ?>
    </script>

</body>

</html>