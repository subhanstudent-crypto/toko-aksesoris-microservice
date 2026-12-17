<?php
require_once __DIR__ . '/../shared/jwt.php';
require_once __DIR__ . '/../shared/observability.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';
$query = $_SERVER['QUERY_STRING'] ?? '';

obsStartSpan('api-gateway', $method, $path);
$traceId = obsGetTraceId();
$gatewaySpanId = obsGetSpanId();
header('X-Gateway: api-gateway-toko-aksesoris');

function checkPortUp(int $port): bool {
    $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.25);
    if ($fp) {
        fclose($fp);
        return true;
    }
    return false;
}

// ================= DASBOR & ENDPOINT OBSERVABILITY =================
if ($path === '/dashboard' || $path === '/observability') {
    obsSkipRecord();
    header('Content-Type: text/html; charset=utf-8');
    require __DIR__ . '/dashboard.php';
    exit;
}

if ($path === '/api/observability') {
    obsSkipRecord();
    header('Content-Type: application/json');
    if ($method === 'POST' && isset($_GET['reset'])) {
        obsResetData();
        echo json_encode(['message' => 'Log observability berhasil direset']);
        exit;
    }

    $payload = obsCollectMetrics();
    $payload['services_health'] = [
        ['name' => 'api-gateway', 'port' => 8000, 'up' => true],
        ['name' => 'service-katalog', 'port' => 8001, 'up' => checkPortUp(8001)],
        ['name' => 'service-pesanan', 'port' => 8002, 'up' => checkPortUp(8002)],
        ['name' => 'service-pembayaran', 'port' => 8003, 'up' => checkPortUp(8003)],
    ];

    if (!empty($_GET['trace_id'])) {
        $payload['trace_spans'] = obsGetTraceSpans((string)$_GET['trace_id']);
    }

    echo json_encode($payload, JSON_PRETTY_PRINT);
    exit;
}

if ($path === '/metrics') {
    obsSkipRecord();
    header('Content-Type: application/json');
    echo json_encode(obsCollectMetrics(), JSON_PRETTY_PRINT);
    exit;
}

header('Content-Type: application/json');

function sendGatewayResponse($statusCode, $data) {
    obsSetStatus((int)$statusCode);
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

// ================= ENDPOINT BANTU GENERATOR TOKEN JWT =================
// Akses GET atau POST http://localhost:8000/auth/token
// Untuk token kedaluwarsa: http://localhost:8000/auth/token?expired=1
if ($path === '/auth/token') {
    $isExpired = isset($_GET['expired']) && $_GET['expired'] === '1';

    $payload = [
        'user_id' => 'USR-001',
        'nama'    => 'Mahasiswa UNUJA',
        'role'    => 'customer'
    ];

    // Jika expired=1, masa berlaku diset -60 detik (sudah lewat 1 menit lalu)
    $ttl = $isExpired ? -60 : 3600;
    $token = generateJwt($payload, $ttl);

    sendGatewayResponse(200, [
        'status'     => $isExpired ? 'EXPIRED_TOKEN' : 'VALID_TOKEN',
        'keterangan' => $isExpired
            ? 'Token ini signature-nya asli, tapi klaim exp sudah kedaluwarsa (untuk Skenario 7)'
            : 'Token valid selama 1 jam (untuk Skenario 4, 5, 6)',
        'token'      => $token
    ]);
}

// ================= ROUTING TABLE KE 3 MICROSERVICE =================
$targetBaseUrl = null;
$targetService = null;

if ($path === '/produk' || strpos($path, '/produk/') === 0) {
    $targetBaseUrl = 'http://127.0.0.1:8001';
    $targetService = 'service-katalog';
} elseif ($path === '/pesanan' || strpos($path, '/pesanan/') === 0) {
    $targetBaseUrl = 'http://127.0.0.1:8002';
    $targetService = 'service-pesanan';
} elseif ($path === '/pembayaran' || strpos($path, '/pembayaran/') === 0) {
    $targetBaseUrl = 'http://127.0.0.1:8003';
    $targetService = 'service-pembayaran';
} else {
    sendGatewayResponse(404, [
        'error' => 'Route tidak ditemukan di API Gateway',
        'route_tersedia' => ['/produk', '/pesanan', '/pembayaran', '/auth/token', '/dashboard', '/metrics']
    ]);
}
obsSetTargetService($targetService);

// ================= TERUSKAN REQUEST KE SERVICE TUJUAN =================
$targetUrl = $targetBaseUrl . $path . ($query ? '?' . $query : '');
$rawBody = file_get_contents('php://input');

$forwardHeaders = [
    'Content-Type: application/json',
    'X-Trace-Id: ' . $traceId,
    'X-Parent-Span-Id: ' . $gatewaySpanId,
    'X-Forwarded-By: api-gateway'
];

// Teruskan Header Authorization (JWT) dari klien ke service tujuan
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
if (!$authHeader && function_exists('getallheaders')) {
    foreach (getallheaders() as $key => $val) {
        if (strtolower($key) === 'authorization') {
            $authHeader = $val;
            break;
        }
    }
}
if ($authHeader) {
    $forwardHeaders[] = 'Authorization: ' . $authHeader;
}

$context = stream_context_create([
    'http' => [
        'method'        => $method,
        'header'        => implode("\r\n", $forwardHeaders) . "\r\n",
        'content'       => $rawBody,
        'ignore_errors' => true,
        'timeout'       => 10
    ]
]);

$responseBody = @file_get_contents($targetUrl, false, $context);
$respHeaders = function_exists('http_get_last_response_headers')
    ? http_get_last_response_headers()
    : ($http_response_header ?? []);

// Jika service tujuan mati / gagal dihubungi
if ($responseBody === false && empty($respHeaders)) {
    sendGatewayResponse(502, [
        'error'   => "Bad Gateway: $targetService ($targetBaseUrl) tidak merespons",
        'hint'    => 'Pastikan server PHP untuk service tersebut sedang berjalan'
    ]);
}

$statusCode = 200;
if (!empty($respHeaders[0]) && preg_match('/HTTP\/\d\.\d\s+(\d+)/', $respHeaders[0], $m)) {
    $statusCode = (int)$m[1];
}

// Kirim ulang status code dan body asli dari service tujuan ke klien
obsSetStatus($statusCode);
http_response_code($statusCode);
header('X-Routed-To: ' . $targetService);
echo $responseBody;