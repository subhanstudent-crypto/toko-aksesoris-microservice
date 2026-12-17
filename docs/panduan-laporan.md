# Panduan Menjalankan Proyek & Materi Laporan PDF
**Mata Kuliah:** Arsitektur Microservice (MKU321419)  
**Studi Kasus:** E-Commerce Toko Aksesoris Komputer (`toko-aksesoris-microservice`)

---

## 1. Cara Menjalankan Sistem
1. Pastikan **MySQL di XAMPP** menyala. Jika database belum dibuat, import file `docs/schema.sql` lewat phpMyAdmin.
2. Jalankan semua service & API Gateway dengan klik dua kali `start-all.bat` (atau jalankan dari terminal):
   - API Gateway: `http://localhost:8000`
   - Service Katalog Produk: `http://127.0.0.1:8001`
   - Service Pesanan: `http://127.0.0.1:8002`
   - Service Pembayaran: `http://127.0.0.1:8003`
3. Buka **Dasbor Observability & Distributed Tracing** di browser:
   - `http://localhost:8000/dashboard`
4. Jalankan pengujian otomatis 8 skenario:
   ```powershell
   C:\xampp\php\php.exe tests\run_8_scenarios.php
   ```
5. Matikan semua server PHP saat selesai dengan menjalankan `stop-all.bat`.

---

## 2. Materi Jawaban 5 Butir Soal (Siap Masuk ke Laporan PDF)

### Butir Soal 1: Dekomposisi Domain & Batas Entitas
**Alasan Pembagian 3 Service:**  
Domain e-commerce Toko Aksesoris Komputer dibagi menjadi 3 bounded context terpisah (Katalog Produk, Pesanan, Pembayaran) menggunakan pola *Database-per-Service*. Tujuannya agar setiap service memiliki tanggung jawab tunggal (*Single Responsibility*), dapat dikembangkan/diubah secara independen tanpa merusak service lain, tidak berbagi tabel database secara langsung (*loose coupling*), serta memungkinkan penerapan kebijakan keamanan berbeda (Katalog bersifat publik, sedangkan Pesanan dan Pembayaran diproteksi JWT).

**Tabel Dekomposisi Service (Tidak Tumpang Tindih):**

| No | Nama Service | Port | Database & Entitas Unik | Tanggung Jawab Utama | Proteksi JWT |
|---|---|---|---|---|---|
| 1 | **Service Katalog Produk** | `8001` | `db_katalog` (`produk`: `id`, `nama_produk`, `deskripsi`, `harga`, `stok`, `created_at`) | Mengelola master data produk aksesoris komputer, harga, dan stok | Publik (Tanpa JWT) |
| 2 | **Service Pesanan** | `8002` | `db_pesanan` (`pesanan`: `id`, `user_id`, `produk_id`, `jumlah`, `total_harga`, `status_pesanan`, `created_at`) | Membuat, melihat, mengubah status, dan membatalkan pesanan; validasi stok ke Katalog via REST | Wajib JWT |
| 3 | **Service Pembayaran** | `8003` | `db_pembayaran` (`pembayaran`: `id`, `pesanan_id`, `user_id`, `metode_bayar`, `jumlah_bayar`, `status_pembayaran`, `created_at`) | Mencatat transaksi pembayaran & memperbarui status bayar; verifikasi tagihan ke Pesanan via REST | Wajib JWT |

> **Catatan Batas Entitas:** Tidak ada *foreign key* lintas database. Service Pesanan hanya menyimpan `produk_id` sebagai referensi logis ke Katalog, dan Service Pembayaran hanya menyimpan `pesanan_id` sebagai referensi logis ke Pesanan.

---

### Butir Soal 2: 5 Endpoint Service Katalog Produk
Kontrak lengkap tertulis di `docs/openapi.yaml` (OpenAPI 3.0.3). Berikut 5 endpoint pada **Service Katalog Produk**:

| No | Endpoint | HTTP Method | Fungsi | Status Code Sukses | Status Code Gagal |
|---|---|---|---|---|---|
| 1 | `/produk` | `GET` | Mengambil seluruh daftar produk aksesoris | `200 OK` | `500 Internal Server Error` (jika koneksi DB gagal) |
| 2 | `/produk` | `POST` | Menambahkan produk baru ke katalog | `201 Created` | `400 Bad Request` (field wajib kosong) |
| 3 | `/produk/{id}` | `GET` | Mengambil detail 1 produk berdasarkan ID | `200 OK` | `404 Not Found` (ID tidak ada / bukan angka) |
| 4 | `/produk/{id}` | `PUT` | Memperbarui data produk berdasarkan ID | `200 OK` | `400 Bad Request` (input tidak valid), `404 Not Found` (ID tidak ditemukan) |
| 5 | `/produk/{id}` | `DELETE` | Menghapus produk berdasarkan ID | `200 OK` | `404 Not Found` (ID tidak ditemukan) |

---

### Butir Soal 3: Alur Request Klien Melalui API Gateway
Semua klien wajib mengakses sistem melalui **1 pintu masuk API Gateway (`http://localhost:8000`)** yang didefinisikan di `api-gateway/index.php`:
1. **Routing ke Service Pesanan (`POST /pesanan`):**  
   Klien mengirim request `POST http://localhost:8000/pesanan` dengan header `Authorization: Bearer <token>`. API Gateway membuat `X-Trace-Id` & `X-Span-Id`, lalu meneruskan request (beserta header `Authorization` dan `X-Parent-Span-Id`) ke `service-pesanan` (`http://127.0.0.1:8002/pesanan`). Setelah JWT valid, `service-pesanan` melakukan HTTP GET internal ke `service-katalog` (`http://127.0.0.1:8001/produk/{id}`) untuk cek eksistensi, harga, dan stok produk sebelum menyimpan pesanan (`201 Created`).
2. **Routing ke Service Pembayaran (`POST /pembayaran`):**  
   Klien mengirim request `POST http://localhost:8000/pembayaran` dengan header `Authorization: Bearer <token>`. API Gateway merutekan ke `service-pembayaran` (`http://127.0.0.1:8003/pembayaran`). Setelah JWT valid, `service-pembayaran` memanggil `service-pesanan` (`GET http://127.0.0.1:8002/pesanan/{id}`) sambil meneruskan token JWT dan `X-Trace-Id` untuk mengambil `total_harga` pesanan, lalu menyimpan transaksi pembayaran dengan status `PENDING` (`201 Created`).

---

### Butir Soal 4: Verifikasi Signature JWT & Penolakan Token Kedaluwarsa
Mekanisme autentikasi JWT diimplementasikan pada `shared/jwt.php` dan dipanggil oleh `requireJwtAuth()` di awal eksekusi `service-pembayaran/index.php` (serta `service-pesanan/index.php`):
1. **Ekstraksi Token (`getBearerToken`):** Mengambil header `Authorization: Bearer <token>`. Jika tidak ada header atau token kosong, service langsung menghentikan eksekusi dan mengembalikan `401 Unauthorized`.
2. **Pemecahan 3 Bagian Token (`verifyJwt`):** Token dipecah berdasarkan tanda titik menjadi `header.payload.signature`. Jika jumlah bagian tidak sama dengan 3, dikembalikan `401`.
3. **Verifikasi Signature (`HMAC-SHA256`):** Service menghitung ulang signature dari `"$headerEncoded.$payloadEncoded"` menggunakan `JWT_SECRET` dan membandingkannya secara aman dengan `hash_equals()`. Jika tidak cocok (token dimodifikasi/palsu), ditolak dengan `401 Unauthorized`.
4. **Verifikasi Klaim Kedaluwarsa (`exp`):** Payload di-decode dari Base64URL menjadi JSON, lalu dicek kondisi `(!isset($payload['exp']) || time() >= $payload['exp'])`. Jika waktu saat ini sudah melewati atau sama dengan `exp` (seperti pada Skenario 7 dengan token `?expired=1`), fungsi `requireJwtAuth()` langsung mengembalikan status HTTP `401 Unauthorized` dengan pesan *"Token JWT sudah kedaluwarsa (expired)"*.

---

### Butir Soal 5: 5 Metrik Observability & Trace Perjalanan Request pada Dasbor
Observability diimplementasikan melalui `shared/observability.php` (menyimpan span ke `shared/observability.sqlite`) dan ditampilkan di dasbor `http://localhost:8000/dashboard` (`api-gateway/dashboard.php`):
1. **Metrik 1 — Total Requests (Throughput):** Total request yang masuk melalui API Gateway.
2. **Metrik 2 — Error Rate (%):** Persentase request dengan status HTTP `4xx` / `5xx` dibanding total request.
3. **Metrik 3 — Latency (Avg & P95 Response Time dalam ms):** Rata-rata dan persentil ke-95 waktu pemrosesan request.
4. **Metrik 4 — Distribusi HTTP Status Code:** Rincian jumlah kemunculan status `200`, `201`, `400`, `401`, `404`, `502`.
5. **Metrik 5 — Auth Rejections (`401`) & Inter-Service Calls:** Jumlah penolakan token JWT (`401`) serta jumlah panggilan internal antar microservice (`service-pesanan -> service-katalog` dan `service-pembayaran -> service-pesanan`).
6. **Distributed Trace Waterfall:** Dengan memilih salah satu `Trace ID` pada dasbor (misalnya transaksi `POST /pembayaran`), dasbor menampilkan grafik waterfall perjalanan request secara berurutan mulai dari `api-gateway` -> `service-pembayaran` -> `service-pesanan` beserta offset milidetik, durasi tiap span, dan status code-nya. *(Screenshot halaman `/dashboard` saat menampilkan 5 metrik dan waterfall trace ini untuk dimasukkan ke laporan PDF).*

---

## 3. Perintah `curl` Manual 8 Skenario (Jika Ingin Uji di Terminal / Import ke Postman)

Ambil token terlebih dahulu di browser atau PowerShell:
- Token Valid: `http://localhost:8000/auth/token`
- Token Expired: `http://localhost:8000/auth/token?expired=1`

```powershell
# 1. GET /produk (200 OK)
curl.exe -i http://localhost:8000/produk

# 2. POST /produk valid (201 Created)
curl.exe -i -X POST http://localhost:8000/produk -H "Content-Type: application/json" -d "{\"nama_produk\":\"Webcam HD 1080p\",\"deskripsi\":\"Webcam autofocus\",\"harga\":320000,\"stok\":12}"

# 3. GET /produk/{id} tidak ada (404 Not Found)
curl.exe -i http://localhost:8000/produk/999999

# 4. POST /pesanan dengan JWT valid (201 Created) -> ganti <TOKEN_VALID>
curl.exe -i -X POST http://localhost:8000/pesanan -H "Content-Type: application/json" -H "Authorization: Bearer <TOKEN_VALID>" -d "{\"produk_id\":1,\"jumlah\":2}"

# 5. GET /pesanan/{id} tidak ada (404 Not Found) -> ganti <TOKEN_VALID>
curl.exe -i http://localhost:8000/pesanan/999999 -H "Authorization: Bearer <TOKEN_VALID>"

# 6. POST /pembayaran dengan JWT valid (201 Created) -> ganti <TOKEN_VALID>
curl.exe -i -X POST http://localhost:8000/pembayaran -H "Content-Type: application/json" -H "Authorization: Bearer <TOKEN_VALID>" -d "{\"pesanan_id\":1,\"metode_bayar\":\"QRIS\"}"

# 7. PUT /pembayaran/{id}/status dengan JWT kedaluwarsa (401 Unauthorized) -> ganti <TOKEN_EXPIRED>
curl.exe -i -X PUT http://localhost:8000/pembayaran/1/status -H "Content-Type: application/json" -H "Authorization: Bearer <TOKEN_EXPIRED>" -d "{\"status\":\"LUNAS\"}"

# 8. GET /pesanan/{id} tanpa token JWT (401 Unauthorized)
curl.exe -i http://localhost:8000/pesanan/1
```
