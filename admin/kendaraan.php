<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../pelanggan/login.php");
    exit;
}

$pageTitle = "Data Kendaraan";
$pesan = "";
$error = "";

// Fungsi untuk mengamankan output
function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Lokasi penyimpanan foto
$folderFoto = __DIR__ . "/../uploads/kendaraan/";
$pathFoto = "../uploads/kendaraan/";

if (!is_dir($folderFoto)) {
    mkdir($folderFoto, 0777, true);
}

// PROSES TAMBAH DAN EDIT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["simpan"])) {

    $id = (int)($_POST["id_kendaraan"] ?? 0);
    $id_jenis = (int)($_POST["id_jenis"] ?? 0);
    $nama = trim($_POST["nama_kendaraan"] ?? "");
    $merek = trim($_POST["merek"] ?? "");
    $model = trim($_POST["model"] ?? "");
    $nomor = trim($_POST["nomor_polisi"] ?? "");
    $tahun = (int)($_POST["tahun"] ?? 0);
    $warna = trim($_POST["warna"] ?? "");
    $transmisi = $_POST["transmisi"] ?? "manual";
    $kapasitas = (int)($_POST["kapasitas_penumpang"] ?? 0);
    $harga = (float)($_POST["harga_sewa_per_hari"] ?? 0);
    $deskripsi = trim($_POST["deskripsi"] ?? "");
    $status = $_POST["status_kendaraan"] ?? "tersedia";
    $foto = $_POST["foto_lama"] ?? "";

    if (
        $id_jenis <= 0 || $nama === "" || $merek === "" ||
        $nomor === "" || $tahun <= 0 || $kapasitas <= 0 || $harga <= 0
    ) {
        $error = "Mohon lengkapi data kendaraan dengan benar.";
    } elseif (
        !in_array($transmisi, ["manual", "matic"], true) ||
        !in_array($status, ["tersedia", "disewa", "perawatan", "nonaktif"], true)
    ) {
        $error = "Pilihan transmisi atau status tidak valid.";
    } else {

        // Upload foto jika ada
        if (isset($_FILES["foto"]) && $_FILES["foto"]["error"] !== UPLOAD_ERR_NO_FILE) {

            if ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {
                $error = "Upload foto gagal.";
            } else {
                $infoFoto = getimagesize($_FILES["foto"]["tmp_name"]);
                $ukuran = $_FILES["foto"]["size"];

                if (!$infoFoto || $ukuran > 2 * 1024 * 1024) {
                    $error = "Foto harus berupa gambar dan maksimal 2 MB.";
                } else {
                    $mime = $infoFoto["mime"];
                    $ekstensi = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/webp" => "webp"
                    ];

                    if (!isset($ekstensi[$mime])) {
                        $error = "Format foto harus JPG, PNG, atau WEBP.";
                    } else {
                        $namaFoto = uniqid("kendaraan_", true) . "." . $ekstensi[$mime];

                        if (move_uploaded_file(
                            $_FILES["foto"]["tmp_name"],
                            $folderFoto . $namaFoto
                        )) {
                            $foto = "uploads/kendaraan/" . $namaFoto;
                        } else {
                            $error = "Foto tidak berhasil disimpan.";
                        }
                    }
                }
            }
        }

        if ($error === "") {
            if ($id > 0) {
                $sql = "UPDATE kendaraan SET
                    id_jenis=?, nama_kendaraan=?, merek=?, model=?,
                    nomor_polisi=?, tahun=?, warna=?, transmisi=?,
                    kapasitas_penumpang=?, harga_sewa_per_hari=?,
                    deskripsi=?, foto=?, status_kendaraan=?
                    WHERE id_kendaraan=?";

                $stmt = mysqli_prepare($conn, $sql);

                mysqli_stmt_bind_param(
                    $stmt,
                    "issssissidsssi",
                    $id_jenis,
                    $nama,
                    $merek,
                    $model,
                    $nomor,
                    $tahun,
                    $warna,
                    $transmisi,
                    $kapasitas,
                    $harga,
                    $deskripsi,
                    $foto,
                    $status,
                    $id
                );
            } else {
                $sql = "INSERT INTO kendaraan (
                    id_jenis, nama_kendaraan, merek, model,
                    nomor_polisi, tahun, warna, transmisi,
                    kapasitas_penumpang, harga_sewa_per_hari,
                    deskripsi, foto, status_kendaraan
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

                $stmt = mysqli_prepare($conn, $sql);

                mysqli_stmt_bind_param(
                    $stmt,
                    "issssissidsss",
                    $id_jenis,
                    $nama,
                    $merek,
                    $model,
                    $nomor,
                    $tahun,
                    $warna,
                    $transmisi,
                    $kapasitas,
                    $harga,
                    $deskripsi,
                    $foto,
                    $status
                );
            }

            if (mysqli_stmt_execute($stmt)) {
                header("Location: kendaraan.php?pesan=berhasil");
                exit;
            } else {
                $error = "Gagal menyimpan data: " . mysqli_stmt_error($stmt);
            }
        }
    }
}

// PROSES NONAKTIFKAN KENDARAAN
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["nonaktifkan"])) {
    $id = (int)$_POST["nonaktifkan"];

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE kendaraan SET status_kendaraan='nonaktif' WHERE id_kendaraan=?"
    );

    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        header("Location: kendaraan.php?pesan=dinonaktifkan");
        exit;
    } else {
        $error = "Gagal mengubah status kendaraan.";
    }
}

if (isset($_GET["pesan"])) {
    if ($_GET["pesan"] === "berhasil") {
        $pesan = "Data kendaraan berhasil disimpan.";
    } elseif ($_GET["pesan"] === "dinonaktifkan") {
        $pesan = "Kendaraan berhasil dinonaktifkan.";
    }
}

// AMBIL DATA KATEGORI/JENIS KENDARAAN
$resultJenis = mysqli_query(
    $conn,
    "SELECT id_jenis, nama_jenis FROM jenis_kendaraan ORDER BY nama_jenis ASC"
);

// DATA EDIT
$edit = null;

if (isset($_GET["edit"])) {
    $idEdit = (int)$_GET["edit"];

    $resultEdit = mysqli_query(
        $conn,
        "SELECT * FROM kendaraan WHERE id_kendaraan = $idEdit LIMIT 1"
    );

    if ($resultEdit && mysqli_num_rows($resultEdit) > 0) {
        $edit = mysqli_fetch_assoc($resultEdit);
    }
}

// FILTER PENCARIAN
$cari = trim($_GET["cari"] ?? "");
$filterStatus = $_GET["status"] ?? "";

$sqlKendaraan = "
    SELECT k.*, j.nama_jenis
    FROM kendaraan k
    LEFT JOIN jenis_kendaraan j ON k.id_jenis = j.id_jenis
    WHERE 1=1
";

if ($cari !== "") {
    $cariAman = mysqli_real_escape_string($conn, $cari);
    $sqlKendaraan .= " AND (
        k.nama_kendaraan LIKE '%$cariAman%'
        OR k.merek LIKE '%$cariAman%'
        OR k.nomor_polisi LIKE '%$cariAman%'
    )";
}

if (in_array($filterStatus, ["tersedia", "disewa", "perawatan", "nonaktif"], true)) {
    $statusAman = mysqli_real_escape_string($conn, $filterStatus);
    $sqlKendaraan .= " AND k.status_kendaraan='$statusAman'";
}

$sqlKendaraan .= " ORDER BY k.id_kendaraan DESC";
$resultKendaraan = mysqli_query($conn, $sqlKendaraan);

$jumlahKendaraan = mysqli_num_rows(
    mysqli_query($conn, "SELECT id_kendaraan FROM kendaraan")
);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/kendaraan.css">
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
                <a class="active" href="kendaraan.php"><i class="fa-solid fa-car-side"></i> Kendaraan</a>
                <a href="jenis-kendaraan.php"><i class="fa-solid fa-layer-group"></i> Jenis Kendaraan</a>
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
                        <i class="fa-solid fa-car-side"></i>
                    </div>
                    <div>
                        <h2>Data Kendaraan</h2>
                        <p>Kelola armada kendaraan RentalKu</p>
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

                <?php if ($pesan): ?>
                    <div class="alert-success">
                        <i class="fa-solid fa-circle-check"></i>
                        <?= e($pesan) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <div class="vehicle-header">
                    <div>
                        <div class="eyebrow">MODUL ADMIN</div>
                        <h1>Manajemen Kendaraan</h1>
                        <p>Tambah, edit, dan kelola data armada kendaraan.</p>
                    </div>

                    <button type="button" class="btn-primary" onclick="bukaModalKendaraan()">
                        <i class="fa-solid fa-plus"></i> Tambah Kendaraan
                    </button>
                </div>

                <?php if (isset($_GET["tambah"]) || $edit): ?>
                    <div class="modal-overlay" id="modalKendaraan">
                        <div class="modal-box">
                            <div class="modal-header">
                                <div>
                                    <h2><?= $edit ? "Edit Kendaraan" : "Tambah Kendaraan Baru" ?></h2>
                                    <p>Lengkapi informasi kendaraan di bawah ini.</p>
                                </div>

                                <a href="kendaraan.php" class="modal-close">
                                    <i class="fa-solid fa-xmark"></i>
                                </a>
                            </div>

                            <form method="POST" enctype="multipart/form-data" class="vehicle-form">

                                <input type="hidden" name="id_kendaraan"
                                    value="<?= e($edit["id_kendaraan"] ?? 0) ?>">

                                <input type="hidden" name="foto_lama"
                                    value="<?= e($edit["foto"] ?? "") ?>">

                                <div class="form-group">
                                    <label>Jenis Kendaraan *</label>
                                    <select name="id_jenis" required>
                                        <option value="">-- Pilih Jenis --</option>
                                        <?php while ($jenis = mysqli_fetch_assoc($resultJenis)): ?>
                                            <option value="<?= $jenis["id_jenis"] ?>"
                                                <?= (isset($edit["id_jenis"]) && $edit["id_jenis"] == $jenis["id_jenis"]) ? "selected" : "" ?>>
                                                <?= e($jenis["nama_jenis"]) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>Nama Kendaraan *</label>
                                    <input type="text" name="nama_kendaraan" required
                                        value="<?= e($edit["nama_kendaraan"] ?? "") ?>"
                                        placeholder="Contoh: Avanza Veloz">
                                </div>

                                <div class="form-group">
                                    <label>Merek *</label>
                                    <input type="text" name="merek" required
                                        value="<?= e($edit["merek"] ?? "") ?>"
                                        placeholder="Contoh: Toyota">
                                </div>

                                <div class="form-group">
                                    <label>Model</label>
                                    <input type="text" name="model"
                                        value="<?= e($edit["model"] ?? "") ?>"
                                        placeholder="Contoh: Veloz">
                                </div>

                                <div class="form-group">
                                    <label>Nomor Polisi *</label>
                                    <input type="text" name="nomor_polisi" required
                                        value="<?= e($edit["nomor_polisi"] ?? "") ?>"
                                        placeholder="Contoh: F 1234 ABC">
                                </div>

                                <div class="form-group">
                                    <label>Tahun *</label>
                                    <input type="number" name="tahun" required
                                        value="<?= e($edit["tahun"] ?? "") ?>"
                                        min="1900" max="2100">
                                </div>

                                <div class="form-group">
                                    <label>Warna</label>
                                    <input type="text" name="warna"
                                        value="<?= e($edit["warna"] ?? "") ?>"
                                        placeholder="Contoh: Hitam">
                                </div>

                                <div class="form-group">
                                    <label>Transmisi *</label>
                                    <select name="transmisi" required>
                                        <option value="manual" <?= ($edit["transmisi"] ?? "") === "manual" ? "selected" : "" ?>>Manual</option>
                                        <option value="matic" <?= ($edit["transmisi"] ?? "") === "matic" ? "selected" : "" ?>>Matic</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>Kapasitas Penumpang *</label>
                                    <input type="number" name="kapasitas_penumpang" required
                                        min="1" value="<?= e($edit["kapasitas_penumpang"] ?? "") ?>">
                                </div>

                                <div class="form-group">
                                    <label>Harga Sewa per Hari (Rp) *</label>
                                    <input type="number" name="harga_sewa_per_hari" required
                                        min="1" value="<?= e($edit["harga_sewa_per_hari"] ?? "") ?>">
                                </div>

                                <div class="form-group">
                                    <label>Status Kendaraan *</label>
                                    <select name="status_kendaraan" required>
                                        <?php
                                        $statusPilihan = ["tersedia", "disewa", "perawatan", "nonaktif"];
                                        foreach ($statusPilihan as $pilihan):
                                        ?>
                                            <option value="<?= $pilihan ?>"
                                                <?= ($edit["status_kendaraan"] ?? "tersedia") === $pilihan ? "selected" : "" ?>>
                                                <?= ucfirst($pilihan) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>Foto Kendaraan</label>
                                    <input type="file" name="foto" accept="image/jpeg,image/png,image/webp">
                                    <small style="color:#8493a3;font-size:10px;">JPG, PNG, WEBP. Maksimal 2 MB.</small>

                                    <?php if (!empty($edit["foto"])): ?>
                                        <img src="../<?= e($edit["foto"]) ?>"
                                            style="width:100px;height:65px;object-fit:cover;border-radius:7px;margin-top:7px;">
                                    <?php endif; ?>
                                </div>

                                <div class="form-group full">
                                    <label>Deskripsi</label>
                                    <textarea name="deskripsi"
                                        placeholder="Deskripsi kendaraan..."><?= e($edit["deskripsi"] ?? "") ?></textarea>
                                </div>

                                <div class="form-actions">
                                    <a href="kendaraan.php" class="btn-cancel">Batal</a>
                                    <button type="submit" name="simpan" class="btn-primary">
                                        <i class="fa-solid fa-floppy-disk"></i>
                                        Simpan Kendaraan
                                    </button>
                                </div>

                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="panel">

                    <div class="vehicle-toolbar">
                        <form method="GET">
                            <input type="text" name="cari"
                                placeholder="Cari nama, merek, atau plat nomor..."
                                value="<?= e($cari) ?>">

                            <select name="status">
                                <option value="">Semua Status</option>
                                <option value="tersedia" <?= $filterStatus === "tersedia" ? "selected" : "" ?>>Tersedia</option>
                                <option value="disewa" <?= $filterStatus === "disewa" ? "selected" : "" ?>>Disewa</option>
                                <option value="perawatan" <?= $filterStatus === "perawatan" ? "selected" : "" ?>>Perawatan</option>
                                <option value="nonaktif" <?= $filterStatus === "nonaktif" ? "selected" : "" ?>>Nonaktif</option>
                            </select>

                            <button type="submit" class="btn-primary">
                                <i class="fa-solid fa-search"></i> Cari
                            </button>
                        </form>
                    </div>

                    <div class="vehicle-count">
                        Total kendaraan terdaftar: <strong><?= number_format($jumlahKendaraan) ?></strong>
                    </div>

                    <div class="table-responsive">
                        <table class="vehicle-table">
                            <thead>
                                <tr>
                                    <th>Foto</th>
                                    <th>Informasi Kendaraan</th>
                                    <th>Jenis</th>
                                    <th>Nomor Polisi</th>
                                    <th>Transmisi</th>
                                    <th>Harga / Hari</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if ($resultKendaraan && mysqli_num_rows($resultKendaraan) > 0): ?>
                                    <?php while ($kendaraan = mysqli_fetch_assoc($resultKendaraan)): ?>
                                        <tr>
                                            <td>
                                                <?php if (!empty($kendaraan["foto"])): ?>
                                                    <img class="vehicle-photo"
                                                        src="../<?= e($kendaraan["foto"]) ?>" alt="Foto kendaraan">
                                                <?php else: ?>
                                                    <div class="vehicle-photo" style="display:flex;align-items:center;justify-content:center;color:#9aabba;">
                                                        <i class="fa-solid fa-car"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>

                                            <td class="vehicle-name">
                                                <strong><?= e($kendaraan["nama_kendaraan"]) ?></strong>
                                                <small><?= e($kendaraan["merek"]) ?> · <?= e($kendaraan["tahun"]) ?></small>
                                            </td>

                                            <td><?= e($kendaraan["nama_jenis"]) ?></td>
                                            <td><?= e($kendaraan["nomor_polisi"]) ?></td>
                                            <td><?= ucfirst(e($kendaraan["transmisi"])) ?></td>

                                            <td>
                                                Rp <?= number_format((float)$kendaraan["harga_sewa_per_hari"], 0, ",", ".") ?>
                                            </td>

                                            <td>
                                                <span class="vehicle-status <?= e($kendaraan["status_kendaraan"]) ?>">
                                                    <?= ucfirst(e($kendaraan["status_kendaraan"])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <div class="vehicle-actions">
                                                    <a href="kendaraan.php?edit=<?= $kendaraan["id_kendaraan"] ?>"
                                                        class="btn-edit" title="Edit">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </a>

                                                    <?php if ($kendaraan["status_kendaraan"] !== "nonaktif"): ?>
                                                        <form method="POST"
                                                            onsubmit="return confirm('Yakin ingin menonaktifkan kendaraan ini?')">
                                                            <button type="submit"
                                                                name="nonaktifkan"
                                                                value="<?= $kendaraan["id_kendaraan"] ?>"
                                                                class="btn-disable" title="Nonaktifkan">
                                                                <i class="fa-solid fa-ban"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" style="text-align:center;padding:25px;color:#8493a3;">
                                            <i class="fa-solid fa-car" style="font-size:25px;display:block;margin-bottom:9px;"></i>
                                            Data kendaraan belum tersedia.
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

<script>
    function bukaModalKendaraan() {
        window.location.href = "kendaraan.php?tambah=1";
    }

    // SweetAlert setelah berhasil atau gagal menyimpan
    <?php if ($pesan === "Data kendaraan berhasil disimpan."): ?>
        Swal.fire({
            icon: "success",
            title: "Berhasil!",
            text: "Data kendaraan berhasil disimpan.",
            confirmButtonText: "Oke",
            confirmButtonColor: "#2563eb"
        });
    <?php elseif ($pesan === "Kendaraan berhasil dinonaktifkan."): ?>
        Swal.fire({
            icon: "success",
            title: "Berhasil!",
            text: "Kendaraan berhasil dinonaktifkan.",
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

</html>