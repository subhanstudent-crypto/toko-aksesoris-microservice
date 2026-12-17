<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../shared/observability.php';
require_once __DIR__ . '/../shared/jwt.php';

obsStartSpan('service-pembayaran');
$traceId = obsGetTraceId();

// 1. Proteksi JWT: Memverifikasi signature & menolak token yang sudah expired (401)
$user = requireJwtAuth();
$rawToken = getBearerToken();

// 2. Koneksi ke Database Khusus Pembayaran (db_pembayaran)
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=db_pembayaran;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    obsSetStatus(500);
    http_response_code(500);
    echo json_encode(['error' => 'Koneksi db_pembayaran gagal: ' . $e->getMessage()]);
    exit;
}

function sendResponse($statusCode, $data) {
    obsSetStatus((int)$statusCode);
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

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

// ================= ENDPOINT 1 & 2: /pembayaran =================
if ($path === '/pembayaran') {

    // 1. GET /pembayaran
    if ($method === 'GET') {
        $stmt = $pdo->query('SELECT * FROM pembayaran ORDER BY id DESC');
        sendResponse(200, [
            'service' => 'pembayaran',
            'trace_id' => $traceId,
            'data' => $stmt->fetchAll()
        ]);
    }

    // 2. POST /pembayaran (Terintegrasi dengan Service Pesanan)
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);

        if (empty($input['pesanan_id']) || empty($input['metode_bayar'])) {
            sendResponse(400, ['error' => 'Field pesanan_id dan metode_bayar wajib diisi']);
        }

        $pesananId = (int)$input['pesanan_id'];

        // Panggil Service Pesanan sambil meneruskan Token JWT, Trace ID, dan Parent Span ID
        $pesananRes = httpGetJson("http://127.0.0.1:8002/pesanan/$pesananId", [
            'Authorization'    => "Bearer $rawToken",
            'X-Trace-Id'       => $traceId,
            'X-Parent-Span-Id' => obsGetSpanId(),
            'X-Caller-Service' => 'service-pembayaran'
        ]);

        if ($pesananRes['status'] === 404) {
            sendResponse(404, ['error' => "Pesanan ID $pesananId tidak ditemukan di Service Pesanan"]);
        }
        if ($pesananRes['status'] !== 200 || empty($pesananRes['body']['data'])) {
            sendResponse(502, ['error' => 'Gagal menghubungi Service Pesanan']);
        }

        $pesanan = $pesananRes['body']['data'];
        $jumlahBayar = (float)$pesanan['total_harga'];

        $stmt = $pdo->prepare(
            'INSERT INTO pembayaran (pesanan_id, user_id, metode_bayar, jumlah_bayar, status_pembayaran) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$pesananId, $user['user_id'], $input['metode_bayar'], $jumlahBayar, 'PENDING']);

        $newId = (int)$pdo->lastInsertId();
        $stmtGet = $pdo->prepare('SELECT * FROM pembayaran WHERE id = ?');
        $stmtGet->execute([$newId]);

        sendResponse(201, [
            'message' => 'Transaksi pembayaran berhasil dibuat',
            'trace_id' => $traceId,
            'data' => $stmtGet->fetch()
        ]);
    }
}

// ================= ENDPOINT 3 & 5: /pembayaran/{id} =================
if (preg_match('/^\/pembayaran\/([^\/]+)$/', $path, $matches)) {
    $id = $matches[1];
    if (!ctype_digit($id)) {
        sendResponse(404, ['error' => 'Data pembayaran tidak ditemukan']);
    }

    // 3. GET /pembayaran/{id}
    if ($method === 'GET') {
        $stmt = $pdo->prepare('SELECT * FROM pembayaran WHERE id = ?');
        $stmt->execute([$id]);
        $pembayaran = $stmt->fetch();

        if (!$pembayaran) {
            sendResponse(404, ['error' => "Pembayaran dengan ID $id tidak ditemukan"]);
        }

        sendResponse(200, [
            'service' => 'pembayaran',
            'trace_id' => $traceId,
            'data' => $pembayaran
        ]);
    }

    // 5. DELETE /pembayaran/{id}
    if ($method === 'DELETE') {
        $stmt = $pdo->prepare('DELETE FROM pembayaran WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            sendResponse(404, ['error' => "Pembayaran dengan ID $id tidak ditemukan"]);
        }

        sendResponse(200, ['message' => "Pembayaran ID $id berhasil dihapus"]);
    }
}

// ================= ENDPOINT 4: PUT /pembayaran/{id}/status =================
if (preg_match('/^\/pembayaran\/(\d+)\/status$/', $path, $matches) && $method === 'PUT') {
    $id = $matches[1];
    $input = json_decode(file_get_contents('php://input'), true);
    $allowed = ['PENDING', 'LUNAS', 'GAGAL'];

    if (empty($input['status']) || !in_array($input['status'], $allowed, true)) {
        sendResponse(400, ['error' => 'Status harus salah satu dari: ' . implode(', ', $allowed)]);
    }

    $stmtCheck = $pdo->prepare('SELECT id FROM pembayaran WHERE id = ?');
    $stmtCheck->execute([$id]);
    if (!$stmtCheck->fetch()) {
        sendResponse(404, ['error' => "Pembayaran dengan ID $id tidak ditemukan"]);
    }

    $stmt = $pdo->prepare('UPDATE pembayaran SET status_pembayaran = ? WHERE id = ?');
    $stmt->execute([$input['status'], $id]);

    sendResponse(200, ['message' => "Status pembayaran ID $id diubah menjadi {$input['status']}"]);
}

sendResponse(404, ['error' => 'Endpoint tidak ditemukan di Service Pembayaran']);