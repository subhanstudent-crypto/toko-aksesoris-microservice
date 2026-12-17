# Toko Aksesoris Komputer — Arsitektur Microservice (3 Service + API Gateway)

Proyek mata kuliah **Arsitektur Microservice (MKU321419)** dengan studi kasus sistem e-commerce Toko Aksesoris Komputer menggunakan **PHP + MySQL (Database-per-Service)**, **API Gateway**, **OpenAPI 3.0**, **Autentikasi JWT (HMAC-SHA256)**, dan **Observability (5 Metrik + Distributed Tracing)**.

## Arsitektur Layanan

| Komponen | Port | Database | Proteksi JWT | Keterangan |
|---|---|---|---|---|
| **API Gateway** | `8000` | - | Forwarding Header | Satu-satunya pintu masuk klien, routing ke 3 service, generator token `/auth/token`, & Dasbor `/dashboard` |
| **Service Katalog Produk** | `8001` | `db_katalog` | Publik | 5 endpoint REST CRUD `/produk` & `/produk/{id}` |
| **Service Pesanan** | `8002` | `db_pesanan` | Wajib JWT | 5 endpoint REST `/pesanan`, terintegrasi dengan Service Katalog Produk |
| **Service Pembayaran** | `8003` | `db_pembayaran` | Wajib JWT | 5 endpoint REST `/pembayaran`, terintegrasi dengan Service Pesanan |

## Struktur Folder
- `api-gateway/` — Router gateway (`index.php`) & halaman dasbor observability (`dashboard.php`)
- `service-katalog/` — Service Katalog Produk (`index.php`)
- `service-pesanan/` — Service Pesanan (`index.php`)
- `service-pembayaran/` — Service Pembayaran (`index.php`)
- `shared/` — Helper autentikasi JWT (`jwt.php`) & observability (`observability.php`)
- `docs/` — Kontrak `openapi.yaml`, skema database `schema.sql`, & `panduan-laporan.md`
- `tests/` — Pengujian otomatis 8 skenario integration test (`run_8_scenarios.php`)
- `start-all.bat` / `stop-all.bat` — Script menjalankan dan menghentikan seluruh server PHP

## Cara Menjalankan
1. Nyalakan **MySQL** di XAMPP dan import `docs/schema.sql`.
2. Jalankan `start-all.bat`.
3. Jalankan uji integrasi 8 skenario:
   ```powershell
   C:\xampp\php\php.exe tests\run_8_scenarios.php
   ```
4. Buka dasbor observability & trace di browser:
   - `http://localhost:8000/dashboard`
