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
$newQty = filter_var($data['qty'] ?? 0, FILTER_VALIDATE_INT);

if (empty($cartItemId) || $newQty <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID item atau jumlah tidak valid.']);
    exit();
}

if (!isset($_SESSION['cart'][$cartItemId])) {
    echo json_encode(['success' => false, 'message' => 'Item tidak ditemukan di keranjang.']);
    exit();
}

$productId = $_SESSION['cart'][$cartItemId]['product_id'];

// Check database stock
require_once 'koneksi.php';
$stmt = $conn->prepare("SELECT stock FROM products WHERE id = ?");
$stmt->bind_param("i", $productId);
$stmt->execute();
$result = $stmt->get_result();
$productDetails = $result->fetch_assoc();
$stmt->close();
$conn->close();

if (!$productDetails) {
    echo json_encode(['success' => false, 'message' => 'Produk tidak ditemukan.']);
    exit();
}

$pStock = isset($productDetails['stock']) ? intval($productDetails['stock']) : 0;
if ($newQty > $pStock) {
    echo json_encode([
        'success' => false,
        'message' => 'maaf barang yang anda pesan melebihi dari stok yang tersedia'
    ]);
    exit();
}

// Update quantity
$_SESSION['cart'][$cartItemId]['qty'] = $newQty;

echo json_encode([
    'success' => true,
    'message' => 'Kuantitas berhasil diperbarui.'
]);
?>
