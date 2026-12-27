<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Pengembalian";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$pesan = "";
$error = "";

// PROSES SIMPAN PEMERIKSAAN PENGEMBALIAN
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["simpan_pengembalian"])) {
    $id_rental = (int)($_POST["id_rental"] ?? 0);
    $tanggal_aktual = trim($_POST["tanggal_kembali_aktual"] ?? "");
    $kondisi = trim($_POST["kondisi_kendaraan"] ?? "");
    $catatan = trim($_POST["catatan"] ?? "");
    $status = trim($_POST["status_pengembalian"] ?? "");

    $kondisiValid = ["baik", "rusak_ringan", "rusak_berat"];
    $statusValid = ["menunggu_pemeriksaan", "selesai"];

    if (
        $id_rental <= 0 ||
        !in_array($kondisi, $kondisiValid, true) ||
        !in_array($status, $statusValid, true)
    ) {
        $error = "Data pengembalian tidak valid.";
    } elseif ($tanggal_aktual === "") {
        $error = "Tanggal kembali aktual wajib diisi.";
    } else {
        // Pastikan rental memang ada
        $stmtRental = mysqli_prepare(
            $conn,
            "SELECT tanggal_selesai FROM rental WHERE id_rental = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($stmtRental, "i", $id_rental);
        mysqli_stmt_execute($stmtRental);
        $resultRental = mysqli_stmt_get_result($stmtRental);
        $dataRental = mysqli_fetch_assoc($resultRental);
        mysqli_stmt_close($stmtRental);

        if (!$dataRental) {
            $error = "Data rental tidak ditemukan.";
        } else {
            $tanggal_rencana = $dataRental["tanggal_selesai"];

            // Cek apakah data pengembalian sudah pernah dibuat
            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id_pengembalian FROM pengembalian WHERE id_rental = ? LIMIT 1"
            );
            mysqli_stmt_bind_param($stmtCek, "i", $id_rental);
            mysqli_stmt_execute($stmtCek);
            $resultCek = mysqli_stmt_get_result($stmtCek);
            $dataPengembalian = mysqli_fetch_assoc($resultCek);
            mysqli_stmt_close($stmtCek);

            if ($dataPengembalian) {
                // Update data pengembalian yang sudah ada
                $id_pengembalian = (int)$dataPengembalian["id_pengembalian"];

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE pengembalian
                     SET tanggal_kembali_rencana = ?,
                         tanggal_kembali_aktual = ?,
                         kondisi_kendaraan = ?,
                         catatan = ?,
                         status_pengembalian = ?
                     WHERE id_pengembalian = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "sssssi",
                    $tanggal_rencana,
                    $tanggal_aktual,
                    $kondisi,
                    $catatan,
                    $status,
                    $id_pengembalian
                );
            } else {
                // Buat catatan pengembalian baru
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO pengembalian
                     (id_rental, id_petugas, tanggal_kembali_rencana,
                      tanggal_kembali_aktual, kondisi_kendaraan,
                      catatan, status_pengembalian)
                     VALUES (?, NULL, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "isssss",
                    $id_rental,
                    $tanggal_rencana,
                    $tanggal_aktual,
                    $kondisi,
                    $catatan,
                    $status
                );
            }

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                header("Location: pengembalian.php?pesan=berhasil");
                exit;
            } else {
                $error = "Gagal menyimpan data pengembalian.";
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// AMBIL DATA UNTUK MODAL EDIT
$dataEdit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $stmtEdit = mysqli_prepare(
        $conn,
        "SELECT
            r.id_rental,
            r.kode_rental,
            r.tanggal_selesai,
            pg.nama AS nama_pelanggan,
            p.id_pengembalian,
            p.tanggal_kembali_aktual,
            p.kondisi_kendaraan,
            p.catatan,
            p.status_pengembalian
         FROM rental r
         JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
         JOIN users pg ON pl.id_user = pg.id_user
         LEFT JOIN pengembalian p ON r.id_rental = p.id_rental
         WHERE r.id_rental = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmtEdit, "i", $idEdit);
    mysqli_stmt_execute($stmtEdit);
    $resultEdit = mysqli_stmt_get_result($stmtEdit);
    $dataEdit = mysqli_fetch_assoc($resultEdit);
    mysqli_stmt_close($stmtEdit);
}

// PENCARIAN DAN FILTER
$keyword = trim($_GET["cari"] ?? "");
$filterStatus = trim($_GET["status"] ?? "");

$sql = "
    SELECT
        r.id_rental,
        r.kode_rental,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.status_rental,
        pg.nama AS nama_pelanggan,
        pg.no_hp,
        k.nama_kendaraan,
        p.id_pengembalian,
        p.tanggal_kembali_aktual,
        p.kondisi_kendaraan,
        p.catatan,
        p.status_pengembalian
    FROM rental r
    JOIN pelanggan pl ON r.id_pelanggan = pl.id_pelanggan
    JOIN users pg ON pl.id_user = pg.id_user
    LEFT JOIN detail_rental dr ON r.id_rental = dr.id_rental
    LEFT JOIN kendaraan k ON dr.id_kendaraan = k.id_kendaraan
    LEFT JOIN pengembalian p ON r.id_rental = p.id_rental
    WHERE (r.status_rental IN ('berjalan', 'selesai') OR p.id_pengembalian IS NOT NULL)
";

$params = [];
$types = "";

if ($keyword !== "") {
    $sql .= " AND (r.kode_rental LIKE ? OR pg.nama LIKE ?)";
    $cariLike = "%" . $keyword . "%";
    $params[] = $cariLike;
    $params[] = $cariLike;
    $types .= "ss";
}

if (in_array($filterStatus, ["belum_dikembalikan", "menunggu_pemeriksaan", "selesai"], true)) {
    $sql .= " AND COALESCE(p.status_pengembalian, 'belum_dikembalikan') = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

$sql .= " ORDER BY r.tanggal_selesai DESC, r.id_rental DESC";

$stmtList = mysqli_prepare($conn, $sql);

if (!empty($params)) {
    mysqli_stmt_bind_param($stmtList, $types, ...$params);
}

mysqli_stmt_execute($stmtList);
$resultList = mysqli_stmt_get_result($stmtList);

// HITUNG RINGKASAN
$resultStat = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN p.id_pengembalian IS NULL
            OR p.status_pengembalian = 'belum_dikembalikan'
            THEN 1 ELSE 0 END) AS belum,
        SUM(CASE WHEN p.status_pengembalian = 'menunggu_pemeriksaan'
            THEN 1 ELSE 0 END) AS pemeriksaan,
        SUM(CASE WHEN p.status_pengembalian = 'selesai'
            THEN 1 ELSE 0 END) AS selesai
     FROM rental r
     LEFT JOIN pengembalian p ON r.id_rental = p.id_rental
     WHERE r.status_rental IN ('berjalan', 'selesai')
        OR p.id_pengembalian IS NOT NULL"
);

$stat = mysqli_fetch_assoc($resultStat);

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/pengembalian.css">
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
                <a class="active" href="pengembalian.php"><i class="fa-solid fa-arrow-rotate-left"></i> Pengembalian</a>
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
                        <i class="fa-solid fa-arrow-rotate-left"></i>
                    </div>
                    <div>
                        <h2>Pengembalian</h2>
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
                <h1 class="heading">Data Pengembalian</h1>

                <div class="return-stats">
                    <div class="return-stat">
                        <div class="return-stat-icon blue"><i class="fa-solid fa-clipboard-list"></i></div>
                        <div>
                            <small>Total Data</small>
                            <strong><?= (int)($stat["total"] ?? 0) ?></strong>
                        </div>
                    </div>

                    <div class="return-stat">
                        <div class="return-stat-icon orange"><i class="fa-solid fa-clock"></i></div>
                        <div>
                            <small>Belum Dikembalikan</small>
                            <strong><?= (int)($stat["belum"] ?? 0) ?></strong>
                        </div>
                    </div>

                    <div class="return-stat">
                        <div class="return-stat-icon purple"><i class="fa-solid fa-magnifying-glass"></i></div>
                        <div>
                            <small>Menunggu Pemeriksaan</small>
                            <strong><?= (int)($stat["pemeriksaan"] ?? 0) ?></strong>
                        </div>
                    </div>

                    <div class="return-stat">
                        <div class="return-stat-icon green"><i class="fa-solid fa-circle-check"></i></div>
                        <div>
                            <small>Selesai</small>
                            <strong><?= (int)($stat["selesai"] ?? 0) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="return-panel">
                    <form method="GET" class="return-toolbar">
                        <div class="return-search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode rental atau pelanggan..."
                                value="<?= e($keyword) ?>">
                        </div>

                        <select name="status" class="return-filter">
                            <option value="">Semua Status</option>
                            <option value="belum_dikembalikan" <?= $filterStatus === "belum_dikembalikan" ? "selected" : "" ?>>Belum Dikembalikan</option>
                            <option value="menunggu_pemeriksaan" <?= $filterStatus === "menunggu_pemeriksaan" ? "selected" : "" ?>>Menunggu Pemeriksaan</option>
                            <option value="selesai" <?= $filterStatus === "selesai" ? "selected" : "" ?>>Selesai</option>
                        </select>

                        <button type="submit" class="return-btn">
                            <i class="fa-solid fa-filter"></i> Filter
                        </button>

                        <a href="pengembalian.php" class="return-reset">Reset</a>
                    </form>

                    <div class="return-table-wrap">
                        <table class="return-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Kode Rental</th>
                                    <th>Pelanggan</th>
                                    <th>Kendaraan</th>
                                    <th>Rencana Kembali</th>
                                    <th>Kembali Aktual</th>
                                    <th>Kondisi</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (mysqli_num_rows($resultList) > 0): ?>
                                    <?php $no = 1; ?>
                                    <?php while ($row = mysqli_fetch_assoc($resultList)): ?>
                                        <?php
                                        $statusRow = $row["status_pengembalian"] ?? "belum_dikembalikan";
                                        $statusLabel = [
                                            "belum_dikembalikan" => "Belum Dikembalikan",
                                            "menunggu_pemeriksaan" => "Menunggu Pemeriksaan",
                                            "selesai" => "Selesai"
                                        ][$statusRow] ?? $statusRow;
                                        ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td><strong><?= e($row["kode_rental"]) ?></strong></td>
                                            <td>
                                                <strong><?= e($row["nama_pelanggan"]) ?></strong>
                                                <small class="return-sub"><?= e($row["no_hp"]) ?></small>
                                            </td>
                                            <td><?= e($row["nama_kendaraan"] ?: "-") ?></td>
                                            <td><?= $row["tanggal_selesai"] ? date("d/m/Y", strtotime($row["tanggal_selesai"])) : "-" ?></td>
                                            <td>
                                                <?= !empty($row["tanggal_kembali_aktual"])
                                                    ? date("d/m/Y", strtotime($row["tanggal_kembali_aktual"]))
                                                    : "-" ?>
                                            </td>
                                            <td><?= e($row["kondisi_kendaraan"] ? ucwords(str_replace("_", " ", $row["kondisi_kendaraan"])) : "-") ?></td>
                                            <td>
                                                <span class="return-status <?= e($statusRow) ?>">
                                                    <?= e($statusLabel) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a class="return-action" href="pengembalian.php?edit=<?= (int)$row["id_rental"] ?>">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                    <?= $row["id_pengembalian"] ? "Periksa" : "Proses" ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="return-empty">
                                            <i class="fa-solid fa-box-open"></i>
                                            <p>Belum ada data pengembalian.</p>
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
        <div class="return-modal" id="modalPengembalian">
            <div class="return-modal-box">
                <div class="return-modal-head">
                    <div>
                        <h2>Proses Pengembalian</h2>
                        <p>Rental <?= e($dataEdit["kode_rental"]) ?> · <?= e($dataEdit["nama_pelanggan"]) ?></p>
                    </div>
                    <a href="pengembalian.php" class="return-close">&times;</a>
                </div>

                <div class="return-info">
                    <div>
                        <small>Tanggal Rencana Kembali</small>
                        <strong><?= date("d F Y", strtotime($dataEdit["tanggal_selesai"])) ?></strong>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="id_rental" value="<?= (int)$dataEdit["id_rental"] ?>">

                    <div class="return-form-group">
                        <label for="tanggal_kembali_aktual">Tanggal Kembali Aktual</label>
                        <input
                            type="date"
                            id="tanggal_kembali_aktual"
                            name="tanggal_kembali_aktual"
                            value="<?= e($dataEdit["tanggal_kembali_aktual"] ?? date("Y-m-d")) ?>"
                            required>
                    </div>

                    <div class="return-form-group">
                        <label for="kondisi_kendaraan">Kondisi Kendaraan</label>
                        <select name="kondisi_kendaraan" id="kondisi_kendaraan" required>
                            <option value="">Pilih kondisi kendaraan</option>
                            <option value="baik" <?= ($dataEdit["kondisi_kendaraan"] ?? "") === "baik" ? "selected" : "" ?>>Baik</option>
                            <option value="rusak_ringan" <?= ($dataEdit["kondisi_kendaraan"] ?? "") === "rusak_ringan" ? "selected" : "" ?>>Rusak Ringan</option>
                            <option value="rusak_berat" <?= ($dataEdit["kondisi_kendaraan"] ?? "") === "rusak_berat" ? "selected" : "" ?>>Rusak Berat</option>
                        </select>
                    </div>

                    <div class="return-form-group">
                        <label for="status_pengembalian">Status Pengembalian</label>
                        <select name="status_pengembalian" id="status_pengembalian" required>
                            <option value="menunggu_pemeriksaan" <?= ($dataEdit["status_pengembalian"] ?? "") === "menunggu_pemeriksaan" ? "selected" : "" ?>>
                                Menunggu Pemeriksaan
                            </option>
                            <option value="selesai" <?= ($dataEdit["status_pengembalian"] ?? "") === "selesai" ? "selected" : "" ?>>
                                Selesai
                            </option>
                        </select>
                    </div>

                    <div class="return-form-group">
                        <label for="catatan">Catatan Pemeriksaan</label>
                        <textarea
                            name="catatan"
                            id="catatan"
                            rows="3"
                            placeholder="Tuliskan kondisi atau catatan tambahan..."><?= e($dataEdit["catatan"] ?? "") ?></textarea>
                    </div>

                    <div class="return-modal-actions">
                        <a href="pengembalian.php" class="return-cancel">Batal</a>
                        <button type="submit" name="simpan_pengembalian" class="return-btn">
                            <i class="fa-solid fa-floppy-disk"></i> Simpan Pemeriksaan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <script>
        <?php if (isset($_GET["pesan"]) && $_GET["pesan"] === "berhasil"): ?>
            Swal.fire({
                icon: "success",
                title: "Berhasil!",
                text: "Data pengembalian berhasil disimpan.",
                confirmButtonColor: "#087ac4"
            });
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