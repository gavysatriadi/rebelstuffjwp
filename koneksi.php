<?php
$host = '127.0.0.1';     // Gunakan IP, bukan 'localhost', agar PHP konek via TCP ke Docker MySQL
$user = 'root';          // username database
$pass = '';        // password database (kosongkan jika default XAMPP)
$db   = 'rebelstuff';    // nama database kamu

// Aktifkan exception agar error database tidak silent
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = new mysqli($host, $user, $pass, $db);


// Periksa koneksi
if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error);
}
?>
