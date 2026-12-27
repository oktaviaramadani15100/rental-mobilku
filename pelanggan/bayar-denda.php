<?php
session_start();
require_once __DIR__ . "/../config/koneksi.php";

/* Pastikan pelanggan sudah login */
if (
    !isset($_SESSION["id_user"]) ||
    ($_SESSION["role"] ?? "") !== "pelanggan"
) {
    header("Location: login.php");
    exit;
}

$idUser = (int) $_SESSION["id_user"];
$idDenda = filter_input(INPUT_GET, "id_denda", FILTER_VALIDATE_INT);

if (!$idDenda || $idDenda <= 0) {
    $_SESSION["pesan_denda"] = "Data denda tidak valid.";
    header("Location: denda.php");
    exit;
}

/* Token keamanan formulir */
if (empty($_SESSION["csrf_denda"])) {
    $_SESSION["csrf_denda"] = bin2hex(random_bytes(32));
}

/* Ambil denda yang benar-benar milik pelanggan login */
$query = "
    SELECT
        d.id_denda,
        d.jenis_denda,
        d.keterangan,
        d.jumlah_denda,
        d.status_denda,
        d.dibuat_pada,
        r.id_rental,
        r.kode_rental,
        GROUP_CONCAT(
            DISTINCT CONCAT(k.merek, ' ', k.nama_kendaraan)
            SEPARATOR ', '
        ) AS nama_kendaraan
    FROM denda d
    INNER JOIN pengembalian pg
        ON d.id_pengembalian = pg.id_pengembalian
    INNER JOIN rental r
        ON pg.id_rental = r.id_rental
    INNER JOIN pelanggan pl
        ON r.id_pelanggan = pl.id_pelanggan
    LEFT JOIN detail_rental dr
        ON r.id_rental = dr.id_rental
    LEFT JOIN kendaraan k
        ON dr.id_kendaraan = k.id_kendaraan
    WHERE d.id_denda = ?
      AND pl.id_user = ?
    GROUP BY
        d.id_denda,
        d.jenis_denda,
        d.keterangan,
        d.jumlah_denda,
        d.status_denda,
        d.dibuat_pada,
        r.id_rental,
        r.kode_rental
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $query);

if (!$stmt) {
    die("Gagal menyiapkan query denda.");
}

mysqli_stmt_bind_param($stmt, "ii", $idDenda, $idUser);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$denda = mysqli_fetch_assoc($result);

if (!$denda) {
    http_response_code(404);
    die("Data denda tidak ditemukan atau bukan milik akun Anda.");
}

function eDendaBayar($value)
{
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$jenisDenda = [
    "terlambat" => "Denda Keterlambatan",
    "kerusakan" => "Denda Kerusakan Kendaraan",
    "lainnya" => "Denda Lainnya"
];

$statusBisaDibayar = $denda["status_denda"] === "belum_dibayar";
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bayar Denda — RentalKu</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/denda.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        .bayar-denda-wrapper {
            max-width: 760px;
            margin: 40px auto;
        }

        .bayar-denda-card {
            background: #fff;
            border-radius: 14px;
            padding: 28px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, .07);
        }

        .rincian-denda {
            background: #f7f8fa;
            border-radius: 10px;
            padding: 20px;
            margin: 20px 0;
        }

        .rincian-item {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 9px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .rincian-item:last-child {
            border-bottom: 0;
        }

        .total-denda {
            font-size: 25px;
            font-weight: 700;
            color: #b45309;
        }

        .form-group {
            margin: 18px 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            box-sizing: border-box;
        }

        .info-pembayaran {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 9px;
            padding: 14px;
            margin: 15px 0;
        }

        .btn-kirim-denda {
            display: inline-block;
            width: 100%;
            border: 0;
            border-radius: 9px;
            padding: 14px;
            background: #15803d;
            color: white;
            font-weight: 700;
            cursor: pointer;
            font-size: 15px;
        }

        .btn-kembali-denda {
            display: inline-block;
            margin-top: 15px;
            color: #555;
            text-decoration: none;
        }

        .status-perhatian {
            padding: 15px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            border-radius: 9px;
            margin-top: 20px;
        }

        [hidden] {
            display: none !important;
        }
    </style>
</head>

<body>

    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="index.php">
                <span class="brand-symbol">R</span>
                <span>Rental<span>Ku</span></span>
            </a>

            <a href="denda.php" class="login-link">
                <i class="fa-solid fa-arrow-left"></i>
                Kembali ke Denda
            </a>
        </div>
    </header>

    <section class="page-hero">
        <div class="container">
            <div class="section-kicker">AREA PELANGGAN RENTALKU</div>
            <h1>Pembayaran Denda</h1>
            <p>Selesaikan pembayaran denda transaksi rental Anda.</p>
        </div>
    </section>

    <main class="page-content">
        <div class="container">
            <div class="bayar-denda-wrapper">
                <div class="bayar-denda-card">

                    <h2>Rincian Denda</h2>
                    <p>Periksa rincian denda sebelum melanjutkan pembayaran.</p>

                    <div class="rincian-denda">

                        <div class="rincian-item">
                            <span>Kode Denda</span>
                            <strong>
                                DEN-<?= (int)$denda["id_denda"] ?>
                            </strong>
                        </div>

                        <div class="rincian-item">
                            <span>Kode Rental</span>
                            <strong>
                                <?= eDendaBayar($denda["kode_rental"]) ?>
                            </strong>
                        </div>

                        <div class="rincian-item">
                            <span>Kendaraan</span>
                            <strong>
                                <?= eDendaBayar($denda["nama_kendaraan"] ?: "-") ?>
                            </strong>
                        </div>

                        <div class="rincian-item">
                            <span>Jenis Denda</span>
                            <strong>
                                <?= eDendaBayar(
                                    $jenisDenda[$denda["jenis_denda"]]
                                        ?? "Denda"
                                ) ?>
                            </strong>
                        </div>

                        <div class="rincian-item">
                            <span>Keterangan</span>
                            <strong>
                                <?= eDendaBayar($denda["keterangan"]) ?>
                            </strong>
                        </div>

                        <div class="rincian-item">
                            <span>Tanggal Denda</span>
                            <strong>
                                <?= date(
                                    "d-m-Y",
                                    strtotime($denda["dibuat_pada"])
                                ) ?>
                            </strong>
                        </div>

                        <div class="rincian-item">
                            <span>Total yang harus dibayar</span>
                            <strong class="total-denda">
                                Rp <?= number_format(
                                        (float)$denda["jumlah_denda"],
                                        0,
                                        ",",
                                        "."
                                    ) ?>
                            </strong>
                        </div>

                    </div>

                    <?php if ($statusBisaDibayar): ?>

                        <form
                            action="../proses/pembayaran_denda_proses.php"
                            method="POST"
                            enctype="multipart/form-data"
                            id="formBayarDenda">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= eDendaBayar($_SESSION["csrf_denda"]) ?>">

                            <input
                                type="hidden"
                                name="id_denda"
                                value="<?= (int)$denda["id_denda"] ?>">

                            <input
                                type="hidden"
                                name="jumlah_bayar"
                                value="<?= (float)$denda["jumlah_denda"] ?>">

                            <div class="form-group">
                                <label for="metode_pembayaran">
                                    Pilih Metode Pembayaran
                                </label>

                                <select
                                    name="metode_pembayaran"
                                    id="metode_pembayaran"
                                    required>
                                    <option value="">-- Pilih Pembayaran --</option>
                                    <option value="transfer">Transfer Bank BCA</option>
                                    <option value="qris" disabled>QRIS (Belum Tersedia)</option>
                                    <option value="tunai">Tunai kepada Petugas</option>
                                </select>
                            </div>

                            <div id="detailTransfer" class="info-pembayaran" hidden>
                                <strong>Transfer Bank BCA</strong>

                                <p>Silakan transfer sesuai nominal denda ke rekening berikut:</p>

                                <p>
                                    Bank: <strong>BCA</strong><br>
                                    Nomor Rekening:
                                    <strong id="nomorRekening">37578947563</strong><br>
                                    Atas Nama: <strong>Rentalku</strong>
                                </p>

                                <button
                                    type="button"
                                    onclick="salinRekening()"
                                    style="padding:9px 14px; border:0; border-radius:6px; cursor:pointer;">
                                    <i class="fa-solid fa-copy"></i>
                                    Salin Nomor Rekening
                                </button>
                            </div>

                            <div id="detailQris" class="info-pembayaran" hidden>
                                <strong>QRIS RentalKu</strong>

                                <div style="
                                    background:#fff;
                                    border:1px dashed #aaa;
                                    border-radius:10px;
                                    padding:25px;
                                    text-align:center;
                                    margin-top:12px;
                                ">
                                    <i class="fa-solid fa-qrcode"
                                        style="font-size:65px; color:#999;"></i>

                                    <p><strong>QRIS Belum Tersedia</strong></p>

                                    <small>
                                        QRIS resmi RentalKu belum terdaftar.
                                        Silakan gunakan Transfer Bank BCA atau Tunai.
                                    </small>
                                </div>
                            </div>
                            <div class="form-group" id="uploadBukti" hidden>
                                <label for="bukti_pembayaran">
                                    Upload Bukti Pembayaran
                                </label>

                                <input
                                    type="file"
                                    name="bukti_pembayaran"
                                    id="bukti_pembayaran"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf">

                                <small>
                                    Format JPG, PNG, WEBP, atau PDF. Maksimal 2 MB.
                                </small>
                            </div>

                            <div id="infoTunai" class="info-pembayaran" hidden>
                                <strong>Pembayaran Tunai</strong>
                                <p>
                                    Silakan lakukan pembayaran tunai kepada
                                    petugas RentalKu. Pembayaran akan diverifikasi
                                    oleh petugas.
                                </p>
                            </div>

                            <button
                                type="submit"
                                class="btn-kirim-denda"
                                id="btnBayar">
                                <i class="fa-solid fa-wallet"></i>
                                Ajukan Pembayaran Denda
                            </button>
                        </form>

                    <?php else: ?>

                        <div class="status-perhatian">
                            <strong>
                                <?php if ($denda["status_denda"] === "lunas"): ?>
                                    <i class="fa-solid fa-circle-check"></i>
                                    Denda sudah lunas.
                                <?php elseif ($denda["status_denda"] === "menunggu_verifikasi"): ?>
                                    <i class="fa-solid fa-clock"></i>
                                    Pembayaran sedang menunggu verifikasi petugas.
                                <?php else: ?>
                                    Status denda saat ini:
                                    <?= eDendaBayar($denda["status_denda"]) ?>
                                <?php endif; ?>
                            </strong>
                            <p>
                                Anda tidak dapat mengajukan pembayaran baru
                                untuk denda ini saat ini.
                            </p>
                        </div>

                    <?php endif; ?>

                    <a href="denda.php" class="btn-kembali-denda">
                        <i class="fa-solid fa-arrow-left"></i>
                        Kembali ke halaman denda
                    </a>

                </div>
            </div>
        </div>
    </main>

    <script>
        const metode = document.getElementById("metode_pembayaran");

        if (metode) {
            const detailTransfer = document.getElementById("detailTransfer");
            const detailQris = document.getElementById("detailQris");
            const uploadBukti = document.getElementById("uploadBukti");
            const buktiInput = document.getElementById("bukti_pembayaran");
            const infoTunai = document.getElementById("infoTunai");

            function aturFormPembayaran() {
                const pilihan = metode.value;

                detailTransfer.hidden = pilihan !== "transfer";
                detailQris.hidden = pilihan !== "qris";
                infoTunai.hidden = pilihan !== "tunai";

                const perluBukti =
                    pilihan === "transfer" || pilihan === "qris";

                uploadBukti.hidden = !perluBukti;
                buktiInput.required = perluBukti;
            }

            metode.addEventListener("change", aturFormPembayaran);
            aturFormPembayaran();
        }

        function salinRekening() {
            const nomor = document.getElementById("nomorRekening").textContent.trim();

            navigator.clipboard.writeText(nomor).then(() => {
                alert("Nomor rekening berhasil disalin.");
            }).catch(() => {
                alert("Tidak dapat menyalin nomor rekening.");
            });
        }
    </script>

</body>

</html>