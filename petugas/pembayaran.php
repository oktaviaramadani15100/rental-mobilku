<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "petugas") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

$pageTitle = "Pembayaran";
$idUser = (int) $_SESSION["id_user"];

function e($value)
{
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka)
{
    return "Rp " . number_format((float) $angka, 0, ",", ".");
}

function tanggalBayar($tanggal)
{
    if (!$tanggal || $tanggal === "0000-00-00") {
        return "-";
    }

    return date("d M Y", strtotime($tanggal));
}

function labelPembayaran($status)
{
    $labels = [
        "menunggu" => "Menunggu Pembayaran",
        "menunggu_verifikasi" => "Menunggu Verifikasi",
        "berhasil" => "Berhasil",
        "ditolak" => "Ditolak",
        "dikembalikan" => "Dikembalikan"
    ];

    return $labels[$status] ?? ucfirst($status);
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

// Token keamanan form
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];

// Proses verifikasi pembayaran
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["aksi_pembayaran"])) {
    $token = $_POST["csrf_token"] ?? "";
    $idPembayaran = (int) ($_POST["id_pembayaran"] ?? 0);
    $aksi = $_POST["aksi_pembayaran"];
    $catatan = trim($_POST["catatan"] ?? "");

    if (!hash_equals($csrfToken, $token)) {
        $_SESSION["pesan_pembayaran"] = [
            "tipe" => "error",
            "judul" => "Permintaan tidak valid",
            "isi" => "Silakan muat ulang halaman dan coba kembali."
        ];
    } elseif (
        $idPembayaran <= 0 ||
        !in_array($aksi, ["berhasil", "ditolak"], true)
    ) {
        $_SESSION["pesan_pembayaran"] = [
            "tipe" => "error",
            "judul" => "Data tidak valid",
            "isi" => "Aksi pembayaran tidak dapat diproses."
        ];
    } elseif ($aksi === "ditolak" && $catatan === "") {
        $_SESSION["pesan_pembayaran"] = [
            "tipe" => "warning",
            "judul" => "Alasan penolakan wajib diisi",
            "isi" => "Tuliskan alasan mengapa pembayaran ditolak."
        ];
    } else {
        // Hanya pembayaran yang belum diverifikasi yang dapat diproses
        $stmtUpdate = mysqli_prepare(
            $conn,
            "UPDATE pembayaran
             SET status_pembayaran = ?,
                 diverifikasi_oleh = ?,
                 catatan = ?
             WHERE id_pembayaran = ?
               AND status_pembayaran IN ('menunggu', 'menunggu_verifikasi')"
        );

        mysqli_stmt_bind_param(
            $stmtUpdate,
            "sisi",
            $aksi,
            $idUser,
            $catatan,
            $idPembayaran
        );

        if (
            mysqli_stmt_execute($stmtUpdate) &&
            mysqli_stmt_affected_rows($stmtUpdate) > 0
        ) {
            $_SESSION["pesan_pembayaran"] = [
                "tipe" => "success",
                "judul" => $aksi === "berhasil"
                    ? "Pembayaran berhasil diverifikasi!"
                    : "Pembayaran ditolak",
                "isi" => $aksi === "berhasil"
                    ? "Status pembayaran sudah diperbarui menjadi berhasil."
                    : "Pembayaran berhasil ditolak dan alasan sudah disimpan."
            ];
        } else {
            $_SESSION["pesan_pembayaran"] = [
                "tipe" => "error",
                "judul" => "Verifikasi gagal",
                "isi" => "Pembayaran mungkin sudah diverifikasi atau statusnya sudah berubah."
            ];
        }

        mysqli_stmt_close($stmtUpdate);
    }

    header("Location: pembayaran.php");
    exit;
}

// Notifikasi
$pesan = $_SESSION["pesan_pembayaran"] ?? null;
unset($_SESSION["pesan_pembayaran"]);

// Filter pencarian
$keyword = trim($_GET["cari"] ?? "");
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

// Statistik pembayaran
$statistik = [
    "total" => 0,
    "menunggu" => 0,
    "menunggu_verifikasi" => 0,
    "berhasil" => 0,
    "ditolak" => 0,
    "dikembalikan" => 0,
    "nominal_berhasil" => 0
];

$queryStat = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(status_pembayaran = 'menunggu') AS menunggu,
        SUM(status_pembayaran = 'menunggu_verifikasi') AS menunggu_verifikasi,
        SUM(status_pembayaran = 'berhasil') AS berhasil,
        SUM(status_pembayaran = 'ditolak') AS ditolak,
        SUM(status_pembayaran = 'dikembalikan') AS dikembalikan,
        SUM(CASE WHEN status_pembayaran = 'berhasil' THEN jumlah_bayar ELSE 0 END) AS nominal_berhasil
     FROM pembayaran"
);

if ($queryStat) {
    $statRow = mysqli_fetch_assoc($queryStat);

    foreach ($statistik as $key => $value) {
        if (isset($statRow[$key])) {
            $statistik[$key] = (float) $statRow[$key];
        }
    }
}

// Query daftar pembayaran
$sql = "
    SELECT
        pb.id_pembayaran,
        pb.id_rental,
        pb.kode_pembayaran,
        pb.tanggal_pembayaran,
        pb.jumlah_bayar,
        pb.metode_pembayaran,
        pb.bukti_pembayaran,
        pb.status_pembayaran,
        pb.catatan,
        pb.diverifikasi_oleh,
        r.kode_rental,
        r.tanggal_mulai,
        r.tanggal_selesai,
        r.total_harga,
        u.nama,
        u.email,
        u.no_hp
    FROM pembayaran pb
    INNER JOIN rental r ON pb.id_rental = r.id_rental
    INNER JOIN pelanggan p ON r.id_pelanggan = p.id_pelanggan
    INNER JOIN users u ON p.id_user = u.id_user
    WHERE 1=1
";

$params = [];
$types = "";

if ($keyword !== "") {
    $sql .= " AND (
        pb.kode_pembayaran LIKE ?
        OR r.kode_rental LIKE ?
        OR u.nama LIKE ?
        OR u.email LIKE ?
        OR u.no_hp LIKE ?
    )";

    $cariLike = "%" . $keyword . "%";

    for ($i = 0; $i < 5; $i++) {
        $params[] = $cariLike;
    }

    $types .= "sssss";
}

if ($filterStatus !== "") {
    $sql .= " AND pb.status_pembayaran = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

$sql .= " ORDER BY pb.id_pembayaran DESC";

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
$resultPembayaran = mysqli_stmt_get_result($stmtList);

// Helper untuk link bukti pembayaran
function urlBukti($bukti)
{
    $bukti = trim((string) $bukti);

    if ($bukti === "") {
        return "";
    }

    // Izinkan URL HTTPS/HTTP atau path relatif dari folder project
    if (preg_match('/^https?:\/\//i', $bukti)) {
        return $bukti;
    }

    if (str_starts_with($bukti, "/") || str_contains($bukti, "..")) {
        return "";
    }

    $bagian = explode("/", $bukti);
    $bagian = array_map("rawurlencode", $bagian);

    return "../" . implode("/", $bagian);
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | RentalKu</title>

    <link rel="stylesheet" href="../petugas/css/dashboard.css">
    <link rel="stylesheet" href="../petugas/css/pembayaran.css">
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

                <a class="active" href="pembayaran.php">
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
                        <p>Periksa dan verifikasi pembayaran pelanggan</p>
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
                <h1 class="heading">Manajemen Pembayaran</h1>
                <p class="sub">Kelola transaksi dan periksa bukti pembayaran dari pelanggan.</p>

                <!-- Statistik -->
                <div class="payment-stats">

                    <div class="payment-stat">
                        <div class="payment-stat-icon" style="background:#eaf4ff;color:#1677c8;">
                            <i class="fa-solid fa-receipt"></i>
                        </div>
                        <div>
                            <small>Total Transaksi</small>
                            <strong><?= number_format($statistik["total"]) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat">
                        <div class="payment-stat-icon" style="background:#fff4dc;color:#ad7100;">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <div>
                            <small>Menunggu Verifikasi</small>
                            <strong><?= number_format($statistik["menunggu"] + $statistik["menunggu_verifikasi"]) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat">
                        <div class="payment-stat-icon" style="background:#e2f7eb;color:#18834a;">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div>
                            <small>Berhasil</small>
                            <strong><?= number_format($statistik["berhasil"]) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat">
                        <div class="payment-stat-icon" style="background:#ffe9e9;color:#c34242;">
                            <i class="fa-solid fa-circle-xmark"></i>
                        </div>
                        <div>
                            <small>Ditolak</small>
                            <strong><?= number_format($statistik["ditolak"]) ?></strong>
                        </div>
                    </div>

                    <div class="payment-stat nominal">
                        <div class="payment-stat-icon" style="background:#e9e5ff;color:#6544bd;">
                            <i class="fa-solid fa-money-bill-wave"></i>
                        </div>
                        <div>
                            <small>Total Pembayaran Berhasil</small>
                            <strong><?= e(rupiah($statistik["nominal_berhasil"])) ?></strong>
                        </div>
                    </div>

                </div>

                <!-- Tabel pembayaran -->
                <div class="panel">

                    <div class="recent-heading">
                        <div>
                            <h2>Daftar Pembayaran</h2>
                            <p>Seluruh transaksi pembayaran pelanggan</p>
                        </div>
                    </div>

                    <div class="payment-toolbar">

                        <form method="GET" class="payment-filter">

                            <input
                                type="text"
                                name="cari"
                                placeholder="Cari kode pembayaran, rental, nama, atau email..."
                                value="<?= e($keyword) ?>">

                            <select name="status">
                                <option value="">Semua Status</option>
                                <?php foreach ($statusValid as $status): ?>
                                    <option value="<?= e($status) ?>" <?= $filterStatus === $status ? "selected" : "" ?>>
                                        <?= e(labelPembayaran($status)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="submit" class="btn-filter">
                                <i class="fa-solid fa-magnifying-glass"></i> Cari
                            </button>

                            <a href="pembayaran.php" class="btn-reset">Reset</a>

                        </form>

                    </div>

                    <div class="payment-table-wrap">

                        <table class="payment-table">

                            <thead>
                                <tr>
                                    <th>KODE PEMBAYARAN</th>
                                    <th>PELANGGAN</th>
                                    <th>KODE RENTAL</th>
                                    <th>TANGGAL</th>
                                    <th>METODE</th>
                                    <th>JUMLAH BAYAR</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (mysqli_num_rows($resultPembayaran) > 0): ?>

                                    <?php while ($bayar = mysqli_fetch_assoc($resultPembayaran)): ?>

                                        <?php
                                        $status = $bayar["status_pembayaran"];
                                        $buktiUrl = urlBukti($bayar["bukti_pembayaran"]);

                                        $dataModal = [
                                            "kode" => $bayar["kode_pembayaran"],
                                            "kode_rental" => $bayar["kode_rental"],
                                            "nama" => $bayar["nama"],
                                            "email" => $bayar["email"],
                                            "hp" => $bayar["no_hp"],
                                            "tanggal" => tanggalBayar($bayar["tanggal_pembayaran"]),
                                            "metode" => ucfirst($bayar["metode_pembayaran"]),
                                            "jumlah" => rupiah($bayar["jumlah_bayar"]),
                                            "total_rental" => rupiah($bayar["total_harga"]),
                                            "status" => labelPembayaran($status),
                                            "catatan" => $bayar["catatan"],
                                            "bukti" => $buktiUrl
                                        ];
                                        ?>

                                        <tr>

                                            <td>
                                                <span class="payment-code"><?= e($bayar["kode_pembayaran"]) ?></span>
                                                <small><?= e(tanggalBayar($bayar["tanggal_pembayaran"])) ?></small>
                                            </td>

                                            <td>
                                                <div class="payment-customer">
                                                    <strong><?= e($bayar["nama"]) ?></strong>
                                                    <small><?= e($bayar["no_hp"]) ?></small>
                                                </div>
                                            </td>

                                            <td>
                                                <strong><?= e($bayar["kode_rental"]) ?></strong>
                                            </td>

                                            <td><?= e(tanggalBayar($bayar["tanggal_pembayaran"])) ?></td>

                                            <td>
                                                <span class="payment-method"><?= e($bayar["metode_pembayaran"]) ?></span>
                                            </td>

                                            <td>
                                                <span class="payment-amount"><?= e(rupiah($bayar["jumlah_bayar"])) ?></span>
                                            </td>

                                            <td>
                                                <span class="payment-badge payment-<?= e($status) ?>">
                                                    <?= e(labelPembayaran($status)) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <div class="payment-actions">

                                                    <button
                                                        type="button"
                                                        class="btn-action btn-detail"
                                                        onclick="lihatPembayaran(this)"
                                                        data-detail="<?= e(json_encode($dataModal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                                                        <i class="fa-solid fa-eye"></i> Detail
                                                    </button>

                                                    <?php if (in_array($status, ["menunggu", "menunggu_verifikasi"], true)): ?>

                                                        <button
                                                            type="button"
                                                            class="btn-action btn-approve"
                                                            onclick="prosesPembayaran(this, 'berhasil')"
                                                            data-id="<?= (int) $bayar["id_pembayaran"] ?>">
                                                            <i class="fa-solid fa-check"></i> Setujui
                                                        </button>

                                                        <button
                                                            type="button"
                                                            class="btn-action btn-reject"
                                                            onclick="prosesPembayaran(this, 'ditolak')"
                                                            data-id="<?= (int) $bayar["id_pembayaran"] ?>">
                                                            <i class="fa-solid fa-xmark"></i> Tolak
                                                        </button>

                                                    <?php endif; ?>

                                                </div>
                                            </td>

                                        </tr>

                                    <?php endwhile; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="8">
                                            <div class="empty-payment">
                                                <i class="fa-regular fa-credit-card"></i>
                                                <strong>Pembayaran tidak ditemukan</strong>
                                                <span>Belum ada transaksi yang sesuai dengan pencarian kamu.</span>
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

    <!-- Modal Detail Pembayaran -->
    <div class="payment-modal" id="paymentModal" onclick="tutupJikaLuar(event)">

        <div class="payment-modal-box">

            <div class="payment-modal-heading">
                <h2><i class="fa-solid fa-file-invoice-dollar"></i> Detail Pembayaran</h2>
                <button type="button" class="payment-close" onclick="tutupDetail()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="payment-detail-grid" id="paymentDetailGrid"></div>

            <div id="paymentProof" style="margin-top:15px;"></div>

            <div id="paymentNote"></div>

        </div>

    </div>

    <!-- Form proses verifikasi -->
    <form method="POST" id="formVerifikasi" style="display:none;">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="id_pembayaran" id="formIdPembayaran">
        <input type="hidden" name="aksi_pembayaran" id="formAksiPembayaran">
        <input type="hidden" name="catatan" id="formCatatan">
    </form>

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

        function lihatPembayaran(button) {
            let data;

            try {
                data = JSON.parse(button.dataset.detail);
            } catch (error) {
                Swal.fire("Gagal", "Detail pembayaran tidak dapat dibaca.", "error");
                return;
            }

            const items = [
                ["Kode Pembayaran", data.kode],
                ["Kode Rental", data.kode_rental],
                ["Nama Pelanggan", data.nama],
                ["Email", data.email],
                ["Nomor HP", data.hp],
                ["Tanggal Pembayaran", data.tanggal],
                ["Metode Pembayaran", data.metode],
                ["Jumlah Dibayar", data.jumlah],
                ["Total Harga Rental", data.total_rental],
                ["Status Pembayaran", data.status]
            ];

            document.getElementById("paymentDetailGrid").innerHTML = items.map(function(item) {
                return `
            <div class="payment-detail-item">
                <small>${escapeHTML(item[0])}</small>
                <strong>${escapeHTML(item[1] || "-")}</strong>
            </div>
        `;
            }).join("");

            const bukti = data.bukti ?
                `<a class="proof-link" href="${escapeHTML(data.bukti)}" target="_blank" rel="noopener noreferrer">
                <i class="fa-solid fa-image"></i> Lihat Bukti Pembayaran
           </a>` :
                `<span style="font-size:12px;color:#8992a2;">Belum ada bukti pembayaran yang dilampirkan.</span>`;

            document.getElementById("paymentProof").innerHTML = `
        <div class="payment-detail-item">
            <small>Bukti Pembayaran</small>
            ${bukti}
        </div>
    `;

            document.getElementById("paymentNote").innerHTML = data.catatan ?
                `<div class="payment-note"><strong>Catatan:</strong><br>${escapeHTML(data.catatan)}</div>` :
                "";

            document.getElementById("paymentModal").classList.add("show");
        }

        function tutupDetail() {
            document.getElementById("paymentModal").classList.remove("show");
        }

        function tutupJikaLuar(event) {
            if (event.target.id === "paymentModal") {
                tutupDetail();
            }
        }

        function prosesPembayaran(button, aksi) {
            const id = button.dataset.id;

            if (aksi === "berhasil") {
                Swal.fire({
                    title: "Verifikasi pembayaran?",
                    text: "Pastikan nominal dan bukti pembayaran sudah sesuai sebelum menyetujui.",
                    icon: "question",
                    input: "textarea",
                    inputLabel: "Catatan (opsional)",
                    inputPlaceholder: "Tambahkan catatan jika diperlukan...",
                    showCancelButton: true,
                    confirmButtonText: "Ya, setujui",
                    cancelButtonText: "Kembali",
                    confirmButtonColor: "#16804a"
                }).then(function(result) {
                    if (result.isConfirmed) {
                        kirimVerifikasi(id, "berhasil", result.value || "");
                    }
                });
            } else {
                Swal.fire({
                    title: "Tolak pembayaran?",
                    text: "Tuliskan alasan penolakan agar pelanggan mengetahui penyebabnya.",
                    icon: "warning",
                    input: "textarea",
                    inputLabel: "Alasan penolakan",
                    inputPlaceholder: "Contoh: Bukti pembayaran tidak sesuai...",
                    inputValidator: function(value) {
                        if (!value || !value.trim()) {
                            return "Alasan penolakan wajib diisi.";
                        }
                    },
                    showCancelButton: true,
                    confirmButtonText: "Ya, tolak",
                    cancelButtonText: "Kembali",
                    confirmButtonColor: "#d33"
                }).then(function(result) {
                    if (result.isConfirmed) {
                        kirimVerifikasi(id, "ditolak", result.value.trim());
                    }
                });
            }
        }

        function kirimVerifikasi(id, aksi, catatan) {
            document.getElementById("formIdPembayaran").value = id;
            document.getElementById("formAksiPembayaran").value = aksi;
            document.getElementById("formCatatan").value = catatan;
            document.getElementById("formVerifikasi").submit();
        }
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