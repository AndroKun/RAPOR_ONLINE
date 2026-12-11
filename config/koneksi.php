<?php

declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'raporonline';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';

$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Ensure mata_pelajaran column and guru_tahfidh role exist in users table
    try {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `mata_pelajaran` VARCHAR(100) NULL AFTER `role`");
    } catch (Throwable $e) {
        // Ignored if already exists
    }

    try {
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `kelas_wali` VARCHAR(30) NULL AFTER `mata_pelajaran`");
    } catch (Throwable $e) {
        // Ignored if already exists
    }

    try {
        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin', 'staff', 'guru_tahfidh', 'guru_bahasa_arab', 'wali_kelas') NOT NULL DEFAULT 'staff'");
    } catch (Throwable $e) {
        // Ignored if already modified
    }

    // Ensure Arabic tables exist
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `arabic_categories` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `nama_kategori` VARCHAR(150) NOT NULL UNIQUE,
                `urutan` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $stmtCheckArab = $pdo->query("SELECT COUNT(*) FROM `arabic_categories`");
        if ((int)$stmtCheckArab->fetchColumn() === 0) {
            $defaultArabList = [
                ['Menyimak (Istima\')', 1],
                ['Berbicara (Kalam)', 2],
                ['Membaca (Qira\'ah)', 3],
                ['Menulis (Kitabah)', 4],
            ];
            $stmtInsertArab = $pdo->prepare("INSERT IGNORE INTO `arabic_categories` (`nama_kategori`, `urutan`) VALUES (?, ?)");
            foreach ($defaultArabList as $arItem) {
                $stmtInsertArab->execute($arItem);
            }
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `arabic_grades` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `student_id` INT UNSIGNED NOT NULL,
                `element` VARCHAR(150) NOT NULL,
                `score` DECIMAL(5,2) NULL,
                `predikat` ENUM('A','B','C') NOT NULL DEFAULT 'B',
                `description` TEXT NULL,
                `urutan` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `semester` TINYINT UNSIGNED NOT NULL,
                `school_year` VARCHAR(9) NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_student_period` (`student_id`, `semester`, `school_year`),
                CONSTRAINT `fk_arabic_grades_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $pdo->exec("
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
                UNIQUE KEY `idx_student_period_note` (`student_id`, `semester`, `school_year`),
                CONSTRAINT `fk_arabic_notes_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $pdo->exec("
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
                UNIQUE KEY `idx_student_period_tahfidh` (`student_id`, `semester`, `school_year`),
                CONSTRAINT `fk_tahfidh_notes_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $pdo->exec("ALTER TABLE `students` ADD COLUMN IF NOT EXISTS `nama_kepala_madrasah` VARCHAR(150) NULL");
        $pdo->exec("ALTER TABLE `reports` ADD COLUMN IF NOT EXISTS `nama_wali_kelas` VARCHAR(150) NULL");
        $pdo->exec("ALTER TABLE `reports` ADD COLUMN IF NOT EXISTS `nama_kepala_madrasah` VARCHAR(150) NULL");
        $pdo->exec("ALTER TABLE `reports` ADD COLUMN IF NOT EXISTS `catatan_wali_kelas` TEXT NULL");
        $pdo->exec("ALTER TABLE `reports` ADD COLUMN IF NOT EXISTS `catatan_wali_murid` TEXT NULL");
        $pdo->exec("ALTER TABLE `reports` ADD COLUMN IF NOT EXISTS `tempat_rapor` VARCHAR(100) NOT NULL DEFAULT 'Sidoarjo'");
        $pdo->exec("ALTER TABLE `reports` ADD COLUMN IF NOT EXISTS `tanggal_rapor` DATE NULL");
    } catch (Throwable $e) {
        // Ignored
    }

    // Ensure timestamp columns exist for activity tracking and history log
    try {
        $pdo->exec("ALTER TABLE `academic_grades` ADD COLUMN `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
    } catch (Throwable $e) {
        // Ignored if already exists
    }

    try {
        $pdo->exec("ALTER TABLE `tahfidh_grades` ADD COLUMN `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
    } catch (Throwable $e) {
        // Ignored if already exists
    }

    try {
        $pdo->exec("ALTER TABLE `academic_grades` ADD COLUMN `predikat` ENUM('A','B','C','D','E') NULL AFTER `score`");
    } catch (Throwable $e) {
        // Ignored if already exists
    }

    try {
        $pdo->exec("ALTER TABLE `tahfidh_grades` ADD COLUMN `predikat` ENUM('A','B','C','D','E') NULL AFTER `score`");
    } catch (Throwable $e) {
        // Ignored if already exists
    }

    try {
        $pdo->exec("ALTER TABLE `tahfidh_grades` MODIFY COLUMN `predikat` ENUM('A+','A','B+','B','C+','C','D+','D','E') NULL");
    } catch (Throwable $e) {
        // Ignored if the database user cannot modify the existing column
    }

    // Ensure subjects table exists and is populated
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `subjects` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `nama_mapel` VARCHAR(100) NOT NULL UNIQUE,
                `kelompok` VARCHAR(50) NOT NULL DEFAULT 'Kelompok B (Umum)',
                `urutan` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Seed initial standard subjects if empty
        $stmtCheckSubj = $pdo->query("SELECT COUNT(*) FROM `subjects`");
        if ((int)$stmtCheckSubj->fetchColumn() === 0) {
            $defaultList = [
                ['Al-Qur\'an Hadits', 'Kelompok A (Agama)', 1],
                ['Aqidah Akhlak', 'Kelompok A (Agama)', 2],
                ['Fiqih', 'Kelompok A (Agama)', 3],
                ['Sejarah Kebudayaan Islam (SKI)', 'Kelompok A (Agama)', 4],
                ['Bahasa Arab', 'Kelompok A (Agama)', 5],
                ['Pendidikan Pancasila', 'Kelompok B (Umum)', 6],
                ['Bahasa Indonesia', 'Kelompok B (Umum)', 7],
                ['Matematika', 'Kelompok B (Umum)', 8],
                ['Ilmu Pengetahuan Alam (IPA)', 'Kelompok B (Umum)', 9],
                ['Ilmu Pengetahuan Sosial (IPS)', 'Kelompok B (Umum)', 10],
                ['Bahasa Inggris', 'Kelompok B (Umum)', 11],
                ['Seni Budaya', 'Kelompok B (Umum)', 12],
                ['Pendidikan Jasmani (PJOK)', 'Kelompok B (Umum)', 13],
                ['Prakarya', 'Kelompok B (Umum)', 14],
            ];
            $stmtInsertSubj = $pdo->prepare("INSERT IGNORE INTO `subjects` (`nama_mapel`, `kelompok`, `urutan`) VALUES (?, ?, ?)");
            foreach ($defaultList as $item) {
                $stmtInsertSubj->execute($item);
            }
        }
        // Ensure tahfidh_categories table exists and is populated
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `tahfidh_categories` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `nama_kategori` VARCHAR(150) NOT NULL UNIQUE,
                `kelompok` VARCHAR(100) NOT NULL DEFAULT 'Hafalan Al-Qur\'an',
                `urutan` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $stmtCheckTahf = $pdo->query("SELECT COUNT(*) FROM `tahfidh_categories`");
        if ((int)$stmtCheckTahf->fetchColumn() === 0) {
            $defaultTahfList = [
                ['Juz 30 (An-Naba s.d An-Nas)', 'Hafalan Juz', 1],
                ['Juz 29 (Al-Mulk s.d Al-Mursalat)', 'Hafalan Juz', 2],
                ['Surat Pilihan (Surat Yasin & Al-Waqi\'ah)', 'Surat Pilihan', 3],
                ['Doa Harian & Dzikir Pagi Petang', 'Doa & Dzikir', 4],
                ['Hadits-hadits Pilihan Arbain', 'Hadits Pilihan', 5],
            ];
            $stmtInsertTahf = $pdo->prepare("INSERT IGNORE INTO `tahfidh_categories` (`nama_kategori`, `kelompok`, `urutan`) VALUES (?, ?, ?)");
            foreach ($defaultTahfList as $tItem) {
                $stmtInsertTahf->execute($tItem);
            }
        }
    } catch (Throwable $e) {
        // Ignored
    }
} catch (PDOException $exception) {
    http_response_code(500);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Koneksi Database Gagal</title>';
    echo '<style>body{font-family:sans-serif; background:#f4f7f6; display:flex; justify-content:center; align-items:center; height:100vh; margin:0;} .card{background:white; padding:30px; border-radius:10px; max-width:550px; box-shadow:0 4px 15px rgba(0,0,0,0.1); border-left:6px solid #e74c3c;}</style>';
    echo '</head><body><div class="card">';
    echo '<h2 style="color:#c0392b; margin-top:0;">Koneksi Database Gagal</h2>';
    echo '<p>Tidak dapat terhubung ke database MySQL/MariaDB. Pastikan MySQL di XAMPP sudah dinyalakan (Start MySQL) dan database <code>' . htmlspecialchars($dbname, ENT_QUOTES) . '</code> sudah dibuat.</p>';
    echo '<p><small style="color:#777;">Pesan Error: ' . htmlspecialchars($exception->getMessage(), ENT_QUOTES) . '</small></p>';
    echo '<p>Silakan import file <code>database/schema.sql</code> dan <code>database/seed.sql</code> melalui phpMyAdmin.</p>';
    echo '</div></body></html>';
    exit;
}
