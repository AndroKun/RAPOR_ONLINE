-- ============================================================================
-- SKEMA DATABASE RAPOR ONLINE - MTS ROUDLOTUL QUR'AN
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `raporonline`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `raporonline`;

-- 1. Tabel Users (Admin & Staff)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `nama_lengkap` VARCHAR(100) NOT NULL,
    `role` ENUM('admin', 'staff', 'guru_tahfidh', 'guru_bahasa_arab', 'wali_kelas') NOT NULL DEFAULT 'staff',
    `mata_pelajaran` VARCHAR(100) NULL,
    `kelas_wali` VARCHAR(30) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Data Siswa
CREATE TABLE IF NOT EXISTS `students` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nis` VARCHAR(30) NOT NULL UNIQUE,
    `nisn` VARCHAR(20) NOT NULL UNIQUE,
    `nama` VARCHAR(150) NOT NULL,
    `jenis_kelamin` ENUM('L', 'P') NOT NULL,
    `tempat_lahir` VARCHAR(100) NOT NULL,
    `tanggal_lahir` DATE NOT NULL,
    `agama` VARCHAR(30) NOT NULL DEFAULT 'ISLAM',
    `anak_ke` TINYINT UNSIGNED NULL,
    `status_keluarga` VARCHAR(50) NULL,
    `alamat` TEXT NOT NULL,
    `kelas` VARCHAR(30) NOT NULL,
    `tanggal_diterima` DATE NULL,
    `sekolah_asal` VARCHAR(150) NULL,
    `alamat_sekolah_asal` TEXT NULL,
    `nama_kepala_madrasah` VARCHAR(150) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_students_nama` (`nama`),
    INDEX `idx_students_kelas` (`kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Data Orang Tua & Wali (1-to-1 dengan students)
CREATE TABLE IF NOT EXISTS `guardians` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL UNIQUE,
    `nama_ayah` VARCHAR(150) NULL,
    `nama_ibu` VARCHAR(150) NULL,
    `alamat_orang_tua` TEXT NULL,
    `pekerjaan_ayah` VARCHAR(100) NULL,
    `pekerjaan_ibu` VARCHAR(100) NULL,
    `nama_wali` VARCHAR(150) NULL,
    `alamat_wali` TEXT NULL,
    `pekerjaan_wali` VARCHAR(100) NULL,
    CONSTRAINT `fk_guardians_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Nilai Akademik
CREATE TABLE IF NOT EXISTS `academic_grades` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `subject` VARCHAR(100) NOT NULL,
    `score` DECIMAL(5,2) NOT NULL,
    `predikat` ENUM('A', 'B', 'C', 'D', 'E') NULL,
    `description` TEXT NULL,
    `semester` TINYINT UNSIGNED NOT NULL COMMENT '1=Ganjil, 2=Genap',
    `school_year` VARCHAR(9) NOT NULL COMMENT '2025/2026',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_academic_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_academic_grade` (`student_id`, `subject`, `semester`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Nilai Tahfidh Al-Qur'an
CREATE TABLE IF NOT EXISTS `tahfidh_grades` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `memorization` VARCHAR(150) NOT NULL COMMENT 'Surat / Juz / Target',
    `score` DECIMAL(5,2) NOT NULL,
    `predikat` ENUM('A+', 'A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E') NULL,
    `description` TEXT NULL,
    `semester` TINYINT UNSIGNED NOT NULL,
    `school_year` VARCHAR(9) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_tahfidh_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_tahfidh_item` (`student_id`, `memorization`, `semester`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Status Rapor Siswa
CREATE TABLE IF NOT EXISTS `reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `semester` TINYINT UNSIGNED NOT NULL,
    `school_year` VARCHAR(9) NOT NULL,
    `status` ENUM('draft', 'ready', 'published') NOT NULL DEFAULT 'draft',
    `pdf_path` VARCHAR(255) NULL,
    `nama_wali_kelas` VARCHAR(150) NULL,
    `nama_kepala_madrasah` VARCHAR(150) NULL,
    `catatan_wali_kelas` TEXT NULL,
    `catatan_wali_murid` TEXT NULL,
    `tempat_rapor` VARCHAR(100) NOT NULL DEFAULT 'Sidoarjo',
    `tanggal_rapor` DATE NULL,
    `published_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_reports_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_student_report_period` (`student_id`, `semester`, `school_year`),
    INDEX `idx_reports_search` (`status`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Data pengembangan diri, ketidakhadiran, kepribadian, dan pembiasaan
CREATE TABLE IF NOT EXISTS `student_development_sheets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `semester` TINYINT UNSIGNED NOT NULL,
    `school_year` VARCHAR(9) NOT NULL,
    `defaults_initialized` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_development_sheet_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_development_sheet_period` (`student_id`, `semester`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `student_development_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sheet_id` INT UNSIGNED NOT NULL,
    `section` ENUM('development', 'absence', 'personality', 'habituation') NOT NULL,
    `label` VARCHAR(200) NOT NULL,
    `predikat` VARCHAR(5) NULL,
    `absence_count` INT UNSIGNED NULL,
    `description` TEXT NULL,
    `position` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_development_item_sheet` FOREIGN KEY (`sheet_id`) REFERENCES `student_development_sheets`(`id`) ON DELETE CASCADE,
    INDEX `idx_development_items_order` (`sheet_id`, `section`, `position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Catatan tanda tangan Tahfidh
CREATE TABLE IF NOT EXISTS `tahfidh_notes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `semester` TINYINT UNSIGNED NOT NULL,
    `school_year` VARCHAR(9) NOT NULL,
    `diberikan_di` VARCHAR(100) NOT NULL DEFAULT 'Sidoarjo',
    `tanggal` DATE NULL,
    `nama_guru` VARCHAR(150) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_tahfidh_notes_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_tahfidh_student_period_note` (`student_id`, `semester`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Master mata pelajaran
CREATE TABLE IF NOT EXISTS `subjects` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nama_mapel` VARCHAR(100) NOT NULL UNIQUE,
    `kelompok` VARCHAR(100) NOT NULL DEFAULT 'Kelompok B (Umum)',
    `urutan` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Master kategori Tahfidh
CREATE TABLE IF NOT EXISTS `tahfidh_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori` VARCHAR(150) NOT NULL UNIQUE,
    `kelompok` VARCHAR(100) NOT NULL DEFAULT 'Hafalan Al-Qur''an',
    `urutan` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel Master Elemen Bahasa Arab
CREATE TABLE IF NOT EXISTS `arabic_categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nama_kategori` VARCHAR(150) NOT NULL UNIQUE,
    `urutan` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabel Nilai Bahasa Arab (4 Elemen Capaian Pembelajaran)
CREATE TABLE IF NOT EXISTS `arabic_grades` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `element` VARCHAR(150) NOT NULL,
    `score` DECIMAL(5,2) NULL,
    `predikat` ENUM('A', 'B', 'C') NOT NULL DEFAULT 'B',
    `description` TEXT NULL,
    `urutan` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `semester` TINYINT UNSIGNED NOT NULL,
    `school_year` VARCHAR(9) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_arabic_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    INDEX `idx_arabic_student_period` (`student_id`, `semester`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Tabel Catatan / Saran Rapor Bahasa Arab
CREATE TABLE IF NOT EXISTS `arabic_notes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `student_id` INT UNSIGNED NOT NULL,
    `semester` TINYINT UNSIGNED NOT NULL,
    `school_year` VARCHAR(9) NOT NULL,
    `saran_1` TEXT NULL,
    `saran_2` TEXT NULL,
    `saran_3` TEXT NULL,
    `saran_4` TEXT NULL,
    `diberikan_di` VARCHAR(100) NOT NULL DEFAULT 'Sidoarjo',
    `tanggal` DATE NULL,
    `nama_guru` VARCHAR(150) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_arabic_notes_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_arabic_student_period` (`student_id`, `semester`, `school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
