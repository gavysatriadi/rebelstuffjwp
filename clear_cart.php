<?php
session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Metode permintaan tidak valid.']);
    exit();
}

$_SESSION['cart'] = [];

echo json_encode(['success' => true, 'message' => 'Keranjang berhasil dikosongkan.']);
?>
