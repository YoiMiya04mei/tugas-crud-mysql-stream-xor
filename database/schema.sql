-- =============================================================================
-- Skema Database: Implementasi Kriptografi Simetris (Stream XOR)
-- Referensi Konsep: Stream Cipher XOR & Perlindungan Data Pribadi (UU No. 27/2022 PDP)
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `db_kriptografi_xor`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `db_kriptografi_xor`;

DROP TABLE IF EXISTS `log_simulasi_crud`;
DROP TABLE IF EXISTS `data_pribadi`;

CREATE TABLE `data_pribadi` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_rekam` VARCHAR(24) NOT NULL,
  `kategori_data` ENUM('Umum', 'Spesifik') NOT NULL DEFAULT 'Spesifik' COMMENT 'Klasifikasi Data Pribadi berdasarkan UU No. 27 Tahun 2022 tentang PDP',
  `nama_lengkap_enc` TEXT NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Data Umum',
  `nik_enc` TEXT NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Nomor Induk Kependudukan',
  `no_telepon_enc` TEXT NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Nomor Telepon',
  `info_kesehatan_enc` TEXT NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Data Spesifik Kesehatan',
  `info_keuangan_enc` TEXT NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Data Spesifik Keuangan Pribadi',
  `catatan_enc` TEXT NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Catatan Tambahan',
  `algoritma` VARCHAR(40) NOT NULL DEFAULT 'STREAM-XOR-BASE64',
  `key_checksum` CHAR(16) NOT NULL COMMENT 'Potongan SHA-256 salted checksum untuk verifikasi kecocokan kunci tanpa menyimpan kunci asli',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kode_rekam` (`kode_rekam`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `log_simulasi_crud` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `aksi` ENUM('CREATE', 'READ', 'UPDATE', 'DELETE', 'ROTATE_KEY', 'SEED') NOT NULL,
  `kode_rekam` VARCHAR(24) DEFAULT NULL,
  `ringkasan` VARCHAR(255) NOT NULL,
  `cuplikan_ciphertext` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aksi_created` (`aksi`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
