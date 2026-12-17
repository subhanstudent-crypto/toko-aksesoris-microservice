<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../shared/observability.php';

obsStartSpan('service-katalog');
$traceId = obsGetTraceId();

// 1. Koneksi ke Database Khusus Katalog (db_katalog di XAMPP)
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=db_katalog;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    obsSetStatus(500);
    http_response_code(500);
    echo json_encode(['error' => 'Koneksi db_katalog gagal: ' . $e->getMessage()]);
    exit;
}

// Helper untuk kirim response JSON
function sendResponse($statusCode, $data) {
    obsSetStatus((int)$statusCode);
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

// Baca HTTP Method & URL Path
$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

// ================= ENDPOINT 1 & 2: /produk =================
if ($path === '/produk') {

    // 1. GET /produk (Ambil semua aksesoris komputer)
    if ($method === 'GET') {
        $stmt = $pdo->query('SELECT * FROM produk ORDER BY id ASC');
        sendResponse(200, [
            'service' => 'katalog-produk',
            'trace_id' => $traceId,
            'data' => $stmt->fetchAll()
        ]);
    }

    // 2. POST /produk (Tambah aksesoris komputer baru)
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['nama_produk']) || !isset($input['harga']) || !isset($input['stok'])) {
            sendResponse(400, ['error' => 'Field nama_produk, harga, dan stok wajib diisi']);
        }

        $stmt = $pdo->prepare('INSERT INTO produk (nama_produk, deskripsi, harga, stok) VALUES (?, ?, ?, ?)');
        $stmt->execute([
            $input['nama_produk'],
            $input['deskripsi'] ?? '',
            $input['harga'],
            $input['stok']
        ]);

        $newId = (int)$pdo->lastInsertId();
        $stmtGet = $pdo->prepare('SELECT * FROM produk WHERE id = ?');
        $stmtGet->execute([$newId]);

        sendResponse(201, [
            'message' => 'Produk berhasil ditambahkan',
            'trace_id' => $traceId,
            'data' => $stmtGet->fetch()
        ]);
    }
}

// ================= ENDPOINT 3, 4, 5: /produk/{id} =================
if (preg_match('/^\/produk\/([^\/]+)$/', $path, $matches)) {
    $id = $matches[1];

    // Jika ID bukan angka, langsung anggap tidak ditemukan (404)
    if (!ctype_digit($id)) {
        sendResponse(404, ['error' => 'Produk tidak ditemukan']);
    }

    // 3. GET /produk/{id} (Detail 1 produk)
    if ($method === 'GET') {
        $stmt = $pdo->prepare('SELECT * FROM produk WHERE id = ?');
        $stmt->execute([$id]);
        $produk = $stmt->fetch();

        if (!$produk) {
            sendResponse(404, ['error' => "Produk dengan ID $id tidak ditemukan"]);
        }

        sendResponse(200, [
            'service' => 'katalog-produk',
            'trace_id' => $traceId,
            'data' => $produk
        ]);
    }

    // 4. PUT /produk/{id} (Update produk)
    if ($method === 'PUT') {
        $stmtCheck = $pdo->prepare('SELECT * FROM produk WHERE id = ?');
        $stmtCheck->execute([$id]);
        if (!$stmtCheck->fetch()) {
            sendResponse(404, ['error' => "Produk dengan ID $id tidak ditemukan"]);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (empty($input['nama_produk']) || !isset($input['harga']) || !isset($input['stok'])) {
            sendResponse(400, ['error' => 'Field nama_produk, harga, dan stok wajib diisi']);
        }

        $stmt = $pdo->prepare('UPDATE produk SET nama_produk = ?, deskripsi = ?, harga = ?, stok = ? WHERE id = ?');
        $stmt->execute([
            $input['nama_produk'],
            $input['deskripsi'] ?? '',
            $input['harga'],
            $input['stok'],
            $id
        ]);

        sendResponse(200, ['message' => "Produk ID $id berhasil diperbarui"]);
    }

    // 5. DELETE /produk/{id} (Hapus produk)
    if ($method === 'DELETE') {
        $stmt = $pdo->prepare('DELETE FROM produk WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            sendResponse(404, ['error' => "Produk dengan ID $id tidak ditemukan"]);
        }

        sendResponse(200, ['message' => "Produk ID $id berhasil dihapus"]);
    }
}

// Jika endpoint tidak cocok dengan daftar di atas
sendResponse(404, ['error' => 'Endpoint tidak ditemukan di Service Katalog Produk']);