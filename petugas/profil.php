<?php
session_start();

if (!isset($_SESSION["id_user"]) || ($_SESSION["role"] ?? "") !== "petugas") {
    header("Location: ../pelanggan/login.php");
    exit;
}

require_once __DIR__ . "/../config/koneksi.php";

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$idUser = (int) $_SESSION["id_user"];
$error = "";

/* Ambil data petugas */
$stmt = mysqli_prepare($conn, "
    SELECT nama, email, no_hp, password
    FROM users
    WHERE id_user = ? AND role = 'petugas'
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $idUser);
mysqli_stmt_execute($stmt);
mysqli_stmt_bind_result($stmt, $nama, $email, $noHp, $passwordDatabase);

if (!mysqli_stmt_fetch($stmt)) {
    mysqli_stmt_close($stmt);
    die("Data petugas tidak ditemukan.");
}

mysqli_stmt_close($stmt);

$passwordDatabase = (string) ($passwordDatabase ?? "");

/* Simpan perubahan profil */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $namaBaru = trim($_POST["nama"] ?? "");
    $emailBaru = trim($_POST["email"] ?? "");
    $noHpBaru = trim($_POST["no_hp"] ?? "");

    $passwordLama = $_POST["password_lama"] ?? "";
    $passwordBaru = $_POST["password_baru"] ?? "";
    $konfirmasiPassword = $_POST["konfirmasi_password"] ?? "";

    if ($namaBaru === "" || $emailBaru === "") {
        $error = "Nama dan email wajib diisi.";
    } elseif (!filter_var($emailBaru, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } else {
        /* Cek email agar tidak digunakan akun lain */
        $cek = mysqli_prepare($conn, "
            SELECT id_user
            FROM users
            WHERE email = ? AND id_user != ?
            LIMIT 1
        ");

        mysqli_stmt_bind_param($cek, "si", $emailBaru, $idUser);
        mysqli_stmt_execute($cek);
        mysqli_stmt_store_result($cek);

        $emailDipakai = mysqli_stmt_num_rows($cek) > 0;
        mysqli_stmt_close($cek);

        if ($emailDipakai) {
            $error = "Email sudah digunakan akun lain.";
        } elseif (
            $passwordBaru !== "" ||
            $passwordLama !== "" ||
            $konfirmasiPassword !== ""
        ) {
            if (
                $passwordLama === "" ||
                $passwordBaru === "" ||
                $konfirmasiPassword === ""
            ) {
                $error = "Lengkapi semua kolom password untuk mengganti password.";
            } elseif (!password_verify($passwordLama, $passwordDatabase)) {
                $error = "Password lama yang kamu masukkan salah.";
            } elseif (strlen($passwordBaru) < 8) {
                $error = "Password baru minimal 8 karakter.";
            } elseif ($passwordBaru !== $konfirmasiPassword) {
                $error = "Konfirmasi password baru tidak cocok.";
            }
        }

        if ($error === "") {
            if ($passwordBaru !== "") {
                $passwordHash = password_hash($passwordBaru, PASSWORD_DEFAULT);

                $update = mysqli_prepare($conn, "
                    UPDATE users
                    SET nama = ?, email = ?, no_hp = ?, password = ?
                    WHERE id_user = ? AND role = 'petugas'
                ");

                mysqli_stmt_bind_param(
                    $update,
                    "ssssi",
                    $namaBaru,
                    $emailBaru,
                    $noHpBaru,
                    $passwordHash,
                    $idUser
                );
            } else {
                $update = mysqli_prepare($conn, "
                    UPDATE users
                    SET nama = ?, email = ?, no_hp = ?
                    WHERE id_user = ? AND role = 'petugas'
                ");

                mysqli_stmt_bind_param(
                    $update,
                    "sssi",
                    $namaBaru,
                    $emailBaru,
                    $noHpBaru,
                    $idUser
                );
            }

            if (mysqli_stmt_execute($update)) {
                mysqli_stmt_close($update);

                $_SESSION["nama"] = $namaBaru;
                $_SESSION["email"] = $emailBaru;

                header("Location: profil.php?pesan=berhasil");
                exit;
            } else {
                $error = "Gagal memperbarui profil. Silakan coba lagi.";
                mysqli_stmt_close($update);
            }
        }
    }

    /* Tampilkan kembali data jika validasi gagal */
    $nama = $namaBaru;
    $email = $emailBaru;
    $noHp = $noHpBaru;
}

$pesan = $_GET["pesan"] ?? "";
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Petugas - RentalKu</title>

    <link rel="stylesheet" href="../admin/css/dashboard.css">
    <link rel="stylesheet" href="../admin/css/profil.css">
    <link rel="stylesheet" href="../pelanggan/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

    <div class="layout">

        <!-- Sidebar -->
        <aside class="sidebar">

            <a class="brand" href="index.php">
                <span class="brand-symbol">R</span>
                <span>
                    Rental<span>Ku</span>
                    <small>SEWA KENDARAAN TERPERCAYA</small>
                </span>
            </a>

            <div class="role">AREA PETUGAS</div>

            <nav class="nav">
                <a href="index.php">
                    <i class="fa-solid fa-gauge-high"></i> Dashboard
                </a>

                <a href="booking.php">
                    <i class="fa-solid fa-calendar-check"></i> Booking
                </a>

                <a href="pembayaran.php">
                    <i class="fa-solid fa-wallet"></i> Pembayaran
                </a>

                <a href="pengembalian.php">
                    <i class="fa-solid fa-arrow-rotate-left"></i> Pengembalian
                </a>

                <a href="denda.php">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Denda
                </a>
            </nav>

            <div class="side-bottom">
                <a href="../proses/logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i> Keluar
                </a>
            </div>

        </aside>

        <!-- Konten utama -->
        <main class="main">

            <header class="topbar">

                <div class="topbar-title">
                    <div class="topbar-icon">
                        <i class="fa-solid fa-user"></i>
                    </div>

                    <div>
                        <h2>Profil Petugas</h2>
                        <p>Kelola informasi akun petugas RentalKu</p>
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

            <section class="profile-content">

                <div class="profile-card">

                    <div class="profile-heading">

                        <div class="profile-avatar">
                            <i class="fa-solid fa-user"></i>
                        </div>

                        <div>
                            <h3>Informasi Akun</h3>
                            <p>Perbarui informasi pribadi dan keamanan akun petugas.</p>
                        </div>

                    </div>

                    <form method="POST" action="profil.php">

                        <h4 class="profile-section-title">Informasi Pribadi</h4>

                        <div class="profile-form">

                            <div class="profile-field">
                                <label>Nama Lengkap</label>
                                <input
                                    type="text"
                                    name="nama"
                                    value="<?= e($nama) ?>"
                                    required>
                            </div>

                            <div class="profile-field">
                                <label>Email</label>
                                <input
                                    type="email"
                                    name="email"
                                    value="<?= e($email) ?>"
                                    required>
                            </div>

                            <div class="profile-field full">
                                <label>Nomor HP</label>
                                <input
                                    type="text"
                                    name="no_hp"
                                    value="<?= e($noHp) ?>"
                                    placeholder="Masukkan nomor HP">
                            </div>

                        </div>

                        <h4 class="profile-section-title">Ganti Password</h4>

                        <div class="profile-form">

                            <div class="profile-field full">
                                <label>Password Lama</label>
                                <input
                                    type="password"
                                    name="password_lama"
                                    placeholder="Masukkan password lama">
                            </div>

                            <div class="profile-field">
                                <label>Password Baru</label>
                                <input
                                    type="password"
                                    name="password_baru"
                                    placeholder="Minimal 8 karakter">
                            </div>

                            <div class="profile-field">
                                <label>Konfirmasi Password Baru</label>
                                <input
                                    type="password"
                                    name="konfirmasi_password"
                                    placeholder="Ulangi password baru">
                            </div>

                            <div class="profile-field full">
                                <span class="profile-hint">
                                    Kosongkan semua kolom password jika tidak ingin menggantinya.
                                </span>
                            </div>

                        </div>

                        <div class="profile-actions">
                            <button type="submit" class="profile-save">
                                <i class="fa-solid fa-floppy-disk"></i>
                                Simpan Perubahan
                            </button>
                        </div>

                    </form>

                </div>

            </section>

        </main>

    </div>

    <script>
        <?php if ($pesan === "berhasil"): ?>
            Swal.fire({
                icon: "success",
                title: "Berhasil!",
                text: "Profil petugas berhasil diperbarui.",
                confirmButtonColor: "#3568c8"
            });
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            Swal.fire({
                icon: "error",
                title: "Gagal!",
                text: <?= json_encode($error) ?>,
                confirmButtonColor: "#d33"
            });
        <?php endif; ?>
    </script>

</body>

</html>