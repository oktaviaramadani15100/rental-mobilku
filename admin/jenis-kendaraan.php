<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

$pageTitle = "Jenis Kendaraan";
$pesan = "";
$error = "";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// PROSES TAMBAH DAN EDIT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["simpan"])) {
    $id = (int)($_POST["id_jenis"] ?? 0);
    $nama = trim($_POST["nama_jenis"] ?? "");
    $deskripsi = trim($_POST["deskripsi"] ?? "");

    if ($nama === "") {
        header("Location: jenis-kendaraan.php?error=" . urlencode("Nama jenis kendaraan wajib diisi."));
        exit;
    }

    if ($id > 0) {
        $sql = "UPDATE jenis_kendaraan SET nama_jenis=?, deskripsi=? WHERE id_jenis=?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssi", $nama, $deskripsi, $id);
    } else {
        $sql = "INSERT INTO jenis_kendaraan (nama_jenis, deskripsi) VALUES (?, ?)";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ss", $nama, $deskripsi);
    }

    if (mysqli_stmt_execute($stmt)) {
        header("Location: jenis-kendaraan.php?pesan=" . ($id > 0 ? "edit" : "tambah"));
        exit;
    } else {
        header("Location: jenis-kendaraan.php?error=" . urlencode("Gagal menyimpan data jenis kendaraan."));
        exit;
    }
}

// PROSES HAPUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["hapus"])) {
    $id = (int)$_POST["hapus"];

    // Cek apakah jenis masih dipakai kendaraan
    $stmtCek = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM kendaraan WHERE id_jenis=?"
    );
    mysqli_stmt_bind_param($stmtCek, "i", $id);
    mysqli_stmt_execute($stmtCek);
    $hasilCek = mysqli_stmt_get_result($stmtCek);
    $dataCek = mysqli_fetch_assoc($hasilCek);

    if ((int)$dataCek["total"] > 0) {
        header("Location: jenis-kendaraan.php?error=" . urlencode(
            "Jenis kendaraan tidak bisa dihapus karena masih digunakan oleh kendaraan."
        ));
        exit;
    }

    $stmtHapus = mysqli_prepare(
        $conn,
        "DELETE FROM jenis_kendaraan WHERE id_jenis=?"
    );
    mysqli_stmt_bind_param($stmtHapus, "i", $id);

    if (mysqli_stmt_execute($stmtHapus)) {
        header("Location: jenis-kendaraan.php?pesan=hapus");
        exit;
    } else {
        header("Location: jenis-kendaraan.php?error=" . urlencode("Gagal menghapus jenis kendaraan."));
        exit;
    }
}

// NOTIFIKASI
if (isset($_GET["pesan"])) {
    $daftarPesan = [
        "tambah" => "Jenis kendaraan berhasil ditambahkan.",
        "edit" => "Jenis kendaraan berhasil diperbarui.",
        "hapus" => "Jenis kendaraan berhasil dihapus."
    ];

    $pesan = $daftarPesan[$_GET["pesan"]] ?? "";
}

if (isset($_GET["error"])) {
    $error = $_GET["error"];
}

// DATA EDIT
$edit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $stmtEdit = mysqli_prepare(
        $conn,
        "SELECT * FROM jenis_kendaraan WHERE id_jenis=?"
    );
    mysqli_stmt_bind_param($stmtEdit, "i", $idEdit);
    mysqli_stmt_execute($stmtEdit);

    $hasilEdit = mysqli_stmt_get_result($stmtEdit);

    if ($hasilEdit && mysqli_num_rows($hasilEdit) > 0) {
        $edit = mysqli_fetch_assoc($hasilEdit);
    }
}

// PENCARIAN
$cari = trim($_GET["cari"] ?? "");

if ($cari !== "") {
    $kataCari = "%" . $cari . "%";

    $stmtData = mysqli_prepare(
        $conn,
        "SELECT j.*,
            (SELECT COUNT(*) FROM kendaraan k WHERE k.id_jenis=j.id_jenis) AS jumlah_kendaraan
         FROM jenis_kendaraan j
         WHERE j.nama_jenis LIKE ? OR j.deskripsi LIKE ?
         ORDER BY j.id_jenis DESC"
    );

    mysqli_stmt_bind_param($stmtData, "ss", $kataCari, $kataCari);
} else {
    $stmtData = mysqli_prepare(
        $conn,
        "SELECT j.*,
            (SELECT COUNT(*) FROM kendaraan k WHERE k.id_jenis=j.id_jenis) AS jumlah_kendaraan
         FROM jenis_kendaraan j
         ORDER BY j.id_jenis DESC"
    );
}

mysqli_stmt_execute($stmtData);
$resultJenis = mysqli_stmt_get_result($stmtData);

$resultJumlah = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM jenis_kendaraan"
);
$totalJenis = (int)mysqli_fetch_assoc($resultJumlah)["total"];

$resultKendaraan = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM kendaraan"
);
$totalKendaraan = (int)mysqli_fetch_assoc($resultKendaraan)["total"];
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/kendaraan.css">
    <link rel="stylesheet" href="../admin/css/jenis-kendaraan.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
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
                <a class="active" href="jenis-kendaraan.php"><i class="fa-solid fa-layer-group"></i> Jenis Kendaraan</a>
                <a href="pelanggan.php"><i class="fa-solid fa-users"></i> Pelanggan</a>
                <a href="petugas.php"><i class="fa-solid fa-user-tie"></i> Petugas</a>
                <a href="booking.php"><i class="fa-solid fa-calendar-check"></i> Booking</a>
                <a href="pembayaran.php"><i class="fa-solid fa-wallet"></i> Pembayaran</a>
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
                        <i class="fa-solid fa-layer-group"></i>
                    </div>
                    <div>
                        <h2>Jenis Kendaraan</h2>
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

                <div class="jenis-header">
                    <div>
                        <div class="eyebrow">MODUL ADMIN</div>
                        <h1>Manajemen Jenis Kendaraan</h1>
                        <p>Atur kategori kendaraan yang tersedia di RentalKu.</p>
                    </div>

                    <button type="button" class="btn-primary" onclick="bukaModalJenis()">
                        <i class="fa-solid fa-plus"></i> Tambah Jenis
                    </button>
                </div>

                <div class="jenis-summary">
                    <div class="jenis-summary-card">
                        <span>Total Jenis Kendaraan</span>
                        <strong><?= number_format($totalJenis) ?></strong>
                    </div>
                    <div class="jenis-summary-card">
                        <span>Total Kendaraan</span>
                        <strong><?= number_format($totalKendaraan) ?></strong>
                    </div>
                </div>

                <div class="panel">

                    <div class="jenis-toolbar">
                        <form method="GET">
                            <input type="text" name="cari"
                                placeholder="Cari nama atau deskripsi jenis..."
                                value="<?= e($cari) ?>">
                            <button type="submit" class="btn-primary">
                                <i class="fa-solid fa-search"></i> Cari
                            </button>
                        </form>
                    </div>

                    <div class="table-responsive">
                        <table class="jenis-table">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Nama Jenis Kendaraan</th>
                                    <th>Deskripsi</th>
                                    <th>Jumlah Kendaraan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if ($resultJenis && mysqli_num_rows($resultJenis) > 0): ?>
                                    <?php $no = 1; ?>
                                    <?php while ($jenis = mysqli_fetch_assoc($resultJenis)): ?>
                                        <tr>
                                            <td><?= $no++ ?></td>

                                            <td class="jenis-name">
                                                <?= e($jenis["nama_jenis"]) ?>
                                            </td>

                                            <td class="jenis-description">
                                                <?= $jenis["deskripsi"] !== ""
                                                    ? e($jenis["deskripsi"])
                                                    : "<span style='color:#a0aaba'>Belum ada deskripsi</span>" ?>
                                            </td>

                                            <td>
                                                <span class="jenis-count">
                                                    <?= (int)$jenis["jumlah_kendaraan"] ?> Kendaraan
                                                </span>
                                            </td>

                                            <td>
                                                <div class="jenis-actions">
                                                    <a href="jenis-kendaraan.php?edit=<?= (int)$jenis["id_jenis"] ?>"
                                                        class="jenis-edit" title="Edit">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </a>

                                                    <form method="POST" class="form-hapus-jenis">
                                                        <button type="button"
                                                            class="jenis-delete"
                                                            title="Hapus"
                                                            onclick="konfirmasiHapus(this, <?= (int)$jenis["id_jenis"] ?>, <?= (int)$jenis["jumlah_kendaraan"] ?>)">
                                                            <i class="fa-solid fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" style="text-align:center;padding:30px;color:#8493a3;">
                                            <i class="fa-solid fa-layer-group" style="font-size:25px;display:block;margin-bottom:9px;"></i>
                                            Jenis kendaraan belum tersedia.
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

    <!-- MODAL TAMBAH / EDIT -->
    <?php if (isset($_GET["tambah"]) || $edit): ?>
        <div class="jenis-modal-overlay">
            <div class="jenis-modal">

                <div class="jenis-modal-header">
                    <div>
                        <h2><?= $edit ? "Edit Jenis Kendaraan" : "Tambah Jenis Kendaraan" ?></h2>
                        <p>Masukkan informasi kategori kendaraan.</p>
                    </div>
                    <a href="jenis-kendaraan.php" class="jenis-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                </div>

                <form method="POST">
                    <input type="hidden" name="id_jenis"
                        value="<?= e($edit["id_jenis"] ?? 0) ?>">

                    <div class="jenis-form-group">
                        <label>Nama Jenis Kendaraan *</label>
                        <input type="text" name="nama_jenis" required maxlength="100"
                            value="<?= e($edit["nama_jenis"] ?? "") ?>"
                            placeholder="Contoh: MPV, SUV, Sedan">
                    </div>

                    <div class="jenis-form-group">
                        <label>Deskripsi</label>
                        <textarea name="deskripsi"
                            placeholder="Jelaskan jenis kendaraan ini..."><?= e($edit["deskripsi"] ?? "") ?></textarea>
                    </div>

                    <div class="jenis-modal-actions">
                        <a href="jenis-kendaraan.php" class="jenis-cancel">Batal</a>
                        <button type="submit" name="simpan" class="btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Simpan
                        </button>
                    </div>
                </form>

            </div>
        </div>
    <?php endif; ?>

    <script>
        function bukaModalJenis() {
            window.location.href = "jenis-kendaraan.php?tambah=1";
        }

        function konfirmasiHapus(button, id, jumlah) {
            if (jumlah > 0) {
                Swal.fire({
                    icon: "warning",
                    title: "Tidak bisa dihapus",
                    text: "Jenis ini masih digunakan oleh " + jumlah + " kendaraan.",
                    confirmButtonText: "Mengerti",
                    confirmButtonColor: "#2563eb"
                });
                return;
            }

            Swal.fire({
                icon: "warning",
                title: "Hapus jenis kendaraan?",
                text: "Data jenis kendaraan yang dihapus tidak dapat dikembalikan.",
                showCancelButton: true,
                confirmButtonText: "Ya, hapus",
                cancelButtonText: "Batal",
                confirmButtonColor: "#dc2626",
                cancelButtonColor: "#64748b"
            }).then((result) => {
                if (result.isConfirmed) {
                    const form = document.createElement("form");
                    form.method = "POST";

                    const input = document.createElement("input");
                    input.type = "hidden";
                    input.name = "hapus";
                    input.value = id;

                    form.appendChild(input);
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }

        <?php if ($pesan !== ""): ?>
            Swal.fire({
                icon: "success",
                title: "Berhasil!",
                text: <?= json_encode($pesan) ?>,
                confirmButtonText: "Oke",
                confirmButtonColor: "#2563eb"
            });
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            Swal.fire({
                icon: "error",
                title: "Gagal!",
                text: <?= json_encode($error) ?>,
                confirmButtonText: "Mengerti",
                confirmButtonColor: "#dc2626"
            });
        <?php endif; ?>
    </script>

</body>

</html>