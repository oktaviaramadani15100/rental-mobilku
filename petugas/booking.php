<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "petugas") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Booking";
$idUser = (int) $_SESSION["id_user"];

// Token keamanan form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];

function e($value)
{
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Ambil data petugas yang sedang login
$stmtPetugas = mysqli_prepare(
    $conn,
    "SELECT id_petugas, kode_petugas, jabatan
     FROM petugas
     WHERE id_user = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmtPetugas, "i", $idUser);
mysqli_stmt_execute($stmtPetugas);
$resultPetugas = mysqli_stmt_get_result($stmtPetugas);
$dataPetugas = mysqli_fetch_assoc($resultPetugas);
mysqli_stmt_close($stmtPetugas);

if (!$dataPetugas) {
    die("Data petugas tidak ditemukan.");
}

$idPetugas = (int) $dataPetugas["id_petugas"];

// ==========================================
// PROSES AKSI BOOKING DAN SERAH TERIMA
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["aksi_booking"])) {

    $token = $_POST["csrf_token"] ?? "";
    $idRentalPost = (int) ($_POST["id_rental"] ?? 0);
    $aksi = $_POST["aksi_booking"];

    if (!hash_equals($csrfToken, $token)) {

        $_SESSION["pesan_booking"] = [
            "tipe" => "error",
            "judul" => "Permintaan tidak valid",
            "isi" => "Silakan muat ulang halaman dan coba kembali."
        ];
    } elseif (
        $idRentalPost <= 0 ||
        !in_array($aksi, ["konfirmasi", "batalkan", "serahkan"], true)
    ) {

        $_SESSION["pesan_booking"] = [
            "tipe" => "error",
            "judul" => "Data tidak valid",
            "isi" => "Aksi booking tidak dapat diproses."
        ];
    } else {

        // ------------------------------------------
        // AKSI SERAH TERIMA KENDARAAN
        // ------------------------------------------
        if ($aksi === "serahkan") {

            try {
                mysqli_begin_transaction($conn);

                // Kunci data rental agar tidak diproses bersamaan
                $stmtRental = mysqli_prepare(
                    $conn,
                    "SELECT id_rental, total_harga, status_rental
                     FROM rental
                     WHERE id_rental = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmtRental, "i", $idRentalPost);
                mysqli_stmt_execute($stmtRental);

                $resultRental = mysqli_stmt_get_result($stmtRental);
                $dataRental = mysqli_fetch_assoc($resultRental);
                mysqli_stmt_close($stmtRental);

                if (!$dataRental) {
                    throw new Exception("Data booking tidak ditemukan.");
                }

                if ($dataRental["status_rental"] !== "dikonfirmasi") {
                    throw new Exception(
                        "Serah terima hanya bisa dilakukan pada booking yang sudah dikonfirmasi."
                    );
                }

                // Hitung total pembayaran yang sudah berhasil diverifikasi
                $stmtBayar = mysqli_prepare(
                    $conn,
                    "SELECT COALESCE(SUM(jumlah_bayar), 0) AS total_terbayar
                     FROM pembayaran
                     WHERE id_rental = ?
                     AND status_pembayaran = 'berhasil'"
                );

                mysqli_stmt_bind_param($stmtBayar, "i", $idRentalPost);
                mysqli_stmt_execute($stmtBayar);

                $resultBayar = mysqli_stmt_get_result($stmtBayar);
                $dataBayar = mysqli_fetch_assoc($resultBayar);
                mysqli_stmt_close($stmtBayar);

                $totalHarga = (float) $dataRental["total_harga"];
                $totalTerbayar = (float) ($dataBayar["total_terbayar"] ?? 0);

                if ($totalTerbayar < $totalHarga) {
                    throw new Exception(
                        "Pembayaran belum berhasil diverifikasi atau jumlah pembayaran belum mencukupi total booking."
                    );
                }

                // Ambil dan kunci seluruh kendaraan dalam booking
                $stmtKendaraan = mysqli_prepare(
                    $conn,
                    "SELECT
                        k.id_kendaraan,
                        k.nama_kendaraan,
                        k.status_kendaraan
                     FROM detail_rental dr
                     INNER JOIN kendaraan k
                        ON dr.id_kendaraan = k.id_kendaraan
                     WHERE dr.id_rental = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmtKendaraan, "i", $idRentalPost);
                mysqli_stmt_execute($stmtKendaraan);

                $resultKendaraan = mysqli_stmt_get_result($stmtKendaraan);

                $daftarKendaraan = [];

                while ($kendaraan = mysqli_fetch_assoc($resultKendaraan)) {
                    $daftarKendaraan[] = $kendaraan;
                }

                mysqli_stmt_close($stmtKendaraan);

                if (count($daftarKendaraan) === 0) {
                    throw new Exception(
                        "Booking ini belum memiliki rincian kendaraan."
                    );
                }

                // Pastikan seluruh kendaraan masih tersedia
                foreach ($daftarKendaraan as $kendaraan) {
                    if ($kendaraan["status_kendaraan"] !== "tersedia") {
                        throw new Exception(
                            "Kendaraan " . $kendaraan["nama_kendaraan"] .
                                " tidak tersedia. Status saat ini: " .
                                $kendaraan["status_kendaraan"] . "."
                        );
                    }
                }

                // Ubah seluruh kendaraan menjadi disewa
                $stmtUpdateKendaraan = mysqli_prepare(
                    $conn,
                    "UPDATE kendaraan k
                     INNER JOIN detail_rental dr
                        ON k.id_kendaraan = dr.id_kendaraan
                     SET k.status_kendaraan = 'disewa'
                     WHERE dr.id_rental = ?
                     AND k.status_kendaraan = 'tersedia'"
                );

                mysqli_stmt_bind_param(
                    $stmtUpdateKendaraan,
                    "i",
                    $idRentalPost
                );

                mysqli_stmt_execute($stmtUpdateKendaraan);

                $jumlahBerubah = mysqli_stmt_affected_rows($stmtUpdateKendaraan);
                mysqli_stmt_close($stmtUpdateKendaraan);

                if ($jumlahBerubah !== count($daftarKendaraan)) {
                    throw new Exception(
                        "Status kendaraan gagal diperbarui. Silakan periksa kembali data kendaraan."
                    );
                }

                // Ubah status rental menjadi berjalan
                $stmtUpdateRental = mysqli_prepare(
                    $conn,
                    "UPDATE rental
                     SET status_rental = 'berjalan',
                         id_petugas = ?
                     WHERE id_rental = ?
                     AND status_rental = 'dikonfirmasi'"
                );

                mysqli_stmt_bind_param(
                    $stmtUpdateRental,
                    "ii",
                    $idPetugas,
                    $idRentalPost
                );

                mysqli_stmt_execute($stmtUpdateRental);

                if (mysqli_stmt_affected_rows($stmtUpdateRental) <= 0) {
                    throw new Exception(
                        "Status booking gagal diperbarui."
                    );
                }

                mysqli_stmt_close($stmtUpdateRental);

                mysqli_commit($conn);

                $_SESSION["pesan_booking"] = [
                    "tipe" => "success",
                    "judul" => "Serah terima berhasil!",
                    "isi" => "Status booking sekarang Sedang Berjalan dan kendaraan sudah berstatus Disewa."
                ];
            } catch (Throwable $e) {

                mysqli_rollback($conn);

                // Catat detail error di log server
                error_log("Serah terima booking gagal: " . $e->getMessage());

                $_SESSION["pesan_booking"] = [
                    "tipe" => "error",
                    "judul" => "Serah terima gagal",
                    "isi" => $e->getMessage()
                ];
            }
        } else {

            // ------------------------------------------
            // AKSI KONFIRMASI ATAU PEMBATALAN BOOKING
            // ------------------------------------------
            $statusBaru = ($aksi === "konfirmasi")
                ? "dikonfirmasi"
                : "dibatalkan";

            $stmtUpdate = mysqli_prepare(
                $conn,
                "UPDATE rental
                 SET status_rental = ?, id_petugas = ?
                 WHERE id_rental = ?
                 AND status_rental = 'menunggu'"
            );

            mysqli_stmt_bind_param(
                $stmtUpdate,
                "sii",
                $statusBaru,
                $idPetugas,
                $idRentalPost
            );

            if (
                mysqli_stmt_execute($stmtUpdate) &&
                mysqli_stmt_affected_rows($stmtUpdate) > 0
            ) {

                $_SESSION["pesan_booking"] = [
                    "tipe" => "success",
                    "judul" => ($aksi === "konfirmasi")
                        ? "Booking dikonfirmasi!"
                        : "Booking dibatalkan",
                    "isi" => ($aksi === "konfirmasi")
                        ? "Booking berhasil dikonfirmasi. Tunggu pembayaran berhasil diverifikasi sebelum melakukan serah terima kendaraan."
                        : "Booking berhasil dibatalkan."
                ];
            } else {

                $_SESSION["pesan_booking"] = [
                    "tipe" => "error",
                    "judul" => "Booking tidak dapat diproses",
                    "isi" => "Booking mungkin sudah diproses atau statusnya sudah berubah."
                ];
            }

            mysqli_stmt_close($stmtUpdate);
        }
    }

    header("Location: booking.php");
    exit;
}

// ==========================================
// NOTIFIKASI SETELAH REDIRECT
// ==========================================
$pesan = $_SESSION["pesan_booking"] ?? null;
unset($_SESSION["pesan_booking"]);

// ==========================================
// FILTER DAN PENCARIAN
// ==========================================
$keyword = trim($_GET["cari"] ?? "");
$filterStatus = $_GET["status"] ?? "";

$statusValid = [
    "menunggu",
    "dikonfirmasi",
    "berjalan",
    "selesai",
    "dibatalkan"
];

if (!in_array($filterStatus, $statusValid, true)) {
    $filterStatus = "";
}

// ==========================================
// STATISTIK BOOKING
// ==========================================
$statistik = [
    "total" => 0,
    "menunggu" => 0,
    "dikonfirmasi" => 0,
    "berjalan" => 0,
    "selesai" => 0,
    "dibatalkan" => 0
];

$queryStat = mysqli_query(
    $conn,
    "SELECT status_rental, COUNT(*) AS jumlah
     FROM rental
     GROUP BY status_rental"
);

if ($queryStat) {
    while ($rowStat = mysqli_fetch_assoc($queryStat)) {
        $status = $rowStat["status_rental"];
        $jumlah = (int) $rowStat["jumlah"];

        if (isset($statistik[$status])) {
            $statistik[$status] = $jumlah;
        }

        $statistik["total"] += $jumlah;
    }
}

// ==========================================
// QUERY DAFTAR BOOKING
// ==========================================
$sql = "
    SELECT
        r.id_rental,
        r.kode_rental,
        r.tanggal_booking,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.lokasi_pengambilan,
        r.catatan,
        r.total_harga,
        r.status_rental,
        p.id_pelanggan,
        u.nama,
        u.email,
        u.no_hp,
        COUNT(DISTINCT dr.id_detail) AS jumlah_kendaraan,

        COALESCE(
            (
                SELECT SUM(pb.jumlah_bayar)
                FROM pembayaran pb
                WHERE pb.id_rental = r.id_rental
                AND pb.status_pembayaran = 'berhasil'
            ),
            0
        ) AS total_terbayar

    FROM rental r
    INNER JOIN pelanggan p ON r.id_pelanggan = p.id_pelanggan
    INNER JOIN users u ON p.id_user = u.id_user
    LEFT JOIN detail_rental dr ON r.id_rental = dr.id_rental
    WHERE 1=1
";

$params = [];
$types = "";

if ($keyword !== "") {
    $sql .= " AND (
        r.kode_rental LIKE ?
        OR u.nama LIKE ?
        OR u.email LIKE ?
        OR u.no_hp LIKE ?
    )";

    $cariLike = "%" . $keyword . "%";

    $params[] = $cariLike;
    $params[] = $cariLike;
    $params[] = $cariLike;
    $params[] = $cariLike;

    $types .= "ssss";
}

if ($filterStatus !== "") {
    $sql .= " AND r.status_rental = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

$sql .= "
    GROUP BY
        r.id_rental,
        r.kode_rental,
        r.tanggal_booking,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.lokasi_pengambilan,
        r.catatan,
        r.total_harga,
        r.status_rental,
        p.id_pelanggan,
        u.nama,
        u.email,
        u.no_hp

    ORDER BY r.tanggal_booking DESC, r.id_rental DESC
";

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
$resultBooking = mysqli_stmt_get_result($stmtList);

// ==========================================
// FUNGSI BANTU
// ==========================================
function labelStatus($status)
{
    $labels = [
        "menunggu" => "Menunggu",
        "dikonfirmasi" => "Dikonfirmasi",
        "berjalan" => "Sedang Berjalan",
        "selesai" => "Selesai",
        "dibatalkan" => "Dibatalkan"
    ];

    return $labels[$status] ?? ucfirst($status);
}

function formatTanggal($tanggal)
{
    if (!$tanggal) {
        return "-";
    }

    return date("d M Y", strtotime($tanggal));
}

function formatRupiah($angka)
{
    return "Rp " . number_format((float) $angka, 0, ",", ".");
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../petugas/css/dashboard.css">
    <link rel="stylesheet" href="../petugas/css/booking.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

    <div class="layout">

        <aside class="sidebar">

            <a class="brand" href="#beranda">
                <span class="brand-symbol">R</span>
                <span>
                    Rental<span>Ku</span>
                    <small>SEWA KENDARAAN TERPERCAYA</small>
                </span>
            </a>

            <div class="role">AREA PETUGAS</div>

            <nav class="nav">

                <a href="index.php">
                    <i class="fa-solid fa-gauge-high"></i>
                    <span>Dashboard</span>
                </a>

                <a class="active" href="booking.php">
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

                <a href="denda.php">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span>Data Denda</span>
                </a>

            </nav>

            <div class="side-bottom">
                <a href="../proses/logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i> Keluar
                </a>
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
                        <p>Kelola pemesanan kendaraan pelanggan</p>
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
                <h1 class="heading">Manajemen Booking</h1>
                <p class="sub">Lihat, periksa, dan proses pemesanan kendaraan dari pelanggan.</p>

                <!-- STATISTIK -->
                <div class="booking-stats">

                    <div class="booking-stat">
                        <div class="booking-stat-icon" style="background:#eaf4ff;color:#1677c8;">
                            <i class="fa-solid fa-calendar"></i>
                        </div>
                        <div>
                            <small>Total Booking</small>
                            <strong><?= number_format($statistik["total"]) ?></strong>
                        </div>
                    </div>

                    <div class="booking-stat">
                        <div class="booking-stat-icon" style="background:#fff4dc;color:#ad7100;">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <div>
                            <small>Menunggu</small>
                            <strong><?= number_format($statistik["menunggu"]) ?></strong>
                        </div>
                    </div>

                    <div class="booking-stat">
                        <div class="booking-stat-icon" style="background:#e5f2ff;color:#176bb1;">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div>
                            <small>Dikonfirmasi</small>
                            <strong><?= number_format($statistik["dikonfirmasi"]) ?></strong>
                        </div>
                    </div>

                    <div class="booking-stat">
                        <div class="booking-stat-icon" style="background:#e9e5ff;color:#6544bd;">
                            <i class="fa-solid fa-car"></i>
                        </div>
                        <div>
                            <small>Sedang Berjalan</small>
                            <strong><?= number_format($statistik["berjalan"]) ?></strong>
                        </div>
                    </div>

                </div>

                <!-- DAFTAR BOOKING -->
                <div class="panel">

                    <div class="recent-heading">
                        <div>
                            <h2>Daftar Booking</h2>
                            <p>Data pemesanan dari seluruh pelanggan</p>
                        </div>
                    </div>

                    <div class="booking-toolbar">

                        <form method="GET" class="booking-filter">

                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode, nama, email, atau nomor HP..."
                                value="<?= e($keyword) ?>">

                            <select name="status">
                                <option value="">Semua Status</option>

                                <?php foreach ($statusValid as $status): ?>
                                    <option
                                        value="<?= e($status) ?>"
                                        <?= $filterStatus === $status ? "selected" : "" ?>>
                                        <?= e(labelStatus($status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="btn-filter">
                                <i class="fa-solid fa-magnifying-glass"></i> Cari
                            </button>

                            <a href="booking.php" class="btn-reset">Reset</a>

                        </form>

                    </div>

                    <div class="booking-table-wrap">

                        <table class="booking-table">

                            <thead>
                                <tr>
                                    <th>KODE BOOKING</th>
                                    <th>PELANGGAN</th>
                                    <th>TANGGAL SEWA</th>
                                    <th>KENDARAAN</th>
                                    <th>TOTAL HARGA</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (mysqli_num_rows($resultBooking) > 0): ?>

                                    <?php while ($booking = mysqli_fetch_assoc($resultBooking)): ?>

                                        <?php
                                        $idRental = (int) $booking["id_rental"];

                                        // Ambil rincian kendaraan untuk modal detail
                                        $stmtDetail = mysqli_prepare(
                                            $conn,
                                            "SELECT
                                        k.nama_kendaraan,
                                        k.merek,
                                        k.nomor_polisi,
                                        dr.harga_per_hari,
                                        dr.jumlah_hari,
                                        dr.subtotal
                                     FROM detail_rental dr
                                     INNER JOIN kendaraan k
                                        ON dr.id_kendaraan = k.id_kendaraan
                                     WHERE dr.id_rental = ?"
                                        );

                                        mysqli_stmt_bind_param($stmtDetail, "i", $idRental);
                                        mysqli_stmt_execute($stmtDetail);
                                        $resultDetail = mysqli_stmt_get_result($stmtDetail);

                                        $detailKendaraan = [];

                                        while ($detail = mysqli_fetch_assoc($resultDetail)) {
                                            $detailKendaraan[] = [
                                                "nama" => $detail["nama_kendaraan"],
                                                "merek" => $detail["merek"],
                                                "plat" => $detail["nomor_polisi"],
                                                "harga" => formatRupiah($detail["harga_per_hari"]),
                                                "hari" => $detail["jumlah_hari"],
                                                "subtotal" => formatRupiah($detail["subtotal"])
                                            ];
                                        }

                                        mysqli_stmt_close($stmtDetail);

                                        $dataModal = [
                                            "kode" => $booking["kode_rental"],
                                            "nama" => $booking["nama"],
                                            "email" => $booking["email"],
                                            "hp" => $booking["no_hp"],
                                            "booking" => formatTanggal($booking["tanggal_booking"]),
                                            "mulai" => formatTanggal($booking["tanggal_mulai"]),
                                            "selesai" => formatTanggal($booking["tanggal_selesai"]),
                                            "lokasi" => $booking["lokasi_pengambilan"],
                                            "catatan" => $booking["catatan"],
                                            "status" => labelStatus($booking["status_rental"]),
                                            "kendaraan" => $detailKendaraan,
                                            "total" => formatRupiah($booking["total_harga"]),
                                            "terbayar" => formatRupiah($booking["total_terbayar"])
                                        ];

                                        $status = $booking["status_rental"];

                                        $totalHargaBooking = (float) $booking["total_harga"];
                                        $totalTerbayar = (float) $booking["total_terbayar"];

                                        $pembayaranLunas = $totalTerbayar >= $totalHargaBooking;
                                        ?>

                                        <tr>

                                            <td>
                                                <span class="booking-code">
                                                    <?= e($booking["kode_rental"]) ?>
                                                </span>
                                                <small>
                                                    <?= e(formatTanggal($booking["tanggal_booking"])) ?>
                                                </small>
                                            </td>

                                            <td>
                                                <div class="booking-customer">
                                                    <strong><?= e($booking["nama"]) ?></strong>
                                                    <small><?= e($booking["no_hp"]) ?></small>
                                                </div>
                                            </td>

                                            <td>
                                                <?= e(formatTanggal($booking["tanggal_mulai"])) ?>
                                                <br>
                                                <small>
                                                    s.d. <?= e(formatTanggal($booking["tanggal_selesai"])) ?>
                                                </small>
                                            </td>

                                            <td>
                                                <?= (int) $booking["jumlah_kendaraan"] ?> kendaraan
                                            </td>

                                            <td>
                                                <strong>
                                                    <?= e(formatRupiah($booking["total_harga"])) ?>
                                                </strong>
                                            </td>

                                            <td>
                                                <span class="status-badge status-<?= e($status) ?>">
                                                    <?= e(labelStatus($status)) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <div class="booking-actions">

                                                    <!-- TOMBOL DETAIL -->
                                                    <button
                                                        type="button"
                                                        class="btn-action btn-detail"
                                                        onclick="lihatDetail(this)"
                                                        data-detail="<?= e(json_encode(
                                                                            $dataModal,
                                                                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                                                                        )) ?>">
                                                        <i class="fa-solid fa-eye"></i> Detail
                                                    </button>

                                                    <!-- BOOKING MENUNGGU -->
                                                    <?php if ($status === "menunggu"): ?>

                                                        <form method="POST" class="form-aksi" data-aksi="konfirmasi">
                                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                            <input type="hidden" name="id_rental" value="<?= $idRental ?>">
                                                            <input type="hidden" name="aksi_booking" value="konfirmasi">

                                                            <button type="submit" class="btn-action btn-confirm">
                                                                <i class="fa-solid fa-check"></i> Konfirmasi
                                                            </button>
                                                        </form>

                                                        <form method="POST" class="form-aksi" data-aksi="batalkan">
                                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                            <input type="hidden" name="id_rental" value="<?= $idRental ?>">
                                                            <input type="hidden" name="aksi_booking" value="batalkan">

                                                            <button type="submit" class="btn-action btn-cancel">
                                                                <i class="fa-solid fa-xmark"></i> Batalkan
                                                            </button>
                                                        </form>

                                                        <!-- BOOKING DIKONFIRMASI -->
                                                    <?php elseif ($status === "dikonfirmasi"): ?>

                                                        <?php if ($pembayaranLunas): ?>

                                                            <form method="POST" class="form-aksi" data-aksi="serahkan">
                                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                                <input type="hidden" name="id_rental" value="<?= $idRental ?>">
                                                                <input type="hidden" name="aksi_booking" value="serahkan">

                                                                <button type="submit" class="btn-action btn-confirm">
                                                                    <i class="fa-solid fa-car-side"></i>
                                                                    Serahkan Kendaraan
                                                                </button>
                                                            </form>

                                                        <?php else: ?>

                                                            <span
                                                                class="status-badge"
                                                                style="background:#fff4dc;color:#ad7100;display:inline-block;padding:7px 10px;">
                                                                <i class="fa-solid fa-clock"></i>
                                                                Menunggu Pembayaran
                                                            </span>

                                                        <?php endif; ?>

                                                    <?php endif; ?>

                                                </div>
                                            </td>

                                        </tr>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="7">
                                            <div class="empty-booking">
                                                <i class="fa-regular fa-calendar-xmark"></i>
                                                <strong>Booking tidak ditemukan</strong>
                                                <span>
                                                    Belum ada data booking yang sesuai dengan pencarian kamu.
                                                </span>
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

    <!-- MODAL DETAIL BOOKING -->
    <div class="detail-modal" id="detailModal" onclick="tutupJikaLuar(event)">

        <div class="detail-box">

            <div class="detail-heading">
                <h2>
                    <i class="fa-solid fa-file-lines"></i> Detail Booking
                </h2>

                <button type="button" class="detail-close" onclick="tutupDetail()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="detail-grid" id="detailGrid"></div>

            <div class="detail-vehicles">
                <h3>
                    <i class="fa-solid fa-car"></i> Kendaraan yang Dipesan
                </h3>
                <div id="detailVehicles"></div>
            </div>

            <div class="detail-total">
                <span>Total Booking</span>
                <span id="detailTotal"></span>
            </div>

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

        function lihatDetail(button) {
            let data;

            try {
                data = JSON.parse(button.dataset.detail);
            } catch (error) {
                Swal.fire("Gagal", "Detail booking tidak dapat dibaca.", "error");
                return;
            }

            const items = [
                ["Kode Booking", data.kode],
                ["Status", data.status],
                ["Nama Pelanggan", data.nama],
                ["Email", data.email],
                ["Nomor HP", data.hp],
                ["Tanggal Booking", data.booking],
                ["Tanggal Mulai", data.mulai],
                ["Tanggal Selesai", data.selesai],
                ["Lokasi Pengambilan", data.lokasi],
                ["Catatan Pelanggan", data.catatan || "-"],
                ["Total Pembayaran Berhasil", data.terbayar]
            ];

            document.getElementById("detailGrid").innerHTML = items.map(function(item, index) {
                const full = index >= 8 ? "detail-full" : "";

                return `
                <div class="detail-item ${full}">
                    <small>${escapeHTML(item[0])}</small>
                    <strong>${escapeHTML(item[1] || "-")}</strong>
                </div>
            `;
            }).join("");

            const kendaraan = data.kendaraan || [];

            document.getElementById("detailVehicles").innerHTML = kendaraan.length ?
                kendaraan.map(function(item) {
                    return `
                    <div class="vehicle-detail-row">
                        <div>
                            <strong>${escapeHTML(item.merek)} ${escapeHTML(item.nama)}</strong>
                            <br>
                            <small>${escapeHTML(item.plat)} · ${escapeHTML(item.hari)} hari</small>
                            <br>
                            <small>${escapeHTML(item.harga)} / hari</small>
                        </div>
                        <strong>${escapeHTML(item.subtotal)}</strong>
                    </div>
                `;
                }).join("") :
                "<p>Belum ada rincian kendaraan.</p>";

            document.getElementById("detailTotal").textContent = data.total;
            document.getElementById("detailModal").classList.add("show");
        }

        function tutupDetail() {
            document.getElementById("detailModal").classList.remove("show");
        }

        function tutupJikaLuar(event) {
            if (event.target.id === "detailModal") {
                tutupDetail();
            }
        }

        // Konfirmasi aksi booking
        document.querySelectorAll(".form-aksi").forEach(function(form) {
            form.addEventListener("submit", function(event) {
                event.preventDefault();

                const aksi = form.dataset.aksi;

                if (aksi === "konfirmasi") {

                    Swal.fire({
                        title: "Konfirmasi booking?",
                        text: "Booking akan diubah menjadi status Dikonfirmasi.",
                        icon: "question",
                        showCancelButton: true,
                        confirmButtonText: "Ya, konfirmasi",
                        cancelButtonText: "Kembali",
                        confirmButtonColor: "#16804a"
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });

                } else if (aksi === "batalkan") {

                    Swal.fire({
                        title: "Batalkan booking?",
                        text: "Booking yang dibatalkan tidak bisa dikembalikan melalui halaman ini.",
                        icon: "warning",
                        showCancelButton: true,
                        confirmButtonText: "Ya, batalkan",
                        cancelButtonText: "Tidak jadi",
                        confirmButtonColor: "#d33"
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });

                } else if (aksi === "serahkan") {

                    Swal.fire({
                        title: "Serahkan kendaraan?",
                        html: `
                        <p>Pastikan pembayaran sudah berhasil diverifikasi.</p>
                        <p>Setelah dilanjutkan:</p>
                        <ul style="text-align:left;">
                            <li>Status rental menjadi <b>Sedang Berjalan</b>.</li>
                            <li>Status kendaraan menjadi <b>Disewa</b>.</li>
                        </ul>
                    `,
                        icon: "question",
                        showCancelButton: true,
                        confirmButtonText: "Ya, serahkan kendaraan",
                        cancelButtonText: "Kembali",
                        confirmButtonColor: "#16804a"
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });

                }
            });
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