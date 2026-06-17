<?php
session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Metode permintaan tidak valid.']);
    exit();
}

$json_data = file_get_contents('php://input');
$data = json_decode($json_data, true);

if ($data === null) {
    echo json_encode(['success' => false, 'message' => 'Data JSON tidak valid.']);
    exit();
}

$cartItemId = htmlspecialchars($data['cart_item_id'] ?? '');

if (empty($cartItemId)) {
    echo json_encode(['success' => false, 'message' => 'ID item tidak valid.']);
    exit();
}

if (isset($_SESSION['cart'][$cartItemId])) {
    unset($_SESSION['cart'][$cartItemId]);
    echo json_encode(['success' => true, 'message' => 'Item berhasil dihapus dari keranjang.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Item tidak ditemukan di keranjang.']);
}
?>
