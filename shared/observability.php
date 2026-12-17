<?php
/**
 * Shared Observability Helper (Metrics + Distributed Tracing)
 * Menyimpan telemetry span & metrik ke SQLite lokal (shared/observability.sqlite)
 * agar tidak mencampuri database domain masing-masing microservice.
 */

define('OBS_DB_PATH', __DIR__ . '/observability.sqlite');

function obsGetPdo(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $pdo = new PDO('sqlite:' . OBS_DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA busy_timeout = 3000;');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS request_spans (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            trace_id TEXT NOT NULL,
            span_id TEXT NOT NULL,
            parent_span_id TEXT NULL,
            service_name TEXT NOT NULL,
            method TEXT NOT NULL,
            path TEXT NOT NULL,
            target_service TEXT NULL,
            status_code INTEGER NOT NULL,
            duration_ms REAL NOT NULL,
            started_at_ms REAL NOT NULL,
            is_error INTEGER NOT NULL DEFAULT 0,
            is_auth_failure INTEGER NOT NULL DEFAULT 0,
            is_inter_service INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_spans_trace_id ON request_spans(trace_id);
        CREATE INDEX IF NOT EXISTS idx_spans_service ON request_spans(service_name);
        CREATE INDEX IF NOT EXISTS idx_spans_created ON request_spans(started_at_ms);
    ");
    return $pdo;
}

$GLOBALS['_OBS_CTX'] = null;

/**
 * Memulai pencatatan span untuk request saat ini dan mendaftarkan shutdown hook.
 */
function obsStartSpan(string $serviceName, ?string $defaultMethod = null, ?string $defaultPath = null): array {
    $traceId = $_SERVER['HTTP_X_TRACE_ID'] ?? bin2hex(random_bytes(8));
    $parentSpanId = $_SERVER['HTTP_X_PARENT_SPAN_ID'] ?? null;
    $spanId = bin2hex(random_bytes(4));
    $isInterService = isset($_SERVER['HTTP_X_CALLER_SERVICE']) && $_SERVER['HTTP_X_CALLER_SERVICE'] !== '';

    $method = $defaultMethod ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = $defaultPath ?? (rtrim(parse_url($rawUri, PHP_URL_PATH) ?: '/', '/') ?: '/');

    $GLOBALS['_OBS_CTX'] = [
        'trace_id'         => $traceId,
        'span_id'          => $spanId,
        'parent_span_id'   => $parentSpanId,
        'service_name'     => $serviceName,
        'method'           => $method,
        'path'             => $path,
        'target_service'   => $_SERVER['HTTP_X_CALLER_SERVICE'] ?? null,
        'started_at_ms'    => microtime(true) * 1000.0,
        'status_code'      => null,
        'is_inter_service' => $isInterService ? 1 : 0,
        'skip_record'      => false,
    ];

    header('X-Trace-Id: ' . $traceId);
    header('X-Span-Id: ' . $spanId);

    register_shutdown_function('obsFinishSpan');

    return $GLOBALS['_OBS_CTX'];
}

function obsSetTargetService(?string $targetService): void {
    if (is_array($GLOBALS['_OBS_CTX'])) {
        $GLOBALS['_OBS_CTX']['target_service'] = $targetService;
    }
}

function obsSetStatus(int $statusCode): void {
    if (is_array($GLOBALS['_OBS_CTX'])) {
        $GLOBALS['_OBS_CTX']['status_code'] = $statusCode;
    }
}

function obsSkipRecord(): void {
    if (is_array($GLOBALS['_OBS_CTX'])) {
        $GLOBALS['_OBS_CTX']['skip_record'] = true;
    }
}

function obsGetTraceId(): string {
    return $GLOBALS['_OBS_CTX']['trace_id'] ?? ($_SERVER['HTTP_X_TRACE_ID'] ?? bin2hex(random_bytes(8)));
}

function obsGetSpanId(): string {
    return $GLOBALS['_OBS_CTX']['span_id'] ?? bin2hex(random_bytes(4));
}

/**
 * Menyelesaikan span dan menyimpan ke SQLite saat script PHP selesai.
 */
function obsFinishSpan(): void {
    $ctx = $GLOBALS['_OBS_CTX'];
    if (!is_array($ctx) || !empty($ctx['skip_record'])) {
        return;
    }

    $statusCode = $ctx['status_code'] ?? http_response_code();
    if (!is_int($statusCode) || $statusCode <= 0) {
        $statusCode = 200;
    }

    $durationMs = max(0.01, round((microtime(true) * 1000.0) - $ctx['started_at_ms'], 2));
    $isError = $statusCode >= 400 ? 1 : 0;
    $isAuthFailure = $statusCode === 401 ? 1 : 0;

    try {
        $pdo = obsGetPdo();
        $stmt = $pdo->prepare('
            INSERT INTO request_spans (
                trace_id, span_id, parent_span_id, service_name, method, path,
                target_service, status_code, duration_ms, started_at_ms,
                is_error, is_auth_failure, is_inter_service, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $ctx['trace_id'],
            $ctx['span_id'],
            $ctx['parent_span_id'],
            $ctx['service_name'],
            $ctx['method'],
            $ctx['path'],
            $ctx['target_service'],
            $statusCode,
            $durationMs,
            $ctx['started_at_ms'],
            $isError,
            $isAuthFailure,
            $ctx['is_inter_service'],
            date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        // Jangan gagalkan response utama bila logging telemetry bermasalah
    }
}

/**
 * Menghitung ringkasan 5 Metrik Observability + daftar Trace terbaru.
 */
function obsCollectMetrics(): array {
    $pdo = obsGetPdo();

    // Fokus metrik utama pada traffic pintu masuk API Gateway + ringkasan semua span
    $gwSummary = $pdo->query("
        SELECT
            COUNT(*) AS total_requests,
            SUM(CASE WHEN is_error = 1 THEN 1 ELSE 0 END) AS total_errors,
            SUM(CASE WHEN is_auth_failure = 1 THEN 1 ELSE 0 END) AS auth_failures,
            ROUND(AVG(duration_ms), 2) AS avg_latency_ms
        FROM request_spans
        WHERE service_name = 'api-gateway'
    ")->fetch() ?: ['total_requests' => 0, 'total_errors' => 0, 'auth_failures' => 0, 'avg_latency_ms' => 0];

    $totalReq = (int)($gwSummary['total_requests'] ?? 0);
    $totalErr = (int)($gwSummary['total_errors'] ?? 0);
    $authFail = (int)($gwSummary['auth_failures'] ?? 0);
    $avgLatency = (float)($gwSummary['avg_latency_ms'] ?? 0);
    $errorRate = $totalReq > 0 ? round(($totalErr / $totalReq) * 100, 2) : 0.0;

    // P95 Latency pada API Gateway
    $latencies = $pdo->query("
        SELECT duration_ms FROM request_spans
        WHERE service_name = 'api-gateway'
        ORDER BY duration_ms ASC
    ")->fetchAll(PDO::FETCH_COLUMN);
    $p95Latency = 0.0;
    if (!empty($latencies)) {
        $idx = (int)ceil(0.95 * count($latencies)) - 1;
        $idx = max(0, min($idx, count($latencies) - 1));
        $p95Latency = round((float)$latencies[$idx], 2);
    }

    // Metrik per service (semua span)
    $perService = $pdo->query("
        SELECT
            service_name,
            COUNT(*) AS total_spans,
            SUM(CASE WHEN is_error = 1 THEN 1 ELSE 0 END) AS error_count,
            SUM(CASE WHEN is_auth_failure = 1 THEN 1 ELSE 0 END) AS auth_401_count,
            ROUND(AVG(duration_ms), 2) AS avg_ms,
            ROUND(MAX(duration_ms), 2) AS max_ms
        FROM request_spans
        GROUP BY service_name
        ORDER BY total_spans DESC
    ")->fetchAll();

    // Distribusi HTTP Status Code (dari API Gateway)
    $statusDist = $pdo->query("
        SELECT status_code, COUNT(*) AS total
        FROM request_spans
        WHERE service_name = 'api-gateway'
        GROUP BY status_code
        ORDER BY status_code ASC
    ")->fetchAll();

    // Total Inter-Service Calls (komunikasi internal antar microservice)
    $interServiceCalls = (int)$pdo->query("
        SELECT COUNT(*) FROM request_spans WHERE is_inter_service = 1
    ")->fetchColumn();

    // Daftar trace terbaru (dikelompokkan per trace_id)
    $recentTraces = $pdo->query("
        SELECT
            trace_id,
            MIN(started_at_ms) AS trace_start_ms,
            MAX(created_at) AS created_at,
            COUNT(*) AS span_count,
            MAX(CASE WHEN service_name = 'api-gateway' THEN method || ' ' || path END) AS root_operation,
            MAX(CASE WHEN service_name = 'api-gateway' THEN status_code END) AS root_status,
            MAX(CASE WHEN service_name = 'api-gateway' THEN duration_ms END) AS total_duration_ms,
            GROUP_CONCAT(DISTINCT service_name) AS services_involved
        FROM request_spans
        GROUP BY trace_id
        ORDER BY trace_start_ms DESC
        LIMIT 20
    ")->fetchAll();

    return [
        'metrics' => [
            '1_total_requests' => $totalReq,
            '2_error_rate_percent' => $errorRate,
            '3_latency_ms' => [
                'avg' => $avgLatency,
                'p95' => $p95Latency,
            ],
            '4_status_code_distribution' => $statusDist,
            '5_security_and_interservice' => [
                'jwt_auth_failures_401' => $authFail,
                'inter_service_calls'   => $interServiceCalls,
            ],
        ],
        'per_service'   => $perService,
        'recent_traces' => $recentTraces,
    ];
}

function obsGetTraceSpans(string $traceId): array {
    $pdo = obsGetPdo();
    $stmt = $pdo->prepare("
        SELECT * FROM request_spans
        WHERE trace_id = ?
        ORDER BY started_at_ms ASC, id ASC
    ");
    $stmt->execute([$traceId]);
    $spans = $stmt->fetchAll();

    if (empty($spans)) {
        return [];
    }

    $baseStart = (float)$spans[0]['started_at_ms'];
    foreach ($spans as &$s) {
        $s['offset_ms'] = max(0.0, round((float)$s['started_at_ms'] - $baseStart, 2));
    }
    return $spans;
}

function obsResetData(): void {
    $pdo = obsGetPdo();
    $pdo->exec('DELETE FROM request_spans;');
}
