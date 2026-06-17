<?php
session_start();
require_once 'koneksi.php';

$message = '';

// Pastikan pengguna sudah login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Tentukan halaman aktif dari parameter GET
$activePage = $_GET['page'] ?? 'dashboard';
$activeSection = $_GET['section'] ?? '';

// --- Fungsi Helper untuk Gambar (Cloudinary) ---
function uploadImages($files, $productId, $conn) {
    $cloudName = 'dohpfdgki';
    $apiKey = '457681439374983';
    $apiSecret = 'KQrrTLwwIEUFFT65-bzFgIiAkFM';
    $folder = 'rebelstuff';

    $uploadedImages = [];
    $fileNames = $files['name'];
    $tmpNames  = $files['tmp_name'];
    $errors    = $files['error'];
    $fileCounts = count($fileNames);

    $stmt_insert_image = $conn->prepare("INSERT INTO product_images (product_id, image_filename) VALUES (?, ?)");
    if ($stmt_insert_image === false) {
        error_log("Error preparing INSERT statement for images: " . $conn->error);
        return false;
    }

    for ($i = 0; $i < $fileCounts; $i++) {
        $fileName = basename($fileNames[$i]);
        $tmpName  = $tmpNames[$i];
        $error    = $errors[$i];

        if ($error != UPLOAD_ERR_OK || empty($fileName) || $error == UPLOAD_ERR_NO_FILE) continue;

        $uploadOk = true;
        $imageFileType = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $check = getimagesize($tmpName);
        if ($check === false) $uploadOk = false;
        if (!in_array($imageFileType, ['jpg', 'png', 'jpeg', 'gif', 'webp'])) $uploadOk = false;

        if ($uploadOk) {
            $timestamp = time();
            $signatureString = "folder=" . $folder . "&timestamp=" . $timestamp . $apiSecret;
            $signature = sha1($signatureString);

            $ch = curl_init("https://api.cloudinary.com/v1_1/" . $cloudName . "/image/upload");
            $cfile = new CURLFile($tmpName, mime_content_type($tmpName), $fileName);
            $postParams = [
                'file'      => $cfile,
                'timestamp' => $timestamp,
                'api_key'   => $apiKey,
                'folder'    => $folder,
                'signature' => $signature
            ];
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postParams);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            $response = curl_exec($ch);
            curl_close($ch);

            $result = json_decode($response, true);
            if (isset($result['secure_url'])) {
                $cloudinaryUrl = $result['secure_url'];
                $stmt_insert_image->bind_param("is", $productId, $cloudinaryUrl);
                if ($stmt_insert_image->execute()) {
                    $uploadedImages[] = $cloudinaryUrl;
                }
            }
        }
    }
    if ($stmt_insert_image) $stmt_insert_image->close();
    return $uploadedImages;
}

function getProductImages($productId, $conn) {
    $images = [];
    $stmt = $conn->prepare("SELECT image_filename FROM product_images WHERE product_id = ?");
    if ($stmt === false) return $images;
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $images[] = $row['image_filename'];
    }
    $stmt->close();
    return $images;
}

function deleteProductImages($productId, $conn) {
    $images = getProductImages($productId, $conn);
    $targetDir = "uploads/";
    foreach ($images as $imageName) {
        if (strpos($imageName, 'http') === 0) continue;
        $filePath = $targetDir . $imageName;
        if (file_exists($filePath)) unlink($filePath);
    }
    $stmt = $conn->prepare("DELETE FROM product_images WHERE product_id = ?");
    if ($stmt === false) return false;
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    if ($stmt) $stmt->close();
    return true;
}

function getStockStatus($stock, $minimum_stock) {
    // Warna stok: hijau jika >5, merah jika <5, kuning jika ==5
    if ($stock > 5) {
        $colorClass = 'bg-success';
        $label = 'Barang Tersedia';
    } elseif ($stock < 5) {
        $colorClass = 'bg-danger';
        $label = 'Barang Tidak Tersedia';
    } else { // stock == 5
        $colorClass = 'bg-warning text-dark';
        $label = '<i class="bi bi-exclamation-triangle-fill me-1"></i>Warning';
    }
    return '<span class="badge ' . $colorClass . ' px-2 py-1 rounded-pill">' . $label . '</span>';
}

// --- Handle DELETE Produk ---
if (isset($_GET['delete']) && $activePage === 'daftar_produk') {
    $id = intval($_GET['delete']);
    try {
        deleteProductImages($id, $conn);
        $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
        if ($stmt === false) throw new Exception("Gagal menyiapkan query hapus.");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            $message = "Produk berhasil dihapus!";
        } else {
            throw new Exception("Gagal menghapus produk: " . $stmt->error);
        }
        $stmt->close();
    } catch (Exception $e) {
        $message = "Gagal menghapus produk: " . $e->getMessage();
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?page=daftar_produk&message=" . urlencode($message));
    exit();
}

// --- Handle DELETE User ---
if (isset($_GET['delete_user']) && $activePage === 'manajemen_pengguna') {
    $id = intval($_GET['delete_user']);
    if ($id === (int)$_SESSION['user_id']) {
        $message = "Tidak bisa menghapus akun Anda sendiri.";
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute() ? $message = "Pengguna berhasil dihapus!" : $message = "Gagal menghapus pengguna.";
        $stmt->close();
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?page=manajemen_pengguna&message=" . urlencode($message));
    exit();
}

// --- Handle DELETE Kategori ---
if (isset($_GET['delete_kategori']) && $activePage === 'kategori_produk') {
    $id = intval($_GET['delete_kategori']);
    try {
        $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute() ? $message = "Kategori berhasil dihapus!" : $message = "Gagal menghapus kategori.";
        $stmt->close();
    } catch (Exception $e) {
        $message = "Gagal: kategori masih digunakan oleh produk.";
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?page=kategori_produk&message=" . urlencode($message));
    exit();
}

// --- Handle POST (Produk & Pengguna) ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // ===== PRODUK =====
    if (isset($_POST['form_type']) && $_POST['form_type'] === 'produk') {
        $name        = $_POST['name'] ?? '';
        $price       = intval($_POST['price'] ?? 0);
        $description = $_POST['description'] ?? '';
        $ukuran      = $_POST['ukuran'] ?? '';
        $bahan       = $_POST['bahan'] ?? '';
        $desain      = $_POST['desain'] ?? '';
        $isUpdate    = isset($_POST['update']);
        $productId   = null;

        if (empty($name) || $price < 0) {
            $message = "Nama produk dan Harga harus diisi.";
            header("Location: " . $_SERVER['PHP_SELF'] . "?page=daftar_produk&message=" . urlencode($message));
            exit();
        }

        $stock         = intval($_POST['stock'] ?? 0);
        $code          = $_POST['code'] ?? '';
        $unit          = $_POST['unit'] ?? 'pcs';
        $minimum_stock = intval($_POST['minimum_stock'] ?? 10);
        $category_id   = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? intval($_POST['category_id']) : null;

        if ($isUpdate) {
            $productId = intval($_POST['id'] ?? 0);
            
            // Get old stock before update
            $oldStock = 0;
            $stmt_old = $conn->prepare("SELECT stock FROM products WHERE id = ?");
            if ($stmt_old) {
                $stmt_old->bind_param("i", $productId);
                $stmt_old->execute();
                $res_old = $stmt_old->get_result();
                if ($row_old = $res_old->fetch_assoc()) {
                    $oldStock = intval($row_old['stock']);
                }
                $stmt_old->close();
            }

            $stmt_product = $conn->prepare("UPDATE products SET name=?, price=?, description=?, ukuran=?, bahan=?, desain=?, stock=?, code=?, unit=?, minimum_stock=?, category_id=? WHERE id=?");
            $stmt_product->bind_param("sissssissiii", $name, $price, $description, $ukuran, $bahan, $desain, $stock, $code, $unit, $minimum_stock, $category_id, $productId);
            if ($stmt_product->execute()) {
                $message = "Produk berhasil diperbarui!";
                
                // Log stock change transaction
                if ($stock != $oldStock) {
                    $diff = $stock - $oldStock;
                    $type = ($diff > 0) ? 'masuk' : 'keluar';
                    $qty = abs($diff);
                    $note = "Penyesuaian stok produk via form edit (stok awal: $oldStock, stok baru: $stock)";
                    
                    $stmt_st = $conn->prepare("INSERT INTO stock_transactions (product_id, type, quantity, stock_after, transaction_date, note, user_id) VALUES (?, ?, ?, ?, CURDATE(), ?, ?)");
                    $userId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
                    $stmt_st->bind_param("isiiss", $productId, $type, $qty, $stock, $note, $userId);
                    $stmt_st->execute();
                    $stmt_st->close();
                }
            } else {
                $message = "Gagal memperbarui: " . $stmt_product->error;
            }
            $stmt_product->close();
        } else {
            $stmt_product = $conn->prepare("INSERT INTO products (name, price, description, ukuran, bahan, desain, stock, code, unit, minimum_stock, category_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_product->bind_param("sissssissii", $name, $price, $description, $ukuran, $bahan, $desain, $stock, $code, $unit, $minimum_stock, $category_id);
            if ($stmt_product->execute()) {
                $productId = $conn->insert_id;
                $message = "Produk berhasil ditambahkan!";
                
                // Log initial stock entry if stock > 0
                if ($stock > 0) {
                    $stmt_st = $conn->prepare("INSERT INTO stock_transactions (product_id, type, quantity, stock_after, transaction_date, note, user_id) VALUES (?, 'masuk', ?, ?, CURDATE(), 'Stok awal produk baru', ?)");
                    $userId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
                    $stmt_st->bind_param("iiis", $productId, $stock, $stock, $userId);
                    $stmt_st->execute();
                    $stmt_st->close();
                }
            } else {
                $message = "Gagal menambahkan: " . $stmt_product->error;
            }
            $stmt_product->close();
        }

        if ($productId > 0 && isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
            if ($_FILES['images']['error'][0] !== UPLOAD_ERR_NO_FILE) {
                uploadImages($_FILES['images'], $productId, $conn);
            }
        }

        header("Location: " . $_SERVER['PHP_SELF'] . "?page=daftar_produk&message=" . urlencode($message));
        exit();
    }

    // ===== PENGGUNA =====
    if (isset($_POST['form_type']) && $_POST['form_type'] === 'pengguna') {
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $isUpdate = isset($_POST['update']);

        if ($isUpdate) {
            $uid = intval($_POST['id'] ?? 0);
            if (!empty($password)) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET username=?, email=?, password_hash=? WHERE id=?");
                $stmt->bind_param("sssi", $username, $email, $hash, $uid);
            } else {
                $stmt = $conn->prepare("UPDATE users SET username=?, email=? WHERE id=?");
                $stmt->bind_param("ssi", $username, $email, $uid);
            }
            $stmt->execute() ? $message = "Pengguna berhasil diperbarui!" : $message = "Gagal memperbarui pengguna.";
            $stmt->close();
        } else {
            if (empty($username) || empty($email) || empty($password)) {
                $message = "Semua field wajib diisi.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $username, $email, $hash);
                $stmt->execute() ? $message = "Pengguna berhasil ditambahkan!" : $message = "Gagal: username/email mungkin sudah terdaftar.";
                $stmt->close();
            }
        }

        header("Location: " . $_SERVER['PHP_SELF'] . "?page=manajemen_pengguna&message=" . urlencode($message));
        exit();
    }

    // ===== KATEGORI =====
    if (isset($_POST['form_type']) && $_POST['form_type'] === 'kategori') {
        $nama_kategori = trim($_POST['nama_kategori'] ?? '');
        $deskripsi_kategori = trim($_POST['deskripsi_kategori'] ?? '');
        $isUpdate = isset($_POST['update']);

        if (empty($nama_kategori)) {
            $message = "Nama kategori wajib diisi.";
        } elseif ($isUpdate) {
            $kid = intval($_POST['id'] ?? 0);
            $stmt = $conn->prepare("UPDATE categories SET name=?, description=? WHERE id=?");
            $stmt->bind_param("ssi", $nama_kategori, $deskripsi_kategori, $kid);
            $stmt->execute() ? $message = "Kategori berhasil diperbarui!" : $message = "Gagal memperbarui kategori.";
            $stmt->close();
        } else {
            $stmt = $conn->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
            $stmt->bind_param("ss", $nama_kategori, $deskripsi_kategori);
            $stmt->execute() ? $message = "Kategori berhasil ditambahkan!" : $message = "Gagal: nama kategori mungkin sudah ada.";
            $stmt->close();
        }

        header("Location: " . $_SERVER['PHP_SELF'] . "?page=kategori_produk&message=" . urlencode($message));
        exit();
    }
}

// Handle pesan redirect
if (isset($_GET['message'])) {
    $message = htmlspecialchars(urldecode($_GET['message']));
}

// --- Ambil data sesuai halaman aktif ---
$products        = [];
$allProductImages = [];
$editProduct     = null;
$editProductImages = [];
$users           = [];
$editUser        = null;
$totalProducts   = 0;
$totalUsers      = 0;

// Selalu hitung statistik untuk dashboard
$res = $conn->query("SELECT COUNT(*) as total FROM products");
if ($res) $totalProducts = $res->fetch_assoc()['total'];

// Total stok semua produk (butuh kolom 'stock' di tabel products — jalankan migration_add_tables.sql)
try {
    $res = $conn->query("SELECT COALESCE(SUM(stock), 0) as total FROM products");
    $totalStock = $res ? (int)$res->fetch_assoc()['total'] : 0;
} catch (mysqli_sql_exception $e) {
    $totalStock = 0; // kolom 'stock' belum ada, jalankan migration_add_tables.sql
}

// Total barang keluar (butuh tabel 'stock_transactions' — jalankan migration_add_tables.sql)
try {
    $res = $conn->query("SELECT COALESCE(SUM(quantity), 0) as total FROM stock_transactions WHERE type = 'keluar'");
    $totalBarangKeluar = $res ? (int)$res->fetch_assoc()['total'] : 0;
} catch (mysqli_sql_exception $e) {
    $totalBarangKeluar = 0; // tabel 'stock_transactions' belum ada, jalankan migration_add_tables.sql
}

// Total pendapatan penjualan
try {
    $res = $conn->query("SELECT COALESCE(SUM(st.quantity * p.price), 0) AS total FROM stock_transactions st JOIN products p ON st.product_id = p.id WHERE st.type = 'keluar'");
    $totalRevenue = $res ? (float)$res->fetch_assoc()['total'] : 0.0;
} catch (mysqli_sql_exception $e) {
    $totalRevenue = 0.0;
}

// Produk ditambah bulan ini
$monthStart = date('Y-m-01 00:00:00');
$monthEnd   = date('Y-m-t 23:59:59');
$res = $conn->prepare("SELECT COUNT(*) as total FROM products WHERE created_at BETWEEN ? AND ?");
$res->bind_param("ss", $monthStart, $monthEnd);
$res->execute();
$totalProdukBulanIni = $res->get_result()->fetch_assoc()['total'];
$res->close();

// Produk baru terbaru (5)
$recentProducts = [];
$res = $conn->query(
    "SELECT p.id, p.name, p.price, p.created_at, pi.image_filename
     FROM products p
     LEFT JOIN (SELECT product_id, MIN(image_filename) AS image_filename FROM product_images GROUP BY product_id) pi ON pi.product_id = p.id
     ORDER BY p.created_at DESC LIMIT 5"
);
if ($res) $recentProducts = $res->fetch_all(MYSQLI_ASSOC);

// 5 produk paling laris (total keluar terbanyak)
$cheapestProducts = [];
$res = $conn->query(
    "SELECT p.id, p.name, p.price, p.ukuran, p.stock, p.minimum_stock,
            COALESCE(SUM(CASE WHEN st.type='keluar' THEN st.quantity ELSE 0 END), 0) AS total_terjual
     FROM products p
     LEFT JOIN stock_transactions st ON st.product_id = p.id
     GROUP BY p.id
     ORDER BY total_terjual DESC LIMIT 5"
);
if ($res) $cheapestProducts = $res->fetch_all(MYSQLI_ASSOC);

// 5 produk kurang laris (total keluar paling sedikit)
$mostExpensive = [];
$res = $conn->query(
    "SELECT p.id, p.name, p.price, p.ukuran, p.stock, p.minimum_stock,
            COALESCE(SUM(CASE WHEN st.type='keluar' THEN st.quantity ELSE 0 END), 0) AS total_terjual
     FROM products p
     LEFT JOIN stock_transactions st ON st.product_id = p.id
     GROUP BY p.id
     ORDER BY total_terjual ASC LIMIT 5"
);
if ($res) $mostExpensive = $res->fetch_all(MYSQLI_ASSOC);

// Data chart: produk per hari bulan ini
$chartLabels = [];
$chartData   = [];
$daysInMonth = (int)date('t');
$yearMonth   = date('Y-m');
for ($d = 1; $d <= $daysInMonth; $d++) {
    $chartLabels[] = $d . ' ' . date('M');
    $chartData[$d]  = 0;
}
$res = $conn->query(
    "SELECT DAY(created_at) as day, COUNT(*) as cnt
     FROM products
     WHERE YEAR(created_at)=YEAR(NOW()) AND MONTH(created_at)=MONTH(NOW())
     GROUP BY DAY(created_at)"
);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $chartData[(int)$row['day']] = (int)$row['cnt'];
    }
}
$chartDataJson   = json_encode(array_values($chartData));
$chartLabelsJson = json_encode($chartLabels);

if ($activePage === 'daftar_produk') {
    $result = $conn->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.id DESC");
    if ($result) $products = $result->fetch_all(MYSQLI_ASSOC);

    $imageResult = $conn->query("SELECT product_id, image_filename FROM product_images ORDER BY product_id");
    if ($imageResult) {
        while ($row = $imageResult->fetch_assoc()) {
            $allProductImages[$row['product_id']][] = $row['image_filename'];
        }
    }

    if (isset($_GET['edit'])) {
        $id = intval($_GET['edit']);
        $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editProduct = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($editProduct) {
            $editProductImages = getProductImages($id, $conn);
        }
    }
}

if ($activePage === 'manajemen_pengguna') {
    try {
        $result = $conn->query("SELECT id, username, email, full_name, phone, created_at FROM users ORDER BY id DESC");
        if ($result) $users = $result->fetch_all(MYSQLI_ASSOC);
    } catch (mysqli_sql_exception $e) {
        // full_name/phone columns missing — run migration_add_tables.sql in phpMyAdmin
        $result = $conn->query("SELECT id, username, email, created_at FROM users ORDER BY id DESC");
        if ($result) {
            foreach ($result->fetch_all(MYSQLI_ASSOC) as $u) {
                $users[] = array_merge(['full_name' => null, 'phone' => null], $u);
            }
        }
    }

    if (isset($_GET['edit'])) {
        $id = intval($_GET['edit']);
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editUser = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

// --- Kategori ---
$categories    = [];
$editCategory  = null;
if ($activePage === 'kategori_produk' || $activePage === 'daftar_produk') {
    try {
        $result = $conn->query("SELECT c.*, COUNT(p.id) as product_count FROM categories c LEFT JOIN products p ON p.category_id = c.id GROUP BY c.id ORDER BY c.name ASC");
        if ($result) $categories = $result->fetch_all(MYSQLI_ASSOC);
    } catch (mysqli_sql_exception $e) {
        $categories = [];
    }

    if (isset($_GET['edit_kategori'])) {
        $id = intval($_GET['edit_kategori']);
        try {
            $stmt = $conn->prepare("SELECT * FROM categories WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $editCategory = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            $editCategory = null;
        }
    }
}

// --- Barang Masuk ---
$transactions_masuk = [];
if ($activePage === 'barang_masuk') {
    $res_masuk = $conn->query("SELECT st.*, p.name AS product_name, p.code AS product_code, p.unit AS product_unit, u.username AS admin_name FROM stock_transactions st JOIN products p ON st.product_id = p.id LEFT JOIN users u ON st.user_id = u.id WHERE st.type = 'masuk' ORDER BY st.id DESC");
    $transactions_masuk = $res_masuk ? $res_masuk->fetch_all(MYSQLI_ASSOC) : [];
}

// --- Barang Keluar ---
$transactions_keluar = [];
if ($activePage === 'barang_keluar') {
    $res_keluar = $conn->query("SELECT st.*, p.name AS product_name, p.code AS product_code, p.unit AS product_unit, u.username AS admin_name FROM stock_transactions st JOIN products p ON st.product_id = p.id LEFT JOIN users u ON st.user_id = u.id WHERE st.type = 'keluar' ORDER BY st.id DESC");
    $transactions_keluar = $res_keluar ? $res_keluar->fetch_all(MYSQLI_ASSOC) : [];
}

// --- Laporan ---
$report_transactions = [];
$total_transaksi = 0;
$total_barang_masuk = 0;
$total_barang_keluar = 0;

$filter_jenis = $_GET['jenis_transaksi'] ?? '';
$filter_tgl_awal = $_GET['tanggal_awal'] ?? '';
$filter_tgl_akhir = $_GET['tanggal_akhir'] ?? '';

if ($activePage === 'laporan') {
    $sql = "SELECT st.*, 
                   p.name AS product_name, 
                   p.code AS product_code, 
                   p.unit AS product_unit, 
                   c.name AS category_name, 
                   u.username AS admin_name 
            FROM stock_transactions st 
            JOIN products p ON st.product_id = p.id 
            LEFT JOIN categories c ON p.category_id = c.id
            LEFT JOIN users u ON st.user_id = u.id";

    $where_clauses = [];
    $params = [];
    $types = "";

    if (!empty($filter_jenis) && in_array($filter_jenis, ['masuk', 'keluar'])) {
        $where_clauses[] = "st.type = ?";
        $params[] = $filter_jenis;
        $types .= "s";
    }

    if (!empty($filter_tgl_awal)) {
        $where_clauses[] = "st.transaction_date >= ?";
        $params[] = $filter_tgl_awal;
        $types .= "s";
    }

    if (!empty($filter_tgl_akhir)) {
        $where_clauses[] = "st.transaction_date <= ?";
        $params[] = $filter_tgl_akhir;
        $types .= "s";
    }

    if (!empty($where_clauses)) {
        $sql .= " WHERE " . implode(" AND ", $where_clauses);
    }

    $sql .= " ORDER BY st.transaction_date DESC, st.id DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) {
            $report_transactions = $result->fetch_all(MYSQLI_ASSOC);
        }
        $stmt->close();
    }

    // Hitung ringkasan statistik
    $total_transaksi = count($report_transactions);
    foreach ($report_transactions as $tr) {
        if ($tr['type'] === 'masuk') {
            $total_barang_masuk += (int)$tr['quantity'];
        } elseif ($tr['type'] === 'keluar') {
            $total_barang_keluar += (int)$tr['quantity'];
        }
    }
}

if ($conn) $conn->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Admin - Rebelstuff</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #0f172a;
            --sidebar-hover: #1e293b;
            --sidebar-active: #334155;
            --sidebar-text: #94a3b8;
            --sidebar-active-text: #ffffff;
            --sidebar-width: 260px;
            --topbar-height: 56px;
            --card-shadow: 0 4px 20px rgba(0,0,0,0.06);
        }

        body {
            background-color: #f8fafc;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            color: #334155;
        }

        /* ===== TOPBAR ===== */
        .topbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: var(--topbar-height);
            background-color: #0f172a;
            z-index: 1050;
            display: flex;
            align-items: center;
            padding: 0 1.5rem;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px -1px rgba(0, 0, 0, 0.1);
            border-bottom: 1px solid #1e293b;
        }
        .topbar .brand {
            font-size: 1.2rem;
            font-weight: 800;
            color: #fff;
            text-decoration: none;
            letter-spacing: 1.5px;
        }
        .topbar .brand span {
            color: #fbbf24;
        }
        .topbar .ms-auto a {
            color: #cbd5e1;
            text-decoration: none;
            font-size: 0.9rem;
            transition: color 0.2s ease;
        }
        .topbar .ms-auto a:hover { color: #fff; }
        .topbar-username {
            color: #94a3b8;
            font-size: 0.85rem;
        }

        /* ===== SIDEBAR ===== */
        .sidebar {
            position: fixed;
            top: var(--topbar-height);
            left: 0;
            bottom: 0;
            width: var(--sidebar-width);
            background-color: var(--sidebar-bg);
            overflow-y: auto;
            z-index: 1040;
            padding-top: 0.5rem;
        }

        .sidebar-section {
            padding: 0.5rem 0 0.25rem;
        }
        .sidebar-section-label {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #6c757d;
            padding: 0.5rem 1.2rem 0.25rem;
            font-weight: bold;
        }

        .sidebar a.nav-link {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.55rem 1.2rem;
            color: var(--sidebar-text);
            text-decoration: none;
            font-size: 0.88rem;
            border-left: 3px solid transparent;
            transition: all 0.2s ease;
        }
        .sidebar a.nav-link:hover {
            background-color: var(--sidebar-hover);
            color: #fff;
        }
        .sidebar a.nav-link.active {
            background-color: var(--sidebar-active);
            color: var(--sidebar-active-text);
            border-left-color: #ffc107;
            font-weight: 600;
        }
        .sidebar a.nav-link i {
            font-size: 1rem;
            min-width: 20px;
        }

        /* Sub-item indented */
        .sidebar a.nav-link.sub {
            padding-left: 2.8rem;
            font-size: 0.83rem;
        }
        .sidebar a.nav-link.sub i {
            font-size: 0.75rem;
        }

        /* Collapse toggle */
        .sidebar .nav-parent {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.55rem 1.2rem;
            color: var(--sidebar-text);
            text-decoration: none;
            font-size: 0.88rem;
            border-left: 3px solid transparent;
            cursor: pointer;
            transition: all 0.2s ease;
            user-select: none;
        }
        .sidebar .nav-parent:hover {
            background-color: var(--sidebar-hover);
            color: #fff;
        }
        .sidebar .nav-parent.expanded {
            background-color: var(--sidebar-hover);
            color: #fff;
            border-left-color: #6c757d;
        }
        .sidebar .nav-parent i.arrow {
            margin-left: auto;
            font-size: 0.7rem;
            transition: transform 0.2s;
        }
        .sidebar .nav-parent.expanded i.arrow {
            transform: rotate(90deg);
        }
        .sidebar .nav-parent i.icon {
            font-size: 1rem;
            min-width: 20px;
        }

        .sidebar-divider {
            border-color: #343a40;
            margin: 0.3rem 0;
        }

        /* ===== MAIN CONTENT ===== */
        .main-content {
            margin-left: var(--sidebar-width);
            margin-top: var(--topbar-height);
            min-height: calc(100vh - var(--topbar-height));
            padding: 1.8rem;
        }

        /* ===== PAGE HEADER ===== */
        .page-header {
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #e0e0e0;
        }
        .page-header h2 {
            font-size: 1.5rem;
            font-weight: bold;
            color: #343a40;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0;
        }
        .breadcrumb {
            margin: 0;
            font-size: 0.83rem;
            background: none;
            padding: 0;
        }

        /* ===== CARDS ===== */
        .card {
            border: none;
            border-radius: 1rem;
            box-shadow: var(--card-shadow);
            background-color: #fff;
            margin-bottom: 1.5rem;
        }
        .card-body { padding: 1.5rem; }
        .card-header-custom {
            background-color: #343a40;
            color: #fff;
            border-radius: 1rem 1rem 0 0 !important;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            font-size: 0.95rem;
        }

        /* ===== STAT CARDS ===== */
        .stat-card {
            border-radius: 1rem;
            padding: 1.5rem;
            color: #fff;
            box-shadow: var(--card-shadow);
            position: relative;
            overflow: hidden;
        }
        .stat-card .stat-icon {
            font-size: 3rem;
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.25;
        }
        .stat-card h3 { font-size: 2rem; font-weight: bold; margin: 0; }
        .stat-card p  { margin: 0; font-size: 0.85rem; opacity: 0.9; }
        .stat-bg-dark  { background: linear-gradient(135deg, #343a40, #495057); }
        .stat-bg-blue  { background: linear-gradient(135deg, #2596be, #1a7a9e); }
        .stat-bg-green { background: linear-gradient(135deg, #28a745, #1e7e34); }

        /* ===== FORMS ===== */
        .form-control, .form-select {
            background-color: #e9ecef;
            border: 1px solid #ced4da;
            border-radius: 0.5rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .form-control:focus, .form-select:focus {
            border-color: #6c757d;
            box-shadow: 0 0 0 0.2rem rgba(108, 117, 125, 0.25);
            background-color: #fff;
        }
        .form-label { font-weight: 600; font-size: 0.9rem; color: #495057; }
        .form-group { margin-bottom: 1rem; }

        /* ===== BUTTONS ===== */
        .btn-dark-custom {
            background-color: #343a40; border: none;
            border-radius: 0.5rem; color: #fff;
            padding: 0.5rem 1.25rem; font-size: 0.9rem;
            transition: background-color 0.2s;
        }
        .btn-dark-custom:hover { background-color: #495057; color: #fff; }
        .btn-logout {
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            border: none;
            border-radius: 0.5rem;
            color: #0f172a !important;
            padding: 0.4rem 1rem;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.2s ease;
            box-shadow: 0 2px 4px rgba(245, 158, 11, 0.2);
            display: inline-flex;
            align-items: center;
        }
        .btn-logout:hover {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            box-shadow: 0 4px 8px rgba(245, 158, 11, 0.3);
            transform: translateY(-1px);
            color: #0f172a !important;
        }
        .btn-edit-sm  { background-color: #2596be; color: #fff; font-size: 0.8rem; padding: 3px 10px; border-radius: 0.4rem; }
        .btn-delete-sm { background-color: #dc3545; color: #fff; font-size: 0.8rem; padding: 3px 10px; border-radius: 0.4rem; }
        .btn-cancel-sm { background-color: #6c757d; color: #fff; font-size: 0.8rem; padding: 3px 10px; border-radius: 0.4rem; }

        /* ===== TABLE ===== */
        .table-admin thead th {
            background-color: #343a40;
            color: #fff;
            font-weight: 600;
            font-size: 0.85rem;
            border: none;
            padding: 0.75rem 1rem;
        }
        .table-admin tbody td {
            vertical-align: middle;
            padding: 0.65rem 1rem;
            font-size: 0.88rem;
            border-color: #f0f0f0;
        }
        .table-admin tbody tr:hover { background-color: #f8f9fa; }

        .product-thumb {
            width: 55px; height: 55px;
            object-fit: cover;
            border-radius: 0.4rem;
            border: 1px solid #ddd;
            padding: 2px;
        }
        .product-thumb-container { display: flex; flex-wrap: wrap; gap: 4px; }

        .current-images-container img {
            width: 80px; height: 80px;
            object-fit: cover;
            border-radius: 0.4rem;
            border: 1px solid #ccc;
            padding: 2px;
            margin-right: 6px;
            margin-bottom: 6px;
        }

        /* ===== ALERT ===== */
        .alert-admin {
            border-radius: 0.75rem;
            font-size: 0.9rem;
        }

        /* ===== STAT CARDS NEW ===== */
        .stat-card-new {
            background: #fff;
            border-radius: 0.75rem;
            padding: 1.25rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--card-shadow);
            border-left: 4px solid #343a40;
            transition: transform 0.15s;
        }
        .stat-card-new:hover { transform: translateY(-2px); }
        .stat-card-new.blue  { border-left-color: #2596be; }
        .stat-card-new.green { border-left-color: #28a745; }
        .stat-card-new.yellow{ border-left-color: #ffc107; }
        .stat-card-new .stat-left .stat-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #6c757d;
            margin-bottom: 0.3rem;
        }
        .stat-card-new .stat-left .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #212529;
            line-height: 1;
        }
        .stat-card-new .stat-right {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            opacity: 0.85;
        }
        .stat-card-new .stat-right.dark-bg   { background-color: rgba(52,58,64,0.12);  color: #343a40; }
        .stat-card-new .stat-right.blue-bg   { background-color: rgba(37,150,190,0.12); color: #2596be; }
        .stat-card-new .stat-right.green-bg  { background-color: rgba(40,167,69,0.12);  color: #28a745; }
        .stat-card-new .stat-right.yellow-bg { background-color: rgba(255,193,7,0.15);  color: #e0a800; }

        /* ===== CHART CARD ===== */
        .chart-card {
            background: #fff;
            border-radius: 0.75rem;
            box-shadow: var(--card-shadow);
            padding: 1.25rem 1.5rem;
        }
        .chart-card .chart-title {
            font-weight: 700;
            font-size: 0.95rem;
            color: #212529;
            margin-bottom: 0.25rem;
        }
        .chart-card .chart-subtitle {
            font-size: 0.78rem;
            color: #6c757d;
            margin-bottom: 1rem;
        }

        /* ===== RECENT LIST ===== */
        .recent-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 0;
            border-bottom: 1px solid #f0f0f0;
        }
        .recent-item:last-child { border-bottom: none; }
        .recent-item .recent-thumb {
            width: 44px;
            height: 44px;
            border-radius: 0.4rem;
            object-fit: cover;
            border: 1px solid #e0e0e0;
            flex-shrink: 0;
        }
        .recent-item .recent-thumb-placeholder {
            width: 44px;
            height: 44px;
            border-radius: 0.4rem;
            background: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #adb5bd;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        .recent-item .ri-name {
            font-size: 0.88rem;
            font-weight: 600;
            color: #212529;
            margin-bottom: 1px;
        }
        .recent-item .ri-meta {
            font-size: 0.75rem;
            color: #6c757d;
        }
        .recent-item .ri-price {
            margin-left: auto;
            font-size: 0.85rem;
            font-weight: 700;
            color: #2596be;
            white-space: nowrap;
        }

        /* ===== BOTTOM TABLES ===== */
        .section-card {
            background: #fff;
            border-radius: 0.75rem;
            box-shadow: var(--card-shadow);
            overflow: hidden;
        }
        .section-card .sc-header {
            padding: 0.85rem 1.25rem;
            background-color: #343a40;
            color: #fff;
            font-weight: 700;
            font-size: 0.88rem;
        }
        .section-card .sc-subheader {
            padding: 0.4rem 1.25rem;
            background-color: #f8f9fa;
            font-size: 0.75rem;
            color: #6c757d;
            border-bottom: 1px solid #e0e0e0;
        }
        .section-card table thead th {
            background-color: #f8f9fa;
            color: #6c757d;
            font-size: 0.77rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0.6rem 1rem;
            border: none;
        }
        .section-card table tbody td {
            padding: 0.6rem 1rem;
            font-size: 0.84rem;
            vertical-align: middle;
            border-color: #f0f0f0;
        }
        .section-card table tbody tr:hover { background-color: #f8fbfd; }
        .badge-tersedia  { background-color: #d4edda; color: #155724; border-radius: 0.3rem; padding: 3px 8px; font-size: 0.75rem; font-weight:600; }
        .badge-terbatas  { background-color: #fff3cd; color: #856404; border-radius: 0.3rem; padding: 3px 8px; font-size: 0.75rem; font-weight:600; }

        /* ===== PLACEHOLDER PAGES ===== */
        .placeholder-page {
            text-align: center;
            padding: 4rem 2rem;
            color: #adb5bd;
        }
        .placeholder-page i { font-size: 4rem; display: block; margin-bottom: 1rem; }
        .placeholder-page h4 { color: #6c757d; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.3s; }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; }
        }
    </style>
</head>
<body>

<!-- ========== TOPBAR ========== -->
<div class="topbar">
    <button class="btn btn-sm btn-outline-secondary me-2 d-md-none" id="sidebarToggle">
        <i class="bi bi-list"></i>
    </button>
    <a href="?page=dashboard" class="brand">REBEL<span>STUFF</span></a>
    <div class="ms-auto d-flex align-items-center gap-3">
        <span class="topbar-username d-none d-sm-inline">
            <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?>
        </span>
        <a href="home.php" target="_blank">
            <i class="bi bi-globe me-1"></i>Lihat Toko
        </a>
        <a href="logout.php" class="btn btn-logout btn-sm">
            <i class="bi bi-box-arrow-right me-1"></i>Logout
        </a>
    </div>
</div>

<!-- ========== SIDEBAR ========== -->
<nav class="sidebar" id="sidebar">

    <!-- Dashboard -->
    <div class="sidebar-section">
        <a href="?page=dashboard" class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2 icon"></i> Dashboard
        </a>
    </div>

    <hr class="sidebar-divider">

    <!-- Persediaan Barang -->
    <div class="sidebar-section">
        <div class="sidebar-section-label">Persediaan Barang</div>
        <div class="nav-parent <?= in_array($activePage, ['barang_masuk','barang_keluar']) ? 'expanded' : '' ?>"
             data-bs-toggle="collapse" data-bs-target="#collapseBarang" 
             aria-expanded="<?= in_array($activePage, ['barang_masuk','barang_keluar']) ? 'true' : 'false' ?>">
            <i class="bi bi-box-seam icon"></i>
            Persediaan Barang
            <i class="bi bi-chevron-right arrow"></i>
        </div>
        <div class="collapse <?= in_array($activePage, ['barang_masuk','barang_keluar']) ? 'show' : '' ?>" id="collapseBarang">
            <a href="?page=barang_masuk" class="nav-link sub <?= $activePage === 'barang_masuk' ? 'active' : '' ?>">
                <i class="bi bi-arrow-down-circle icon"></i> Form Barang Masuk
            </a>
            <a href="?page=barang_keluar" class="nav-link sub <?= $activePage === 'barang_keluar' ? 'active' : '' ?>">
                <i class="bi bi-arrow-up-circle icon"></i> Form Barang Keluar
            </a>
        </div>
    </div>

    <hr class="sidebar-divider">

    <!-- Master -->
    <div class="sidebar-section">
        <div class="sidebar-section-label">Master</div>

        <!-- Kategori Produk -->
        <div class="nav-parent <?= $activePage === 'kategori_produk' ? 'expanded' : '' ?>"
             data-bs-toggle="collapse" data-bs-target="#collapseKategori"
             aria-expanded="<?= $activePage === 'kategori_produk' ? 'true' : 'false' ?>">
            <i class="bi bi-tags icon"></i>
            Kategori Produk
            <i class="bi bi-chevron-right arrow"></i>
        </div>
        <div class="collapse <?= $activePage === 'kategori_produk' ? 'show' : '' ?>" id="collapseKategori">
            <a href="?page=kategori_produk&section=tambah" class="nav-link sub <?= ($activePage === 'kategori_produk' && $activeSection === 'tambah') ? 'active' : '' ?>">
                <i class="bi bi-plus-circle icon"></i> Tambah
            </a>
            <a href="?page=kategori_produk&section=detail" class="nav-link sub <?= ($activePage === 'kategori_produk' && $activeSection === 'detail') ? 'active' : '' ?>">
                <i class="bi bi-list-ul icon"></i> Detail
            </a>
        </div>

        <!-- Daftar Produk -->
        <div class="nav-parent <?= $activePage === 'daftar_produk' ? 'expanded' : '' ?>"
             data-bs-toggle="collapse" data-bs-target="#collapseProduk"
             aria-expanded="<?= $activePage === 'daftar_produk' ? 'true' : 'false' ?>">
            <i class="bi bi-bag icon"></i>
            Daftar Produk
            <i class="bi bi-chevron-right arrow"></i>
        </div>
        <div class="collapse <?= $activePage === 'daftar_produk' ? 'show' : '' ?>" id="collapseProduk">
            <a href="?page=daftar_produk&section=tambah" class="nav-link sub <?= ($activePage === 'daftar_produk' && $activeSection === 'tambah') ? 'active' : '' ?>">
                <i class="bi bi-plus-circle icon"></i> Tambah
            </a>
            <a href="?page=daftar_produk" class="nav-link sub <?= ($activePage === 'daftar_produk' && $activeSection === '') ? 'active' : '' ?>">
                <i class="bi bi-list-ul icon"></i> Detail / Edit
            </a>
        </div>

        <!-- Manajemen Pengguna -->
        <div class="nav-parent <?= $activePage === 'manajemen_pengguna' ? 'expanded' : '' ?>"
             data-bs-toggle="collapse" data-bs-target="#collapseUser"
             aria-expanded="<?= $activePage === 'manajemen_pengguna' ? 'true' : 'false' ?>">
            <i class="bi bi-people icon"></i>
            Manajemen Pengguna
            <i class="bi bi-chevron-right arrow"></i>
        </div>
        <div class="collapse <?= $activePage === 'manajemen_pengguna' ? 'show' : '' ?>" id="collapseUser">
            <a href="?page=manajemen_pengguna&section=tambah" class="nav-link sub <?= ($activePage === 'manajemen_pengguna' && $activeSection === 'tambah') ? 'active' : '' ?>">
                <i class="bi bi-person-plus icon"></i> Tambah
            </a>
            <a href="?page=manajemen_pengguna" class="nav-link sub <?= ($activePage === 'manajemen_pengguna' && $activeSection === '') ? 'active' : '' ?>">
                <i class="bi bi-person-lines-fill icon"></i> Detail / Edit
            </a>
        </div>
    </div>

    <hr class="sidebar-divider">

    <!-- Laporan -->
    <div class="sidebar-section">
        <div class="sidebar-section-label">Laporan</div>
        <a href="?page=laporan" class="nav-link <?= $activePage === 'laporan' ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line icon"></i> Laporan
        </a>
    </div>

</nav>

<!-- ========== MAIN CONTENT ========== -->
<div class="main-content">

    <?php if ($message): ?>
    <div class="alert alert-<?= str_starts_with($message,'Gagal') || str_starts_with($message,'Tidak') ? 'danger' : 'success' ?> alert-dismissible fade show alert-admin" role="alert">
        <i class="bi bi-<?= str_starts_with($message,'Gagal') || str_starts_with($message,'Tidak') ? 'exclamation-triangle' : 'check-circle' ?> me-2"></i>
        <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>


    <?php
    // ================================================================
    // DASHBOARD
    // ================================================================
    if ($activePage === 'dashboard'): ?>

    <!-- Page Header -->
    <div class="page-header">
        <h2><i class="bi bi-speedometer2 me-2"></i>Dashboard</h2>
        <p class="text-muted mb-0" style="font-size:0.88rem;">Ringkasan produk, transaksi, dan kondisi toko Rebelstuff saat ini.</p>
    </div>

    <!-- ===== 5 STAT CARDS ===== -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-lg">
            <div class="stat-card-new">
                <div class="stat-left">
                    <div class="stat-label">Total Produk</div>
                    <div class="stat-value"><?= $totalProducts ?></div>
                </div>
                <div class="stat-right dark-bg"><i class="bi bi-bag"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg">
            <div class="stat-card-new blue">
                <div class="stat-left">
                    <div class="stat-label">Total Stok</div>
                    <div class="stat-value"><?= $totalStock ?></div>
                </div>
                <div class="stat-right blue-bg"><i class="bi bi-boxes"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg">
            <div class="stat-card-new green">
                <div class="stat-left">
                    <div class="stat-label">Produk Baru</div>
                    <div class="stat-value"><?= $totalProdukBulanIni ?></div>
                </div>
                <div class="stat-right green-bg"><i class="bi bi-box-arrow-in-down"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-lg">
            <div class="stat-card-new yellow">
                <div class="stat-left">
                    <div class="stat-label">Barang Keluar</div>
                    <div class="stat-value"><?= $totalBarangKeluar ?></div>
                </div>
                <div class="stat-right yellow-bg"><i class="bi bi-box-arrow-up"></i></div>
            </div>
        </div>
        <div class="col-6 col-md-6 col-lg">
            <div class="stat-card-new green" style="border-left-color: #198754;">
                <div class="stat-left">
                    <div class="stat-label">Total Pendapatan</div>
                    <div class="stat-value" style="font-size: 1.4rem; font-weight: 700;">Rp <?= number_format($totalRevenue, 0, ',', '.') ?></div>
                </div>
                <div class="stat-right" style="background-color: rgba(25,135,84,0.12); color: #198754;"><i class="bi bi-cash-coin"></i></div>
            </div>
        </div>
    </div>

    <!-- ===== CHART + AKTIVITAS TERBARU ===== -->
    <div class="row g-3 mb-3">
        <!-- Chart -->
        <div class="col-lg-7">
            <div class="chart-card">
                <div class="chart-title">Grafik Produk Ditambahkan Bulan Ini</div>
                <div class="chart-subtitle">Jumlah produk baru per hari — <?= date('F Y') ?></div>
                <canvas id="dashChart" height="130"></canvas>
            </div>
        </div>

        <!-- Aktivitas Terbaru -->
        <div class="col-lg-5">
            <div class="section-card" style="height:100%;">
                <div class="sc-header"><i class="bi bi-clock-history me-2"></i>Produk Terbaru</div>
                <div class="sc-subheader">5 produk yang terakhir ditambahkan.</div>
                <div style="padding: 0 1.25rem;">
                    <?php if (!empty($recentProducts)): ?>
                        <?php foreach ($recentProducts as $rp): ?>
                        <div class="recent-item">
                            <?php if (!empty($rp['image_filename'])): ?>
                                <img src="<?= (strpos($rp['image_filename'],'http') === 0) ? htmlspecialchars($rp['image_filename']) : 'uploads/' . htmlspecialchars($rp['image_filename']) ?>"
                                     class="recent-thumb" alt="">
                            <?php else: ?>
                                <div class="recent-thumb-placeholder"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                            <div style="min-width:0;">
                                <div class="ri-name text-truncate"><?= htmlspecialchars($rp['name']) ?></div>
                                <div class="ri-meta"><?= date('d-m-Y', strtotime($rp['created_at'])) ?> &mdash; Admin</div>
                            </div>
                            <div class="ri-price">Rp <?= number_format($rp['price'], 0, ',', '.') ?></div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center text-muted py-4" style="font-size:0.85rem;">Belum ada produk.</div>
                    <?php endif; ?>
                </div>
                <div style="padding: 1rem 1.25rem 1.25rem;">
                    <a href="?page=daftar_produk" class="btn btn-dark-custom w-100 btn-sm">
                        <i class="bi bi-list-ul me-1"></i>Lihat Semua Produk
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ===== 5 PRODUK PALING LARIS + KURANG LARIS ===== -->
    <div class="row g-3">
        <!-- Paling Laris -->
        <div class="col-lg-6">
            <div class="section-card">
                <div class="sc-header"><i class="bi bi-fire me-2"></i>5 Produk Paling Laris</div>
                <div class="sc-subheader">Produk dengan total penjualan terbanyak.</div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th>Ukuran</th>
                                <th>Total Terjual</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($cheapestProducts)): ?>
                                <?php foreach ($cheapestProducts as $cp): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight:600;font-size:0.84rem;"><?= htmlspecialchars($cp['name']) ?></div>
                                        <div style="font-size:0.72rem;color:#adb5bd;">ID-<?= $cp['id'] ?></div>
                                    </td>
                                    <td><?= !empty($cp['ukuran']) ? htmlspecialchars($cp['ukuran']) : '<span class="text-muted">-</span>' ?></td>
                                    <td>
                                        <span style="font-weight:700;color:#198754;">
                                            <?= intval($cp['total_terjual']) ?> pcs
                                        </span>
                                    </td>
                                    <td><?= getStockStatus($cp['stock'], $cp['minimum_stock']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="text-center text-muted py-3"><i class="bi bi-inbox d-block mb-1" style="font-size:1.5rem;"></i>Belum ada data produk.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Kurang Laris -->
        <div class="col-lg-6">
            <div class="section-card">
                <div class="sc-header"><i class="bi bi-graph-down-arrow me-2"></i>5 Produk Kurang Laris</div>
                <div class="sc-subheader">Produk dengan total penjualan paling sedikit.</div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th>Ukuran</th>
                                <th>Total Terjual</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($mostExpensive)): ?>
                                <?php foreach ($mostExpensive as $ep): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight:600;font-size:0.84rem;"><?= htmlspecialchars($ep['name']) ?></div>
                                        <div style="font-size:0.72rem;color:#adb5bd;">ID-<?= $ep['id'] ?></div>
                                    </td>
                                    <td><?= !empty($ep['ukuran']) ? htmlspecialchars($ep['ukuran']) : '<span class="text-muted">-</span>' ?></td>
                                    <td>
                                        <span style="font-weight:700;color:#6c757d;">
                                            <?= intval($ep['total_terjual']) ?> pcs
                                        </span>
                                    </td>
                                    <td><?= getStockStatus($ep['stock'], $ep['minimum_stock']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="text-center text-muted py-3"><i class="bi bi-inbox d-block mb-1" style="font-size:1.5rem;"></i>Belum ada data produk.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>


    <?php
    // ================================================================
    // DAFTAR PRODUK
    // ================================================================
    elseif ($activePage === 'daftar_produk'):
        $showForm = ($activeSection === 'tambah') || isset($editProduct);
    ?>

    <div class="page-header">
        <h2><i class="bi bi-bag me-2"></i><?= isset($editProduct) ? 'Edit Produk' : ($showForm ? 'Tambah Produk' : 'Daftar Produk') ?></h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item">Master</li>
                <li class="breadcrumb-item active">Daftar Produk</li>
                <?php if ($showForm): ?><li class="breadcrumb-item active"><?= isset($editProduct) ? 'Edit' : 'Tambah' ?></li><?php endif; ?>
            </ol>
        </nav>
    </div>

    <?php if ($showForm): ?>
    <!-- ===== FORM TAMBAH / EDIT PRODUK ===== -->
    <div class="card">
        <div class="card-header-custom">
            <i class="bi bi-<?= isset($editProduct) ? 'pencil-square' : 'plus-circle' ?> me-2"></i>
            <?= isset($editProduct) ? 'Edit Produk: ' . htmlspecialchars($editProduct['name']) : 'Tambah Produk Baru' ?>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="form_type" value="produk">
                <?php if (isset($editProduct)): ?>
                    <input type="hidden" name="update" value="1">
                    <input type="hidden" name="id" value="<?= $editProduct['id'] ?>">
                <?php endif; ?>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Nama Produk <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   value="<?= isset($editProduct) ? htmlspecialchars($editProduct['name']) : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Kode Produk <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control" placeholder="Contoh: B-01"
                                   value="<?= isset($editProduct['code']) ? htmlspecialchars($editProduct['code']) : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Harga (Rp) <span class="text-danger">*</span></label>
                            <input type="number" name="price" class="form-control" min="0"
                                   value="<?= isset($editProduct) ? $editProduct['price'] : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Kategori</label>
                            <select name="category_id" class="form-select">
                                <option value="">-- Tanpa Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= (isset($editProduct) && isset($editProduct['category_id']) && $editProduct['category_id'] == $cat['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Satuan / Unit <span class="text-danger">*</span></label>
                            <input type="text" name="unit" class="form-control" placeholder="Contoh: pcs, box"
                                   value="<?= isset($editProduct['unit']) ? htmlspecialchars($editProduct['unit']) : 'pcs' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Ukuran <small class="text-muted">(pisah dengan koma, contoh: S, M, L)</small></label>
                            <input type="text" name="ukuran" class="form-control" placeholder="S, M, L, XL"
                                   value="<?= isset($editProduct) ? htmlspecialchars($editProduct['ukuran']) : '' ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Bahan</label>
                            <input type="text" name="bahan" class="form-control" placeholder="Contoh: Cotton combed 30s"
                                   value="<?= isset($editProduct) ? htmlspecialchars($editProduct['bahan']) : '' ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Stok <span class="text-danger">*</span></label>
                            <input type="number" name="stock" class="form-control" min="0"
                                   value="<?= isset($editProduct['stock']) ? intval($editProduct['stock']) : '0' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Batas Minimum Stok <span class="text-danger">*</span></label>
                            <input type="number" name="minimum_stock" class="form-control" min="0"
                                   value="<?= isset($editProduct['minimum_stock']) ? intval($editProduct['minimum_stock']) : '10' ?>" required>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label class="form-label">Deskripsi Singkat</label>
                            <textarea name="description" class="form-control" rows="3"><?= isset($editProduct) ? htmlspecialchars($editProduct['description']) : '' ?></textarea>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label class="form-label">Penjelasan Desain</label>
                            <textarea name="desain" class="form-control" rows="3"><?= isset($editProduct) ? htmlspecialchars($editProduct['desain']) : '' ?></textarea>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-group">
                            <label class="form-label">Unggah Gambar <small class="text-muted">(bisa lebih dari satu)</small></label>
                            <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
                            <?php if (isset($editProduct) && !empty($editProductImages)): ?>
                            <div class="mt-3 current-images-container">
                                <label class="form-label">Gambar Saat Ini:</label><br>
                                <?php foreach ($editProductImages as $imgName): ?>
                                    <img src="<?= (strpos($imgName,'http') === 0) ? htmlspecialchars($imgName) : 'uploads/' . htmlspecialchars($imgName) ?>"
                                         alt="Gambar Produk">
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 mt-2">
                    <button type="submit" class="btn btn-dark-custom">
                        <i class="bi bi-save me-1"></i><?= isset($editProduct) ? 'Perbarui Produk' : 'Simpan Produk' ?>
                    </button>
                    <a href="?page=daftar_produk" class="btn btn-outline-secondary">
                        <i class="bi bi-x-circle me-1"></i>Batal
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- ===== DAFTAR TABEL PRODUK ===== -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="text-muted" style="font-size:0.88rem;">Total: <?= count($products) ?> produk</span>
        <a href="?page=daftar_produk&section=tambah" class="btn btn-dark-custom btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Tambah Produk
        </a>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-admin table-hover mb-0">
                    <thead>
                        <tr>
                            <th style="width:100px;">Gambar</th>
                            <th>Nama Produk</th>
                            <th>Kategori</th>
                            <th>Harga</th>
                            <th>Ukuran</th>
                            <th>Stok</th>
                            <th>Keterangan</th>
                            <th style="width:140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product): ?>
                        <tr>
                            <td>
                                <div class="product-thumb-container">
                                <?php
                                $pImgs = $allProductImages[$product['id']] ?? [];
                                if (!empty($pImgs)):
                                    foreach (array_slice($pImgs, 0, 2) as $imgName): ?>
                                        <img src="<?= (strpos($imgName,'http') === 0) ? htmlspecialchars($imgName) : 'uploads/' . htmlspecialchars($imgName) ?>"
                                             class="product-thumb" alt="<?= htmlspecialchars($product['name']) ?>">
                                    <?php endforeach;
                                else: ?>
                                    <span class="text-muted" style="font-size:0.75rem;">No image</span>
                                <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <strong><?= htmlspecialchars($product['name']) ?></strong>
                                <?php if (!empty($product['code'])): ?>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($product['code']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($product['category_name'] ?: '—') ?></span></td>
                            <td>Rp <?= number_format($product['price'], 0, ',', '.') ?></td>
                            <td><?= !empty($product['ukuran']) ? htmlspecialchars($product['ukuran']) : '<span class="text-muted">-</span>' ?></td>
                            <td>
                                <?php
                                    $s = isset($product['stock']) ? intval($product['stock']) : 0;
                                    $u = htmlspecialchars($product['unit'] ?: 'pcs');
                                    if ($s > 5)      $stockColor = '#198754'; // hijau
                                    elseif ($s < 5)  $stockColor = '#dc3545'; // merah
                                    else             $stockColor = '#856404'; // kuning gelap (kontras)
                                    $stockBg = $s > 5 ? '#d1e7dd' : ($s < 5 ? '#f8d7da' : '#fff3cd');
                                ?>
                                <span style="
                                    display:inline-block;
                                    padding:3px 10px;
                                    border-radius:50px;
                                    font-weight:700;
                                    font-size:0.88rem;
                                    color:<?= $stockColor ?>;
                                    background:<?= $stockBg ?>;
                                    border:1.5px solid <?= $stockColor ?>;
                                ">
                                    <?= $s ?> <?= $u ?>
                                </span>
                            </td>
                            <td>
                                <?= getStockStatus(isset($product['stock']) ? intval($product['stock']) : 0, isset($product['minimum_stock']) ? intval($product['minimum_stock']) : 10) ?>
                            </td>
                            <td>
                                <a href="?page=daftar_produk&edit=<?= $product['id'] ?>" class="btn btn-edit-sm me-1">
                                    <i class="bi bi-pencil"></i> Edit
                                </a>
                                <a href="?page=daftar_produk&delete=<?= $product['id'] ?>"
                                   class="btn btn-delete-sm"
                                   onclick="return confirm('Hapus produk beserta semua gambarnya?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($products)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada produk.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>


    <?php
    // ================================================================
    // MANAJEMEN PENGGUNA
    // ================================================================
    elseif ($activePage === 'manajemen_pengguna'):
        $showUserForm = ($activeSection === 'tambah') || isset($editUser);
    ?>

    <div class="page-header">
        <h2><i class="bi bi-people me-2"></i><?= isset($editUser) ? 'Edit Pengguna' : ($showUserForm ? 'Tambah Pengguna' : 'Manajemen Pengguna') ?></h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item">Master</li>
                <li class="breadcrumb-item active">Manajemen Pengguna</li>
                <?php if ($showUserForm): ?><li class="breadcrumb-item active"><?= isset($editUser) ? 'Edit' : 'Tambah' ?></li><?php endif; ?>
            </ol>
        </nav>
    </div>

    <?php if ($showUserForm): ?>
    <!-- ===== FORM TAMBAH / EDIT PENGGUNA ===== -->
    <div class="card">
        <div class="card-header-custom">
            <i class="bi bi-<?= isset($editUser) ? 'pencil-square' : 'person-plus' ?> me-2"></i>
            <?= isset($editUser) ? 'Edit Pengguna: ' . htmlspecialchars($editUser['username']) : 'Tambah Pengguna Baru' ?>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="form_type" value="pengguna">
                <?php if (isset($editUser)): ?>
                    <input type="hidden" name="update" value="1">
                    <input type="hidden" name="id" value="<?= $editUser['id'] ?>">
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" placeholder="Masukkan username"
                                   value="<?= isset($editUser) ? htmlspecialchars($editUser['username']) : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" placeholder="Masukkan email"
                                   value="<?= isset($editUser) ? htmlspecialchars($editUser['email']) : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Password <?= isset($editUser) ? '<small class="text-muted">(kosongkan jika tidak diubah)</small>' : '<span class="text-danger">*</span>' ?></label>
                            <input type="password" name="password" class="form-control"
                                   <?= !isset($editUser) ? 'required' : '' ?> placeholder="<?= isset($editUser) ? 'Kosongkan jika tidak diubah' : 'Masukkan password' ?>">
                        </div>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-2">
                    <button type="submit" class="btn btn-dark-custom">
                        <i class="bi bi-save me-1"></i><?= isset($editUser) ? 'Perbarui Pengguna' : 'Simpan Pengguna' ?>
                    </button>
                    <a href="?page=manajemen_pengguna" class="btn btn-outline-secondary">
                        <i class="bi bi-x-circle me-1"></i>Batal
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- ===== TABEL DAFTAR PENGGUNA ===== -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="text-muted" style="font-size:0.88rem;">Total: <?= count($users) ?> pengguna</span>
        <a href="?page=manajemen_pengguna&section=tambah" class="btn btn-dark-custom btn-sm">
            <i class="bi bi-person-plus me-1"></i>Tambah Pengguna
        </a>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-admin table-hover mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Terdaftar</th>
                            <th style="width:140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= $user['id'] ?></td>
                            <td>
                                <strong><?= htmlspecialchars($user['username']) ?></strong>
                                <?php if ($user['id'] == $_SESSION['user_id']): ?>
                                    <span class="badge bg-warning text-dark ms-1" style="font-size:0.7rem;">Anda</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($user['email']) ?></td>
                            <td><?= date('d M Y', strtotime($user['created_at'])) ?></td>
                            <td>
                                <a href="?page=manajemen_pengguna&edit=<?= $user['id'] ?>" class="btn btn-edit-sm me-1">
                                    <i class="bi bi-pencil"></i> Edit
                                </a>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <a href="?page=manajemen_pengguna&delete_user=<?= $user['id'] ?>"
                                   class="btn btn-delete-sm"
                                   onclick="return confirm('Hapus pengguna ini?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($users)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada pengguna.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>


    <?php
    // ================================================================
    // KATEGORI PRODUK
    // ================================================================
    elseif ($activePage === 'kategori_produk'):
        $showKatForm = ($activeSection === 'tambah') || isset($editCategory);
    ?>

    <div class="page-header">
        <h2><i class="bi bi-tags me-2"></i><?= isset($editCategory) ? 'Edit Kategori' : ($showKatForm ? 'Tambah Kategori' : 'Kategori Produk') ?></h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item">Master</li>
                <li class="breadcrumb-item active">Kategori Produk</li>
                <?php if ($showKatForm): ?><li class="breadcrumb-item active"><?= isset($editCategory) ? 'Edit' : 'Tambah' ?></li><?php endif; ?>
            </ol>
        </nav>
    </div>

    <?php if ($showKatForm): ?>
    <!-- ===== FORM TAMBAH / EDIT KATEGORI ===== -->
    <div class="card">
        <div class="card-header-custom">
            <i class="bi bi-<?= isset($editCategory) ? 'pencil-square' : 'plus-circle' ?> me-2"></i>
            <?= isset($editCategory) ? 'Edit Kategori: ' . htmlspecialchars($editCategory['name']) : 'Tambah Kategori Baru' ?>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="form_type" value="kategori">
                <?php if (isset($editCategory)): ?>
                    <input type="hidden" name="update" value="1">
                    <input type="hidden" name="id" value="<?= $editCategory['id'] ?>">
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                            <input type="text" name="nama_kategori" class="form-control"
                                   placeholder="contoh: Baju, Celana, Sepatu ..."
                                   value="<?= isset($editCategory) ? htmlspecialchars($editCategory['name']) : '' ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">Deskripsi <small class="text-muted">(opsional)</small></label>
                            <input type="text" name="deskripsi_kategori" class="form-control"
                                   placeholder="Deskripsi singkat kategori"
                                   value="<?= isset($editCategory) ? htmlspecialchars($editCategory['description'] ?? '') : '' ?>">
                        </div>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-dark-custom">
                        <i class="bi bi-save me-1"></i><?= isset($editCategory) ? 'Perbarui Kategori' : 'Simpan Kategori' ?>
                    </button>
                    <a href="?page=kategori_produk" class="btn btn-outline-secondary">
                        <i class="bi bi-x-circle me-1"></i>Batal
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- ===== TABEL DAFTAR KATEGORI ===== -->

    <?php if (empty($categories)): ?>
    <!-- Belum ada tabel categories → tampilkan panduan -->
    <div class="card mb-3">
        <div class="card-body">
            <div class="alert alert-warning mb-0">
                <i class="bi bi-exclamation-triangle me-2"></i>
                <strong>Tabel <code>categories</code> belum ada.</strong>
                Jalankan file <code>migration_add_tables.sql</code> di phpMyAdmin terlebih dahulu,
                lalu refresh halaman ini.
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="text-muted" style="font-size:0.88rem;">Total: <?= count($categories) ?> kategori</span>
        <a href="?page=kategori_produk&section=tambah" class="btn btn-dark-custom btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Tambah Kategori
        </a>
    </div>

    <div class="section-card">
        <div class="sc-header"><i class="bi bi-tags me-2"></i>Daftar Kategori Produk</div>
        <div class="sc-subheader">Kelola kategori untuk mengklasifikasikan produk Rebelstuff.</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width:50px;">#</th>
                        <th>Nama Kategori</th>
                        <th>Deskripsi</th>
                        <th style="width:100px;">Produk</th>
                        <th style="width:140px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($categories)): ?>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><?= $cat['id'] ?></td>
                            <td>
                                <strong style="font-size:0.9rem;"><?= htmlspecialchars($cat['name']) ?></strong>
                            </td>
                            <td style="font-size:0.84rem;color:#6c757d;">
                                <?= !empty($cat['description']) ? htmlspecialchars($cat['description']) : '<span class="text-muted">—</span>' ?>
                            </td>
                            <td>
                                <span class="badge-tersedia"><?= $cat['product_count'] ?> produk</span>
                            </td>
                            <td>
                                <a href="?page=kategori_produk&edit_kategori=<?= $cat['id'] ?>" class="btn btn-edit-sm me-1">
                                    <i class="bi bi-pencil"></i> Edit
                                </a>
                                <a href="?page=kategori_produk&delete_kategori=<?= $cat['id'] ?>"
                                   class="btn btn-delete-sm"
                                   onclick="return confirm('Hapus kategori \'<?= htmlspecialchars($cat['name']) ?>\'? Produk yang menggunakan kategori ini akan menjadi tanpa kategori.')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                <i class="bi bi-tags d-block mb-2" style="font-size:2rem;"></i>
                                Belum ada kategori. <a href="?page=kategori_produk&section=tambah">Tambah sekarang</a>.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>


    <?php
    // ================================================================
    // FORM BARANG MASUK
    // ================================================================
    elseif ($activePage === 'barang_masuk'): 
    ?>

    <div class="page-header">
        <h2><i class="bi bi-arrow-down-circle me-2"></i>Form Barang Masuk</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item">Persediaan Barang</li>
                <li class="breadcrumb-item active">Form Barang Masuk</li>
            </ol>
        </nav>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-admin table-hover mb-0">
                    <thead>
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>Tanggal Transaksi</th>
                            <th>Kode Produk</th>
                            <th>Nama Produk</th>
                            <th>Satuan (Unit)</th>
                            <th>Jumlah Masuk</th>
                            <th>Stok Update</th>
                            <th>Keterangan</th>
                            <th>Petugas (Admin)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $no = 1;
                        foreach ($transactions_masuk as $tr): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= date('d-m-Y H:i', strtotime($tr['created_at'])) ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($tr['product_code'] ?: '-') ?></span></td>
                            <td><strong><?= htmlspecialchars($tr['product_name']) ?></strong></td>
                            <td><?= htmlspecialchars($tr['product_unit'] ?: 'pcs') ?></td>
                            <td class="text-success fw-bold">+<?= $tr['quantity'] ?></td>
                            <td><span class="fw-semibold"><?= isset($tr['stock_after']) ? $tr['stock_after'] : '-' ?></span></td>
                            <td><small class="text-muted"><?= htmlspecialchars($tr['note'] ?: '-') ?></small></td>
                            <td><?= htmlspecialchars($tr['admin_name'] ?: 'System') ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($transactions_masuk)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">Belum ada data barang masuk.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php
    // ================================================================
    // FORM BARANG KELUAR
    // ================================================================
    elseif ($activePage === 'barang_keluar'): 
    ?>

    <div class="page-header">
        <h2><i class="bi bi-arrow-up-circle me-2"></i>Form Barang Keluar</h2>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item">Persediaan Barang</li>
                <li class="breadcrumb-item active">Form Barang Keluar</li>
            </ol>
        </nav>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-admin table-hover mb-0">
                    <thead>
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>Tanggal Transaksi</th>
                            <th>Kode Produk</th>
                            <th>Nama Produk</th>
                            <th>Satuan (Unit)</th>
                            <th>Jumlah Keluar</th>
                            <th>Stok Update</th>
                            <th>Keterangan</th>
                            <th>Petugas / Sumber</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $no = 1;
                        foreach ($transactions_keluar as $tr): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= date('d-m-Y H:i', strtotime($tr['created_at'])) ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($tr['product_code'] ?: '-') ?></span></td>
                            <td><strong><?= htmlspecialchars($tr['product_name']) ?></strong></td>
                            <td><?= htmlspecialchars($tr['product_unit'] ?: 'pcs') ?></td>
                            <td class="text-danger fw-bold">-<?= $tr['quantity'] ?></td>
                            <td><span class="fw-semibold"><?= isset($tr['stock_after']) ? $tr['stock_after'] : '-' ?></span></td>
                            <td><small class="text-muted"><?= htmlspecialchars($tr['note'] ?: '-') ?></small></td>
                            <td><?= htmlspecialchars($tr['admin_name'] ?: 'Customer (Web)') ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($transactions_keluar)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">Belum ada data barang keluar.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php
    // ================================================================
    // LAPORAN SUMMARY
    // ================================================================
    elseif ($activePage === 'laporan'): 
    ?>

    <div class="mb-4">
        <h3 class="fw-bold mb-1">Laporan Persediaan</h3>
        <p class="text-secondary mb-0">Lihat laporan transaksi barang masuk dan barang keluar berdasarkan periode tanggal.</p>
    </div>

    <!-- Filter Laporan -->
    <div class="card mb-4 border border-light-subtle shadow-sm">
        <div class="card-body">
            <h5 class="fw-bold mb-1 text-dark">Filter Laporan</h5>
            <p class="text-secondary small mb-3">Pilih jenis transaksi dan rentang tanggal untuk menampilkan laporan.</p>
            <form method="GET" action="">
                <input type="hidden" name="page" value="laporan">
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold text-secondary small mb-1">Jenis Transaksi</label>
                        <select name="jenis_transaksi" class="form-select">
                            <option value="" <?= $filter_jenis === '' ? 'selected' : '' ?>>Semua Transaksi</option>
                            <option value="masuk" <?= $filter_jenis === 'masuk' ? 'selected' : '' ?>>Barang Masuk</option>
                            <option value="keluar" <?= $filter_jenis === 'keluar' ? 'selected' : '' ?>>Barang Keluar</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold text-secondary small mb-1">Tanggal Awal</label>
                        <input type="date" name="tanggal_awal" class="form-control" value="<?= htmlspecialchars($filter_tgl_awal) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold text-secondary small mb-1">Tanggal Akhir</label>
                        <input type="date" name="tanggal_akhir" class="form-control" value="<?= htmlspecialchars($filter_tgl_akhir) ?>">
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-secondary px-4">Filter</button>
                        <a href="?page=laporan" class="btn btn-light border px-4">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card border border-light-subtle shadow-sm p-3 h-100">
                <div class="text-secondary small fw-semibold mb-1">Total Transaksi</div>
                <h2 class="fw-bold mb-0 text-dark"><?= number_format($total_transaksi, 0, ',', '.') ?></h2>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border border-light-subtle shadow-sm p-3 h-100">
                <div class="text-secondary small fw-semibold mb-1">Total Barang Masuk</div>
                <h2 class="fw-bold mb-0 text-dark"><?= number_format($total_barang_masuk, 0, ',', '.') ?></h2>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border border-light-subtle shadow-sm p-3 h-100">
                <div class="text-secondary small fw-semibold mb-1">Total Barang Keluar</div>
                <h2 class="fw-bold mb-0 text-dark"><?= number_format($total_barang_keluar, 0, ',', '.') ?></h2>
            </div>
        </div>
    </div>

    <!-- Data Laporan Transaksi Table -->
    <div class="card border border-light-subtle shadow-sm mb-4">
        <div class="card-body">
            <h5 class="fw-bold mb-1 text-dark">Data Laporan Transaksi</h5>
            <p class="text-secondary small mb-3">Daftar transaksi persediaan sesuai filter yang dipilih.</p>
            <div class="table-responsive">
                <table id="laporanTable" class="table table-hover align-middle mb-0 w-100">
                    <thead class="table-light text-secondary small text-uppercase">
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>Tanggal</th>
                            <th>Kode</th>
                            <th>Nama Produk</th>
                            <th>Kategori</th>
                            <th>Jenis</th>
                            <th>Jumlah</th>
                            <th>Sisa Stok</th>
                            <th>Status</th>
                            <th>Petugas</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php 
                        $no = 1;
                        foreach ($report_transactions as $tr): 
                            $tanggal = date('d-m-Y', strtotime($tr['transaction_date']));
                            
                            if ($tr['type'] === 'masuk') {
                                $jenis_badge = '<span class="badge border border-success-subtle text-success bg-success-subtle rounded-pill px-3 py-1.5 fw-semibold">Barang Masuk</span>';
                                $jumlah_color = '#198754'; // hijau
                                $jumlah_bg    = '#d1e7dd';
                                $jumlah_prefix = '+';
                            } else {
                                $jenis_badge = '<span class="badge border border-danger-subtle text-danger bg-danger-subtle rounded-pill px-3 py-1.5 fw-semibold">Barang Keluar</span>';
                                $jumlah_color = '#dc3545'; // merah
                                $jumlah_bg    = '#f8d7da';
                                $jumlah_prefix = '-';
                            }
                            
                            $qty = intval($tr['quantity']);
                            $unit = htmlspecialchars($tr['product_unit'] ?: 'pcs');
                            
                            // Warna sisa stok berdasarkan stock_after
                            $sisa = isset($tr['stock_after']) ? intval($tr['stock_after']) : null;
                            if ($sisa !== null) {
                                if ($sisa > 5) {
                                    $sisa_color = '#198754'; $sisa_bg = '#d1e7dd'; // hijau
                                } elseif ($sisa < 5) {
                                    $sisa_color = '#dc3545'; $sisa_bg = '#f8d7da'; // merah
                                } else {
                                    $sisa_color = '#856404'; $sisa_bg = '#fff3cd'; // kuning
                                }
                            }
                            
                            $petugas = htmlspecialchars($tr['admin_name'] ?: 'Customer (Web)');
                        ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= $tanggal ?></td>
                            <td><span class="badge border border-secondary-subtle text-secondary bg-light font-monospace rounded px-2.5 py-1.5"><?= htmlspecialchars($tr['product_code'] ?: '-') ?></span></td>
                            <td class="fw-semibold text-dark"><?= htmlspecialchars($tr['product_name']) ?></td>
                            <td><?= htmlspecialchars($tr['category_name'] ?: '-') ?></td>
                            <td><?= $jenis_badge ?></td>
                            <td>
                                <span style="
                                    display:inline-block;
                                    padding:3px 10px;
                                    border-radius:50px;
                                    font-weight:700;
                                    font-size:0.85rem;
                                    color:<?= $jumlah_color ?>;
                                    background:<?= $jumlah_bg ?>;
                                    border:1.5px solid <?= $jumlah_color ?>;
                                "><?= $jumlah_prefix . $qty . ' ' . $unit ?></span>
                            </td>
                            <td>
                                <?php if ($sisa !== null): ?>
                                <span style="
                                    display:inline-block;
                                    padding:3px 10px;
                                    border-radius:50px;
                                    font-weight:700;
                                    font-size:0.85rem;
                                    color:<?= $sisa_color ?>;
                                    background:<?= $sisa_bg ?>;
                                    border:1.5px solid <?= $sisa_color ?>;
                                "><?= $sisa . ' ' . $unit ?></span>
                                <?php else: ?>
                                <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= ($sisa !== null) ? getStockStatus($sisa, 5) : '<span class="text-muted">-</span>' ?></td>
                            <td><?= $petugas ?></td>
                            <td><span class="text-secondary"><?= htmlspecialchars($tr['note'] ?: '-') ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php endif; ?>

</div><!-- /main-content -->

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    $(document).ready(function() {
        if ($('#laporanTable').length) {
            $('#laporanTable').DataTable({
                "language": {
                    "lengthMenu": "Show _MENU_ entries",
                    "search": "Search:",
                    "info": "Showing _START_ to _END_ of _TOTAL_ entries",
                    "infoEmpty": "Showing 0 to 0 of 0 entries",
                    "infoFiltered": "(filtered from _MAX_ total entries)",
                    "zeroRecords": "Tidak ada data transaksi ditemukan",
                    "paginate": {
                        "previous": "Previous",
                        "next": "Next"
                    }
                },
                "dom": "<'row mb-3'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6 text-end'B>>" +
                       "<'row mb-3'<'col-sm-12 col-md-6'><'col-sm-12 col-md-6 text-end'f>>" +
                       "<'row'<'col-sm-12'tr>>" +
                       "<'row mt-3'<'col-sm-12 col-md-6'i><'col-sm-12 col-md-6 text-end'p>>",
                "buttons": [
                    {
                        extend: 'excelHtml5',
                        className: 'btn btn-success btn-sm me-1',
                        text: '<i class="bi bi-file-earmark-excel me-1"></i> Excel',
                        title: 'Laporan Persediaan'
                    },
                    {
                        extend: 'pdfHtml5',
                        className: 'btn btn-danger btn-sm me-1',
                        text: '<i class="bi bi-file-earmark-pdf me-1"></i> PDF',
                        title: 'Laporan Persediaan'
                    },
                    {
                        extend: 'print',
                        className: 'btn btn-primary btn-sm',
                        text: '<i class="bi bi-printer me-1"></i> Cetak',
                        title: 'Laporan Persediaan'
                    }
                ],
                "pageLength": 10,
                "ordering": true,
                "columnDefs": [
                    { "orderable": false, "targets": [0, 8] }
                ]
            });
        }
    });

    // Sidebar toggle untuk mobile
    document.getElementById('sidebarToggle')?.addEventListener('click', function() {
        document.getElementById('sidebar').classList.toggle('show');
    });

    // Tandai nav-parent sebagai "expanded" saat Bootstrap collapse terbuka
    document.querySelectorAll('[data-bs-toggle="collapse"]').forEach(function(trigger) {
        const targetId = trigger.getAttribute('data-bs-target');
        const collapseEl = document.querySelector(targetId);
        if (collapseEl) {
            collapseEl.addEventListener('show.bs.collapse', () => trigger.classList.add('expanded'));
            collapseEl.addEventListener('hide.bs.collapse', () => trigger.classList.remove('expanded'));
        }
    });

    // Dashboard Chart
    const dashChartEl = document.getElementById('dashChart');
    if (dashChartEl) {
        const labels = <?= $chartLabelsJson ?? '[]' ?>;
        const data   = <?= $chartDataJson   ?? '[]' ?>;

        new Chart(dashChartEl, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Produk Ditambahkan',
                    data: data,
                    borderColor: '#343a40',
                    backgroundColor: 'rgba(52,58,64,0.08)',
                    borderWidth: 2,
                    pointBackgroundColor: '#ffc107',
                    pointBorderColor: '#343a40',
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    tension: 0.35,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#343a40',
                        titleColor: '#fff',
                        bodyColor: '#adb5bd',
                        padding: 10,
                        callbacks: {
                            label: ctx => ' ' + ctx.parsed.y + ' produk'
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: { size: 10 },
                            color: '#adb5bd',
                            maxTicksLimit: 10,
                            maxRotation: 0
                        }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.05)' },
                        ticks: {
                            font: { size: 10 },
                            color: '#adb5bd',
                            stepSize: 1
                        }
                    }
                }
            }
        });
    }

    // Report Sales Chart (Laporan)
    const reportChartEl = document.getElementById('reportSalesChart');
    if (reportChartEl) {
        const labels = <?= $reportDaysJson ?? '[]' ?>;
        const data   = <?= $reportSalesJson ?? '[]' ?>;

        new Chart(reportChartEl, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Barang Keluar (pcs)',
                    data: data,
                    backgroundColor: '#198754',
                    borderColor: '#198754',
                    borderWidth: 1,
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#343a40',
                        titleColor: '#fff',
                        bodyColor: '#adb5bd',
                        padding: 10
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 }, color: '#6c757d' }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0,0,0,0.05)' },
                        ticks: { font: { size: 10 }, color: '#6c757d', stepSize: 1 }
                    }
                }
            }
        });
    }
</script>
</body>
</html>