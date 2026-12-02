/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.16-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: db_peminjaman_alat
-- ------------------------------------------------------
-- Server version	10.11.16-MariaDB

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
-- Table structure for table `alat`
--

DROP TABLE IF EXISTS `alat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `alat` (
  `id_alat` int(11) NOT NULL AUTO_INCREMENT,
  `id_kategori` int(11) NOT NULL,
  `kode_alat` varchar(20) NOT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `nama_alat` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `keterangan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_alat`),
  UNIQUE KEY `uq_alat_kode` (`kode_alat`),
  UNIQUE KEY `uq_alat_barcode` (`barcode`),
  KEY `fk_alat_kategori` (`id_kategori`),
  KEY `idx_alat_nama` (`nama_alat`),
  CONSTRAINT `fk_alat_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `alat`
--

LOCK TABLES `alat` WRITE;
/*!40000 ALTER TABLE `alat` DISABLE KEYS */;
INSERT INTO `alat` VALUES
(1,1,'ALT-001','ALT-001','Laptop Praktik',10,'baik',NULL),
(2,1,'ALT-002','ALT-002','Mouse USB',15,'baik',NULL),
(3,2,'ALT-003','ALT-003','Router MikroTik',5,'baik',NULL),
(4,2,'ALT-004','ALT-004','Switch 8 Port',6,'baik',NULL),
(5,2,'ALT-005','ALT-005','Crimping Tool',8,'baik',NULL),
(6,3,'ALT-006','ALT-006','Multimeter Digital',6,'baik',NULL),
(7,3,'ALT-007','ALT-007','Solder Set',5,'rusak ringan',NULL),
(8,4,'ALT-008','ALT-008','Proyektor',3,'baik',NULL),
(9,1,'ALT-009','ALT-009','Keyboard USB',12,'baik',NULL);
/*!40000 ALTER TABLE `alat` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_alat_bi_barcode
BEFORE INSERT ON alat
FOR EACH ROW
BEGIN
    IF NEW.barcode IS NULL OR TRIM(NEW.barcode) = '' THEN
        SET NEW.barcode = NEW.kode_alat;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_alat_bu_cek_stok
BEFORE UPDATE ON alat
FOR EACH ROW
BEGIN
    IF NEW.stok < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `kategori`
--

DROP TABLE IF EXISTS `kategori`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `uq_kategori_nama` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kategori`
--

LOCK TABLES `kategori` WRITE;
/*!40000 ALTER TABLE `kategori` DISABLE KEYS */;
INSERT INTO `kategori` VALUES
(1,'Komputer','Perangkat komputer dan aksesoris'),
(2,'Jaringan','Perangkat jaringan komputer'),
(3,'Elektronika','Alat ukur dan perakitan elektronika'),
(4,'Presentasi','Perangkat pendukung presentasi');
/*!40000 ALTER TABLE `kategori` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `log_aktivitas`
--

DROP TABLE IF EXISTS `log_aktivitas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `fk_log_user` (`id_user`),
  KEY `idx_log_waktu` (`waktu`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `log_aktivitas`
--

LOCK TABLES `log_aktivitas` WRITE;
/*!40000 ALTER TABLE `log_aktivitas` DISABLE KEYS */;
INSERT INTO `log_aktivitas` VALUES
(1,4,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID 1 sejumlah 2 unit','2026-12-02 00:04:21'),
(2,2,'STATUS DISETUJUI','Peminjaman ID 1 berubah dari menunggu menjadi disetujui','2026-12-02 00:04:21'),
(3,2,'STATUS DIKEMBALIKAN','Peminjaman ID 1 berubah dari disetujui menjadi dikembalikan','2026-12-02 00:04:21'),
(4,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID 2 sejumlah 5 unit','2026-12-02 00:04:32'),
(5,2,'STATUS DITOLAK','Peminjaman ID 2 berubah dari menunggu menjadi ditolak','2026-12-02 00:04:33'),
(6,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID 3 sejumlah 1 unit','2026-12-02 00:04:43'),
(7,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID 4 sejumlah 1 unit','2026-12-02 00:04:43'),
(8,3,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID 5 sejumlah 1 unit','2026-12-02 00:04:43'),
(9,4,'PENGAJUAN PEMINJAMAN','Pengajuan peminjaman ID 6 sejumlah 1 unit','2026-12-02 00:06:33');
/*!40000 ALTER TABLE `log_aktivitas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `peminjaman`
--

DROP TABLE IF EXISTS `peminjaman`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_alat` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_peminjaman`),
  KEY `fk_peminjaman_user` (`id_user`),
  KEY `fk_peminjaman_alat` (`id_alat`),
  KEY `fk_peminjaman_petugas` (`id_petugas`),
  KEY `idx_peminjaman_status` (`status`),
  CONSTRAINT `fk_peminjaman_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE,
  CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  CONSTRAINT `chk_pinjam_jumlah` CHECK (`jumlah` > 0),
  CONSTRAINT `chk_pinjam_tanggal` CHECK (`tgl_kembali_rencana` >= `tgl_pinjam`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `peminjaman`
--

LOCK TABLES `peminjaman` WRITE;
/*!40000 ALTER TABLE `peminjaman` DISABLE KEYS */;
INSERT INTO `peminjaman` VALUES
(1,4,3,2,2,'2026-12-02 07:04:21','2026-12-02','2026-12-04','dikembalikan',NULL),
(2,3,8,2,5,'2026-12-02 07:04:32','2026-12-02','2026-12-04','ditolak','Stok tidak mencukupi'),
(3,3,1,NULL,1,'2026-12-02 07:04:43','2026-12-02','2026-12-05','menunggu',NULL),
(4,3,2,NULL,1,'2026-12-02 07:04:43','2026-12-02','2026-12-05','menunggu',NULL),
(5,3,4,NULL,1,'2026-12-02 07:04:43','2026-12-02','2026-12-05','menunggu',NULL),
(6,4,6,2,1,'2026-12-02 07:06:33','2026-11-22','2026-11-27','disetujui',NULL);
/*!40000 ALTER TABLE `peminjaman` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_peminjaman_ai_log
AFTER INSERT ON peminjaman
FOR EACH ROW
BEGIN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    VALUES (
        NEW.id_user,
        'PENGAJUAN PEMINJAMAN',
        CONCAT('Pengajuan peminjaman ID ', NEW.id_peminjaman, ' sejumlah ', NEW.jumlah, ' unit')
    );
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_peminjaman_au_log
AFTER UPDATE ON peminjaman
FOR EACH ROW
BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
        VALUES (
            COALESCE(NEW.id_petugas, NEW.id_user),
            CONCAT('STATUS ', UPPER(NEW.status)),
            CONCAT('Peminjaman ID ', NEW.id_peminjaman, ' berubah dari ', OLD.status, ' menjadi ', NEW.status)
        );
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `pengembalian`
--

DROP TABLE IF EXISTS `pengembalian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_pengembalian`),
  UNIQUE KEY `uq_pengembalian_peminjaman` (`id_peminjaman`),
  KEY `fk_pengembalian_petugas` (`id_petugas`),
  CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengembalian`
--

LOCK TABLES `pengembalian` WRITE;
/*!40000 ALTER TABLE `pengembalian` DISABLE KEYS */;
INSERT INTO `pengembalian` VALUES
(1,1,2,'2026-12-08','baik',4,16000.00,NULL);
/*!40000 ALTER TABLE `pengembalian` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_pengembalian_ai
AFTER INSERT ON pengembalian
FOR EACH ROW
BEGIN
    DECLARE v_id_alat INT;
    DECLARE v_jumlah INT;

    SELECT id_alat, jumlah
    INTO v_id_alat, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = NEW.id_peminjaman;

    UPDATE alat
    SET stok = stok + v_jumlah
    WHERE id_alat = v_id_alat;

    UPDATE peminjaman
    SET status = 'dikembalikan'
    WHERE id_peminjaman = NEW.id_peminjaman;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_users_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'Administrator','admin','240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9','admin','081200000001','aktif','2026-12-01 23:59:52'),
(2,'Budi Petugas','petugas1','2dad904f71aa0dcf6ea1addaa084a5865ffe448e4d3f900668e1cc7e7b6153d7','petugas','081200000002','aktif','2026-12-01 23:59:52'),
(3,'Siti Aminah','siswa1','ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9','peminjam','081200000003','aktif','2026-12-01 23:59:52'),
(4,'Andi Pratama','siswa2','ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9','peminjam','081200000004','aktif','2026-12-01 23:59:52');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `v_inventaris_alat`
--

DROP TABLE IF EXISTS `v_inventaris_alat`;
/*!50001 DROP VIEW IF EXISTS `v_inventaris_alat`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_inventaris_alat` AS SELECT
 1 AS `id_alat`,
  1 AS `kode_alat`,
  1 AS `barcode`,
  1 AS `nama_alat`,
  1 AS `nama_kategori`,
  1 AS `kondisi`,
  1 AS `stok_tersedia`,
  1 AS `sedang_dipinjam`,
  1 AS `total_aset` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_laporan_peminjaman`
--

DROP TABLE IF EXISTS `v_laporan_peminjaman`;
/*!50001 DROP VIEW IF EXISTS `v_laporan_peminjaman`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_laporan_peminjaman` AS SELECT
 1 AS `id_peminjaman`,
  1 AS `peminjam`,
  1 AS `nama_alat`,
  1 AS `nama_kategori`,
  1 AS `jumlah`,
  1 AS `tgl_pinjam`,
  1 AS `tgl_kembali_rencana`,
  1 AS `tgl_kembali`,
  1 AS `denda`,
  1 AS `status` */;
SET character_set_client = @saved_cs_client;

--
-- Dumping routines for database 'db_peminjaman_alat'
--
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `fn_hitung_denda` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda`(p_rencana DATE,
    p_kembali DATE,
    p_jumlah INT
) RETURNS decimal(10,2)
    DETERMINISTIC
BEGIN
    DECLARE v_selisih INT;
    SET v_selisih = DATEDIFF(p_kembali, p_rencana);

    IF v_selisih > 0 THEN
        RETURN v_selisih * p_jumlah * 2000;
    ELSE
        RETURN 0;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `fn_pinjam_aktif` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif`(p_id_user INT) RETURNS int(11)
    READS SQL DATA
BEGIN
    DECLARE v_jumlah INT;
    SELECT COUNT(*) INTO v_jumlah
    FROM peminjaman
    WHERE id_user = p_id_user
      AND status IN ('menunggu', 'disetujui');
    RETURN v_jumlah;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_ajukan_peminjaman` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman`(
    IN p_id_user INT,
    IN p_id_alat INT,
    IN p_jumlah INT,
    IN p_tgl_pinjam DATE,
    IN p_tgl_kembali DATE
)
BEGIN
    IF fn_pinjam_aktif(p_id_user) >= 3 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Batas maksimal 3 peminjaman aktif telah tercapai';
    END IF;

    INSERT INTO peminjaman (id_user, id_alat, jumlah, tgl_pinjam, tgl_kembali_rencana)
    VALUES (p_id_user, p_id_alat, p_jumlah, p_tgl_pinjam, p_tgl_kembali);

    SELECT LAST_INSERT_ID() AS id_peminjaman_baru;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_proses_pengembalian` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT,
    IN p_tgl_kembali DATE,
    IN p_kondisi ENUM('baik','rusak ringan','rusak berat')
)
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_tgl_rencana DATE;
    DECLARE v_jumlah INT;
    DECLARE v_hari_terlambat INT;
    DECLARE v_denda DECIMAL(10,2);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SELECT 'GAGAL: Terjadi kesalahan transaksi saat memproses pengembalian' AS hasil;
    END;

    START TRANSACTION;

    SELECT status, tgl_kembali_rencana, jumlah
    INTO v_status, v_tgl_rencana, v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL OR v_status <> 'disetujui' THEN
        ROLLBACK;
        SELECT 'GAGAL: Peminjaman tidak ditemukan atau status bukan disetujui' AS hasil;
    ELSE
        SET v_hari_terlambat = GREATEST(DATEDIFF(p_tgl_kembali, v_tgl_rencana), 0);
        SET v_denda = fn_hitung_denda(v_tgl_rencana, p_tgl_kembali, v_jumlah);

        INSERT INTO pengembalian (
            id_peminjaman, id_petugas, tgl_kembali,
            kondisi_kembali, hari_terlambat, denda
        )
        VALUES (
            p_id_peminjaman, p_id_petugas, p_tgl_kembali,
            p_kondisi, v_hari_terlambat, v_denda
        );

        COMMIT;
        SELECT v_hari_terlambat AS hari_terlambat, v_denda AS denda;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT
)
BEGIN
    DECLARE v_id_alat INT;
    DECLARE v_jumlah INT;
    DECLARE v_status VARCHAR(20);
    DECLARE v_stok INT;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SELECT 'GAGAL: Terjadi kesalahan transaksi saat menyetujui peminjaman' AS hasil;
    END;

    START TRANSACTION;

    SELECT id_alat, jumlah, status
    INTO v_id_alat, v_jumlah, v_status
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL OR v_status <> 'menunggu' THEN
        ROLLBACK;
        SELECT 'GAGAL: Data tidak ditemukan atau status peminjaman bukan menunggu' AS hasil;
    ELSE
        SELECT stok INTO v_stok
        FROM alat
        WHERE id_alat = v_id_alat
        FOR UPDATE;

        IF v_stok < v_jumlah THEN
            ROLLBACK;
            SELECT 'GAGAL: Stok alat tidak mencukupi' AS hasil;
        ELSE
            UPDATE alat
            SET stok = stok - v_jumlah
            WHERE id_alat = v_id_alat;

            UPDATE peminjaman
            SET status = 'disetujui',
                id_petugas = p_id_petugas
            WHERE id_peminjaman = p_id_peminjaman;

            COMMIT;
            SELECT 'BERHASIL: Peminjaman disetujui' AS hasil;
        END IF;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_tolak_peminjaman` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT,
    IN p_catatan VARCHAR(255)
)
BEGIN
    UPDATE peminjaman
    SET status = 'ditolak',
        id_petugas = p_id_petugas,
        catatan = p_catatan
    WHERE id_peminjaman = p_id_peminjaman
      AND status = 'menunggu';
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Final view structure for view `v_inventaris_alat`
--

/*!50001 DROP VIEW IF EXISTS `v_inventaris_alat`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_inventaris_alat` AS select `a`.`id_alat` AS `id_alat`,`a`.`kode_alat` AS `kode_alat`,`a`.`barcode` AS `barcode`,`a`.`nama_alat` AS `nama_alat`,`k`.`nama_kategori` AS `nama_kategori`,`a`.`kondisi` AS `kondisi`,`a`.`stok` AS `stok_tersedia`,coalesce(sum(`p`.`jumlah`),0) AS `sedang_dipinjam`,`a`.`stok` + coalesce(sum(`p`.`jumlah`),0) AS `total_aset` from ((`alat` `a` join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) left join `peminjaman` `p` on(`a`.`id_alat` = `p`.`id_alat` and `p`.`status` = 'disetujui')) group by `a`.`id_alat`,`a`.`kode_alat`,`a`.`barcode`,`a`.`nama_alat`,`k`.`nama_kategori`,`a`.`kondisi`,`a`.`stok` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_laporan_peminjaman`
--

/*!50001 DROP VIEW IF EXISTS `v_laporan_peminjaman`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_laporan_peminjaman` AS select `p`.`id_peminjaman` AS `id_peminjaman`,`u`.`nama_lengkap` AS `peminjam`,`a`.`nama_alat` AS `nama_alat`,`k`.`nama_kategori` AS `nama_kategori`,`p`.`jumlah` AS `jumlah`,`p`.`tgl_pinjam` AS `tgl_pinjam`,`p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`,`pg`.`tgl_kembali` AS `tgl_kembali`,coalesce(`pg`.`denda`,0) AS `denda`,`p`.`status` AS `status` from ((((`peminjaman` `p` join `users` `u` on(`p`.`id_user` = `u`.`id_user`)) join `alat` `a` on(`p`.`id_alat` = `a`.`id_alat`)) join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) left join `pengembalian` `pg` on(`p`.`id_peminjaman` = `pg`.`id_peminjaman`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-02  7:11:52
