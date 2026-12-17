<?php
// Dasbor Observability & Distributed Tracing untuk API Gateway (port 8000)
?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Observability Dashboard — Toko Aksesoris Microservice</title>
  <style>
    :root {
      --bg: #0f172a;
      --panel: #1e293b;
      --panel-2: #0b1220;
      --border: #334155;
      --text: #f1f5f9;
      --muted: #94a3b8;
      --blue: #38bdf8;
      --green: #22c55e;
      --yellow: #f59e0b;
      --red: #ef4444;
      --purple: #a78bfa;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      padding: 24px;
    }
    .container { max-width: 1280px; margin: 0 auto; }
    header {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      margin-bottom: 24px;
      padding-bottom: 16px;
      border-bottom: 1px solid var(--border);
    }
    h1 { margin: 0; font-size: 22px; font-weight: 700; }
    .subtitle { color: var(--muted); font-size: 13px; margin-top: 4px; }
    .actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    button {
      background: #2563eb;
      color: #fff;
      border: none;
      border-radius: 8px;
      padding: 8px 14px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
    }
    button:hover { opacity: 0.9; }
    button.secondary { background: var(--panel); border: 1px solid var(--border); color: var(--text); }
    button.danger { background: #991b1b; }
    .health-bar {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 20px;
    }
    .health-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: var(--panel);
      border: 1px solid var(--border);
      padding: 8px 12px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 600;
    }
    .dot { width: 9px; height: 9px; border-radius: 50%; }
    .dot.up { background: var(--green); box-shadow: 0 0 8px var(--green); }
    .dot.down { background: var(--red); box-shadow: 0 0 8px var(--red); }

    .metrics-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
      margin-bottom: 24px;
    }
    .card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
    }
    .metric-label {
      font-size: 12px;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.04em;
      margin-bottom: 8px;
    }
    .metric-val { font-size: 28px; font-weight: 700; color: var(--blue); }
    .metric-sub { font-size: 12px; color: var(--muted); margin-top: 6px; }

    .grid-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 16px;
      margin-bottom: 24px;
    }
    @media (max-width: 900px) { .grid-2 { grid-template-columns: 1fr; } }

    h2 { font-size: 16px; margin: 0 0 12px 0; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th, td {
      text-align: left;
      padding: 9px 10px;
      border-bottom: 1px solid var(--border);
    }
    th { color: var(--muted); font-weight: 600; font-size: 12px; }
    tr.clickable { cursor: pointer; }
    tr.clickable:hover { background: rgba(56, 189, 248, 0.08); }
    tr.selected { background: rgba(56, 189, 248, 0.16); }

    .badge {
      display: inline-block;
      padding: 2px 8px;
      border-radius: 6px;
      font-size: 11px;
      font-weight: 700;
    }
    .b-2xx { background: rgba(34, 197, 94, 0.18); color: #4ade80; }
    .b-4xx { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
    .b-401 { background: rgba(239, 68, 68, 0.22); color: #f87171; }
    .b-5xx { background: rgba(239, 68, 68, 0.3); color: #fca5a5; }
    .b-svc { background: rgba(167, 139, 250, 0.18); color: #c4b5fd; }

    .status-bars { display: flex; flex-direction: column; gap: 10px; }
    .bar-row { display: flex; align-items: center; gap: 10px; font-size: 13px; }
    .bar-track {
      flex: 1;
      height: 10px;
      background: var(--panel-2);
      border-radius: 999px;
      overflow: hidden;
    }
    .bar-fill { height: 100%; border-radius: 999px; }

    .waterfall {
      background: var(--panel-2);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 14px;
    }
    .span-row {
      display: grid;
      grid-template-columns: 240px 1fr 90px;
      gap: 12px;
      align-items: center;
      padding: 8px 0;
      border-bottom: 1px dashed rgba(148, 163, 184, 0.18);
      font-size: 13px;
    }
    .span-row:last-child { border-bottom: none; }
    .span-track {
      position: relative;
      height: 18px;
      background: rgba(255,255,255,0.04);
      border-radius: 4px;
    }
    .span-bar {
      position: absolute;
      top: 2px;
      bottom: 2px;
      border-radius: 4px;
      min-width: 6px;
    }
    code {
      font-family: Consolas, monospace;
      font-size: 12px;
      color: var(--blue);
    }
    .empty { color: var(--muted); font-size: 13px; padding: 12px 0; }
  </style>
</head>
<body>
<div class="container">
  <header>
    <div>
      <h1>Observability &amp; Trace Dashboard</h1>
      <div class="subtitle">Toko Aksesoris Microservice &bull; 5 Metrik Observability + Distributed Tracing (API Gateway :8000)</div>
    </div>
    <div class="actions">
      <button onclick="loadData()">Refresh Data</button>
      <button class="secondary" onclick="window.open('/metrics', '_blank')">JSON /metrics</button>
      <button class="danger" onclick="resetObservability()">Reset Log</button>
    </div>
  </header>

  <div class="health-bar" id="healthBar"></div>

  <!-- 5 METRIK OBSERVABILITY -->
  <div class="metrics-grid">
    <div class="card">
      <div class="metric-label">1. Total Requests (Throughput)</div>
      <div class="metric-val" id="mTotalReq">0</div>
      <div class="metric-sub">Request masuk lewat API Gateway</div>
    </div>
    <div class="card">
      <div class="metric-label">2. Error Rate</div>
      <div class="metric-val" id="mErrorRate" style="color: var(--yellow);">0%</div>
      <div class="metric-sub">Persentase status HTTP 4xx &amp; 5xx</div>
    </div>
    <div class="card">
      <div class="metric-label">3. Latency (Avg / P95)</div>
      <div class="metric-val" id="mLatency" style="color: var(--green);">0 ms</div>
      <div class="metric-sub" id="mLatencySub">P95: 0 ms</div>
    </div>
    <div class="card">
      <div class="metric-label">4. Status Code Dominan</div>
      <div class="metric-val" id="mTopStatus" style="color: var(--purple);">-</div>
      <div class="metric-sub">Lihat rincian distribusi status di bawah</div>
    </div>
    <div class="card">
      <div class="metric-label">5. Auth Reject (401) &amp; Inter-Service</div>
      <div class="metric-val" id="mSecInter" style="color: var(--red);">0 / 0</div>
      <div class="metric-sub">Penolakan JWT (401) / Panggilan antar-service</div>
    </div>
  </div>

  <div class="grid-2">
    <div class="card">
      <h2>Distribusi HTTP Status Code (Metrik #4)</h2>
      <div class="status-bars" id="statusDist"></div>
    </div>
    <div class="card">
      <h2>Performa per Microservice</h2>
      <table>
        <thead>
          <tr>
            <th>Service</th>
            <th>Span</th>
            <th>Error</th>
            <th>401</th>
            <th>Avg (ms)</th>
            <th>Max (ms)</th>
          </tr>
        </thead>
        <tbody id="perServiceBody"></tbody>
      </table>
    </div>
  </div>

  <div class="card" style="margin-bottom: 24px;">
    <h2>Distributed Trace Waterfall (Perjalanan Request Antar Service)</h2>
    <div id="traceDetailMeta" class="subtitle" style="margin-bottom: 12px;">
      Klik salah satu baris trace di tabel bawah untuk melihat detail perjalanan span antar service.
    </div>
    <div class="waterfall" id="waterfallBox">
      <div class="empty">Belum ada trace yang dipilih.</div>
    </div>
  </div>

  <div class="card">
    <h2>Riwayat Trace Terbaru (20 Terakhir)</h2>
    <table>
      <thead>
        <tr>
          <th>Trace ID</th>
          <th>Operasi Root</th>
          <th>Service Terlibat</th>
          <th>Span</th>
          <th>Status</th>
          <th>Durasi</th>
          <th>Waktu</th>
        </tr>
      </thead>
      <tbody id="tracesBody"></tbody>
    </table>
  </div>
</div>

<script>
let selectedTraceId = null;

function statusBadge(code) {
  const c = Number(code);
  let cls = 'b-2xx';
  if (c === 401) cls = 'b-401';
  else if (c >= 400 && c < 500) cls = 'b-4xx';
  else if (c >= 500) cls = 'b-5xx';
  return `<span class="badge ${cls}">${c || '-'}</span>`;
}

function statusColor(code) {
  const c = Number(code);
  if (c >= 200 && c < 300) return '#22c55e';
  if (c === 401) return '#ef4444';
  if (c >= 400 && c < 500) return '#f59e0b';
  return '#dc2626';
}

async function loadData() {
  const res = await fetch('/api/observability');
  const data = await res.json();

  // Health Bar
  const hb = document.getElementById('healthBar');
  hb.innerHTML = (data.services_health || []).map(s => `
    <div class="health-pill">
      <span class="dot ${s.up ? 'up' : 'down'}"></span>
      <span>${s.name} (:${s.port}) — ${s.up ? 'UP' : 'DOWN'}</span>
    </div>
  `).join('');

  const m = data.metrics;
  document.getElementById('mTotalReq').textContent = m['1_total_requests'];
  document.getElementById('mErrorRate').textContent = m['2_error_rate_percent'] + '%';
  document.getElementById('mLatency').textContent = m['3_latency_ms'].avg + ' ms';
  document.getElementById('mLatencySub').textContent = 'P95 Latency: ' + m['3_latency_ms'].p95 + ' ms';

  const dist = m['4_status_code_distribution'] || [];
  if (dist.length > 0) {
    const sorted = [...dist].sort((a, b) => b.total - a.total);
    document.getElementById('mTopStatus').textContent = `${sorted[0].status_code} (${sorted[0].total}x)`;
  } else {
    document.getElementById('mTopStatus').textContent = '-';
  }

  const sec = m['5_security_and_interservice'];
  document.getElementById('mSecInter').textContent = `${sec.jwt_auth_failures_401} / ${sec.inter_service_calls}`;

  // Status Distribution Bars
  const maxStatus = Math.max(1, ...dist.map(d => Number(d.total)));
  document.getElementById('statusDist').innerHTML = dist.length
    ? dist.map(d => `
      <div class="bar-row">
        <div style="width:55px;">${statusBadge(d.status_code)}</div>
        <div class="bar-track">
          <div class="bar-fill" style="width:${(d.total / maxStatus) * 100}%; background:${statusColor(d.status_code)};"></div>
        </div>
        <div style="width:45px; text-align:right; font-weight:600;">${d.total}</div>
      </div>
    `).join('')
    : '<div class="empty">Belum ada traffic masuk.</div>';

  // Per-Service Table
  const ps = data.per_service || [];
  document.getElementById('perServiceBody').innerHTML = ps.length
    ? ps.map(r => `
      <tr>
        <td><span class="badge b-svc">${r.service_name}</span></td>
        <td>${r.total_spans}</td>
        <td>${r.error_count}</td>
        <td>${r.auth_401_count}</td>
        <td>${r.avg_ms} ms</td>
        <td>${r.max_ms} ms</td>
      </tr>
    `).join('')
    : '<tr><td colspan="6" class="empty">Belum ada data service.</td></tr>';

  // Recent Traces
  const traces = data.recent_traces || [];
  if (!selectedTraceId && traces.length > 0) {
    // Prioritaskan trace yang punya > 2 span (inter-service) sebagai contoh awal
    const multi = traces.find(t => Number(t.span_count) > 2);
    selectedTraceId = (multi || traces[0]).trace_id;
  }

  document.getElementById('tracesBody').innerHTML = traces.length
    ? traces.map(t => `
      <tr class="clickable ${t.trace_id === selectedTraceId ? 'selected' : ''}" onclick="selectTrace('${t.trace_id}')">
        <td><code>${t.trace_id}</code></td>
        <td><code>${t.root_operation || '-'}</code></td>
        <td>${(t.services_involved || '').split(',').map(s => `<span class="badge b-svc">${s}</span>`).join(' ')}</td>
        <td>${t.span_count}</td>
        <td>${statusBadge(t.root_status)}</td>
        <td>${t.total_duration_ms ?? '-'} ms</td>
        <td style="color:var(--muted);">${t.created_at}</td>
      </tr>
    `).join('')
    : '<tr><td colspan="7" class="empty">Belum ada trace tercatat. Jalankan skenario curl/Postman lewat API Gateway (:8000).</td></tr>';

  if (selectedTraceId) {
    await loadTraceDetail(selectedTraceId);
  }
}

async function selectTrace(traceId) {
  selectedTraceId = traceId;
  await loadData();
}

async function loadTraceDetail(traceId) {
  const res = await fetch('/api/observability?trace_id=' + encodeURIComponent(traceId));
  const data = await res.json();
  const spans = data.trace_spans || [];

  const meta = document.getElementById('traceDetailMeta');
  const box = document.getElementById('waterfallBox');

  if (!spans.length) {
    meta.textContent = 'Trace tidak ditemukan.';
    box.innerHTML = '<div class="empty">Tidak ada span untuk trace ini.</div>';
    return;
  }

  const totalWindow = Math.max(1, ...spans.map(s => Number(s.offset_ms) + Number(s.duration_ms)));
  meta.innerHTML = `Trace ID: <code>${traceId}</code> &bull; Total Span: <b>${spans.length}</b> &bull; Total Window: <b>${totalWindow.toFixed(2)} ms</b>`;

  box.innerHTML = spans.map((s, idx) => {
    const leftPct = Math.min(95, (Number(s.offset_ms) / totalWindow) * 100);
    const widthPct = Math.max(2, (Number(s.duration_ms) / totalWindow) * 100);
    const indent = s.parent_span_id ? (Number(s.is_inter_service) ? 28 : 14) : 0;
    const prefix = s.parent_span_id ? '↳ ' : '';
    const callerInfo = s.target_service && Number(s.is_inter_service) ? ` (dipanggil oleh ${s.target_service})` : '';

    return `
      <div class="span-row">
        <div style="padding-left:${indent}px;">
          <div>${prefix}<span class="badge b-svc">${s.service_name}</span>${callerInfo}</div>
          <div style="margin-top:3px;"><code>${s.method} ${s.path}</code></div>
        </div>
        <div class="span-track" title="Offset: ${s.offset_ms}ms | Durasi: ${s.duration_ms}ms">
          <div class="span-bar" style="left:${leftPct}%; width:${widthPct}%; background:${statusColor(s.status_code)};"></div>
        </div>
        <div style="text-align:right;">
          ${statusBadge(s.status_code)}
          <div style="font-size:11px; color:var(--muted); margin-top:3px;">${s.duration_ms} ms</div>
        </div>
      </div>
    `;
  }).join('');
}

async function resetObservability() {
  if (!confirm('Hapus semua log metrik & trace?')) return;
  await fetch('/api/observability?reset=1', { method: 'POST' });
  selectedTraceId = null;
  document.getElementById('waterfallBox').innerHTML = '<div class="empty">Log observability dikosongkan.</div>';
  await loadData();
}

loadData();
</script>
</body>
</html>
