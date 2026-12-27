
<?php
    $host = "localhost";
    $port = 3307;
    $username = "root";
    $password = "";
    $database = "rental_mobilku";

    $conn = mysqli_connect(
        $host,
        $username,
        $password,
        $database,
        $port
    );

    if (!$conn) {
        die("Koneksi database gagal: " . mysqli_connect_error());
    }

    mysqli_set_charset($conn, "utf8mb4");
?>
