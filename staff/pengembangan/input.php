<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/fungsi.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/pengembangan_helper.php';

require_development_access();

$studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
if (!$studentId) {
    set_flash('danger', 'Siswa tidak ditemukan.');
    redirect('/staff/pengembangan/index.php');
}

$semester = (int)($_GET['semester'] ?? 2);
$schoolYear = trim((string)($_GET['school_year'] ?? '2025/2026'));
if (!in_array($semester, [1, 2], true) || !preg_match('/^\d{4}\/\d{4}$/', $schoolYear)) {
    set_flash('danger', 'Semester atau tahun ajaran tidak valid.');
    redirect('/staff/pengembangan/index.php');
}

$stmtStudent = $pdo->prepare('SELECT id, nis, nisn, nama, kelas FROM students WHERE id = :id LIMIT 1');
$stmtStudent->execute(['id' => $studentId]);
$student = $stmtStudent->fetch();
if (!$student) {
    set_flash('danger', 'Data siswa tidak ditemukan.');
    redirect('/staff/pengembangan/index.php');
}

$user = current_user();
if (($user['role'] ?? '') === 'wali_kelas') {
    $waliKelas = current_user_wali_kelas_class();
    $allowedClasses = $waliKelas !== null ? class_filter_aliases($waliKelas) : [];
    if (!in_array($student['kelas'], $allowedClasses, true)) {
        http_response_code(403);
        exit('403 - Akses ditolak. Wali Kelas hanya dapat mengelola siswa di kelas tugasnya.');
    }
}

$defaults = rapor_pengembangan_default_items();
$pdo->beginTransaction();
try {
    $stmtCreateSheet = $pdo->prepare(
        'INSERT IGNORE INTO student_development_sheets (student_id, semester, school_year)
         VALUES (:sid, :sem, :sy)'
    );
    $stmtCreateSheet->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);

    $stmtSheet = $pdo->prepare(
        'SELECT id, defaults_initialized FROM student_development_sheets
         WHERE student_id = :sid AND semester = :sem AND school_year = :sy FOR UPDATE'
    );
    $stmtSheet->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
    $sheet = $stmtSheet->fetch();
    if (!$sheet) {
        throw new RuntimeException('Data pengembangan santri gagal disiapkan.');
    }

    if ((int)$sheet['defaults_initialized'] === 0) {
        $stmtDefault = $pdo->prepare(
            'INSERT INTO student_development_items (sheet_id, section, label, position)
             VALUES (:sheet_id, :section, :label, :position)'
        );
        $positions = [];
        foreach ($defaults as $item) {
            $section = $item['section'];
            $position = $positions[$section] ?? 0;
            $stmtDefault->execute([
                'sheet_id' => $sheet['id'],
                'section' => $section,
                'label' => $item['label'],
                'position' => $position,
            ]);
            $positions[$section] = $position + 1;
        }
        $stmtMarkSeeded = $pdo->prepare('UPDATE student_development_sheets SET defaults_initialized = 1 WHERE id = :id');
        $stmtMarkSeeded->execute(['id' => $sheet['id']]);
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$errors = [];
$reportStmt = $pdo->prepare(
    'SELECT catatan_wali_kelas, catatan_wali_murid FROM reports
     WHERE student_id = :sid AND semester = :sem AND school_year = :sy LIMIT 1'
);
$reportStmt->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
$report = $reportStmt->fetch() ?: [];
$notes = [
    'catatan_wali_kelas' => (string)($report['catatan_wali_kelas'] ?? ''),
    'catatan_wali_murid' => (string)($report['catatan_wali_murid'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $submitted = $_POST['entries'] ?? [];
    $rowsToSave = [];
    $predikatOptions = ['A', 'B', 'C', 'D', 'E'];

    if (!is_array($submitted)) {
        $errors[] = 'Format data tabel tidak valid.';
        $submitted = [];
    }

    foreach (['development', 'absence', 'personality', 'habituation'] as $section) {
        $sectionRows = $submitted[$section] ?? [];
        if (!is_array($sectionRows)) {
            $errors[] = 'Format baris pada tabel tidak valid.';
            continue;
        }

        foreach ($sectionRows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = trim((string)($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            if (mb_strlen($label, 'UTF-8') > 200) {
                $errors[] = 'Nama kegiatan maksimal 200 karakter.';
                continue;
            }

            $predikat = strtoupper(trim((string)($row['predikat'] ?? '')));
            $description = trim((string)($row['description'] ?? ''));
            $absenceCount = null;
            if ($section === 'absence') {
                $rawCount = trim((string)($row['absence_count'] ?? ''));
                if ($rawCount !== '') {
                    $validatedCount = filter_var($rawCount, FILTER_VALIDATE_INT);
                    if ($validatedCount === false || $validatedCount < 0 || $validatedCount > 4294967295) {
                        $errors[] = 'Jumlah ketidakhadiran harus berupa angka nol atau lebih.';
                        continue;
                    }
                    $absenceCount = $validatedCount;
                }
                $predikat = '';
            } elseif ($predikat !== '' && !in_array($predikat, $predikatOptions, true)) {
                $errors[] = 'Predikat harus A, B, C, D, atau E.';
                continue;
            }
            if (mb_strlen($description, 'UTF-8') > 10000) {
                $errors[] = 'Keterangan terlalu panjang.';
                continue;
            }

            $rowsToSave[$section][] = [
                'label' => $label,
                'predikat' => $predikat !== '' ? $predikat : null,
                'absence_count' => $absenceCount,
                'description' => $description !== '' ? $description : null,
            ];
        }
    }

    $notes['catatan_wali_kelas'] = trim((string)($_POST['catatan_wali_kelas'] ?? ''));
    $notes['catatan_wali_murid'] = trim((string)($_POST['catatan_wali_murid'] ?? ''));

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            $stmtDelete = $pdo->prepare('DELETE FROM student_development_items WHERE sheet_id = :sheet_id');
            $stmtDelete->execute(['sheet_id' => $sheet['id']]);
            $stmtInsert = $pdo->prepare(
                'INSERT INTO student_development_items
                    (sheet_id, section, label, predikat, absence_count, description, position)
                 VALUES (:sheet_id, :section, :label, :predikat, :absence_count, :description, :position)'
            );
            foreach ($rowsToSave as $section => $sectionRows) {
                foreach ($sectionRows as $position => $row) {
                    $stmtInsert->execute([
                        'sheet_id' => $sheet['id'],
                        'section' => $section,
                        'label' => $row['label'],
                        'predikat' => $row['predikat'],
                        'absence_count' => $row['absence_count'],
                        'description' => $row['description'],
                        'position' => $position,
                    ]);
                }
            }

            $stmtSaveNotes = $pdo->prepare(
                "INSERT INTO reports
                    (student_id, semester, school_year, catatan_wali_kelas, catatan_wali_murid)
                 VALUES (:sid, :sem, :sy, :catatan_wali_kelas, :catatan_wali_murid)
                 ON DUPLICATE KEY UPDATE
                    catatan_wali_kelas = VALUES(catatan_wali_kelas),
                    catatan_wali_murid = VALUES(catatan_wali_murid),
                    updated_at = NOW()"
            );
            $stmtSaveNotes->execute([
                'sid' => $studentId,
                'sem' => $semester,
                'sy' => $schoolYear,
                'catatan_wali_kelas' => $notes['catatan_wali_kelas'] !== '' ? $notes['catatan_wali_kelas'] : null,
                'catatan_wali_murid' => $notes['catatan_wali_murid'] !== '' ? $notes['catatan_wali_murid'] : null,
            ]);
            $pdo->commit();

            set_flash('success', 'Data pengembangan santri dan catatan wali berhasil disimpan.');
            redirect('/staff/pengembangan/input.php?student_id=' . $studentId . '&semester=' . $semester . '&school_year=' . urlencode($schoolYear));
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Gagal menyimpan pengembangan santri: ' . $exception->getMessage());
            $errors[] = 'Data gagal disimpan karena terjadi kesalahan database. Silakan coba kembali.';
        }
    }
}

$stmtItems = $pdo->prepare(
    'SELECT section, label, predikat, absence_count, description
     FROM student_development_items WHERE sheet_id = :sheet_id
     ORDER BY section ASC, position ASC, id ASC'
);
$stmtItems->execute(['sheet_id' => $sheet['id']]);
$items = $stmtItems->fetchAll();
$sectionItems = [
    'development' => [],
    'absence' => [],
    'personality' => [],
    'habituation' => [],
];
foreach ($items as $item) {
    $sectionItems[$item['section']][] = $item;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors)) {
    foreach (['development', 'absence', 'personality', 'habituation'] as $section) {
        if (isset($submitted[$section]) && is_array($submitted[$section])) {
            $sectionItems[$section] = array_values(array_filter($submitted[$section], 'is_array'));
        }
    }
}

$pageTitle = 'Input Pengembangan Santri - ' . $student['nama'];
$contentTitle = 'Input Pengembangan Santri';
$contentSubtitle = 'Lengkapi tabel pengembangan diri dan pembiasaan pada rapor.';
$activeMenu = 'input_pengembangan';
$sectionTitles = [
    'development' => 'Pengembangan Diri',
    'absence' => 'Ketidakhadiran',
    'personality' => 'Kepribadian',
    'habituation' => 'Kegiatan Belajar Pembiasaan',
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="picker-card" style="margin-bottom:20px;">
    <div>
        <strong><?= e($student['nama']) ?></strong>
        <div style="font-size:13px; margin-top:4px; color:var(--ink-soft);">
            Kelas <?= e($student['kelas']) ?> · NIS <?= e($student['nis']) ?> · NISN <?= e($student['nisn']) ?> ·
            Semester <?= $semester === 1 ? '1 (Ganjil)' : '2 (Genap)' ?> <?= e($schoolYear) ?>
        </div>
    </div>
    <a class="btn btn-ghost btn-sm" href="<?= e(base_url('/staff/pengembangan/index.php?semester=' . $semester . '&school_year=' . urlencode($schoolYear))) ?>">← Kembali ke Daftar</a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul style="margin:0; padding-left:20px;">
            <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" class="card" id="formPengembangan">
    <?= csrf_field() ?>
    <p class="section-hint">Predikat menggunakan A–E. Baris dapat diubah, ditambah, atau dihapus sebelum disimpan.</p>

    <?php foreach ($sectionTitles as $section => $title): ?>
        <?php $absenceSection = $section === 'absence'; $habituationSection = $section === 'habituation'; ?>
        <section style="margin:24px 0;">
            <div class="panel-head" style="margin-bottom:10px;">
                <h3 style="margin:0;"><?= e($title) ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-add-section="<?= e($section) ?>">＋ Tambah Baris</button>
            </div>
            <div class="table-responsive">
                <table class="responsive-stack development-table" data-section="<?= e($section) ?>">
                    <thead>
                        <tr>
                            <th style="width:55px;">No</th>
                            <th><?= $absenceSection ? 'Jenis Ketidakhadiran' : ($habituationSection ? 'Kegiatan' : 'Jenis Kegiatan') ?></th>
                            <?php if ($absenceSection): ?>
                                <th style="width:150px;">Jumlah (angka)</th>
                            <?php else: ?>
                                <th style="width:140px;">Predikat</th>
                            <?php endif; ?>
                            <?php if ($habituationSection): ?><th>Keterangan</th><?php endif; ?>
                            <th style="width:75px; text-align:center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sectionItems[$section] as $index => $item): ?>
                            <tr class="development-row">
                                <td class="num row-number" data-label="No"><?= $index + 1 ?></td>
                                <td data-label="<?= $absenceSection ? 'Jenis Ketidakhadiran' : 'Kegiatan' ?>">
                                    <input type="text" name="entries[<?= e($section) ?>][<?= $index ?>][label]" value="<?= e($item['label'] ?? '') ?>" maxlength="200" required style="width:100%;">
                                </td>
                                <?php if ($absenceSection): ?>
                                    <td data-label="Jumlah">
                                        <input type="number" name="entries[<?= e($section) ?>][<?= $index ?>][absence_count]" value="<?= e((string)($item['absence_count'] ?? '')) ?>" min="0" step="1" inputmode="numeric" placeholder="0" style="width:100%;">
                                    </td>
                                <?php else: ?>
                                    <td data-label="Predikat">
                                        <select name="entries[<?= e($section) ?>][<?= $index ?>][predikat]" style="width:100%;">
                                            <option value="">Pilih predikat</option>
                                            <?php foreach (['A', 'B', 'C', 'D', 'E'] as $grade): ?>
                                                <option value="<?= $grade ?>" <?= ($item['predikat'] ?? '') === $grade ? 'selected' : '' ?>><?= $grade ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                <?php endif; ?>
                                <?php if ($habituationSection): ?>
                                    <td data-label="Keterangan">
                                        <input type="text" name="entries[habituation][<?= $index ?>][description]" value="<?= e($item['description'] ?? '') ?>" maxlength="10000" style="width:100%;">
                                    </td>
                                <?php endif; ?>
                                <td data-label="Aksi" style="text-align:center;">
                                    <button type="button" class="btn btn-delete btn-sm remove-development-row" title="Hapus baris">🗑</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>

    <section style="margin:24px 0;">
        <h3>Catatan Wali</h3>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:16px;">
            <div class="form-group">
                <label for="catatan_wali_kelas">Catatan Wali Kelas</label>
                <textarea id="catatan_wali_kelas" name="catatan_wali_kelas" rows="4" style="width:100%;"><?= e($notes['catatan_wali_kelas']) ?></textarea>
            </div>
            <div class="form-group">
                <label for="catatan_wali_murid">Catatan Wali Murid</label>
                <textarea id="catatan_wali_murid" name="catatan_wali_murid" rows="4" style="width:100%;"><?= e($notes['catatan_wali_murid']) ?></textarea>
            </div>
        </div>
    </section>

    <div class="form-actions" style="display:flex; justify-content:flex-end; gap:10px;">
        <button type="submit" class="btn btn-primary">💾 Simpan Pengembangan Santri</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('formPengembangan');
    const gradeOptions = '<option value="">Pilih predikat</option>' +
        ['A', 'B', 'C', 'D', 'E'].map(grade => `<option value="${grade}">${grade}</option>`).join('');

    function updateNumbers(tbody) {
        tbody.querySelectorAll('.development-row').forEach((row, index) => {
            row.querySelector('.row-number').textContent = index + 1;
            row.querySelectorAll('input, select').forEach(field => {
                field.name = field.name.replace(/entries\[[^\]]+\]\[\d+\]/, match =>
                    match.replace(/\[\d+\]$/, `[${index}]`)
                );
            });
        });
    }

    function addRow(section) {
        const table = form.querySelector(`table[data-section="${section}"]`);
        const tbody = table.querySelector('tbody');
        const index = tbody.querySelectorAll('.development-row').length;
        const isAbsence = section === 'absence';
        const isHabituation = section === 'habituation';
        const row = document.createElement('tr');
        row.className = 'development-row';
        row.innerHTML = `
            <td class="num row-number" data-label="No">${index + 1}</td>
            <td data-label="${isAbsence ? 'Jenis Ketidakhadiran' : 'Kegiatan'}">
                <input type="text" name="entries[${section}][${index}][label]" maxlength="200" required style="width:100%;">
            </td>
            <td data-label="${isAbsence ? 'Jumlah' : 'Predikat'}">
                ${isAbsence
                    ? `<input type="number" name="entries[${section}][${index}][absence_count]" min="0" step="1" inputmode="numeric" placeholder="0" style="width:100%;">`
                    : `<select name="entries[${section}][${index}][predikat]" style="width:100%;">${gradeOptions}</select>`}
            </td>
            ${isHabituation ? `<td data-label="Keterangan"><input type="text" name="entries[${section}][${index}][description]" maxlength="10000" style="width:100%;"></td>` : ''}
            <td data-label="Aksi" style="text-align:center;"><button type="button" class="btn btn-delete btn-sm remove-development-row" title="Hapus baris">🗑</button></td>`;
        tbody.appendChild(row);
        row.querySelector('input').focus();
    }

    form.querySelectorAll('[data-add-section]').forEach(button => {
        button.addEventListener('click', () => addRow(button.dataset.addSection));
    });

    form.addEventListener('click', event => {
        const button = event.target.closest('.remove-development-row');
        if (!button) return;
        const tbody = button.closest('tbody');
        button.closest('tr').remove();
        updateNumbers(tbody);
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
