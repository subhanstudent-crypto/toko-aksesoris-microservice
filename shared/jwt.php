<?php
// Kunci rahasia untuk menandatangani dan memverifikasi JWT (HMAC-SHA256)
define('JWT_SECRET', 'rahasia_toko_aksesoris_komputer_2026');

function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode($data) {
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/'));
}

// Fungsi untuk membuat token JWT baru (nanti dipakai API Gateway / endpoint login)
function generateJwt(array $payload, int $expireSeconds = 3600): string {
    $header = base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));

    $payload['iat'] = time();
    $payload['exp'] = time() + $expireSeconds; // Waktu kedaluwarsa (claim exp)
    $payloadEncoded = base64UrlEncode(json_encode($payload));

    $signature = hash_hmac('sha256', "$header.$payloadEncoded", JWT_SECRET, true);
    $signatureEncoded = base64UrlEncode($signature);

    return "$header.$payloadEncoded.$signatureEncoded";
}

// Ambil token dari Header "Authorization: Bearer <token>"
function getBearerToken(): ?string {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? null;

    if (!$authHeader && function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            if (strtolower($key) === 'authorization') {
                $authHeader = $value;
                break;
            }
        }
    }

    if ($authHeader && preg_match('/Bearer\s(\S+)/i', $authHeader, $matches)) {
        return $matches[1];
    }
    return null;
}

// Verifikasi Signature & klaim kedaluwarsa (exp) JWT
function verifyJwt(string $token): array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return ['valid' => false, 'error' => 'Format token JWT tidak valid'];
    }

    [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;

    // 1. Verifikasi tanda tangan (signature) dengan HMAC-SHA256
    $expectedSignature = base64UrlEncode(
        hash_hmac('sha256', "$headerEncoded.$payloadEncoded", JWT_SECRET, true)
    );

    if (!hash_equals($expectedSignature, $signatureEncoded)) {
        return ['valid' => false, 'error' => 'Tanda tangan (signature) JWT tidak valid'];
    }

    // 2. Decode payload dan periksa klaim exp (kedaluwarsa)
    $payload = json_decode(base64UrlDecode($payloadEncoded), true);
    if (!is_array($payload)) {
        return ['valid' => false, 'error' => 'Payload JWT rusak'];
    }

    if (!isset($payload['exp']) || time() >= $payload['exp']) {
        return ['valid' => false, 'error' => 'Token JWT sudah kedaluwarsa (expired)'];
    }

    return ['valid' => true, 'payload' => $payload];
}

// Middleware wajib login: jika token tidak ada / salah / expired -> langsung tolak 401
function requireJwtAuth(): array {
    $token = getBearerToken();
    if (!$token) {
        if (function_exists('obsSetStatus')) {
            obsSetStatus(401);
        }
        http_response_code(401);
        echo json_encode([
            'error' => 'Akses ditolak: Token JWT tidak ditemukan',
            'hint'  => 'Sertakan header Authorization: Bearer <token>'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    $result = verifyJwt($token);
    if (!$result['valid']) {
        if (function_exists('obsSetStatus')) {
            obsSetStatus(401);
        }
        http_response_code(401);
        echo json_encode([
            'error' => 'Akses ditolak: ' . $result['error']
        ], JSON_PRETTY_PRINT);
        exit;
    }

    return $result['payload'];
}