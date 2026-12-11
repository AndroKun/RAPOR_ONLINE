<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/fungsi.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/pengembangan_helper.php';

require_academic_access();

$studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
if (!$studentId) {
    set_flash('danger', 'Silakan pilih siswa terlebih dahulu dari daftar nilai akademik.');
    redirect('/staff/nilai/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM students WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $studentId]);
$student = $stmt->fetch();

if (!$student) {
    set_flash('danger', 'Data siswa tidak ditemukan.');
    redirect('/staff/nilai/index.php');
}

$user = current_user();
$isAdmin = (($user['role'] ?? '') === 'admin');
$isWaliKelas = (($user['role'] ?? '') === 'wali_kelas');
$canManageDevelopment = $isAdmin || $isWaliKelas;
$teacherMapel = trim((string)($user['mata_pelajaran'] ?? ''));

if ($isWaliKelas) {
    $waliKelas = current_user_wali_kelas_class();
    $allowedClasses = $waliKelas !== null ? class_filter_aliases($waliKelas) : [];
    if (!in_array($student['kelas'], $allowedClasses, true)) {
        http_response_code(403);
        exit('403 - Akses ditolak. Wali Kelas hanya dapat mengelola siswa di kelas tugasnya.');
    }
}

$semester = (int)($_GET['semester'] ?? 2);
$schoolYear = trim($_GET['school_year'] ?? '2025/2026');

$developmentSheetId = null;
$supplementarySections = ['absence' => [], 'personality' => []];
$supplementaryNotes = ['catatan_wali_kelas' => '', 'catatan_wali_murid' => ''];
if ($canManageDevelopment) {
    $developmentSheetId = ensure_rapor_pengembangan_sheet($pdo, (int)$studentId, $semester, $schoolYear);
    $developmentData = load_rapor_pengembangan($pdo, (int)$studentId, $semester, $schoolYear);
    $developmentSections = rapor_pengembangan_sections($developmentData);
    $supplementarySections = [
        'absence' => $developmentSections['absence'],
        'personality' => $developmentSections['personality'],
    ];

    $stmtReportNotes = $pdo->prepare(
        'SELECT catatan_wali_kelas, catatan_wali_murid FROM reports
         WHERE student_id = :sid AND semester = :sem AND school_year = :sy LIMIT 1'
    );
    $stmtReportNotes->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
    $savedNotes = $stmtReportNotes->fetch() ?: [];
    $supplementaryNotes = [
        'catatan_wali_kelas' => (string)($savedNotes['catatan_wali_kelas'] ?? ''),
        'catatan_wali_murid' => (string)($savedNotes['catatan_wali_murid'] ?? ''),
    ];
}

$pageTitle = 'Input Nilai ' . ($isAdmin ? 'Akademik' : $teacherMapel) . ' - ' . $student['nama'];
$contentTitle = $isAdmin ? 'Input Nilai Akademik Siswa' : 'Input Nilai: ' . ($teacherMapel ?: 'Mata Pelajaran Anda');
$contentSubtitle = $isAdmin 
    ? 'Penilaian capaian kompetensi seluruh mata pelajaran kurikulum santri MTs Roudlotul Qur\'an.'
    : 'Penilaian capaian kompetensi mata pelajaran ' . ($teacherMapel ?: 'yang Anda ampu') . ' untuk santri/siswa.';
$activeMenu = 'nilai';

// Ambil master daftar mata pelajaran dari database
$availableSubjects = get_all_subjects($pdo);

$initialRows = [];
$defaultPredicate = static function (string $score): string {
    if ($score === '') return '';
    $value = (float)$score;
    if ($value >= 91) return 'A';
    if ($value >= 81) return 'B';
    if ($value >= 71) return 'C';
    return 'D';
};

if ($isAdmin) {
    // Admin: Ambil semua nilai akademik yang tersimpan untuk siswa ini
    $stmtSaved = $pdo->prepare("
        SELECT subject, score, predikat, description 
        FROM academic_grades 
        WHERE student_id = :sid AND semester = :sem AND school_year = :sy 
        ORDER BY id ASC
    ");
    $stmtSaved->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
    $savedGrades = $stmtSaved->fetchAll();

    if (!empty($savedGrades)) {
        foreach ($savedGrades as $g) {
            $initialRows[] = [
                'subject' => (string)$g['subject'],
                'score' => (string)$g['score'],
                'predikat' => (string)($g['predikat'] ?: $defaultPredicate((string)$g['score'])),
                'description' => (string)($g['description'] ?? '')
            ];
        }
    } else {
        // Jika belum ada nilai tersimpan, siapkan semua mata pelajaran kurikulum
        foreach ($availableSubjects as $sub) {
            $initialRows[] = [
                'subject' => $sub,
                'score' => '',
                'predikat' => '',
                'description' => ''
            ];
        }
    }
} else {
    // Guru / Staff: Khusus dan terkunci HANYA pada mata pelajaran yang diampunya
    if ($teacherMapel === '') {
        $subjectForTeacher = $availableSubjects[0] ?? 'Bahasa Indonesia';
    } else {
        $subjectForTeacher = $teacherMapel;
    }

    $stmtSaved = $pdo->prepare("
        SELECT score, predikat, description 
        FROM academic_grades 
        WHERE student_id = :sid AND subject = :subj AND semester = :sem AND school_year = :sy 
        LIMIT 1
    ");
    $stmtSaved->execute([
        'sid' => $studentId, 
        'subj' => $subjectForTeacher, 
        'sem' => $semester, 
        'sy' => $schoolYear
    ]);
    $savedGrade = $stmtSaved->fetch();

    $initialRows[] = [
        'subject' => $subjectForTeacher,
        'score' => $savedGrade ? (string)$savedGrade['score'] : '',
        'predikat' => $savedGrade ? (string)($savedGrade['predikat'] ?: $defaultPredicate((string)$savedGrade['score'])) : '',
        'description' => $savedGrade ? (string)($savedGrade['description'] ?? '') : ''
    ];
}

$errors = [];
$academicDescriptionMaxLength = 30;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $scores = $_POST['scores'] ?? [];
    $descriptions = $_POST['descriptions'] ?? [];
    $supplementaryRows = ['absence' => [], 'personality' => []];

    if ($canManageDevelopment) {
        $submittedEntries = $_POST['entries'] ?? [];
        if (!is_array($submittedEntries)) {
            $errors[] = 'Format data tabel pengembangan tidak valid.';
            $submittedEntries = [];
        }

        foreach (['absence', 'personality'] as $section) {
            $sectionRows = $submittedEntries[$section] ?? [];
            if (!is_array($sectionRows)) {
                $errors[] = 'Format baris pada tabel pengembangan tidak valid.';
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
                    $errors[] = 'Nama kategori maksimal 200 karakter.';
                    continue;
                }

                if ($section === 'absence') {
                    $rawCount = trim((string)($row['absence_count'] ?? ''));
                    $absenceCount = null;
                    if ($rawCount !== '') {
                        $validatedCount = filter_var($rawCount, FILTER_VALIDATE_INT);
                        if ($validatedCount === false || $validatedCount < 0 || $validatedCount > 4294967295) {
                            $errors[] = 'Jumlah ketidakhadiran harus berupa angka nol atau lebih.';
                            continue;
                        }
                        $absenceCount = $validatedCount;
                    }
                    $supplementaryRows[$section][] = [
                        'label' => $label,
                        'predikat' => null,
                        'absence_count' => $absenceCount,
                    ];
                    continue;
                }

                $predikat = strtoupper(trim((string)($row['predikat'] ?? '')));
                if ($predikat !== '' && !in_array($predikat, ['A', 'B', 'C', 'D', 'E'], true)) {
                    $errors[] = 'Predikat kepribadian harus A, B, C, D, atau E.';
                    continue;
                }
                $supplementaryRows[$section][] = [
                    'label' => $label,
                    'predikat' => $predikat !== '' ? $predikat : null,
                    'absence_count' => null,
                ];
            }
        }

        $supplementaryNotes['catatan_wali_kelas'] = trim((string)($_POST['catatan_wali_kelas'] ?? ''));
        $supplementaryNotes['catatan_wali_murid'] = trim((string)($_POST['catatan_wali_murid'] ?? ''));
        foreach ($supplementaryNotes as $note) {
            if (mb_strlen($note, 'UTF-8') > 10000) {
                $errors[] = 'Catatan wali maksimal 10.000 karakter.';
                break;
            }
        }
    }

    if (empty($errors)) try {
        $pdo->beginTransaction();

        $stmtInsert = $pdo->prepare("
            INSERT INTO academic_grades (student_id, subject, score, predikat, description, semester, school_year, created_at, updated_at) 
            VALUES (:sid, :subj, :score, :predikat, :desc, :sem, :sy, NOW(), NOW())
            ON DUPLICATE KEY UPDATE score = VALUES(score), predikat = VALUES(predikat), description = VALUES(description), updated_at = NOW()
        ");

        if ($isAdmin) {
            // Admin: simpan seluruh mapel dari form
            $subjects = $_POST['subjects'] ?? [];

            $stmtDel = $pdo->prepare("DELETE FROM academic_grades WHERE student_id = :sid AND semester = :sem AND school_year = :sy");
            $stmtDel->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);

            for ($i = 0; $i < count($subjects); $i++) {
                $subj = trim((string)($subjects[$i] ?? ''));
                $scoreVal = trim((string)($scores[$i] ?? ''));
                $predikat = $defaultPredicate($scoreVal);
                $desc = trim((string)($descriptions[$i] ?? ''));

                if ($subj !== '' && $scoreVal !== '') {
                    if (mb_strlen($desc, 'UTF-8') > $academicDescriptionMaxLength) {
                        throw new Exception("Keterangan capaian maksimal {$academicDescriptionMaxLength} karakter.");
                    }
                    if (!is_numeric($scoreVal)) {
                        throw new Exception("Nilai mata pelajaran '{$subj}' harus berupa angka.");
                    }
                    $scoreNum = (float)$scoreVal;
                    if ($scoreNum < 0 || $scoreNum > 100) {
                        throw new Exception("Nilai mata pelajaran '{$subj}' harus berada pada rentang 0 sampai 100.");
                    }

                    $stmtInsert->execute([
                        'sid' => $studentId,
                        'subj' => $subj,
                        'score' => $scoreNum,
                        'predikat' => $predikat,
                        'desc' => $desc ?: null,
                        'sem' => $semester,
                        'sy' => $schoolYear,
                    ]);
                }
            }
        } else {
            // Guru/Staff: Terkunci HANYA untuk mata pelajaran guru tersebut
            $subj = ($teacherMapel !== '') ? $teacherMapel : ($availableSubjects[0] ?? 'Bahasa Indonesia');
            $scoreVal = trim((string)($scores[0] ?? ''));
            $predikat = $defaultPredicate($scoreVal);
            $desc = trim((string)($descriptions[0] ?? ''));

            if ($scoreVal !== '') {
                if (mb_strlen($desc, 'UTF-8') > $academicDescriptionMaxLength) {
                    throw new Exception("Keterangan capaian maksimal {$academicDescriptionMaxLength} karakter.");
                }
                if (!is_numeric($scoreVal)) {
                    throw new Exception("Nilai mata pelajaran '{$subj}' harus berupa angka.");
                }
                $scoreNum = (float)$scoreVal;
                if ($scoreNum < 0 || $scoreNum > 100) {
                    throw new Exception("Nilai mata pelajaran '{$subj}' harus berada pada rentang 0 sampai 100.");
                }

                $stmtInsert->execute([
                    'sid' => $studentId,
                    'subj' => $subj,
                    'score' => $scoreNum,
                    'predikat' => $predikat,
                    'desc' => $desc ?: null,
                    'sem' => $semester,
                    'sy' => $schoolYear,
                ]);
            } else {
                // Jika nilai dikosongkan oleh guru, hapus nilai mapel tersebut
                $stmtDelSingle = $pdo->prepare("DELETE FROM academic_grades WHERE student_id = :sid AND subject = :subj AND semester = :sem AND school_year = :sy");
                $stmtDelSingle->execute([
                    'sid' => $studentId,
                    'subj' => $subj,
                    'sem' => $semester,
                    'sy' => $schoolYear,
                ]);
            }
        }

        if ($canManageDevelopment && $developmentSheetId !== null) {
            $stmtDeleteSupplementary = $pdo->prepare(
                "DELETE FROM student_development_items
                 WHERE sheet_id = :sheet_id AND section IN ('absence', 'personality')"
            );
            $stmtDeleteSupplementary->execute(['sheet_id' => $developmentSheetId]);

            $stmtInsertSupplementary = $pdo->prepare(
                'INSERT INTO student_development_items
                    (sheet_id, section, label, predikat, absence_count, position)
                 VALUES (:sheet_id, :section, :label, :predikat, :absence_count, :position)'
            );
            foreach ($supplementaryRows as $section => $rows) {
                foreach ($rows as $position => $row) {
                    $stmtInsertSupplementary->execute([
                        'sheet_id' => $developmentSheetId,
                        'section' => $section,
                        'label' => $row['label'],
                        'predikat' => $row['predikat'],
                        'absence_count' => $row['absence_count'],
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
                'catatan_wali_kelas' => $supplementaryNotes['catatan_wali_kelas'] !== '' ? $supplementaryNotes['catatan_wali_kelas'] : null,
                'catatan_wali_murid' => $supplementaryNotes['catatan_wali_murid'] !== '' ? $supplementaryNotes['catatan_wali_murid'] : null,
            ]);
        }

        // Cek kelengkapan nilai untuk update status rapor (ready / draft)
        $stmtAcademic = $pdo->prepare("SELECT COUNT(*) FROM academic_grades WHERE student_id = :sid AND semester = :sem AND school_year = :sy");
        $stmtAcademic->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
        $totalAcademic = (int)$stmtAcademic->fetchColumn();

        $stmtTahfidh = $pdo->prepare("SELECT COUNT(*) FROM tahfidh_grades WHERE student_id = :sid AND semester = :sem AND school_year = :sy");
        $stmtTahfidh->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
        $hasTahfidh = (int)$stmtTahfidh->fetchColumn() > 0;

        $newStatus = ($totalAcademic >= 5 && $hasTahfidh) ? 'ready' : 'draft';

        $stmtRep = $pdo->prepare("
            INSERT INTO reports (student_id, semester, school_year, status) 
            VALUES (:sid, :sem, :sy, :status) 
            ON DUPLICATE KEY UPDATE status = CASE WHEN status = 'published' THEN 'published' ELSE VALUES(status) END
        ");
        $stmtRep->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear, 'status' => $newStatus]);

        $pdo->commit();

        $subjectMsg = $isAdmin ? "Nilai akademik" : "Nilai mata pelajaran {$teacherMapel}";
        set_flash('success', "{$subjectMsg} untuk {$student['nama']} berhasil disimpan.");
        redirect('/staff/nilai/index.php?semester=' . $semester . '&school_year=' . urlencode($schoolYear) . '&kelas=' . urlencode($student['kelas']));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors[] = $e->getMessage();
    }

    if ($canManageDevelopment && !empty($errors)) {
        foreach (['absence', 'personality'] as $section) {
            if (isset($submittedEntries[$section]) && is_array($submittedEntries[$section])) {
                $supplementarySections[$section] = array_values(array_filter($submittedEntries[$section], 'is_array'));
            }
        }
    }

    if (!empty($errors)) {
        if ($isAdmin && isset($_POST['subjects'], $_POST['scores'], $_POST['descriptions'])
            && is_array($_POST['subjects']) && is_array($_POST['scores']) && is_array($_POST['descriptions'])) {
            $initialRows = [];
            foreach ($_POST['subjects'] as $index => $subject) {
                $score = trim((string)($_POST['scores'][$index] ?? ''));
                $initialRows[] = [
                    'subject' => trim((string)$subject),
                    'score' => $score,
                    'predikat' => $defaultPredicate($score),
                    'description' => trim((string)($_POST['descriptions'][$index] ?? '')),
                ];
            }
        } elseif (!$isAdmin && isset($_POST['descriptions']) && is_array($_POST['descriptions'])) {
            $initialRows[0]['score'] = trim((string)($_POST['scores'][0] ?? ''));
            $initialRows[0]['description'] = trim((string)($_POST['descriptions'][0] ?? ''));
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- Info Siswa Card Matching Tahfidh Style -->
<div class="picker-card" style="margin-bottom: 20px;">
    <div style="display: flex; align-items: center; gap: 14px; flex: 1;">
        <div style="width: 44px; height: 44px; border-radius: 10px; background: var(--green-100); color: var(--green-800); display: flex; align-items: center; justify-content: center; font-size: 20px;">
            📘
        </div>
        <div>
            <div style="font-size: 16px; font-weight: 800; color: var(--green-900);"><?= e($student['nama']) ?></div>
            <div style="font-size: 13px; color: var(--ink-soft); margin-top: 2px;">
                Kelas: <b><?= e($student['kelas']) ?></b> &nbsp;·&nbsp; 
                NISN: <b><?= e($student['nisn']) ?></b> &nbsp;·&nbsp; 
                Semester: <b><?= $semester === 1 ? '1 (Ganjil)' : '2 (Genap)' ?> <?= e($schoolYear) ?></b>
                <?php if (!$isAdmin && $teacherMapel !== ''): ?>
                    &nbsp;·&nbsp; Mapel: <b style="color: var(--green-900);"><?= e($teacherMapel) ?></b>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div style="display: flex; gap: 8px;">
        <a href="<?= e(base_url('/staff/nilai/index.php?semester=' . $semester . '&school_year=' . urlencode($schoolYear) . '&kelas=' . urlencode($student['kelas']))) ?>" class="btn btn-ghost btn-sm">
            ← Kembali ke Daftar
        </a>
    </div>
</div>

<?php if (!$isAdmin && empty($teacherMapel)): ?>
    <div class="alert alert-warning" style="margin-bottom: 20px;">
        ⚠️ <strong>Perhatian:</strong> Akun Anda belum memiliki penugasan Mata Pelajaran spesifik. Nilai akan disimpan sebagai mapel default atau silakan hubungi Administrator untuk mengatur penugasan mata pelajaran Anda.
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" style="margin-bottom: 20px;">
        <ul style="margin:0; padding-left:20px;">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- Form Penilaian Akademik -->
<form method="POST" action="" class="card" id="formAkademik">
    <?= csrf_field() ?>

    <div class="panel-head">
        <div>
            <h2><?= $isAdmin ? 'Formulir Capaian Nilai Akademik Siswa' : 'Formulir Nilai Mata Pelajaran: ' . e($initialRows[0]['subject']) ?></h2>
            <p class="section-hint" style="margin: 2px 0 0;">
                <?= $isAdmin 
                    ? 'Masukkan nilai angka (skala 0–100). Predikat akan dihitung otomatis. Klik <strong>+ Tambah Baris Mapel</strong> jika ingin menambah mata pelajaran.'
                    : 'Ketik nilai ujian/tugas mata pelajaran <strong>' . e($initialRows[0]['subject']) . '</strong> (skala 0–100) dan catatan capaian santri.' ?>
            </p>
        </div>

        <?php if ($isAdmin): ?>
            <button type="button" class="btn btn-primary" id="btnAddMapelRow" style="display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(21,122,66,0.25);">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none">
                    <path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span>Tambah Baris Mapel</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="responsive-stack" id="tableAkademik">
            <thead>
                <tr>
                    <th style="width: 45px;" class="num">No</th>
                    <th style="min-width: 250px;">Mata Pelajaran</th>
                    <th style="width: 120px;" class="num">Nilai (0–100)</th>
                    <th>Capaian Kompetensi / Catatan Guru (maks. <?= $academicDescriptionMaxLength ?> karakter)</th>
                    <?php if ($isAdmin): ?>
                        <th style="width: 60px; text-align: center;">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody id="akademikRowsBody">
                <tr id="emptyRowPlaceholder" style="<?= !empty($initialRows) ? 'display: none;' : '' ?>">
                    <td colspan="<?= $isAdmin ? '5' : '4' ?>" style="text-align: center; padding: 36px 20px; color: var(--ink-soft); background: #fafdfb; border: 1.5px dashed var(--line); border-radius: 8px;">
                        <div style="font-size: 28px; margin-bottom: 8px;">📘</div>
                        <div style="font-weight: 700; color: var(--green-900); font-size: 14.5px;">Belum ada mata pelajaran yang diinput</div>
                        <?php if ($isAdmin): ?>
                            <div style="font-size: 13px; margin-top: 4px; color: var(--ink-soft);">
                                Klik tombol hijau <strong>"+ Tambah Baris Mapel"</strong> di pojok kanan atas untuk menambahkan baris penilaian.
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>

                <?php 
                $no = 1;
                foreach ($initialRows as $index => $row): 
                    $valSubj = (string)$row['subject'];
                    $valScore = (string)$row['score'];
                    $valDesc = (string)$row['description'];
                ?>
                    <tr class="akademik-data-row">
                        <td class="num row-num" data-label="No"><?= $no++ ?></td>
                        <td data-label="Mata Pelajaran">
                            <?php if ($isAdmin): ?>
                                <select name="subjects[]" class="subject-select" required
                                        style="width: 100%; padding: 8px 12px; font-weight: 700; color: var(--green-900); border: 1px solid var(--line); border-radius: 8px; font-family: inherit;">
                                    <option value="">-- Pilih Mata Pelajaran --</option>
                                    <?php foreach ($availableSubjects as $subjOption): ?>
                                        <option value="<?= e($subjOption) ?>" <?= $valSubj === $subjOption ? 'selected' : '' ?>>
                                            <?= e($subjOption) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <?php if (!in_array($valSubj, $availableSubjects, true) && $valSubj !== ''): ?>
                                        <option value="<?= e($valSubj) ?>" selected><?= e($valSubj) ?></option>
                                    <?php endif; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" name="subjects[]" value="<?= e($valSubj) ?>">
                                <div style="display: flex; align-items: center; gap: 8px; padding: 6px 0;">
                                    <span style="font-size: 16px;">📘</span>
                                    <strong style="font-size: 14.5px; color: var(--green-900);"><?= e($valSubj) ?></strong>
                                    <span class="badge badge-success" style="font-size: 11px; margin-left: 6px;">Mapel Anda</span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="num" data-label="Nilai (0-100)">
                            <input type="number" step="0.1" min="0" max="100" name="scores[]" value="<?= e($valScore) ?>" placeholder="0 - 100"
                                   class="score-input" autofocus
                                   style="width: 100px; padding: 8px 10px; font-size: 14px; text-align: center; border: 1px solid var(--line); border-radius: 8px; font-weight: 700; font-family: inherit;">
                        </td>
                        <td data-label="Catatan Guru">
                            <input type="text" name="descriptions[]" value="<?= e($valDesc) ?>" maxlength="<?= $academicDescriptionMaxLength ?>" placeholder="Maks. <?= $academicDescriptionMaxLength ?> karakter"
                                   style="width: 100%; padding: 8px 12px; font-size: 13.5px; border: 1px solid var(--line); border-radius: 8px; font-family: inherit;">
                        </td>
                        <?php if ($isAdmin): ?>
                            <td data-label="Aksi" style="text-align: center;">
                                <button type="button" class="btn btn-delete btn-sm btn-remove-row" title="Hapus baris ini" style="padding: 6px 10px; font-size: 12px;">
                                    🗑
                                </button>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($canManageDevelopment): ?>
        <section style="margin-top: 30px; border-top: 1px solid var(--line); padding-top: 24px;">
            <h2>Kepribadian dan Ketidakhadiran</h2>
            <p class="section-hint">Bagian ini hanya dapat dikelola Admin dan Wali Kelas. Predikat kepribadian menggunakan A–E; ketidakhadiran diisi dengan angka.</p>

            <?php foreach (['personality' => 'Kepribadian', 'absence' => 'Ketidakhadiran'] as $section => $title): ?>
                <?php $absenceSection = $section === 'absence'; ?>
                <div style="margin-top: 20px;">
                    <div class="panel-head" style="margin-bottom: 10px;">
                        <h3 style="margin: 0;"><?= e($title) ?></h3>
                        <button type="button" class="btn btn-ghost btn-sm" data-add-supplementary="<?= e($section) ?>">＋ Tambah Baris</button>
                    </div>
                    <div class="table-responsive">
                        <table class="responsive-stack supplementary-table" data-section="<?= e($section) ?>">
                            <thead>
                                <tr>
                                    <th style="width: 55px;">No</th>
                                    <th><?= $absenceSection ? 'Jenis Ketidakhadiran' : 'Aspek Kepribadian' ?></th>
                                    <th style="width: 160px;"><?= $absenceSection ? 'Jumlah (angka)' : 'Predikat' ?></th>
                                    <th style="width: 75px; text-align: center;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($supplementarySections[$section] as $index => $item): ?>
                                    <tr class="supplementary-row">
                                        <td class="num row-number" data-label="No"><?= $index + 1 ?></td>
                                        <td data-label="<?= $absenceSection ? 'Jenis Ketidakhadiran' : 'Aspek Kepribadian' ?>">
                                            <input type="text" name="entries[<?= e($section) ?>][<?= $index ?>][label]" value="<?= e($item['label'] ?? '') ?>" maxlength="200" required style="width: 100%;">
                                        </td>
                                        <td data-label="<?= $absenceSection ? 'Jumlah' : 'Predikat' ?>">
                                            <?php if ($absenceSection): ?>
                                                <input type="number" name="entries[absence][<?= $index ?>][absence_count]" value="<?= e((string)($item['absence_count'] ?? '')) ?>" min="0" step="1" inputmode="numeric" placeholder="0" style="width: 100%;">
                                            <?php else: ?>
                                                <select name="entries[personality][<?= $index ?>][predikat]" style="width: 100%;">
                                                    <option value="">Pilih predikat</option>
                                                    <?php foreach (['A', 'B', 'C', 'D', 'E'] as $grade): ?>
                                                        <option value="<?= $grade ?>" <?= ($item['predikat'] ?? '') === $grade ? 'selected' : '' ?>><?= $grade ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Aksi" style="text-align: center;">
                                            <button type="button" class="btn btn-delete btn-sm remove-supplementary-row" title="Hapus baris">🗑</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>

            <div style="margin-top: 22px;">
                <h3>Catatan Wali</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                    <div class="form-group">
                        <label for="catatan_wali_kelas">Catatan Wali Kelas</label>
                        <textarea id="catatan_wali_kelas" name="catatan_wali_kelas" rows="4" maxlength="10000" style="width: 100%;"><?= e($supplementaryNotes['catatan_wali_kelas']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="catatan_wali_murid">Catatan Wali Murid</label>
                        <textarea id="catatan_wali_murid" name="catatan_wali_murid" rows="4" maxlength="10000" style="width: 100%;"><?= e($supplementaryNotes['catatan_wali_murid']) ?></textarea>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <div class="form-actions" style="margin-top: 24px;">
        <a href="<?= e(base_url('/staff/nilai/index.php?semester=' . $semester . '&school_year=' . urlencode($schoolYear) . '&kelas=' . urlencode($student['kelas']))) ?>" class="btn btn-ghost">Batal</a>
        <button type="submit" class="btn btn-primary" style="padding: 12px 28px; font-size: 14.5px;">
            💾 Simpan Nilai <?= $isAdmin ? 'Akademik' : e($initialRows[0]['subject']) ?>
        </button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const tbody = document.getElementById('akademikRowsBody');
    const btnAdd = document.getElementById('btnAddMapelRow');
    const emptyPlaceholder = document.getElementById('emptyRowPlaceholder');
    const isAdmin = <?= json_encode($isAdmin) ?>;
    const descriptionMaxLength = <?= json_encode($academicDescriptionMaxLength) ?>;
    const availableSubjects = <?= json_encode($availableSubjects, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function updateRowNumbers() {
        const rows = tbody.querySelectorAll('tr.akademik-data-row');
        if (rows.length === 0) {
            if (emptyPlaceholder) emptyPlaceholder.style.display = '';
        } else {
            if (emptyPlaceholder) emptyPlaceholder.style.display = 'none';
            rows.forEach((row, index) => {
                const numCell = row.querySelector('.row-num');
                if (numCell) numCell.textContent = index + 1;
            });
        }
    }

    if (isAdmin && btnAdd) {
        function createRow(subject = '', score = '', description = '') {
            const tr = document.createElement('tr');
            tr.className = 'akademik-data-row';

            let optionsHtml = '<option value="">-- Pilih Mata Pelajaran --</option>';
            let found = false;
            availableSubjects.forEach(s => {
                const isSelected = (s === subject) ? 'selected' : '';
                if (isSelected) found = true;
                optionsHtml += `<option value="${escapeHtml(s)}" ${isSelected}>${escapeHtml(s)}</option>`;
            });
            if (subject && !found) {
                optionsHtml += `<option value="${escapeHtml(subject)}" selected>${escapeHtml(subject)}</option>`;
            }

            tr.innerHTML = `
                <td class="num row-num" data-label="No">1</td>
                <td data-label="Mata Pelajaran">
                    <select name="subjects[]" class="subject-select" required
                            style="width: 100%; padding: 8px 12px; font-weight: 700; color: var(--green-900); border: 1px solid var(--line); border-radius: 8px; font-family: inherit;">
                        ${optionsHtml}
                    </select>
                </td>
                <td class="num" data-label="Nilai (0-100)">
                    <input type="number" step="0.1" min="0" max="100" name="scores[]" value="${escapeHtml(score)}" placeholder="0 - 100"
                           class="score-input"
                           style="width: 100px; padding: 8px 10px; font-size: 14px; text-align: center; border: 1px solid var(--line); border-radius: 8px; font-weight: 700; font-family: inherit;">
                </td>
                <td data-label="Catatan Guru">
                    <input type="text" name="descriptions[]" value="${escapeHtml(description)}" maxlength="${descriptionMaxLength}" placeholder="Maks. ${descriptionMaxLength} karakter"
                           style="width: 100%; padding: 8px 12px; font-size: 13.5px; border: 1px solid var(--line); border-radius: 8px; font-family: inherit;">
                </td>
                <td data-label="Aksi" style="text-align: center;">
                    <button type="button" class="btn btn-delete btn-sm btn-remove-row" title="Hapus baris ini" style="padding: 6px 10px; font-size: 12px;">
                        🗑
                    </button>
                </td>
            `;

            tbody.appendChild(tr);
            updateRowNumbers();
            tr.querySelector('.subject-select')?.focus();
        }

        btnAdd.addEventListener('click', () => {
            createRow();
        });

        tbody.addEventListener('click', (e) => {
            const btnDelete = e.target.closest('.btn-remove-row');
            if (btnDelete) {
                const row = btnDelete.closest('tr.akademik-data-row');
                if (row) {
                    row.remove();
                    updateRowNumbers();
                }
            }
        });
    }

    document.querySelectorAll('[data-add-supplementary]').forEach(button => {
        button.addEventListener('click', () => {
            const section = button.dataset.addSupplementary;
            const table = document.querySelector(`.supplementary-table[data-section="${section}"]`);
            const tbody = table.querySelector('tbody');
            const index = tbody.querySelectorAll('.supplementary-row').length;
            const isAbsence = section === 'absence';
            const row = document.createElement('tr');
            row.className = 'supplementary-row';
            row.innerHTML = `
                <td class="num row-number" data-label="No">${index + 1}</td>
                <td data-label="${isAbsence ? 'Jenis Ketidakhadiran' : 'Aspek Kepribadian'}">
                    <input type="text" name="entries[${section}][${index}][label]" maxlength="200" required style="width:100%;">
                </td>
                <td data-label="${isAbsence ? 'Jumlah' : 'Predikat'}">
                    ${isAbsence
                        ? `<input type="number" name="entries[absence][${index}][absence_count]" min="0" step="1" inputmode="numeric" placeholder="0" style="width:100%;">`
                        : `<select name="entries[personality][${index}][predikat]" style="width:100%;"><option value="">Pilih predikat</option>${['A', 'B', 'C', 'D', 'E'].map(grade => `<option value="${grade}">${grade}</option>`).join('')}</select>`}
                </td>
                <td data-label="Aksi" style="text-align:center;"><button type="button" class="btn btn-delete btn-sm remove-supplementary-row" title="Hapus baris">🗑</button></td>`;
            tbody.appendChild(row);
            row.querySelector('input[type="text"]').focus();
        });
    });

    document.getElementById('formAkademik').addEventListener('click', event => {
        const button = event.target.closest('.remove-supplementary-row');
        if (!button) return;
        const table = button.closest('.supplementary-table');
        button.closest('tr').remove();
        const section = table.dataset.section;
        table.querySelectorAll('.supplementary-row').forEach((row, index) => {
            row.querySelector('.row-number').textContent = index + 1;
            row.querySelectorAll('input, select').forEach(field => {
                field.name = field.name.replace(/entries\[[^\]]+\]\[\d+\]/, `entries[${section}][${index}]`);
            });
        });
    });

    updateRowNumbers();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
