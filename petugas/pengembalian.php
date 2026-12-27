<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "petugas") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Pengembalian";
$idUser = (int) $_SESSION["id_user"];

function e($value)
{
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka)
{
    return "Rp " . number_format((float) $angka, 0, ",", ".");
}

function tanggal($value)
{
    if (!$value || $value === "0000-00-00") {
        return "-";
    }

    return date("d M Y", strtotime($value));
}

function labelStatusKembali($status)
{
    $labels = [
        "belum_dikembalikan" => "Belum Dikembalikan",
        "menunggu_pemeriksaan" => "Menunggu Pemeriksaan",
        "selesai" => "Selesai"
    ];

    return $labels[$status] ?? ucfirst($status);
}

function labelKondisi($kondisi)
{
    $labels = [
        "baik" => "Baik",
        "rusak_ringan" => "Rusak Ringan",
        "rusak_berat" => "Rusak Berat"
    ];

    return $labels[$kondisi] ?? "-";
}

// Ambil data petugas
$stmtPetugas = mysqli_prepare(
    $conn,
    "SELECT id_petugas FROM petugas WHERE id_user = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmtPetugas, "i", $idUser);
mysqli_stmt_execute($stmtPetugas);
$resultPetugas = mysqli_stmt_get_result($stmtPetugas);
$dataPetugas = mysqli_fetch_assoc($resultPetugas);

if (!$dataPetugas) {
    die("Data petugas tidak ditemukan.");
}

$idPetugas = (int) $dataPetugas["id_petugas"];

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];

// Tarif denda keterlambatan per kendaraan per hari
define("TARIF_DENDA_TERLAMBAT", 100000);

/**
 * Membuat atau memperbarui denda keterlambatan otomatis.
 * Satu denda dibuat untuk setiap baris detail_rental.
 */
function prosesDendaTerlambat(
    $conn,
    $idPengembalian,
    $idRental,
    $tanggalRencana,
    $tanggalAktual
) {
    $tanggalRencanaObj = new DateTime($tanggalRencana);
    $tanggalAktualObj = new DateTime($tanggalAktual);

    $hariTerlambat = 0;

    if ($tanggalAktualObj > $tanggalRencanaObj) {
        $hariTerlambat = (int) $tanggalRencanaObj
            ->diff($tanggalAktualObj)->days;
    }

    // Ambil setiap kendaraan dalam transaksi rental
    $stmtDetail = mysqli_prepare(
        $conn,
        "SELECT
            dr.id_detail,
            dr.id_kendaraan,
            k.nama_kendaraan,
            k.merek,
            k.nomor_polisi
         FROM detail_rental dr
         INNER JOIN kendaraan k
            ON dr.id_kendaraan = k.id_kendaraan
         WHERE dr.id_rental = ?
         ORDER BY dr.id_detail ASC"
    );

    mysqli_stmt_bind_param($stmtDetail, "i", $idRental);
    mysqli_stmt_execute($stmtDetail);

    $resultDetail = mysqli_stmt_get_result($stmtDetail);

    $jumlahDendaDibuat = 0;
    $totalDenda = 0;

    while ($kendaraan = mysqli_fetch_assoc($resultDetail)) {
        $idDetail = (int) $kendaraan["id_detail"];

        // Penanda unik untuk setiap detail kendaraan.
        // Penanda ini mencegah denda kendaraan yang sama dibuat dua kali.
        $penanda = "Denda keterlambatan otomatis - detail #" . $idDetail . " -";

        $namaKendaraan = trim(
            ($kendaraan["merek"] ?? "") . " " .
                ($kendaraan["nama_kendaraan"] ?? "")
        );

        $nomorPolisi = $kendaraan["nomor_polisi"] ?? "-";

        $keterangan = $penanda . " " .
            $namaKendaraan .
            " (" . $nomorPolisi . ") terlambat " .
            $hariTerlambat . " hari.";

        $jumlahDenda = $hariTerlambat * TARIF_DENDA_TERLAMBAT;

        // Cari denda otomatis untuk kendaraan/detail ini.
        $pola = $penanda . "%";

        $stmtCekDenda = mysqli_prepare(
            $conn,
            "SELECT id_denda, jumlah_denda, status_denda
             FROM denda
             WHERE id_pengembalian = ?
               AND jenis_denda = 'terlambat'
               AND keterangan LIKE ?
             ORDER BY id_denda ASC
             LIMIT 1
             FOR UPDATE"
        );

        mysqli_stmt_bind_param(
            $stmtCekDenda,
            "is",
            $idPengembalian,
            $pola
        );

        mysqli_stmt_execute($stmtCekDenda);

        $dataDenda = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmtCekDenda)
        );

        // Jika tidak terlambat, hapus denda otomatis yang belum dibayar.
        if ($hariTerlambat <= 0) {
            if ($dataDenda) {
                if ($dataDenda["status_denda"] !== "belum_dibayar") {
                    throw new Exception(
                        "Tanggal pengembalian tidak dapat diubah karena denda kendaraan " .
                            $namaKendaraan .
                            " sudah masuk proses pembayaran. Periksa denda terlebih dahulu."
                    );
                }

                $idDenda = (int) $dataDenda["id_denda"];

                $stmtHapus = mysqli_prepare(
                    $conn,
                    "DELETE FROM denda
                     WHERE id_denda = ?
                       AND status_denda = 'belum_dibayar'"
                );

                mysqli_stmt_bind_param($stmtHapus, "i", $idDenda);

                if (!mysqli_stmt_execute($stmtHapus)) {
                    throw new Exception("Gagal memperbarui denda keterlambatan.");
                }
            }

            continue;
        }

        // Jika belum ada, buat denda baru.
        if (!$dataDenda) {
            $stmtTambah = mysqli_prepare(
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
                VALUES (?, 'terlambat', ?, ?, 'belum_dibayar', NOW())"
            );

            mysqli_stmt_bind_param(
                $stmtTambah,
                "isd",
                $idPengembalian,
                $keterangan,
                $jumlahDenda
            );

            if (!mysqli_stmt_execute($stmtTambah)) {
                throw new Exception("Gagal membuat denda keterlambatan otomatis.");
            }

            $jumlahDendaDibuat++;
            $totalDenda += $jumlahDenda;
        } else {
            // Jika denda masih belum dibayar, sesuaikan dengan tanggal terbaru.
            if ($dataDenda["status_denda"] === "belum_dibayar") {
                $idDenda = (int) $dataDenda["id_denda"];

                $stmtUpdateDenda = mysqli_prepare(
                    $conn,
                    "UPDATE denda
                     SET keterangan = ?,
                         jumlah_denda = ?
                     WHERE id_denda = ?
                       AND status_denda = 'belum_dibayar'"
                );

                mysqli_stmt_bind_param(
                    $stmtUpdateDenda,
                    "sdi",
                    $keterangan,
                    $jumlahDenda,
                    $idDenda
                );

                if (!mysqli_stmt_execute($stmtUpdateDenda)) {
                    throw new Exception("Gagal memperbarui nominal denda otomatis.");
                }

                $totalDenda += $jumlahDenda;
            } else {
                // Denda yang sudah masuk proses pembayaran tidak boleh
                // berubah diam-diam akibat perubahan tanggal.
                if ((float) $dataDenda["jumlah_denda"] !== (float) $jumlahDenda) {
                    throw new Exception(
                        "Denda untuk kendaraan " . $namaKendaraan .
                            " sudah masuk proses pembayaran. Nominal tidak dapat diubah otomatis."
                    );
                }

                $totalDenda += $jumlahDenda;
            }
        }
    }

    return [
        "hari" => $hariTerlambat,
        "jumlah" => $jumlahDendaDibuat,
        "total" => $totalDenda
    ];
}

// Proses penyimpanan pengembalian
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["aksi_pengembalian"])) {
    $token = $_POST["csrf_token"] ?? "";
    $idRental = (int) ($_POST["id_rental"] ?? 0);
    $tanggalAktual = trim($_POST["tanggal_kembali_aktual"] ?? "");
    $kondisi = $_POST["kondisi_kendaraan"] ?? "";
    $catatan = trim($_POST["catatan"] ?? "");
    $statusKembali = $_POST["status_pengembalian"] ?? "";

    $kondisiValid = ["baik", "rusak_ringan", "rusak_berat"];
    $statusValid = ["menunggu_pemeriksaan", "selesai"];

    $tanggalValid = DateTime::createFromFormat("!Y-m-d", $tanggalAktual);
    $tanggalBenar = $tanggalValid &&
        $tanggalValid->format("Y-m-d") === $tanggalAktual;

    if (!hash_equals($csrfToken, $token)) {
        $_SESSION["pesan_pengembalian"] = [
            "tipe" => "error",
            "judul" => "Permintaan tidak valid",
            "isi" => "Silakan muat ulang halaman dan coba kembali."
        ];
    } elseif (
        $idRental <= 0 ||
        !$tanggalBenar ||
        $tanggalAktual > date("Y-m-d") ||
        !in_array($kondisi, $kondisiValid, true) ||
        !in_array($statusKembali, $statusValid, true)
    ) {
        $_SESSION["pesan_pengembalian"] = [
            "tipe" => "warning",
            "judul" => "Data belum valid",
            "isi" => "Periksa kembali tanggal, kondisi kendaraan, dan status pengembalian."
        ];
    } else {
        mysqli_begin_transaction($conn);

        try {
            // Pastikan rental tersedia untuk diproses.
            $stmtCekRental = mysqli_prepare(
                $conn,
                "SELECT id_rental, tanggal_selesai, status_rental
                 FROM rental
                 WHERE id_rental = ?
                   AND status_rental IN ('berjalan', 'selesai')
                 LIMIT 1
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmtCekRental, "i", $idRental);
            mysqli_stmt_execute($stmtCekRental);

            $dataRental = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmtCekRental)
            );

            if (!$dataRental) {
                throw new Exception(
                    "Rental tidak ditemukan atau belum berstatus berjalan."
                );
            }

            $tanggalRencana = $dataRental["tanggal_selesai"];

            // Cari pengembalian yang sudah pernah dibuat.
            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id_pengembalian
                 FROM pengembalian
                 WHERE id_rental = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmtCek, "i", $idRental);
            mysqli_stmt_execute($stmtCek);

            $dataPengembalian = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmtCek)
            );

            if ($dataPengembalian) {
                $idPengembalian = (int) $dataPengembalian["id_pengembalian"];

                $stmtSimpan = mysqli_prepare(
                    $conn,
                    "UPDATE pengembalian
                     SET id_petugas = ?,
                         tanggal_kembali_rencana = ?,
                         tanggal_kembali_aktual = ?,
                         kondisi_kendaraan = ?,
                         catatan = ?,
                         status_pengembalian = ?
                     WHERE id_pengembalian = ?"
                );

                mysqli_stmt_bind_param(
                    $stmtSimpan,
                    "isssssi",
                    $idPetugas,
                    $tanggalRencana,
                    $tanggalAktual,
                    $kondisi,
                    $catatan,
                    $statusKembali,
                    $idPengembalian
                );
            } else {
                $stmtSimpan = mysqli_prepare(
                    $conn,
                    "INSERT INTO pengembalian
                    (
                        id_rental,
                        id_petugas,
                        tanggal_kembali_rencana,
                        tanggal_kembali_aktual,
                        kondisi_kendaraan,
                        catatan,
                        status_pengembalian
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmtSimpan,
                    "iisssss",
                    $idRental,
                    $idPetugas,
                    $tanggalRencana,
                    $tanggalAktual,
                    $kondisi,
                    $catatan,
                    $statusKembali
                );
            }

            if (!mysqli_stmt_execute($stmtSimpan)) {
                throw new Exception("Gagal menyimpan data pengembalian.");
            }

            // Jika baru insert, ambil ID pengembalian yang baru dibuat.
            if (!$dataPengembalian) {
                $idPengembalian = (int) mysqli_insert_id($conn);
            }

            if ($idPengembalian <= 0) {
                throw new Exception("ID pengembalian tidak berhasil diperoleh.");
            }

            // Buat atau perbarui denda keterlambatan otomatis.
            // Tetap dilakukan meskipun status masih menunggu pemeriksaan.
            $hasilDenda = prosesDendaTerlambat(
                $conn,
                $idPengembalian,
                $idRental,
                $tanggalRencana,
                $tanggalAktual
            );

            // Rental baru dinyatakan selesai setelah pemeriksaan tuntas.
            if ($statusKembali === "selesai") {
                $stmtRental = mysqli_prepare(
                    $conn,
                    "UPDATE rental
                     SET status_rental = 'selesai'
                     WHERE id_rental = ?
                       AND status_rental = 'berjalan'"
                );

                mysqli_stmt_bind_param($stmtRental, "i", $idRental);

                if (!mysqli_stmt_execute($stmtRental)) {
                    throw new Exception("Gagal memperbarui status rental.");
                }
            }

            mysqli_commit($conn);

            $isiPesan = "Data pengembalian berhasil disimpan.";

            if ($hasilDenda["hari"] > 0) {
                $isiPesan .= " Terlambat " .
                    $hasilDenda["hari"] .
                    " hari. Total denda keterlambatan untuk seluruh kendaraan: " .
                    rupiah($hasilDenda["total"]) . ".";
            } else {
                $isiPesan .= " Tidak ada denda keterlambatan.";
            }

            $_SESSION["pesan_pengembalian"] = [
                "tipe" => "success",
                "judul" => "Pengembalian berhasil disimpan!",
                "isi" => $isiPesan
            ];
        } catch (Throwable $error) {
            mysqli_rollback($conn);

            $_SESSION["pesan_pengembalian"] = [
                "tipe" => "error",
                "judul" => "Gagal menyimpan pengembalian",
                "isi" => $error->getMessage()
            ];
        }
    }

    header("Location: pengembalian.php");
    exit;
}

// Notifikasi
$pesan = $_SESSION["pesan_pengembalian"] ?? null;
unset($_SESSION["pesan_pengembalian"]);

// Pencarian
$keyword = trim($_GET["cari"] ?? "");

$statusValid = [
    "belum_dikembalikan",
    "menunggu_pemeriksaan",
    "selesai"
];

$filterStatus = $_GET["status"] ?? "";

if (!in_array($filterStatus, $statusValid, true)) {
    $filterStatus = "";
}

// Statistik
$statistik = [
    "total" => 0,
    "belum" => 0,
    "menunggu" => 0,
    "selesai" => 0
];


$queryStat = mysqli_query(
    $conn,
    "SELECT
        COUNT(r.id_rental) AS total,
        SUM(
            pg.id_pengembalian IS NULL
            OR pg.status_pengembalian = 'belum_dikembalikan'
        ) AS belum,
        SUM(pg.status_pengembalian = 'menunggu_pemeriksaan') AS menunggu,
        SUM(pg.status_pengembalian = 'selesai') AS selesai
     FROM rental r
     LEFT JOIN pengembalian pg ON r.id_rental = pg.id_rental
     WHERE r.status_rental IN ('berjalan', 'selesai')"
);

if ($queryStat) {
    $statRow = mysqli_fetch_assoc($queryStat);

    foreach ($statistik as $key => $value) {
        $statistik[$key] = (int) ($statRow[$key] ?? 0);
    }
}


// Rental yang sedang berjalan atau sudah selesai.
// Subquery jumlah kendaraan menghindari baris rental menjadi duplikat.
$sql = "
    SELECT
        r.id_rental,
        r.kode_rental,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.total_harga,
        r.status_rental,
        u.nama,
        u.no_hp,
        COALESCE(d.jumlah_kendaraan, 0) AS jumlah_kendaraan,
        pg.id_pengembalian,
        pg.tanggal_kembali_rencana,
        pg.tanggal_kembali_aktual,
        pg.kondisi_kendaraan,
        pg.catatan,
        pg.status_pengembalian
    FROM rental r
    INNER JOIN pelanggan p ON r.id_pelanggan = p.id_pelanggan
    INNER JOIN users u ON p.id_user = u.id_user
    LEFT JOIN (
        SELECT id_rental, COUNT(*) AS jumlah_kendaraan
        FROM detail_rental
        GROUP BY id_rental
    ) d ON r.id_rental = d.id_rental
    LEFT JOIN pengembalian pg ON r.id_rental = pg.id_rental
    WHERE r.status_rental IN ('berjalan', 'selesai')
";

$params = [];
$types = "";

if ($keyword !== "") {
    $sql .= " AND (r.kode_rental LIKE ? OR u.nama LIKE ? OR u.no_hp LIKE ?)";

    $cariLike = "%" . $keyword . "%";
    $params[] = $cariLike;
    $params[] = $cariLike;
    $params[] = $cariLike;

    $types .= "sss";
}

if ($filterStatus !== "") {
    if ($filterStatus === "belum_dikembalikan") {
        $sql .= " AND (pg.id_pengembalian IS NULL OR pg.status_pengembalian = ?)";
        $params[] = $filterStatus;
    } else {
        $sql .= " AND pg.status_pengembalian = ?";
        $params[] = $filterStatus;
    }

    $types .= "s";
}

$sql .= " ORDER BY r.tanggal_selesai ASC, r.id_rental DESC";

$stmtList = mysqli_prepare($conn, $sql);

if (!empty($params)) {
    $bindParams = [$types];

    foreach ($params as $key => $value) {
        $bindParams[] = &$params[$key];
    }

    call_user_func_array(
        "mysqli_stmt_bind_param",
        array_merge([$stmtList], $bindParams)
    );
}

mysqli_stmt_execute($stmtList);
$resultPengembalian = mysqli_stmt_get_result($stmtList);

// Statistik keterlambatan untuk rental yang belum selesai dikembalikan
$hariIni = date("Y-m-d");

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../petugas/css/pengembalian.css">
    <link rel="stylesheet" href="../petugas/css/dashboard.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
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

                <a class="active" href="pengembalian.php">
                    <i class="fa-solid fa-arrow-rotate-left"></i>
                    <span>Pengembalian</span>
                </a>

                <a href="denda.php">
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
                        <i class="fa-solid fa-car-side"></i>
                    </div>
                    <div>
                        <h2>Pengembalian</h2>
                        <p>Kelola pemeriksaan kendaraan rental</p>
                    </div>
                </div>

                <div class="topbar-actions">

                    <a href="profil.php" class="topbar-user" style="text-decoration:none;color:inherit;">
                        <div class="user-avatar">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <div class="user-details">
                            <strong><?= e($_SESSION["nama"] ?? "Petugas") ?></strong>
                            <small>Petugas</small>
                        </div>
                    </a>
                </div>
            </header>

            <section class="content">

                <div class="eyebrow">MODUL OPERASIONAL</div>
                <h1 class="heading">Manajemen Pengembalian</h1>
                <p class="sub">Catat kendaraan yang dikembalikan dan lakukan pemeriksaan kondisinya.</p>

                <!-- Statistik -->
                <div class="return-stats">

                    <div class="return-stat">
                        <div class="return-stat-icon" style="background:#eaf4ff;color:#1677c8;">
                            <i class="fa-solid fa-clipboard-list"></i>
                        </div>
                        <div>
                            <small>Total Pengembalian</small>
                            <strong><?= number_format($statistik["total"]) ?></strong>
                        </div>
                    </div>

                    <div class="return-stat">
                        <div class="return-stat-icon" style="background:#fff4dc;color:#ad7100;">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <div>
                            <small>Belum Dikembalikan</small>
                            <strong><?= number_format($statistik["belum"]) ?></strong>
                        </div>
                    </div>

                    <div class="return-stat">
                        <div class="return-stat-icon" style="background:#e5f2ff;color:#176bb1;">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </div>
                        <div>
                            <small>Menunggu Pemeriksaan</small>
                            <strong><?= number_format($statistik["menunggu"]) ?></strong>
                        </div>
                    </div>

                    <div class="return-stat">
                        <div class="return-stat-icon" style="background:#e2f7eb;color:#18834a;">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div>
                            <small>Selesai</small>
                            <strong><?= number_format($statistik["selesai"]) ?></strong>
                        </div>
                    </div>

                </div>

                <!-- Daftar pengembalian -->
                <div class="panel">

                    <div class="recent-heading">
                        <div>
                            <h2>Daftar Pengembalian Kendaraan</h2>
                            <p>Rental yang sedang berjalan dan sudah selesai</p>
                        </div>
                    </div>

                    <div class="return-toolbar">

                        <form method="GET" class="return-filter">

                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode rental, nama, atau nomor HP..."
                                value="<?= e($keyword) ?>">

                            <select name="status">
                                <option value="">Semua Status</option>
                                <?php foreach ($statusValid as $status): ?>
                                    <option value="<?= e($status) ?>" <?= $filterStatus === $status ? "selected" : "" ?>>
                                        <?= e(labelStatusKembali($status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="btn-filter">
                                <i class="fa-solid fa-magnifying-glass"></i> Cari
                            </button>

                            <a href="pengembalian.php" class="btn-reset">Reset</a>

                        </form>

                    </div>

                    <div class="return-table-wrap">

                        <table class="return-table">

                            <thead>
                                <tr>
                                    <th>KODE RENTAL</th>
                                    <th>PELANGGAN</th>
                                    <th>KENDARAAN</th>
                                    <th>RENCANA KEMBALI</th>
                                    <th>TANGGAL AKTUAL</th>
                                    <th>KONDISI</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (mysqli_num_rows($resultPengembalian) > 0): ?>

                                    <?php while ($row = mysqli_fetch_assoc($resultPengembalian)): ?>

                                        <?php
                                        $status = $row["status_pengembalian"] ?? "belum_dikembalikan";
                                        $tanggalRencana = $row["tanggal_kembali_rencana"] ?: $row["tanggal_selesai"];
                                        $tanggalAktual = $row["tanggal_kembali_aktual"] ?? "";

                                        $terlambat = 0;

                                        if ($tanggalAktual) {
                                            $selisih = (strtotime($tanggalAktual) - strtotime($tanggalRencana)) / 86400;
                                            $terlambat = max(0, (int) floor($selisih));
                                        } elseif ($status !== "selesai" && $hariIni > $tanggalRencana) {
                                            $selisih = (strtotime($hariIni) - strtotime($tanggalRencana)) / 86400;
                                            $terlambat = max(0, (int) floor($selisih));
                                        }

                                        $dataModal = [
                                            "id" => (int) $row["id_rental"],
                                            "kode" => $row["kode_rental"],
                                            "nama" => $row["nama"],
                                            "rencana" => $tanggalRencana,
                                            "aktual" => $tanggalAktual,
                                            "kondisi" => $row["kondisi_kendaraan"] ?? "baik",
                                            "catatan" => $row["catatan"] ?? "",
                                            "status" => $status
                                        ];
                                        ?>

                                        <tr>

                                            <td>
                                                <span class="return-code"><?= e($row["kode_rental"]) ?></span>
                                                <small><?= e(tanggal($row["tanggal_mulai"])) ?> - <?= e(tanggal($row["tanggal_selesai"])) ?></small>
                                            </td>

                                            <td>
                                                <div class="return-customer">
                                                    <strong><?= e($row["nama"]) ?></strong>
                                                    <small><?= e($row["no_hp"]) ?></small>
                                                </div>
                                            </td>

                                            <td><?= (int) $row["jumlah_kendaraan"] ?> kendaraan</td>

                                            <td>
                                                <?= e(tanggal($tanggalRencana)) ?>

                                                <?php if ($terlambat > 0): ?>
                                                    <br>
                                                    <span class="late-label">
                                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                                        Terlambat <?= $terlambat ?> hari
                                                    </span>
                                                <?php endif; ?>
                                            </td>

                                            <td><?= e(tanggal($tanggalAktual)) ?></td>

                                            <td><?= e(labelKondisi($row["kondisi_kendaraan"])) ?></td>

                                            <td>
                                                <span class="return-status return-<?= $status === "selesai" ? "selesai" : ($status === "menunggu_pemeriksaan" ? "menunggu" : "belum") ?>">
                                                    <?= e(labelStatusKembali($status)) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <button
                                                    type="button"
                                                    class="btn-return"
                                                    onclick="bukaFormPengembalian(this)"
                                                    data-detail="<?= e(json_encode($dataModal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                    <?= $row["id_pengembalian"] ? "Ubah Data" : "Proses" ?>
                                                </button>
                                            </td>

                                        </tr>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="8">
                                            <div class="empty-return">
                                                <i class="fa-solid fa-car-side"></i>
                                                <strong>Data pengembalian belum tersedia</strong>
                                                <span>Belum ada rental berjalan atau data yang sesuai pencarian.</span>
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

    <!-- Modal Form Pengembalian -->
    <div class="return-modal" id="returnModal" onclick="tutupJikaLuar(event)">

        <div class="return-modal-box">

            <div class="return-modal-heading">
                <h2><i class="fa-solid fa-clipboard-check"></i> Form Pengembalian</h2>

                <button type="button" class="return-close" onclick="tutupModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="return-info">
                <strong id="infoKode"></strong>
                <span id="infoPelanggan"></span>
                <br>
                <span id="infoRencana"></span>
            </div>

            <form method="POST" id="formPengembalian">

                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="aksi_pengembalian" value="simpan">
                <input type="hidden" name="id_rental" id="idRental">

                <div class="return-form-group">
                    <label for="tanggalAktual">Tanggal Kembali Aktual</label>
                    <input
                        type="date"
                        name="tanggal_kembali_aktual"
                        id="tanggalAktual"
                        max="<?= date("Y-m-d") ?>"
                        required>
                </div>

                <div class="return-form-group">
                    <label for="kondisiKendaraan">Kondisi Kendaraan</label>
                    <select name="kondisi_kendaraan" id="kondisiKendaraan" required>
                        <option value="baik">Baik</option>
                        <option value="rusak_ringan">Rusak Ringan</option>
                        <option value="rusak_berat">Rusak Berat</option>
                    </select>
                </div>

                <div class="return-form-group">
                    <label for="statusPengembalian">Status Pengembalian</label>
                    <select name="status_pengembalian" id="statusPengembalian" required>
                        <option value="menunggu_pemeriksaan">Menunggu Pemeriksaan</option>
                        <option value="selesai">Selesai</option>
                    </select>
                    <small style="display:block;color:#8992a2;margin-top:6px;font-size:10px;">
                        Pilih Selesai setelah pemeriksaan kendaraan sudah tuntas.
                    </small>
                </div>

                <div class="return-form-group">
                    <label for="catatanPengembalian">Catatan Pemeriksaan</label>
                    <textarea
                        name="catatan"
                        id="catatanPengembalian"
                        placeholder="Tuliskan kondisi kendaraan, kelengkapan, atau catatan lainnya..."></textarea>
                </div>

                <div class="return-form-actions">
                    <button type="button" class="btn-modal-cancel" onclick="tutupModal()">
                        Batal
                    </button>

                    <button type="submit" class="btn-modal-save">
                        <i class="fa-solid fa-floppy-disk"></i> Simpan Pengembalian
                    </button>
                </div>

            </form>

        </div>

    </div>

    <script>
        function escapeHTML(value) {
            return String(value ?? "").replace(/[&<>"']/g, function(char) {
                return {
                    "&": "&amp;",
                    "<": "&lt;",
                    ">": "&gt;",
                    '"': "&quot;",
                    "'": "&#039;"
                } [char];
            });
        }

        function bukaFormPengembalian(button) {
            let data;

            try {
                data = JSON.parse(button.dataset.detail);
            } catch (error) {
                Swal.fire("Gagal", "Data pengembalian tidak dapat dibaca.", "error");
                return;
            }

            document.getElementById("idRental").value = data.id;
            document.getElementById("infoKode").textContent = data.kode;
            document.getElementById("infoPelanggan").textContent = "Pelanggan: " + data.nama;
            document.getElementById("infoRencana").textContent = "Rencana kembali: " + data.rencana;

            document.getElementById("tanggalAktual").value =
                data.aktual || "<?= date("Y-m-d") ?>";

            document.getElementById("kondisiKendaraan").value =
                data.kondisi || "baik";

            document.getElementById("statusPengembalian").value =
                data.status === "selesai" ? "selesai" : "menunggu_pemeriksaan";

            document.getElementById("catatanPengembalian").value =
                data.catatan || "";

            document.getElementById("returnModal").classList.add("show");
        }

        function tutupModal() {
            document.getElementById("returnModal").classList.remove("show");
        }

        function tutupJikaLuar(event) {
            if (event.target.id === "returnModal") {
                tutupModal();
            }
        }

        document.getElementById("formPengembalian").addEventListener("submit", function(event) {
            event.preventDefault();

            const status = document.getElementById("statusPengembalian").value;

            Swal.fire({
                title: "Simpan pengembalian?",
                text: status === "selesai" ?
                    "Pengembalian akan ditandai selesai dan status rental menjadi selesai." : "Data pengembalian akan disimpan untuk pemeriksaan lebih lanjut.",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Ya, simpan",
                cancelButtonText: "Periksa lagi",
                confirmButtonColor: "#1677c8"
            }).then(function(result) {
                if (result.isConfirmed) {
                    this.submit();
                }
            }.bind(this));
        });
    </script>

    <?php if ($pesan): ?>
        <script>
            Swal.fire({
                icon: <?= json_encode($pesan["tipe"]) ?>,
                title: <?= json_encode($pesan["judul"]) ?>,
                text: <?= json_encode($pesan["isi"]) ?>,
                confirmButtonColor: "#1677c8"
            });
        </script>
    <?php endif; ?>

</body>

</html>