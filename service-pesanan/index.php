<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../shared/observability.php';
require_once __DIR__ . '/../shared/jwt.php';

obsStartSpan('service-pesanan');
$traceId = obsGetTraceId();

// 1. Proteksi JWT: Semua endpoint Pesanan wajib pakai token valid
$user = requireJwtAuth();

// 2. Koneksi ke Database Khusus Pesanan (db_pesanan)
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=db_pesanan;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    obsSetStatus(500);
    http_response_code(500);
    echo json_encode(['error' => 'Koneksi db_pesanan gagal: ' . $e->getMessage()]);
    exit;
}

function sendResponse($statusCode, $data) {
    obsSetStatus((int)$statusCode);
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

// Helper untuk memanggil service lain (HTTP GET)
function httpGetJson($url, $headers = []) {
    $headerLines = [];
    foreach ($headers as $k => $v) {
        $headerLines[] = "$k: $v";
    }
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headerLines) . "\r\n",
            'ignore_errors' => true,
            'timeout' => 5
        ]
    ]);
    $body = @file_get_contents($url, false, $context);
    $respHeaders = function_exists('http_get_last_response_headers')
        ? http_get_last_response_headers()
        : ($http_response_header ?? []);

    $statusCode = 502;
    if (!empty($respHeaders[0]) && preg_match('/HTTP\/\d\.\d\s+(\d+)/', $respHeaders[0], $m)) {
        $statusCode = (int)$m[1];
    }
    return ['status' => $statusCode, 'body' => json_decode($body ?: '{}', true)];
}

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

// ================= ENDPOINT 1 & 2: /pesanan =================
if ($path === '/pesanan') {

    // 1. GET /pesanan
    if ($method === 'GET') {
        $stmt = $pdo->query('SELECT * FROM pesanan ORDER BY id DESC');
        sendResponse(200, [
            'service' => 'pesanan',
            'trace_id' => $traceId,
            'data' => $stmt->fetchAll()
        ]);
    }

    // 2. POST /pesanan (Terintegrasi dengan Service Katalog Produk)
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['produk_id']) || empty($input['jumlah']) || $input['jumlah'] <= 0) {
            sendResponse(400, ['error' => 'Field produk_id dan jumlah (> 0) wajib diisi']);
        }

        $produkId = (int)$input['produk_id'];
        $jumlah = (int)$input['jumlah'];

        // Panggil Service Katalog Produk untuk cek eksistensi, harga, dan stok
        $katalogRes = httpGetJson("http://127.0.0.1:8001/produk/$produkId", [
            'X-Trace-Id'       => $traceId,
            'X-Parent-Span-Id' => obsGetSpanId(),
            'X-Caller-Service' => 'service-pesanan'
        ]);

        if ($katalogRes['status'] === 404) {
            sendResponse(404, ['error' => "Produk ID $produkId tidak ditemukan di Service Katalog"]);
        }
        if ($katalogRes['status'] !== 200 || empty($katalogRes['body']['data'])) {
            sendResponse(502, ['error' => 'Gagal menghubungi Service Katalog Produk']);
        }

        $produk = $katalogRes['body']['data'];
        if ((int)$produk['stok'] < $jumlah) {
            sendResponse(400, ['error' => 'Stok produk tidak mencukupi']);
        }

        $totalHarga = (float)$produk['harga'] * $jumlah;

        $stmt = $pdo->prepare(
            'INSERT INTO pesanan (user_id, produk_id, jumlah, total_harga, status_pesanan) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$user['user_id'], $produkId, $jumlah, $totalHarga, 'MENUNGGU_BAYAR']);

        $newId = (int)$pdo->lastInsertId();
        $stmtGet = $pdo->prepare('SELECT * FROM pesanan WHERE id = ?');
        $stmtGet->execute([$newId]);

        sendResponse(201, [
            'message' => 'Pesanan berhasil dibuat',
            'trace_id' => $traceId,
            'info_produk' => $produk['nama_produk'],
            'data' => $stmtGet->fetch()
        ]);
    }
}

// ================= ENDPOINT 3 & 5: /pesanan/{id} =================
if (preg_match('/^\/pesanan\/([^\/]+)$/', $path, $matches)) {
    $id = $matches[1];
    if (!ctype_digit($id)) {
        sendResponse(404, ['error' => 'Pesanan tidak ditemukan']);
    }

    // 3. GET /pesanan/{id}
    if ($method === 'GET') {
        $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE id = ?');
        $stmt->execute([$id]);
        $pesanan = $stmt->fetch();

        if (!$pesanan) {
            sendResponse(404, ['error' => "Pesanan dengan ID $id tidak ditemukan"]);
        }

        sendResponse(200, [
            'service' => 'pesanan',
            'trace_id' => $traceId,
            'data' => $pesanan
        ]);
    }

    // 5. DELETE /pesanan/{id}
    if ($method === 'DELETE') {
        $stmt = $pdo->prepare('DELETE FROM pesanan WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            sendResponse(404, ['error' => "Pesanan dengan ID $id tidak ditemukan"]);
        }

        sendResponse(200, ['message' => "Pesanan ID $id berhasil dihapus"]);
    }
}

// ================= ENDPOINT 4: PUT /pesanan/{id}/status =================
if (preg_match('/^\/pesanan\/(\d+)\/status$/', $path, $matches) && $method === 'PUT') {
    $id = $matches[1];
    $input = json_decode(file_get_contents('php://input'), true);
    $allowed = ['MENUNGGU_BAYAR', 'DIPROSES', 'SELESAI', 'DIBATALKAN'];

    if (empty($input['status']) || !in_array($input['status'], $allowed, true)) {
        sendResponse(400, ['error' => 'Status harus salah satu dari: ' . implode(', ', $allowed)]);
    }

    $stmtCheck = $pdo->prepare('SELECT id FROM pesanan WHERE id = ?');
    $stmtCheck->execute([$id]);
    if (!$stmtCheck->fetch()) {
        sendResponse(404, ['error' => "Pesanan dengan ID $id tidak ditemukan"]);
    }

    $stmt = $pdo->prepare('UPDATE pesanan SET status_pesanan = ? WHERE id = ?');
    $stmt->execute([$input['status'], $id]);

    sendResponse(200, ['message' => "Status pesanan ID $id diubah menjadi {$input['status']}"]);
}

sendResponse(404, ['error' => 'Endpoint tidak ditemukan di Service Pesanan']);