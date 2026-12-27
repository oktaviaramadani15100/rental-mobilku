<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$pageTitle = "Petugas";
$pesan = "";
$jenisPesan = "";
$bukaModal = isset($_GET["tambah"]);
$formInput = $_POST;

// Helper keamanan output
function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// ==========================================
// TAMBAH PETUGAS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["tambah_petugas"])) {
    $nama = trim($_POST["nama"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $no_hp = trim($_POST["no_hp"] ?? "");
    $password = $_POST["password"] ?? "";
    $kode_petugas = trim($_POST["kode_petugas"] ?? "");
    $jabatan = trim($_POST["jabatan"] ?? "");
    $alamat = trim($_POST["alamat"] ?? "");
    $tanggal_masuk = $_POST["tanggal_masuk"] ?? "";

    if (
        $nama === "" || $email === "" || $password === "" ||
        $kode_petugas === "" || $jabatan === "" || $tanggal_masuk === ""
    ) {
        $pesan = "Mohon lengkapi semua kolom yang wajib diisi.";
        $jenisPesan = "error";
        $bukaModal = true;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "Format email tidak valid.";
        $jenisPesan = "error";
        $bukaModal = true;
    } elseif (strlen($password) < 8) {
        $pesan = "Password minimal harus 8 karakter.";
        $jenisPesan = "error";
        $bukaModal = true;
    } else {
        try {
            mysqli_begin_transaction($conn);

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Buat akun login petugas
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO users
                (nama, email, password, no_hp, role, status_akun)
                VALUES (?, ?, ?, ?, 'petugas', 'aktif')"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssss",
                $nama,
                $email,
                $passwordHash,
                $no_hp
            );

            mysqli_stmt_execute($stmt);
            $id_user_baru = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            // Buat data petugas
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO petugas
                (id_user, kode_petugas, jabatan, alamat, tanggal_masuk)
                VALUES (?, ?, ?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "issss",
                $id_user_baru,
                $kode_petugas,
                $jabatan,
                $alamat,
                $tanggal_masuk
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            header("Location: petugas.php?pesan=tambah");
            exit;
        } catch (Throwable $err) {
            mysqli_rollback($conn);
            $pesan = "Gagal menambahkan petugas. Email atau kode petugas mungkin sudah digunakan.";
            $jenisPesan = "error";
            $bukaModal = true;
        }
    }
}

// ==========================================
// EDIT DATA PETUGAS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_petugas"])) {
    $id_user = (int)($_POST["id_user"] ?? 0);
    $id_petugas = (int)($_POST["id_petugas"] ?? 0);

    $nama = trim($_POST["nama"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $no_hp = trim($_POST["no_hp"] ?? "");
    $kode_petugas = trim($_POST["kode_petugas"] ?? "");
    $jabatan = trim($_POST["jabatan"] ?? "");
    $alamat = trim($_POST["alamat"] ?? "");
    $tanggal_masuk = $_POST["tanggal_masuk"] ?? "";

    if (
        $id_user <= 0 || $id_petugas <= 0 ||
        $nama === "" || $email === "" ||
        $kode_petugas === "" || $jabatan === "" || $tanggal_masuk === ""
    ) {
        $pesan = "Mohon lengkapi semua kolom yang wajib diisi.";
        $jenisPesan = "error";
        $bukaModal = true;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pesan = "Format email tidak valid.";
        $jenisPesan = "error";
        $bukaModal = true;
    } else {
        try {
            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET nama = ?, email = ?, no_hp = ?
                 WHERE id_user = ? AND role = 'petugas'"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "sssi",
                $nama,
                $email,
                $no_hp,
                $id_user
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE petugas
                 SET kode_petugas = ?, jabatan = ?, alamat = ?, tanggal_masuk = ?
                 WHERE id_petugas = ? AND id_user = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssssii",
                $kode_petugas,
                $jabatan,
                $alamat,
                $tanggal_masuk,
                $id_petugas,
                $id_user
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            header("Location: petugas.php?pesan=update");
            exit;
        } catch (Throwable $err) {
            mysqli_rollback($conn);
            $pesan = "Gagal memperbarui data. Email atau kode petugas mungkin sudah digunakan.";
            $jenisPesan = "error";
            $bukaModal = true;
        }
    }
}

// ==========================================
// UBAH STATUS AKUN PETUGAS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["ubah_status"])) {
    $id_user = (int)($_POST["id_user"] ?? 0);
    $status_baru = $_POST["status_baru"] ?? "";

    if ($id_user > 0 && in_array($status_baru, ["aktif", "nonaktif"], true)) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE users
             SET status_akun = ?
             WHERE id_user = ? AND role = 'petugas'"
        );

        mysqli_stmt_bind_param($stmt, "si", $status_baru, $id_user);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        header("Location: petugas.php?pesan=status");
        exit;
    }
}

// ==========================================
// NOTIFIKASI
// ==========================================
if (isset($_GET["pesan"])) {
    if ($_GET["pesan"] === "tambah") {
        $pesan = "Petugas berhasil ditambahkan.";
        $jenisPesan = "success";
    } elseif ($_GET["pesan"] === "update") {
        $pesan = "Data petugas berhasil diperbarui.";
        $jenisPesan = "success";
    } elseif ($_GET["pesan"] === "status") {
        $pesan = "Status akun petugas berhasil diubah.";
        $jenisPesan = "success";
    }
}

// ==========================================
// PENCARIAN PETUGAS
// ==========================================
$cari = trim($_GET["cari"] ?? "");

$sql = "SELECT
            u.id_user,
            u.nama,
            u.email,
            u.no_hp,
            u.status_akun,
            p.id_petugas,
            p.kode_petugas,
            p.jabatan,
            p.alamat,
            p.tanggal_masuk
        FROM users u
        INNER JOIN petugas p ON u.id_user = p.id_user
        WHERE u.role = 'petugas'";

if ($cari !== "") {
    $sql .= " AND (
        u.nama LIKE ?
        OR u.email LIKE ?
        OR u.no_hp LIKE ?
        OR p.kode_petugas LIKE ?
        OR p.jabatan LIKE ?
    )";
}

$sql .= " ORDER BY u.id_user DESC";

$stmt = mysqli_prepare($conn, $sql);

if ($cari !== "") {
    $keyword = "%" . $cari . "%";
    mysqli_stmt_bind_param(
        $stmt,
        "sssss",
        $keyword,
        $keyword,
        $keyword,
        $keyword,
        $keyword
    );
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// ==========================================
// STATISTIK PETUGAS
// ==========================================
$qTotal = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'petugas'"
);
$totalPetugas = (int)mysqli_fetch_assoc($qTotal)["total"];

$qAktif = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'petugas' AND status_akun = 'aktif'"
);
$totalAktif = (int)mysqli_fetch_assoc($qAktif)["total"];

$qNonaktif = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'petugas' AND status_akun = 'nonaktif'"
);
$totalNonaktif = (int)mysqli_fetch_assoc($qNonaktif)["total"];

// ==========================================
// DATA UNTUK EDIT
// ==========================================
$dataEdit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $stmtEdit = mysqli_prepare(
        $conn,
        "SELECT
            u.id_user, u.nama, u.email, u.no_hp,
            p.id_petugas, p.kode_petugas, p.jabatan,
            p.alamat, p.tanggal_masuk
         FROM users u
         INNER JOIN petugas p ON u.id_user = p.id_user
         WHERE u.id_user = ? AND u.role = 'petugas'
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
    <link rel="stylesheet" href="../admin/css/petugas.css">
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
                <a class="active" href="petugas.php"><i class="fa-solid fa-user-tie"></i> Petugas</a>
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
                        <i class="fa-solid fa-user-tie"></i>
                    </div>

                    <div>
                        <h2>Petugas</h2>
                        <p>Kelola akun dan informasi petugas RentalKu</p>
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
                <h1 class="heading">Data Petugas</h1>

                <div class="staff-stats">
                    <div class="staff-stat">
                        <small>Total Petugas</small>
                        <strong><?= number_format($totalPetugas) ?></strong>
                    </div>

                    <div class="staff-stat">
                        <small>Akun Aktif</small>
                        <strong><?= number_format($totalAktif) ?></strong>
                    </div>

                    <div class="staff-stat">
                        <small>Akun Nonaktif</small>
                        <strong><?= number_format($totalNonaktif) ?></strong>
                    </div>
                </div>

                <div class="panel">
                    <div class="staff-toolbar">
                        <div>
                            <h2 style="font-size:16px;margin-bottom:4px;">Daftar Petugas</h2>
                            <small style="color:#8793a5;">
                                Kelola akun dan informasi petugas RentalKu.
                            </small>
                        </div>

                        <form method="GET" class="staff-search">
                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari nama, email, kode, atau jabatan..."
                                value="<?= e($cari) ?>">

                            <button type="submit" class="staff-btn staff-btn-primary">
                                <i class="fa-solid fa-search"></i> Cari
                            </button>

                            <?php if ($cari !== ""): ?>
                                <a href="petugas.php" class="staff-btn staff-btn-light">Reset</a>
                            <?php endif; ?>
                        </form>

                        <a href="petugas.php?tambah=1" class="staff-btn staff-btn-primary">
                            <i class="fa-solid fa-plus"></i> Tambah Petugas
                        </a>
                    </div>

                    <div class="staff-table-wrap">
                        <table class="staff-table">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Nama Petugas</th>
                                    <th>Kode Petugas</th>
                                    <th>Jabatan</th>
                                    <th>Nomor HP</th>
                                    <th>Tanggal Masuk</th>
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
                                                <span class="staff-name"><?= e($row["nama"]) ?></span>
                                                <span class="staff-sub"><?= e($row["email"]) ?></span>
                                            </td>

                                            <td>
                                                <span class="staff-code">
                                                    <?= e($row["kode_petugas"]) ?>
                                                </span>
                                            </td>

                                            <td><?= e($row["jabatan"]) ?></td>

                                            <td><?= e($row["no_hp"] ?: "-") ?></td>

                                            <td>
                                                <?= $row["tanggal_masuk"]
                                                    ? date("d/m/Y", strtotime($row["tanggal_masuk"]))
                                                    : "-" ?>
                                            </td>

                                            <td>
                                                <span class="staff-status <?= e($row["status_akun"]) ?>">
                                                    <?= e(ucfirst($row["status_akun"])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <div class="staff-actions">
                                                    <a
                                                        class="staff-icon-btn staff-edit"
                                                        href="petugas.php?edit=<?= (int)$row["id_user"] ?>"
                                                        title="Edit petugas">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </a>

                                                    <form method="POST" onsubmit="return konfirmasiStatus(event, this, '<?= e($row["status_akun"]) ?>')">
                                                        <input type="hidden" name="ubah_status" value="1">
                                                        <input
                                                            type="hidden"
                                                            name="id_user"
                                                            value="<?= (int)$row["id_user"] ?>">

                                                        <input
                                                            type="hidden"
                                                            name="status_baru"
                                                            value="<?= $row["status_akun"] === "aktif" ? "nonaktif" : "aktif" ?>">

                                                        <button
                                                            type="submit"
                                                            class="staff-icon-btn staff-toggle"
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
                                        <td colspan="8" class="staff-empty">
                                            <i class="fa-solid fa-users" style="font-size:25px;margin-bottom:10px;"></i>
                                            <br>
                                            Data petugas belum tersedia atau tidak ditemukan.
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

    <?php if ($bukaModal || $dataEdit): ?>
        <div class="staff-modal">
            <div class="staff-modal-box">

                <div class="staff-modal-head">
                    <h2>
                        <i class="fa-solid <?= $dataEdit ? "fa-user-pen" : "fa-user-plus" ?>"></i>
                        <?= $dataEdit ? "Edit Data Petugas" : "Tambah Petugas Baru" ?>
                    </h2>

                    <a href="petugas.php" class="staff-close">&times;</a>
                </div>

                <?php if ($dataEdit): ?>

                    <form method="POST">
                        <input type="hidden" name="id_user" value="<?= (int)$dataEdit["id_user"] ?>">
                        <input type="hidden" name="id_petugas" value="<?= (int)$dataEdit["id_petugas"] ?>">

                        <div class="staff-form-grid">
                            <div class="staff-field">
                                <label>Nama Lengkap *</label>
                                <input type="text" name="nama" required value="<?= e($dataEdit["nama"]) ?>">
                            </div>

                            <div class="staff-field">
                                <label>Email *</label>
                                <input type="email" name="email" required value="<?= e($dataEdit["email"]) ?>">
                            </div>

                            <div class="staff-field">
                                <label>Nomor HP</label>
                                <input type="text" name="no_hp" value="<?= e($dataEdit["no_hp"]) ?>">
                            </div>

                            <div class="staff-field">
                                <label>Kode Petugas *</label>
                                <input type="text" name="kode_petugas" required value="<?= e($dataEdit["kode_petugas"]) ?>">
                            </div>

                            <div class="staff-field">
                                <label>Jabatan *</label>
                                <input type="text" name="jabatan" required value="<?= e($dataEdit["jabatan"]) ?>">
                            </div>

                            <div class="staff-field">
                                <label>Tanggal Masuk *</label>
                                <input type="date" name="tanggal_masuk" required value="<?= e($dataEdit["tanggal_masuk"]) ?>">
                            </div>

                            <div class="staff-field full">
                                <label>Alamat</label>
                                <textarea name="alamat"><?= e($dataEdit["alamat"]) ?></textarea>
                            </div>
                        </div>

                        <div class="staff-modal-actions">
                            <a href="petugas.php" class="staff-btn staff-btn-light">Batal</a>
                            <button type="submit" name="update_petugas" class="staff-btn staff-btn-primary">
                                <i class="fa-solid fa-save"></i> Simpan Perubahan
                            </button>
                        </div>
                    </form>

                <?php else: ?>

                    <form method="POST">
                        <div class="staff-form-grid">
                            <div class="staff-field">
                                <label>Nama Lengkap *</label>
                                <input
                                    type="text"
                                    name="nama"
                                    required
                                    value="<?= e($formInput["nama"] ?? "") ?>">
                            </div>

                            <div class="staff-field">
                                <label>Email *</label>
                                <input
                                    type="email"
                                    name="email"
                                    required
                                    value="<?= e($formInput["email"] ?? "") ?>">
                            </div>

                            <div class="staff-field">
                                <label>Nomor HP</label>
                                <input
                                    type="text"
                                    name="no_hp"
                                    value="<?= e($formInput["no_hp"] ?? "") ?>">
                            </div>

                            <div class="staff-field">
                                <label>Password Login *</label>
                                <input type="password" name="password" required minlength="8">
                                <span class="staff-hint">Minimal 8 karakter.</span>
                            </div>

                            <div class="staff-field">
                                <label>Kode Petugas *</label>
                                <input
                                    type="text"
                                    name="kode_petugas"
                                    required
                                    value="<?= e($formInput["kode_petugas"] ?? "") ?>"
                                    placeholder="Contoh: PTG001">
                            </div>

                            <div class="staff-field">
                                <label>Jabatan *</label>
                                <input
                                    type="text"
                                    name="jabatan"
                                    required
                                    value="<?= e($formInput["jabatan"] ?? "") ?>"
                                    placeholder="Contoh: Admin Operasional">
                            </div>

                            <div class="staff-field">
                                <label>Tanggal Masuk *</label>
                                <input
                                    type="date"
                                    name="tanggal_masuk"
                                    required
                                    value="<?= e($formInput["tanggal_masuk"] ?? date("Y-m-d")) ?>">
                            </div>

                            <div class="staff-field full">
                                <label>Alamat</label>
                                <textarea name="alamat"><?= e($formInput["alamat"] ?? "") ?></textarea>
                            </div>
                        </div>

                        <div class="staff-modal-actions">
                            <a href="petugas.php" class="staff-btn staff-btn-light">Batal</a>
                            <button type="submit" name="tambah_petugas" class="staff-btn staff-btn-primary">
                                <i class="fa-solid fa-save"></i> Simpan Petugas
                            </button>
                        </div>
                    </form>

                <?php endif; ?>
            </div>
        </div>
    <?php elseif (isset($_GET["edit"])): ?>
        <script>
            alert("Data petugas tidak ditemukan.");
        </script>
    <?php endif; ?>

    <script>

        <?php if ($pesan !== ""): ?>
            Swal.fire({
                icon: <?= json_encode($jenisPesan) ?>,
                title: <?= json_encode($jenisPesan === "success" ? "Berhasil!" : "Terjadi Kesalahan!") ?>,
                text: <?= json_encode($pesan) ?>,
                confirmButtonText: "OK",
                confirmButtonColor: "#2563eb"
            });
        <?php endif; ?>

        // Konfirmasi aktif/nonaktif petugas
        async function konfirmasiStatus(event, form, status) {
            event.preventDefault();

            const akanNonaktif = status === "aktif";

            const hasil = await Swal.fire({
                title: akanNonaktif ?
                    "Nonaktifkan Petugas?" : "Aktifkan Kembali Petugas?",
                text: akanNonaktif ?
                    "Petugas ini tidak akan bisa menggunakan akun yang dinonaktifkan." : "Akun petugas akan diaktifkan kembali.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: akanNonaktif ? "#dc2626" : "#16a34a",
                cancelButtonColor: "#64748b",
                confirmButtonText: akanNonaktif ? "Ya, Nonaktifkan" : "Ya, Aktifkan",
                cancelButtonText: "Batal",
                reverseButtons: true
            });

            if (hasil.isConfirmed) {
                form.submit();
            }

            return false;
        }
    </script>

</body>

</html>

