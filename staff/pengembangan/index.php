<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/fungsi.php';
require_once __DIR__ . '/../../includes/auth.php';

require_development_access();

$pageTitle = 'Input Pengembangan Santri - MTs Roudlotul Qur\'an';
$contentTitle = 'Input Pengembangan Santri';
$contentSubtitle = 'Kelola pengembangan diri, ketidakhadiran, kepribadian, dan kegiatan pembiasaan per semester.';
$activeMenu = 'pengembangan';

$semester = (int)($_GET['semester'] ?? 2);
$semester = in_array($semester, [1, 2], true) ? $semester : 2;
$schoolYear = trim((string)($_GET['school_year'] ?? '2025/2026'));
if (!preg_match('/^\d{4}\/\d{4}$/', $schoolYear)) {
    $schoolYear = '2025/2026';
}
$kelasFilter = trim((string)($_GET['kelas'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));
$user = current_user();
$isWaliKelas = ($user['role'] ?? '') === 'wali_kelas';
$waliKelas = current_user_wali_kelas_class();
$scopeWarning = $isWaliKelas && ($waliKelas === null || $waliKelas === '');

$sql = "SELECT s.id, s.nis, s.nisn, s.nama, s.kelas, COUNT(i.id) AS item_count
        FROM students s
        LEFT JOIN student_development_sheets sh
            ON sh.student_id = s.id AND sh.semester = :sem AND sh.school_year = :sy
        LEFT JOIN student_development_items i ON i.sheet_id = sh.id
        WHERE 1=1";
$params = ['sem' => $semester, 'sy' => $schoolYear];

if ($isWaliKelas && !$scopeWarning) {
    $allowedClasses = class_filter_aliases($waliKelas);
    $sql .= ' AND s.kelas IN (:scope_class_1, :scope_class_2)';
    $params['scope_class_1'] = $allowedClasses[0];
    $params['scope_class_2'] = $allowedClasses[1];
}
if ($search !== '') {
    $sql .= ' AND (s.nama LIKE :q_nama OR s.nisn LIKE :q_nisn OR s.nis LIKE :q_nis)';
    $params['q_nama'] = '%' . $search . '%';
    $params['q_nisn'] = '%' . $search . '%';
    $params['q_nis'] = '%' . $search . '%';
}
if ($kelasFilter !== '' && !$isWaliKelas) {
    $filterClasses = class_filter_aliases($kelasFilter);
    $sql .= ' AND s.kelas IN (:filter_class_1, :filter_class_2)';
    $params['filter_class_1'] = $filterClasses[0];
    $params['filter_class_2'] = $filterClasses[1];
}
$sql .= ' GROUP BY s.id, s.nis, s.nisn, s.nama, s.kelas ORDER BY s.kelas ASC, s.nama ASC';
if ($scopeWarning) {
    $students = [];
} else {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="panel-card">
    <div class="panel-head">
        <div>
            <h2>Daftar Pengembangan Santri</h2>
            <p class="section-hint" style="margin:2px 0 0;">Pilih siswa untuk mengisi atau mengubah data pengembangan pada semester terpilih.</p>
        </div>
    </div>

    <?php if ($scopeWarning): ?>
        <div class="alert alert-danger">Akun Wali Kelas belum memiliki kelas tugas. Hubungi administrator untuk mengatur kelas.</div>
    <?php endif; ?>

    <form method="GET" class="filters" style="display:flex; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div style="flex:1; min-width:220px;">
            <input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari nama, NIS, atau NISN siswa">
        </div>
        <?php if (!$isWaliKelas): ?>
            <div style="min-width:145px;">
                <select name="kelas">
                    <option value="">Semua Kelas</option>
                    <option value="VII" <?= in_array($kelasFilter, ['VII', '7'], true) ? 'selected' : '' ?>>Kelas VII</option>
                    <option value="VIII" <?= in_array($kelasFilter, ['VIII', '8'], true) ? 'selected' : '' ?>>Kelas VIII</option>
                    <option value="IX" <?= in_array($kelasFilter, ['IX', '9'], true) ? 'selected' : '' ?>>Kelas IX</option>
                </select>
            </div>
        <?php endif; ?>
        <div style="min-width:155px;">
            <select name="semester">
                <option value="1" <?= $semester === 1 ? 'selected' : '' ?>>Semester 1 (Ganjil)</option>
                <option value="2" <?= $semester === 2 ? 'selected' : '' ?>>Semester 2 (Genap)</option>
            </select>
        </div>
        <div style="min-width:155px;">
            <select name="school_year">
                <option value="2025/2026" <?= $schoolYear === '2025/2026' ? 'selected' : '' ?>>2025/2026</option>
                <option value="2024/2025" <?= $schoolYear === '2024/2025' ? 'selected' : '' ?>>2024/2025</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Tampilkan</button>
    </form>

    <div class="table-responsive">
        <table class="responsive-stack">
            <thead>
                <tr>
                    <th class="num">No</th>
                    <th>NISN</th>
                    <th>Nama Siswa</th>
                    <th>Kelas</th>
                    <th>Rincian Terisi</th>
                    <th style="text-align:center;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="6" style="text-align:center; padding:30px;">Tidak ditemukan data siswa untuk filter ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $index => $student): ?>
                        <tr>
                            <td class="num" data-label="No"><?= $index + 1 ?></td>
                            <td data-label="NISN"><?= e($student['nisn']) ?></td>
                            <td data-label="Nama"><strong><?= e($student['nama']) ?></strong></td>
                            <td data-label="Kelas"><?= e($student['kelas']) ?></td>
                            <td data-label="Rincian"><?= (int)$student['item_count'] ?> baris</td>
                            <td data-label="Aksi" style="text-align:center;">
                                <a class="btn btn-primary btn-sm" href="<?= e(base_url('/staff/pengembangan/input.php?student_id=' . (int)$student['id'] . '&semester=' . $semester . '&school_year=' . urlencode($schoolYear))) ?>">Input / Edit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
