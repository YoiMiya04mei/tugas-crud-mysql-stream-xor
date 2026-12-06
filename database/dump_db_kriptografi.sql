-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: db_kriptografi_xor
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `db_kriptografi_xor`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `db_kriptografi_xor` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `db_kriptografi_xor`;

--
-- Table structure for table `data_pribadi`
--

DROP TABLE IF EXISTS `data_pribadi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `data_pribadi` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kode_rekam` varchar(24) NOT NULL,
  `kategori_data` enum('Umum','Spesifik') NOT NULL DEFAULT 'Spesifik' COMMENT 'Klasifikasi Data Pribadi berdasarkan UU No. 27 Tahun 2022 tentang PDP',
  `nama_lengkap_enc` text NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Data Umum',
  `nik_enc` text NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Nomor Induk Kependudukan',
  `no_telepon_enc` text NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Nomor Telepon',
  `info_kesehatan_enc` text NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Data Spesifik Kesehatan',
  `info_keuangan_enc` text NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Data Spesifik Keuangan Pribadi',
  `catatan_enc` text NOT NULL COMMENT 'Ciphertext Stream XOR (Base64) - Catatan Tambahan',
  `algoritma` varchar(40) NOT NULL DEFAULT 'STREAM-XOR-BASE64',
  `key_checksum` char(16) NOT NULL COMMENT 'Potongan SHA-256 salted checksum untuk verifikasi kecocokan kunci tanpa menyimpan kunci asli',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kode_rekam` (`kode_rekam`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `data_pribadi`
--

LOCK TABLES `data_pribadi` WRITE;
/*!40000 ALTER TABLE `data_pribadi` DISABLE KEYS */;
INSERT INTO `data_pribadi` VALUES (1,'PDP-001','Spesifik','By84KGF9OTM9MTkuDWVZWFcsLw==','Zn9kfXEYemB5aG12HQIAAw==','ZXZie3IZfmR+aG1/','ByckKDhMP3IIIzkuDWBZXFE0IHNhBkInfGkUNT1MWhB9HXw=','Bys4Z2FvCBNpen5lBwYIAAd1Y3MOIEcicgslOC5DU14SZCV2fXxxHWVieWA=','ES8nKGFeIj88PDU8RBJAU0U8Kz1pZw0lMzoxNi5FEhhnY3UeFxlhfSohKDx0ew1TSVNCdXx6','STREAM-XOR-BASE64','013ce40bf9c81e9b','2026-12-06 06:54:28','2026-12-06 06:54:28'),(2,'PDP-002','Spesifik','BicnIGFjPiAhMTgmV1MQYkMhPDo=','ZnxkenEcf2d5Y2R+HQIABg==','ZXZmf3gVfGR8ZGd9','FCI2OyZEawIsPj08RF5ZXBZ4bgUoKl4iPCgjPW9hV15VXTQ+','Gx4EGWEdcnx7ZWBhHwsEHAV4emN+bx17Yml9dANEX1lGFh48Ni0oWWsAOWFhYR0CABwGZX4=','HiIyICwNKiE8IjUhXlsQQFciLydpK0wnMydwICpfRFVAXzMnOCgyRA==','STREAM-XOR-BASE64','013ce40bf9c81e9b','2026-12-06 06:54:28','2026-12-06 06:54:28'),(3,'PDP-003','Umum','Fzs3IGF+Kjw9Pycg','ZntkcXEUeWN5Z216HQIAAA==','ZXZicHEdemN7Ymd8','ASc3KCoNKjYocDcuWVNEU1h1IzYtKF5rOSElJzpe','Fys/PCwNPzc7OCEtWFxXEkQwJTYnKEMscjkxLT1CXlw=','AgAaaWwNCTclJTlvZlNHW1h1Y3MCIF8yMz4xOm9+RVFBQjQ=','STREAM-XOR-BASE64','013ce40bf9c81e9b','2026-12-06 06:54:28','2026-12-06 06:54:28'),(4,'PDP-004','Spesifik','ESskIGFhLiE9MSYmDXNeVVEnLzonKA==','Zn1kfXAffWZ5aW13HQIABQ==','ZXZheHUZfmd/ZmN4','BSs+LDNEICEoMTpvYFNEUxYYJz08Mg1jf3h+YX8Ndhk=','Bys4Z2FgKjwtOSYmDRgaGBxsfmJ7YQBrBigyISFKU14SZjAgNyAlRCAzJw==','BSshOiRZPjg8MTpvXVddQFkmKyAoLw0vMz0xdDtIXlFaFjEnJygvSSomKD4zLkNb','STREAM-XOR-BASE64','013ce40bf9c81e9b','2026-12-06 06:54:28','2026-12-06 06:54:28');
/*!40000 ALTER TABLE `data_pribadi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `log_simulasi_crud`
--

DROP TABLE IF EXISTS `log_simulasi_crud`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `log_simulasi_crud` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `aksi` enum('CREATE','READ','UPDATE','DELETE','ROTATE_KEY','SEED') NOT NULL,
  `kode_rekam` varchar(24) DEFAULT NULL,
  `ringkasan` varchar(255) NOT NULL,
  `cuplikan_ciphertext` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aksi_created` (`aksi`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `log_simulasi_crud`
--

LOCK TABLES `log_simulasi_crud` WRITE;
/*!40000 ALTER TABLE `log_simulasi_crud` DISABLE KEYS */;
INSERT INTO `log_simulasi_crud` VALUES (1,'SEED',NULL,'Memuat 4 data contoh terenkripsi ke MySQL',NULL,'2026-12-06 06:54:28'),(2,'READ',NULL,'Membaca & mendekripsi 4 record dari MySQL (semua kunci cocok)',NULL,'2026-12-06 06:54:28');
/*!40000 ALTER TABLE `log_simulasi_crud` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'db_kriptografi_xor'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-06 13:54:28
