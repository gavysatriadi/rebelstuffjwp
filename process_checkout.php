<?php
session_start();

// Aktifkan exception MySQLi agar error tidak silent
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: checkout.php");
    exit;
}

$name    = trim($_POST['name']    ?? '');
$phone   = trim($_POST['phone']   ?? '');
$address = trim($_POST['address'] ?? '');
$cart    = $_SESSION['cart'] ?? [];

if (empty($cart)) {
    header("Location: cart.php");
    exit;
}

if (empty($name) || empty($phone) || empty($address)) {
    echo '<script>alert("Mohon isi semua data diri terlebih dahulu."); window.history.back();</script>';
    exit;
}

// --- Koneksi Database ---
require_once 'koneksi.php';

// ----------------------------------------------------------------
// TAHAP 1: Validasi stok semua item sebelum ada yang dikurangi
//          (all-or-nothing: kalau satu gagal, batalkan semuanya)
// ----------------------------------------------------------------
$cartDetails = []; // simpan data produk untuk dipakai di tahap 2

foreach ($cart as $cartItemId => $item) {
    $productId = intval($item['product_id'] ?? 0);
    $qty       = intval($item['qty']        ?? 0);

    if ($productId <= 0 || $qty <= 0) {
        echo '<script>alert("Data keranjang tidak valid."); window.location.href="cart.php";</script>';
        $conn->close();
        exit();
    }

    $stmt = $conn->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $res     = $stmt->get_result();
    $product = $res->fetch_assoc();
    $stmt->close();

    if (!$product) {
        echo '<script>alert("Produk tidak ditemukan. Silakan perbarui keranjang."); window.location.href="cart.php";</script>';
        $conn->close();
        exit();
    }

    if ($qty > intval($product['stock'])) {
        $namaBarang = htmlspecialchars($product['name']);
        echo "<script>alert('Maaf, stok {$namaBarang} tidak mencukupi. Stok tersisa: {$product['stock']}'); window.location.href='cart.php';</script>";
        $conn->close();
        exit();
    }

    // Simpan detail untuk tahap 2
    $cartDetails[$cartItemId] = [
        'product_id'  => $productId,
        'name'        => $product['name'],
        'price'       => floatval($product['price']),
        'qty'         => $qty,
        'size'        => $item['size'] ?? '',
        'stock_now'   => intval($product['stock']),
    ];
}

// ----------------------------------------------------------------
// TAHAP 2: Kurangi stok & catat transaksi keluar
// ----------------------------------------------------------------
foreach ($cartDetails as $cartItemId => $item) {
    $productId  = $item['product_id'];
    $qty        = $item['qty'];
    $size       = $item['size'];
    $stockAfter = $item['stock_now'] - $qty;

    // Kurangi stok — gunakan WHERE stock >= qty agar aman dari race condition
    $stmt_update = $conn->prepare(
        "UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?"
    );
    $stmt_update->bind_param("iii", $qty, $productId, $qty);
    $stmt_update->execute();

    if ($stmt_update->affected_rows === 0) {
        // Stok berubah sejak validasi (race condition) — batalkan dan redirect
        $stmt_update->close();
        echo '<script>alert("Stok salah satu produk habis saat checkout. Silakan periksa keranjang kembali."); window.location.href="cart.php";</script>';
        $conn->close();
        exit();
    }
    $stmt_update->close();

    // Ambil stok terbaru setelah update
    $stmt_after = $conn->prepare("SELECT stock FROM products WHERE id = ?");
    $stmt_after->bind_param("i", $productId);
    $stmt_after->execute();
    $res_after   = $stmt_after->get_result();
    $row_after   = $res_after->fetch_assoc();
    $stmt_after->close();
    $realStockAfter = intval($row_after['stock'] ?? $stockAfter);

    // Catat transaksi stok keluar
    $note = "Pembelian via Website - " . $name . ($size ? " (Ukuran: $size)" : "");
    $stmt_trans = $conn->prepare(
        "INSERT INTO stock_transactions (product_id, type, quantity, stock_after, transaction_date, note, user_id)
         VALUES (?, 'keluar', ?, ?, CURDATE(), ?, NULL)"
    );
    $stmt_trans->bind_param("iiis", $productId, $qty, $realStockAfter, $note);
    $stmt_trans->execute();
    $stmt_trans->close();
}

$conn->close();

// ----------------------------------------------------------------
// TAHAP 3: Kosongkan keranjang & kirim ke WhatsApp
// ----------------------------------------------------------------

// Susun pesan WhatsApp
$message  = "*Pesanan Baru dari Rebelstuff* 🛒\n";
$message .= "──────────────────────\n";
$message .= "👤 Nama    : $name\n";
$message .= "📱 WhatsApp: $phone\n";
$message .= "📍 Alamat  : $address\n";
$message .= "──────────────────────\n";
$message .= "*Rincian Pesanan:*\n";

$grandTotal = 0;
$no = 1;
foreach ($cartDetails as $item) {
    $subtotal    = $item['price'] * $item['qty'];
    $grandTotal += $subtotal;
    $sizeText    = $item['size'] ? " (Ukuran: {$item['size']})" : "";
    $hargaFormat = "Rp " . number_format($item['price'], 0, ',', '.');
    $subFormat   = "Rp " . number_format($subtotal,     0, ',', '.');

    $message .= "{$no}. {$item['name']}{$sizeText}\n";
    $message .= "   {$item['qty']} x {$hargaFormat} = {$subFormat}\n";
    $no++;
}

$message .= "──────────────────────\n";
$message .= "💰 *Total: Rp " . number_format($grandTotal, 0, ',', '.') . "*\n";
$message .= "──────────────────────\n";
$message .= "Mohon segera konfirmasi pesanan ini. Terima kasih! 🙏";

// Kosongkan sesi keranjang
$_SESSION['cart'] = [];

// Redirect ke WhatsApp admin
$whatsappNumber = "6281234567890"; // Ganti dengan nomor admin
$encodedMessage = urlencode($message);
header("Location: https://wa.me/$whatsappNumber?text=$encodedMessage");
exit;
