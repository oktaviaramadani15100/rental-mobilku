<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Pelanggan";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$pesan = "";
$jenisPesan = "";

// PROSES EDIT PELANGGAN
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_pelanggan"])) {
    $id_user = (int)($_POST["id_user"] ?? 0);
    $id_pelanggan = (int)($_POST["id_pelanggan"] ?? 0);

    $nama = trim($_POST["nama"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $no_hp = trim($_POST["no_hp"] ?? "");
    $alamat = trim($_POST["alamat"] ?? "");
    $no_identitas = trim($_POST["no_identitas"] ?? "");
    $jenis_identitas = trim($_POST["jenis_identitas"] ?? "");
    $tanggal_lahir = $_POST["tanggal_lahir"] ?? "";

    if (
        $id_user <= 0 || $id_pelanggan <= 0 ||
        $nama === "" || $email === ""
    ) {
        $pesan = "Nama dan email wajib diisi.";
        $jenisPesan = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "Format email tidak valid.";
        $jenisPesan = "error";
    } else {
        try {
            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET nama = ?, email = ?, no_hp = ?
                 WHERE id_user = ? AND role = 'pelanggan'"
            );
            mysqli_stmt_bind_param($stmt, "sssi", $nama, $email, $no_hp, $id_user);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE pelanggan
                 SET alamat = ?, no_identitas = ?, jenis_identitas = ?, tanggal_lahir = NULLIF(?, '')
                 WHERE id_pelanggan = ? AND id_user = ?"
            );
            mysqli_stmt_bind_param(
                $stmt,
                "ssssii",
                $alamat,
                $no_identitas,
                $jenis_identitas,
                $tanggal_lahir,
                $id_pelanggan,
                $id_user
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            header("Location: pelanggan.php?pesan=update");
            exit;
        } catch (Throwable $err) {
            mysqli_rollback($conn);
            $pesan = "Gagal memperbarui data. Pastikan email belum digunakan akun lain.";
            $jenisPesan = "error";
        }
    }
}

// PROSES AKTIF / NONAKTIFKAN AKUN
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["ubah_status"])) {
    $id_user = (int)($_POST["id_user"] ?? 0);
    $status_baru = $_POST["status_baru"] ?? "";

    if ($id_user > 0 && in_array($status_baru, ["aktif", "nonaktif"], true)) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE users SET status_akun = ?
             WHERE id_user = ? AND role = 'pelanggan'"
        );
        mysqli_stmt_bind_param($stmt, "si", $status_baru, $id_user);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        header("Location: pelanggan.php?pesan=status");
        exit;
    }
}

// NOTIFIKASI
if (isset($_GET["pesan"])) {
    if ($_GET["pesan"] === "update") {
        $pesan = "Data pelanggan berhasil diperbarui.";
        $jenisPesan = "success";
    } elseif ($_GET["pesan"] === "status") {
        $pesan = "Status akun pelanggan berhasil diubah.";
        $jenisPesan = "success";
    }
}

// PENCARIAN
$cari = trim($_GET["cari"] ?? "");

$sql = "SELECT
            u.id_user,
            u.nama,
            u.email,
            u.no_hp,
            u.status_akun,
            p.id_pelanggan,
            p.alamat,
            p.no_identitas,
            p.jenis_identitas,
            p.tanggal_lahir
        FROM users u
        LEFT JOIN pelanggan p ON u.id_user = p.id_user
        WHERE u.role = 'pelanggan'";

if ($cari !== "") {
    $sql .= " AND (
        u.nama LIKE ?
        OR u.email LIKE ?
        OR u.no_hp LIKE ?
        OR p.no_identitas LIKE ?
    )";
}

$sql .= " ORDER BY u.id_user DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($cari !== "") {
    $keyword = "%" . $cari . "%";
    mysqli_stmt_bind_param($stmt, "ssss", $keyword, $keyword, $keyword, $keyword);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// DATA STATISTIK
$qTotal = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'pelanggan'"
);
$totalPelanggan = (int)mysqli_fetch_assoc($qTotal)["total"];

$qAktif = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'pelanggan' AND status_akun = 'aktif'"
);
$totalAktif = (int)mysqli_fetch_assoc($qAktif)["total"];

$qNonaktif = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'pelanggan' AND status_akun = 'nonaktif'"
);
$totalNonaktif = (int)mysqli_fetch_assoc($qNonaktif)["total"];

// DATA UNTUK MODAL EDIT
$dataEdit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $stmtEdit = mysqli_prepare(
        $conn,
        "SELECT
            u.id_user, u.nama, u.email, u.no_hp,
            p.id_pelanggan, p.alamat, p.no_identitas,
            p.jenis_identitas, p.tanggal_lahir
         FROM users u
         LEFT JOIN pelanggan p ON u.id_user = p.id_user
         WHERE u.id_user = ? AND u.role = 'pelanggan'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmtEdit, "i", $idEdit);
    mysqli_stmt_execute($stmtEdit);
    $dataEdit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtEdit));
    mysqli_stmt_close($stmtEdit);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/pelanggan.css">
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
                <a class="active" href="pelanggan.php"><i class="fa-solid fa-users"></i> Pelanggan</a>
                <a href="petugas.php"><i class="fa-solid fa-user-tie"></i> Petugas</a>
                <a href="booking.php"><i class="fa-solid fa-calendar-check"></i> Booking</a>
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
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div>
                        <h2>Pelanggan</h2>
                        <p>Kelola kategori armada RentalKu</p>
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
                <h1 class="heading">Data Pelanggan</h1>

                <?php if ($pesan !== ""): ?>
                    <div class="customer-alert <?= e($jenisPesan) ?>">
                        <?= e($pesan) ?>
                    </div>
                <?php endif; ?>

                <div class="customer-stats">
                    <div class="customer-stat">
                        <small>Total Pelanggan</small>
                        <strong><?= number_format($totalPelanggan) ?></strong>
                    </div>
                    <div class="customer-stat">
                        <small>Akun Aktif</small>
                        <strong><?= number_format($totalAktif) ?></strong>
                    </div>
                    <div class="customer-stat">
                        <small>Akun Nonaktif</small>
                        <strong><?= number_format($totalNonaktif) ?></strong>
                    </div>
                </div>

                <div class="panel">
                    <div class="customer-toolbar">
                        <div>
                            <h2 style="font-size:16px;margin-bottom:4px;">Daftar Pelanggan</h2>
                            <small style="color:#8793a5;">Kelola informasi dan status akun pelanggan.</small>
                        </div>

                        <form method="GET" class="customer-search">
                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari nama, email, HP, atau identitas..."
                                value="<?= e($cari) ?>">
                            <button type="submit" class="customer-btn customer-btn-primary">
                                <i class="fa-solid fa-search"></i> Cari
                            </button>
                            <?php if ($cari !== ""): ?>
                                <a href="pelanggan.php" class="customer-btn customer-btn-light">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="customer-table-wrap">
                        <table class="customer-table">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Kontak</th>
                                    <th>Nomor Identitas</th>
                                    <th>Status Akun</th>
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
                                                <span class="customer-name"><?= e($row["nama"]) ?></span>
                                                <span class="customer-sub">
                                                    <?= e($row["email"]) ?>
                                                </span>
                                            </td>

                                            <td><?= e($row["no_hp"] ?: "-") ?></td>

                                            <td>
                                                <?= e($row["no_identitas"] ?: "-") ?>
                                                <?php if (!empty($row["jenis_identitas"])): ?>
                                                    <span class="customer-sub"><?= e($row["jenis_identitas"]) ?></span>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <span class="customer-status <?= e($row["status_akun"]) ?>">
                                                    <?= e(ucfirst($row["status_akun"])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <div class="customer-actions">
                                                    <a
                                                        class="customer-icon-btn customer-edit"
                                                        href="pelanggan.php?edit=<?= (int)$row["id_user"] ?>"
                                                        title="Edit pelanggan">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </a>

                                                    <form method="POST" onsubmit="return konfirmasiStatus('<?= e($row["status_akun"]) ?>')">
                                                        <input type="hidden" name="id_user" value="<?= (int)$row["id_user"] ?>">
                                                        <input
                                                            type="hidden"
                                                            name="status_baru"
                                                            value="<?= $row["status_akun"] === "aktif" ? "nonaktif" : "aktif" ?>">
                                                        <button
                                                            type="submit"
                                                            name="ubah_status"
                                                            class="customer-icon-btn customer-toggle"
                                                            title="<?= $row["status_akun"] === "aktif" ? "Nonaktifkan akun" : "Aktifkan akun" ?>">
                                                            <i class="fa-solid <?= $row["status_akun"] === "aktif" ? "fa-user-slash" : "fa-user-check" ?>"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="customer-empty">
                                            <i class="fa-solid fa-users" style="font-size:25px;margin-bottom:10px;"></i>
                                            <br>
                                            Data pelanggan tidak ditemukan.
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
        <div class="customer-modal">
            <div class="customer-modal-box">
                <div class="customer-modal-head">
                    <h2><i class="fa-solid fa-user-pen"></i> Edit Data Pelanggan</h2>
                    <a href="pelanggan.php" class="customer-close">&times;</a>
                </div>

                <form method="POST">
                    <input type="hidden" name="id_user" value="<?= (int)$dataEdit["id_user"] ?>">
                    <input type="hidden" name="id_pelanggan" value="<?= (int)$dataEdit["id_pelanggan"] ?>">

                    <div class="customer-form-grid">
                        <div class="customer-field">
                            <label>Nama Lengkap *</label>
                            <input type="text" name="nama" required value="<?= e($dataEdit["nama"]) ?>">
                        </div>

                        <div class="customer-field">
                            <label>Email *</label>
                            <input type="email" name="email" required value="<?= e($dataEdit["email"]) ?>">
                        </div>

                        <div class="customer-field">
                            <label>Nomor HP</label>
                            <input type="text" name="no_hp" value="<?= e($dataEdit["no_hp"]) ?>">
                        </div>

                        <div class="customer-field">
                            <label>Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" value="<?= e($dataEdit["tanggal_lahir"]) ?>">
                        </div>

                        <div class="customer-field">
                            <label>Jenis Identitas</label>
                            <input type="text" name="jenis_identitas" value="<?= e($dataEdit["jenis_identitas"]) ?>">
                        </div>

                        <div class="customer-field">
                            <label>Nomor Identitas</label>
                            <input type="text" name="no_identitas" value="<?= e($dataEdit["no_identitas"]) ?>">
                        </div>

                        <div class="customer-field full">
                            <label>Alamat</label>
                            <textarea name="alamat"><?= e($dataEdit["alamat"]) ?></textarea>
                        </div>
                    </div>

                    <div class="customer-modal-actions">
                        <a href="pelanggan.php" class="customer-btn customer-btn-light">Batal</a>
                        <button type="submit" name="update_pelanggan" class="customer-btn customer-btn-primary">
                            <i class="fa-solid fa-save"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php elseif (isset($_GET["edit"])): ?>
        <script>
            alert("Data pelanggan tidak ditemukan.");
        </script>
    <?php endif; ?>

    <script>
        function konfirmasiStatus(status) {
            if (status === "aktif") {
                return confirm("Yakin ingin menonaktifkan akun pelanggan ini?");
            }

            return confirm("Yakin ingin mengaktifkan kembali akun pelanggan ini?");
        }
    </script>

</body>

</html>