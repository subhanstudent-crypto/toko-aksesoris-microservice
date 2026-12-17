-- ============================================================================
-- SKEMA DATABASE MICROSERVICE TOKO AKSESORIS KOMPUTER
-- Pola: Database-per-Service (3 Database Terpisah, Tanpa Foreign Key Lintas DB)
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. DATABASE SERVICE KATALOG PRODUK (db_katalog)
-- ----------------------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS db_katalog
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_katalog;

CREATE TABLE IF NOT EXISTS produk (
  id INT(11) NOT NULL AUTO_INCREMENT,
  nama_produk VARCHAR(100) NOT NULL,
  deskripsi TEXT NULL,
  harga DECIMAL(12,2) NOT NULL,
  stok INT(11) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_produk_nama (nama_produk)
) ENGINE=InnoDB;

INSERT INTO produk (nama_produk, deskripsi, harga, stok)
SELECT 'Mouse Gaming Wireless G304', 'Mouse wireless sensor HERO 12000 DPI', 450000.00, 15
WHERE NOT EXISTS (SELECT 1 FROM produk WHERE nama_produk = 'Mouse Gaming Wireless G304');

INSERT INTO produk (nama_produk, deskripsi, harga, stok)
SELECT 'Keyboard Mechanical TKL', 'Keyboard mechanical switch tactile RGB', 650000.00, 10
WHERE NOT EXISTS (SELECT 1 FROM produk WHERE nama_produk = 'Keyboard Mechanical TKL');

INSERT INTO produk (nama_produk, deskripsi, harga, stok)
SELECT 'Headset Gaming 7.1 Surround', 'Headset dengan microphone noise-cancelling', 380000.00, 20
WHERE NOT EXISTS (SELECT 1 FROM produk WHERE nama_produk = 'Headset Gaming 7.1 Surround');


-- ----------------------------------------------------------------------------
-- 2. DATABASE SERVICE PESANAN (db_pesanan)
-- ----------------------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS db_pesanan
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_pesanan;

CREATE TABLE IF NOT EXISTS pesanan (
  id INT(11) NOT NULL AUTO_INCREMENT,
  user_id VARCHAR(50) NOT NULL,
  produk_id INT(11) NOT NULL COMMENT 'Referensi logis ke db_katalog.produk.id via REST API',
  jumlah INT(11) NOT NULL,
  total_harga DECIMAL(12,2) NOT NULL,
  status_pesanan ENUM('MENUNGGU_BAYAR', 'DIPROSES', 'SELESAI', 'DIBATALKAN') DEFAULT 'MENUNGGU_BAYAR',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_pesanan_user (user_id),
  INDEX idx_pesanan_produk (produk_id),
  INDEX idx_pesanan_status (status_pesanan)
) ENGINE=InnoDB;


-- ----------------------------------------------------------------------------
-- 3. DATABASE SERVICE PEMBAYARAN (db_pembayaran)
-- ----------------------------------------------------------------------------
CREATE DATABASE IF NOT EXISTS db_pembayaran
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_pembayaran;

CREATE TABLE IF NOT EXISTS pembayaran (
  id INT(11) NOT NULL AUTO_INCREMENT,
  pesanan_id INT(11) NOT NULL COMMENT 'Referensi logis ke db_pesanan.pesanan.id via REST API',
  user_id VARCHAR(50) NOT NULL,
  metode_bayar VARCHAR(50) NOT NULL,
  jumlah_bayar DECIMAL(12,2) NOT NULL,
  status_pembayaran ENUM('PENDING', 'LUNAS', 'GAGAL') DEFAULT 'PENDING',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_pembayaran_pesanan (pesanan_id),
  INDEX idx_pembayaran_user (user_id),
  INDEX idx_pembayaran_status (status_pembayaran)
) ENGINE=InnoDB;
