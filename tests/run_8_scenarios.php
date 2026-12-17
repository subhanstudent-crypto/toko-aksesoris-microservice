<?php
/**
 * Script Pengujian Otomatis 8 Skenario Integration Test
 * Jalankan saat 4 server (port 8000-8003) sedang aktif:
 *   C:\xampp\php\php.exe tests/run_8_scenarios.php
 */

$baseUrl = 'http://127.0.0.1:8000';

function httpRequest(string $method, string $url, ?array $body = null, array $headers = []): array {
    $ch = curl_init($url);
    $hdrs = ['Content-Type: application/json'];
    foreach ($headers as $k => $v) {
        $hdrs[] = "$k: $v";
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_HTTPHEADER     => $hdrs,
        CURLOPT_TIMEOUT        => 5,
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['status' => 0, 'error' => $err, 'body' => null, 'trace_id' => null];
    }

    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $rawHeaders = substr($raw, 0, $headerSize);
    $rawBody = substr($raw, $headerSize);

    $traceId = null;
    if (preg_match('/^X-Trace-Id:\s*(\S+)/mi', $rawHeaders, $m)) {
        $traceId = trim($m[1]);
    }

    return [
        'status'   => $status,
        'body'     => json_decode($rawBody, true),
        'raw_body' => $rawBody,
        'trace_id' => $traceId,
    ];
}

echo "=== MENGAMBIL TOKEN JWT VALID & EXPIRED DARI GATEWAY ===\n";
$validTokenRes = httpRequest('GET', "$baseUrl/auth/token");
$expiredTokenRes = httpRequest('GET', "$baseUrl/auth/token?expired=1");

$validToken = $validTokenRes['body']['token'] ?? null;
$expiredToken = $expiredTokenRes['body']['token'] ?? null;

if (!$validToken || !$expiredToken) {
    fwrite(STDERR, "GAGAL mengambil token dari $baseUrl/auth/token. Pastikan server port 8000-8003 menyala.\n");
    exit(1);
}
echo "Valid Token   : " . substr($validToken, 0, 32) . "...\n";
echo "Expired Token : " . substr($expiredToken, 0, 32) . "...\n\n";

$results = [];

function recordResult(array &$results, int $no, string $name, int $expected, array $res): void {
    $actual = $res['status'];
    $ok = ($actual === $expected);
    $results[] = $ok;
    $label = $ok ? 'PASS' : 'FAIL';
    $trace = $res['trace_id'] ?? '-';
    echo sprintf("[%s] Skenario %d: %s | Expected: %d | Actual: %d | Trace: %s\n",
        $label, $no, $name, $expected, $actual, $trace
    );
    if (!$ok) {
        echo "       Response: " . ($res['raw_body'] ?? $res['error'] ?? '') . "\n";
    }
}

// 1. GET /produk melalui gateway -> 200
$r1 = httpRequest('GET', "$baseUrl/produk");
recordResult($results, 1, 'GET /produk melalui gateway', 200, $r1);

// 2. POST /produk dengan data valid -> 201
$r2 = httpRequest('POST', "$baseUrl/produk", [
    'nama_produk' => 'Mousepad Deskmat Test',
    'deskripsi'   => 'Mousepad anti slip 90x40cm',
    'harga'       => 125000,
    'stok'        => 25,
]);
recordResult($results, 2, 'POST /produk dengan data valid', 201, $r2);
$createdProdukId = $r2['body']['data']['id'] ?? 1;

// 3. GET /produk/{id} dengan id tidak ada -> 404
$r3 = httpRequest('GET', "$baseUrl/produk/999999");
recordResult($results, 3, 'GET /produk/{id} dengan id tidak ada', 404, $r3);

// 4. POST /pesanan dengan token JWT valid -> 201 (Pesanan -> Katalog)
$r4 = httpRequest('POST', "$baseUrl/pesanan", [
    'produk_id' => $createdProdukId,
    'jumlah'    => 2,
], ['Authorization' => "Bearer $validToken"]);
recordResult($results, 4, 'POST /pesanan dengan token JWT valid', 201, $r4);
$createdPesananId = $r4['body']['data']['id'] ?? 1;

// 5. GET /pesanan/{id} dengan id tidak ada -> 404
$r5 = httpRequest('GET', "$baseUrl/pesanan/999999", null, [
    'Authorization' => "Bearer $validToken",
]);
recordResult($results, 5, 'GET /pesanan/{id} dengan id tidak ada', 404, $r5);

// 6. POST /pembayaran dengan token JWT valid -> 201 (Pembayaran -> Pesanan)
$r6 = httpRequest('POST', "$baseUrl/pembayaran", [
    'pesanan_id'   => $createdPesananId,
    'metode_bayar' => 'QRIS',
], ['Authorization' => "Bearer $validToken"]);
recordResult($results, 6, 'POST /pembayaran dengan token JWT valid', 201, $r6);
$createdPembayaranId = $r6['body']['data']['id'] ?? 1;

// 7. PUT /pembayaran/{id}/status dengan token JWT kedaluwarsa -> 401
$r7 = httpRequest('PUT', "$baseUrl/pembayaran/$createdPembayaranId/status", [
    'status' => 'LUNAS',
], ['Authorization' => "Bearer $expiredToken"]);
recordResult($results, 7, 'PUT /pembayaran/{id}/status dengan token JWT kedaluwarsa', 401, $r7);

// 8. GET /pesanan/{id} tanpa token JWT -> 401
$r8 = httpRequest('GET', "$baseUrl/pesanan/$createdPesananId");
recordResult($results, 8, 'GET /pesanan/{id} tanpa token JWT', 401, $r8);

// Cek ringkasan observability /metrics
echo "\n=== RINGKASAN 5 METRIK OBSERVABILITY (/metrics) ===\n";
$metrics = httpRequest('GET', "$baseUrl/metrics");
echo json_encode($metrics['body']['metrics'] ?? [], JSON_PRETTY_PRINT) . "\n";

$passed = count(array_filter($results));
$total = count($results);
echo "\nHASIL AKHIR: $passed / $total Skenario PASS\n";
exit($passed === $total ? 0 : 1);
