<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "petugas") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Denda";

function e($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka)
{
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

function labelJenis($jenis)
{
    $labels = [
        "terlambat" => "Keterlambatan",
        "kerusakan" => "Kerusakan",
        "lainnya" => "Lainnya"
    ];
    return $labels[$jenis] ?? ucfirst($jenis);
}

function labelStatus($status)
{
    $labels = [
        "belum_dibayar" => "Belum Dibayar",
        "menunggu_verifikasi" => "Menunggu Verifikasi",
        "lunas" => "Lunas",
        "dibatalkan" => "Dibatalkan"
    ];
    return $labels[$status] ?? ucfirst($status);
}

function bindDynamic($stmt, $types, &$params)
{
    if (!$types) return;

    $bind = [$types];

    foreach ($params as $key => $value) {
        $bind[] = &$params[$key];
    }

    call_user_func_array("mysqli_stmt_bind_param", array_merge([$stmt], $bind));
}

$idUser = (int)$_SESSION["id_user"];

/* Ambil data petugas */
$stmtPetugas = mysqli_prepare($conn, "SELECT id_petugas FROM petugas WHERE id_user = ?");
mysqli_stmt_bind_param($stmtPetugas, "i", $idUser);
mysqli_stmt_execute($stmtPetugas);
$dataPetugas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPetugas));

if (!$dataPetugas) {
    die("Data petugas tidak ditemukan.");
}

$idPetugas = (int)$dataPetugas["id_petugas"];

/* CSRF */
if (empty($_SESSION["csrf_denda"])) {
    $_SESSION["csrf_denda"] = bin2hex(random_bytes(32));
}

$pesan = "";
$tipePesan = "success";

/* Proses simpan denda */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_denda"], $token)) {
        $pesan = "Permintaan tidak valid. Silakan muat ulang halaman.";
        $tipePesan = "error";
    } else {
        $aksi = $_POST["aksi"] ?? "";
        if ($aksi === "verifikasi") {
            $idDendaVerifikasi = (int)($_POST["id_denda"] ?? 0);
            $keputusan = $_POST["keputusan"] ?? "";

            if (
                $idDendaVerifikasi <= 0 ||
                !in_array($keputusan, ["terima", "tolak"], true)
            ) {
                $pesan = "Data verifikasi tidak valid.";
                $tipePesan = "error";
            } else {
                try {
                    mysqli_begin_transaction($conn);

                    $stmtVerifikasi = mysqli_prepare(
                        $conn,
                        "SELECT id_denda, status_denda, metode_pembayaran
                    FROM denda
                    WHERE id_denda = ?
                    LIMIT 1
                    FOR UPDATE"
                    );

                    mysqli_stmt_bind_param(
                        $stmtVerifikasi,
                        "i",
                        $idDendaVerifikasi
                    );

                    mysqli_stmt_execute($stmtVerifikasi);

                    $dataVerifikasi = mysqli_fetch_assoc(
                        mysqli_stmt_get_result($stmtVerifikasi)
                    );

                    if (
                        !$dataVerifikasi ||
                        $dataVerifikasi["status_denda"] !== "menunggu_verifikasi"
                    ) {
                        throw new Exception(
                            "Denda tidak ditemukan atau sudah diproses sebelumnya."
                        );
                    }

                    if (
                        $dataVerifikasi["metode_pembayaran"] === "transfer" &&
                        $keputusan === "terima"
                    ) {
                        // Pembayaran transfer harus mempunyai bukti.
                        $stmtBukti = mysqli_prepare(
                            $conn,
                            "SELECT bukti_pembayaran
                        FROM denda
                        WHERE id_denda = ?"
                        );

                        mysqli_stmt_bind_param(
                            $stmtBukti,
                            "i",
                            $idDendaVerifikasi
                        );

                        mysqli_stmt_execute($stmtBukti);

                        $dataBukti = mysqli_fetch_assoc(
                            mysqli_stmt_get_result($stmtBukti)
                        );

                        if (
                            empty($dataBukti["bukti_pembayaran"]) ||
                            !is_file(
                                dirname(__DIR__) . "/" . $dataBukti["bukti_pembayaran"]
                            )
                        ) {
                            throw new Exception(
                                "Bukti transfer tidak ditemukan. Pembayaran belum dapat diterima."
                            );
                        }
                    }

                    if ($keputusan === "terima") {
                        $statusBaru = "lunas";
                        $pesan = "Pembayaran denda berhasil dikonfirmasi. Status denda sekarang Lunas.";
                    } else {
                        $statusBaru = "belum_dibayar";
                        $pesan = "Pembayaran ditolak. Pelanggan dapat mengajukan pembayaran kembali.";
                    }

                    $stmtUpdateVerifikasi = mysqli_prepare(
                        $conn,
                        "UPDATE denda
                    SET status_denda = ?,
                        diverifikasi_oleh = ?
                    WHERE id_denda = ?
                    AND status_denda = 'menunggu_verifikasi'"
                    );

                    mysqli_stmt_bind_param(
                        $stmtUpdateVerifikasi,
                        "sii",
                        $statusBaru,
                        $idUser,
                        $idDendaVerifikasi
                    );

                    if (!mysqli_stmt_execute($stmtUpdateVerifikasi)) {
                        throw new Exception("Gagal memperbarui status pembayaran.");
                    }

                    if (mysqli_stmt_affected_rows($stmtUpdateVerifikasi) !== 1) {
                        throw new Exception("Status pembayaran gagal diperbarui.");
                    }

                    mysqli_commit($conn);
                } catch (Throwable $error) {
                    mysqli_rollback($conn);
                    $pesan = $error->getMessage();
                    $tipePesan = "error";
                }
            }

            $_SESSION["flash_denda"] = [
                "pesan" => $pesan,
                "tipe" => $tipePesan
            ];

            header("Location: denda.php");
            exit;
        }
        $idDenda = (int) ($_POST["id_denda"] ?? 0);
        $idPengembalian = (int) ($_POST["id_pengembalian"] ?? 0);
        $jenis = $_POST["jenis_denda"] ?? "";
        $keterangan = trim($_POST["keterangan"] ?? "");
        $jumlah = $_POST["jumlah_denda"] ?? "";
        $status = $_POST["status_denda"] ?? "belum_dibayar";

        $jenisValid = ["terlambat", "kerusakan", "lainnya"];
        $statusValid = [
            "belum_dibayar",
            "menunggu_verifikasi",
            "lunas",
            "dibatalkan"
        ];

        if (
            !in_array($aksi, ["tambah", "edit"], true) ||
            $idPengembalian <= 0 ||
            !in_array($jenis, $jenisValid, true) ||
            !in_array($status, $statusValid, true) ||
            !is_numeric($jumlah) ||
            (float) $jumlah <= 0 ||
            $keterangan === ""
        ) {
            $pesan = "Periksa kembali data denda. Semua kolom wajib diisi dengan benar.";
            $tipePesan = "error";
        } else {
            // Pastikan pengembalian tersedia.
            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id_pengembalian
                 FROM pengembalian
                 WHERE id_pengembalian = ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmtCek, "i", $idPengembalian);
            mysqli_stmt_execute($stmtCek);

            $dataPengembalian = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmtCek)
            );

            if (!$dataPengembalian) {
                $pesan = "Data pengembalian tidak ditemukan.";
                $tipePesan = "error";
            } else {
                try {
                    if ($aksi === "tambah") {
                        // Jangan membuat denda keterlambatan manual
                        // jika sistem sudah membuat denda otomatis.
                        if ($jenis === "terlambat") {
                            $stmtCekOtomatis = mysqli_prepare(
                                $conn,
                                "SELECT id_denda
                                 FROM denda
                                 WHERE id_pengembalian = ?
                                   AND jenis_denda = 'terlambat'
                                   AND keterangan LIKE
                                       'Denda keterlambatan otomatis - detail #%'
                                 LIMIT 1"
                            );

                            mysqli_stmt_bind_param(
                                $stmtCekOtomatis,
                                "i",
                                $idPengembalian
                            );

                            mysqli_stmt_execute($stmtCekOtomatis);

                            $dendaOtomatis = mysqli_fetch_assoc(
                                mysqli_stmt_get_result($stmtCekOtomatis)
                            );

                            if ($dendaOtomatis) {
                                throw new Exception(
                                    "Denda keterlambatan sudah dibuat otomatis oleh sistem. " .
                                        "Silakan gunakan data denda tersebut agar tidak terjadi tagihan ganda."
                                );
                            }
                        }

                        $stmt = mysqli_prepare(
                            $conn,
                            "INSERT INTO denda
                            (
                                id_pengembalian,
                                jenis_denda,
                                keterangan,
                                jumlah_denda,
                                status_denda,
                                dibuat_pada
                            )
                            VALUES (?, ?, ?, ?, ?, NOW())"
                        );

                        // i = integer, s = string, d = double
                        mysqli_stmt_bind_param(
                            $stmt,
                            "issds",
                            $idPengembalian,
                            $jenis,
                            $keterangan,
                            $jumlah,
                            $status
                        );

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception("Gagal menambahkan data denda.");
                        }

                        $pesan = "Denda berhasil ditambahkan.";
                    } else {
                        // Pastikan denda yang akan diedit benar-benar ada.
                        $stmtCekEdit = mysqli_prepare(
                            $conn,
                            "SELECT id_denda, id_pengembalian, jenis_denda, keterangan
                                FROM denda
                                WHERE id_denda = ?
                                LIMIT 1"
                        );

                        mysqli_stmt_bind_param(
                            $stmtCekEdit,
                            "i",
                            $idDenda
                        );

                        mysqli_stmt_execute($stmtCekEdit);

                        $dataDendaLama = mysqli_fetch_assoc(
                            mysqli_stmt_get_result($stmtCekEdit)
                        );

                        if (!$dataDendaLama) {
                            throw new Exception("Data denda yang ingin diedit tidak ditemukan.");
                        }

                        // Pertahankan penanda denda otomatis agar sistem
                        // tetap mengenali denda kendaraan tersebut.
                        $keteranganLama = $dataDendaLama["keterangan"];

                        if (
                            preg_match(
                                '/^(Denda keterlambatan otomatis - detail #\d+ -)/',
                                $keteranganLama,
                                $cocok
                            )
                        ) {
                            if ($jenis !== "terlambat") {
                                throw new Exception(
                                    "Jenis denda otomatis tidak boleh diubah menjadi jenis lain."
                                );
                            }

                            $penandaOtomatis = $cocok[1];

                            if (strpos($keterangan, $penandaOtomatis) !== 0) {
                                $keterangan = $penandaOtomatis . " " . $keterangan;
                            }

                            if ((int) $dataDendaLama["id_pengembalian"] !== $idPengembalian) {
                                throw new Exception(
                                    "Denda otomatis tidak boleh dipindahkan ke transaksi pengembalian lain."
                                );
                            }
                        }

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
                            $idPengembalian,
                            $jenis,
                            $keterangan,
                            $jumlah,
                            $status,
                            $idDenda
                        );

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception("Gagal memperbarui data denda.");
                        }

                        $pesan = "Data denda berhasil diperbarui.";
                    }
                } catch (Throwable $error) {
                    $pesan = $error->getMessage();
                    $tipePesan = "error";
                }
            }
        }
    }

    $_SESSION["flash_denda"] = [
        "pesan" => $pesan,
        "tipe" => $tipePesan
    ];

    header("Location: denda.php");
    exit;
}

/* Pesan setelah redirect */
if (isset($_SESSION["flash_denda"])) {
    $pesan = $_SESSION["flash_denda"]["pesan"];
    $tipePesan = $_SESSION["flash_denda"]["tipe"];
    unset($_SESSION["flash_denda"]);
}

/* Filter dan pencarian */
$cari = trim($_GET["cari"] ?? "");
$filterStatus = $_GET["status"] ?? "";
$filterJenis = $_GET["jenis"] ?? "";

$statusValid = ["belum_dibayar", "menunggu_verifikasi", "lunas", "dibatalkan"];
$jenisValid = ["terlambat", "kerusakan", "lainnya"];

if (!in_array($filterStatus, $statusValid, true)) {
    $filterStatus = "";
}

if (!in_array($filterJenis, $jenisValid, true)) {
    $filterJenis = "";
}

/* Query daftar denda */
$sql = "
    SELECT
        d.id_denda,
        d.id_pengembalian,
        d.jenis_denda,
        d.keterangan,
        d.jumlah_denda,
        d.status_denda,
        d.dibuat_pada,
        pg.tanggal_kembali_aktual,
        r.kode_rental,
        u.nama AS nama_pelanggan,
        u.no_hp,
        d.metode_pembayaran,
        d.bukti_pembayaran,
        d.tanggal_pembayaran,
        d.diverifikasi_oleh
    FROM denda d
    INNER JOIN pengembalian pg ON d.id_pengembalian = pg.id_pengembalian
    INNER JOIN rental r ON pg.id_rental = r.id_rental
    INNER JOIN pelanggan p ON r.id_pelanggan = p.id_pelanggan
    INNER JOIN users u ON p.id_user = u.id_user
    WHERE 1=1
";

$types = "";
$params = [];

if ($cari !== "") {
    $sql .= " AND (r.kode_rental LIKE ? OR u.nama LIKE ? OR u.no_hp LIKE ?)";
    $keyword = "%" . $cari . "%";
    $types .= "sss";
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if ($filterStatus !== "") {
    $sql .= " AND d.status_denda = ?";
    $types .= "s";
    $params[] = $filterStatus;
}

if ($filterJenis !== "") {
    $sql .= " AND d.jenis_denda = ?";
    $types .= "s";
    $params[] = $filterJenis;
}

$sql .= " ORDER BY d.dibuat_pada DESC, d.id_denda DESC";

$stmtList = mysqli_prepare($conn, $sql);
bindDynamic($stmtList, $types, $params);
mysqli_stmt_execute($stmtList);
$resultDenda = mysqli_stmt_get_result($stmtList);

/* Statistik */
$queryStat = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status_denda = 'belum_dibayar' THEN jumlah_denda ELSE 0 END), 0) AS belum,
        COALESCE(SUM(CASE WHEN status_denda = 'menunggu_verifikasi' THEN jumlah_denda ELSE 0 END), 0) AS menunggu,
        COALESCE(SUM(CASE WHEN status_denda = 'lunas' THEN jumlah_denda ELSE 0 END), 0) AS lunas
     FROM denda"
);

$stat = mysqli_fetch_assoc($queryStat);

/* Pilihan pengembalian untuk formulir */
$queryPengembalian = mysqli_query(
    $conn,
    "SELECT
        pg.id_pengembalian,
        r.kode_rental,
        u.nama AS nama_pelanggan,
        pg.tanggal_kembali_aktual
     FROM pengembalian pg
     INNER JOIN rental r ON pg.id_rental = r.id_rental
     INNER JOIN pelanggan p ON r.id_pelanggan = p.id_pelanggan
     INNER JOIN users u ON p.id_user = u.id_user
     ORDER BY pg.id_pengembalian DESC"
);

$pilihanPengembalian = [];

while ($row = mysqli_fetch_assoc($queryPengembalian)) {
    $pilihanPengembalian[] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../petugas/css/denda.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet" href="../petugas/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</head>

<body>

    <div class="layout">
        <aside class="sidebar">
            <a class="brand" href="#beranda"><span class="brand-symbol">R</span><span>Rental<span>Ku</span><small>SEWA
                        KENDARAAN TERPERCAYA</small></span></a>
            <div class="role">AREA PETUGAS</div>

            <nav class="nav">

                <a href="index.php">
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

                <a class="active" href="denda.php">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span>Data Denda</span>
                </a>


            </nav>


            <div class="side-bottom">
                <a href="../proses/logout.php"><i class="fa-solid fa-right-from-bracket"></i> Keluar</a>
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
                        <p>Pengelolaan denda rental Pengelolaan denda rental</p>
                    </div>
                </div>

                <div class="topbar-actions">
                    <a href="profil.php" class="topbar-user" style="text-decoration: none; color: inherit; cursor: pointer;">
                        <div class="user-avatar">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <div class="user-details">
                            <strong><?= e($_SESSION["nama"]) ?></strong>
                            <small>Petugas</small>
                        </div>
                    </a>
                </div>
            </header>

            <section class="content">
                <div class="page-intro">
                    <div>
                        <div class="eyebrow">MODUL OPERASIONAL</div>
                        <h1 class="heading">Data Denda</h1>
                        <p class="sub">
                            Denda keterlambatan dibuat otomatis berdasarkan tanggal pengembalian.
                            Denda kerusakan dan biaya lainnya dapat ditambahkan oleh petugas.
                        </p>
                    </div>

                    <button class="btn-primary" type="button" onclick="bukaTambah()">
                        <i class="fa-solid fa-plus"></i> Tambah Denda
                    </button>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-card-icon icon-blue"><i class="fa-solid fa-file-invoice"></i></div>
                            <small>Seluruh data</small>
                        </div>
                        <small>Total Denda</small>
                        <strong><?= (int)$stat["total"] ?> Data</strong>
                    </div>

                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-card-icon icon-orange"><i class="fa-solid fa-clock"></i></div>
                            <small>Belum dibayar</small>
                        </div>
                        <small>Nominal Belum Dibayar</small>
                        <strong class="amount"><?= rupiah($stat["belum"]) ?></strong>
                    </div>

                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-card-icon icon-purple"><i class="fa-solid fa-hourglass-half"></i></div>
                            <small>Perlu diperiksa</small>
                        </div>
                        <small>Menunggu Verifikasi</small>
                        <strong class="amount"><?= rupiah($stat["menunggu"]) ?></strong>
                    </div>

                    <div class="stat-card">
                        <div class="stat-card-top">
                            <div class="stat-card-icon icon-green"><i class="fa-solid fa-circle-check"></i></div>
                            <small>Pembayaran selesai</small>
                        </div>
                        <small>Total Denda Lunas</small>
                        <strong class="amount"><?= rupiah($stat["lunas"]) ?></strong>
                    </div>
                </div>

                <div class="panel">
                    <form method="GET" class="filter-bar">
                        <input
                            type="text"
                            name="cari"
                            placeholder="Cari kode rental, nama pelanggan, atau nomor HP..."
                            value="<?= e($cari) ?>">

                        <select name="status">
                            <option value="">Semua Status</option>
                            <option value="belum_dibayar" <?= $filterStatus === "belum_dibayar" ? "selected" : "" ?>>Belum Dibayar</option>
                            <option value="menunggu_verifikasi" <?= $filterStatus === "menunggu_verifikasi" ? "selected" : "" ?>>Menunggu Verifikasi</option>
                            <option value="lunas" <?= $filterStatus === "lunas" ? "selected" : "" ?>>Lunas</option>
                            <option value="dibatalkan" <?= $filterStatus === "dibatalkan" ? "selected" : "" ?>>Dibatalkan</option>
                        </select>

                        <select name="jenis">
                            <option value="">Semua Jenis</option>
                            <option value="terlambat" <?= $filterJenis === "terlambat" ? "selected" : "" ?>>Keterlambatan</option>
                            <option value="kerusakan" <?= $filterJenis === "kerusakan" ? "selected" : "" ?>>Kerusakan</option>
                            <option value="lainnya" <?= $filterJenis === "lainnya" ? "selected" : "" ?>>Lainnya</option>
                        </select>

                        <button type="submit" class="btn-filter"><i class="fa-solid fa-filter"></i> Filter</button>
                        <a href="denda.php" class="btn-reset">Reset</a>
                    </form>

                    <div class="table-wrap">
                        <table class="denda-table">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Rental / Pelanggan</th>
                                    <th>Jenis Denda</th>
                                    <th>Keterangan</th>
                                    <th>Nominal</th>
                                    <th>Status</th>
                                    <th>Tanggal</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <form method="POST" id="formVerifikasiDenda" style="display:none;">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION["csrf_denda"]) ?>">

                                <input type="hidden" name="aksi" value="verifikasi">
                                <input type="hidden" name="id_denda" id="verifikasi_id_denda">
                                <input type="hidden" name="keputusan" id="verifikasi_keputusan">
                            </form>
                            <tbody>
                                <?php if (mysqli_num_rows($resultDenda) > 0): ?>
                                    <?php $no = 1; ?>
                                    <?php while ($denda = mysqli_fetch_assoc($resultDenda)): ?>
                                        <?php
                                        $jsonDenda = htmlspecialchars(
                                            json_encode($denda, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        );
                                        ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td>
                                                <span class="primary-text"><?= e($denda["kode_rental"]) ?></span>
                                                <span class="secondary-text"><?= e($denda["nama_pelanggan"]) ?></span>
                                            </td>
                                            <td><span class="type-badge"><?= e(labelJenis($denda["jenis_denda"])) ?></span></td>
                                            <td><?= e($denda["keterangan"]) ?></td>
                                            <td><span class="primary-text"><?= rupiah($denda["jumlah_denda"]) ?></span></td>
                                            <td>
                                                <span class="badge-status status-<?= e($denda["status_denda"]) ?>">
                                                    <?= e(labelStatus($denda["status_denda"])) ?>
                                                </span>
                                            </td>
                                            <td><?= $denda["dibuat_pada"] ? date("d/m/Y", strtotime($denda["dibuat_pada"])) : "-" ?></td>
                                            <td>
                                                <div style="display:flex; gap:7px; align-items:center; flex-wrap:wrap;">

                                                    <!-- Tombol lihat bukti -->
                                                    <?php if (!empty($denda["bukti_pembayaran"])): ?>
                                                        <button
                                                            type="button"
                                                            class="btn-edit"
                                                            title="Lihat bukti pembayaran"
                                                            onclick="lihatBukti(
                                                            <?= json_encode("../" . $denda["bukti_pembayaran"]) ?>,
                                                            <?= json_encode($denda["nama_pelanggan"]) ?>
                                                        )">
                                                            <i class="fa-solid fa-eye"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <!-- Tombol konfirmasi -->
                                                    <?php if ($denda["status_denda"] === "menunggu_verifikasi"): ?>

                                                        <button
                                                            type="button"
                                                            class="btn-edit"
                                                            title="Konfirmasi pembayaran"
                                                            onclick="konfirmasiDenda(
                                                            <?= (int)$denda["id_denda"] ?>,
                                                            'terima'
                                                        )">
                                                            <i class="fa-solid fa-check" style="color:green;"></i>
                                                        </button>

                                                        <button
                                                            type="button"
                                                            class="btn-edit"
                                                            title="Tolak pembayaran"
                                                            onclick="konfirmasiDenda(
                                                            <?= (int)$denda["id_denda"] ?>,
                                                            'tolak'
                                                        )">
                                                            <i class="fa-solid fa-xmark" style="color:red;"></i>
                                                        </button>

                                                    <?php endif; ?>

                                                    <!-- Tombol edit -->
                                                    <button
                                                        type="button"
                                                        class="btn-edit"
                                                        onclick="bukaEdit(this)"
                                                        data-denda="<?= $jsonDenda ?>"
                                                        title="Edit denda">
                                                        <i class="fa-solid fa-pen"></i>
                                                    </button>

                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8">
                                            <div class="empty-state">
                                                <i class="fa-regular fa-folder-open"></i>
                                                <strong>Belum ada data denda</strong>
                                                Data denda belum tersedia atau tidak ditemukan.
                                            </div>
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

    <!-- Modal tambah/edit -->
    <div class="modal-overlay" id="modalDenda">
        <div class="modal-box">
            <div class="modal-head">
                <h2 id="judulModal">Tambah Denda</h2>
                <button type="button" class="modal-close" onclick="tutupModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form method="POST" id="formDenda">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_denda"]) ?>">
                <input type="hidden" name="aksi" id="aksi" value="tambah">
                <input type="hidden" name="id_denda" id="id_denda">

                <div class="form-group">
                    <label for="id_pengembalian">Data Pengembalian <span style="color:#e05252">*</span></label>
                    <select name="id_pengembalian" id="id_pengembalian" required>
                        <option value="">Pilih kode rental / pelanggan</option>
                        <?php foreach ($pilihanPengembalian as $pilihan): ?>
                            <option value="<?= (int)$pilihan["id_pengembalian"] ?>">
                                <?= e($pilihan["kode_rental"]) ?> — <?= e($pilihan["nama_pelanggan"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Pilih data pengembalian kendaraan yang berkaitan dengan denda.</span>
                </div>

                <div class="form-group">
                    <label for="jenis_denda">Jenis Denda <span style="color:#e05252">*</span></label>
                    <select name="jenis_denda" id="jenis_denda" required>
                        <option value="">Pilih jenis denda</option>
                        <option value="terlambat">Keterlambatan</option>
                        <option value="kerusakan">Kerusakan</option>
                        <option value="lainnya">Lainnya</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="jumlah_denda">Jumlah Denda (Rp) <span style="color:#e05252">*</span></label>
                    <input type="number" name="jumlah_denda" id="jumlah_denda" min="1" step="1" placeholder="Contoh: 100000" required>
                </div>

                <div class="form-group">
                    <label for="keterangan">Keterangan <span style="color:#e05252">*</span></label>
                    <textarea name="keterangan" id="keterangan" placeholder="Tuliskan alasan atau detail denda..." required></textarea>
                </div>

                <div class="form-group">
                    <label for="status_denda">Status Denda</label>
                    <select name="status_denda" id="status_denda" required>
                        <option value="belum_dibayar">Belum Dibayar</option>
                        <option value="menunggu_verifikasi">Menunggu Verifikasi</option>
                        <option value="lunas">Lunas</option>
                        <option value="dibatalkan">Dibatalkan</option>
                    </select>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="tutupModal()">Batal</button>
                    <button type="submit" class="btn-primary" id="btnSimpan">
                        <i class="fa-solid fa-floppy-disk"></i> Simpan Denda
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const modalDenda = document.getElementById("modalDenda");
        const formDenda = document.getElementById("formDenda");

        function bukaTambah() {
            formDenda.reset();

            document.getElementById("judulModal").textContent = "Tambah Denda";
            document.getElementById("aksi").value = "tambah";
            document.getElementById("id_denda").value = "";
            document.getElementById("status_denda").value = "belum_dibayar";
            document.getElementById("btnSimpan").innerHTML =
                '<i class="fa-solid fa-floppy-disk"></i> Simpan Denda';

            document.getElementById("id_pengembalian").disabled = false;
            modalDenda.classList.add("show");
        }

        function bukaEdit(button) {
            const data = JSON.parse(button.dataset.denda);

            formDenda.reset();

            document.getElementById("judulModal").textContent = "Edit Data Denda";
            document.getElementById("aksi").value = "edit";
            document.getElementById("id_denda").value = data.id_denda;
            document.getElementById("id_pengembalian").value = data.id_pengembalian;
            document.getElementById("jenis_denda").value = data.jenis_denda;
            document.getElementById("jumlah_denda").value = data.jumlah_denda;
            document.getElementById("keterangan").value = data.keterangan;
            document.getElementById("status_denda").value = data.status_denda;

            document.getElementById("id_pengembalian").disabled = false;
            document.getElementById("btnSimpan").innerHTML =
                '<i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan';

            modalDenda.classList.add("show");
        }

        function tutupModal() {
            modalDenda.classList.remove("show");
        }

        modalDenda.addEventListener("click", function(event) {
            if (event.target === modalDenda) {
                tutupModal();
            }
        });

        formDenda.addEventListener("submit", function(event) {
            event.preventDefault();

            Swal.fire({
                title: "Simpan data denda?",
                text: "Pastikan nominal, jenis, dan keterangan denda sudah benar.",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Ya, Simpan",
                cancelButtonText: "Periksa Lagi",
                confirmButtonColor: "#087ac4"
            }).then((result) => {
                if (result.isConfirmed) {
                    formDenda.submit();
                }
            });
        });

        <?php if ($pesan !== ""): ?>
            Swal.fire({
                icon: <?= json_encode($tipePesan) ?>,
                title: <?= json_encode($tipePesan === "success" ? "Berhasil" : "Gagal") ?>,
                text: <?= json_encode($pesan) ?>,
                confirmButtonColor: "#087ac4"
            });
        <?php endif; ?>

        function lihatBukti(url, namaPelanggan) {
            const ekstensi = url.split(".").pop().toLowerCase();

            let isiBukti = "";

            if (ekstensi === "pdf") {
                isiBukti = `
            <iframe
                src="${url}"
                style="width:100%; height:500px; border:0;"
            ></iframe>
        `;
            } else {
                isiBukti = `
            <img
                src="${url}"
                alt="Bukti pembayaran"
                style="max-width:100%; max-height:500px; object-fit:contain;"
            >
        `;
            }

            Swal.fire({
                title: "Bukti Pembayaran",
                text: "Pelanggan: " + namaPelanggan,
                html: isiBukti,
                width: 650,
                showCloseButton: true,
                showConfirmButton: false
            });
        }

        function konfirmasiDenda(idDenda, keputusan) {
            const menerima = keputusan === "terima";

            Swal.fire({
                title: menerima ?
                    "Terima pembayaran denda?" : "Tolak pembayaran denda?",

                text: menerima ?
                    "Pastikan bukti pembayaran sudah diperiksa dan uang benar-benar diterima." : "Pelanggan harus melakukan pembayaran kembali.",

                icon: menerima ? "question" : "warning",

                showCancelButton: true,

                confirmButtonText: menerima ?
                    "Ya, Terima Pembayaran" : "Ya, Tolak Pembayaran",

                cancelButtonText: "Batal",

                confirmButtonColor: menerima ? "#16a34a" : "#dc2626"

            }).then((result) => {
                if (result.isConfirmed) {
                    document.getElementById("verifikasi_id_denda").value = idDenda;
                    document.getElementById("verifikasi_keputusan").value = keputusan;
                    document.getElementById("formVerifikasiDenda").submit();
                }
            });
        }
    </script>

</body>

</html>