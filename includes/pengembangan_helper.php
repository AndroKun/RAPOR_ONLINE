<?php

declare(strict_types=1);

function rapor_pengembangan_default_items(): array
{
    return [
        ['section' => 'development', 'label' => 'Pramuka'],
        ['section' => 'development', 'label' => 'Muhadhoroh'],
        ['section' => 'development', 'label' => 'Praktek ibadah'],
        ['section' => 'development', 'label' => "Qiro'ah (MTQ)"],
        ['section' => 'development', 'label' => 'Hafalan 7 surat'],
        ['section' => 'development', 'label' => 'Olahraga'],
        ['section' => 'absence', 'label' => 'Sakit'],
        ['section' => 'absence', 'label' => 'Izin'],
        ['section' => 'absence', 'label' => 'Tanpa Keterangan'],
        ['section' => 'personality', 'label' => 'Perilaku'],
        ['section' => 'personality', 'label' => 'Kedisiplinan'],
        ['section' => 'personality', 'label' => 'Kerapian/Kerajinan'],
        ['section' => 'personality', 'label' => 'Kesehatan'],
        ['section' => 'habituation', 'label' => "Do'a Harian, sholat, dan surat-surat pendek"],
        ['section' => 'habituation', 'label' => "Hafalan Asma'ul Husna"],
        ['section' => 'habituation', 'label' => "Sholat Sunnah Dhuha Berjama'ah"],
        ['section' => 'habituation', 'label' => "Sholat Fardhu Dhuhur Berjama'ah"],
        ['section' => 'habituation', 'label' => 'Salim kepada Bpk/Ibu guru (datang & pulang)'],
        ['section' => 'habituation', 'label' => 'Hafal Tahlil dan Yasin'],
    ];
}

function ensure_rapor_pengembangan_sheet(PDO $pdo, int $studentId, int $semester, string $schoolYear): int
{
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
            $stmtMarkSeeded = $pdo->prepare(
                'UPDATE student_development_sheets SET defaults_initialized = 1 WHERE id = :id'
            );
            $stmtMarkSeeded->execute(['id' => $sheet['id']]);
        }
        $pdo->commit();

        return (int)$sheet['id'];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function load_rapor_pengembangan(PDO $pdo, int $studentId, int $semester, string $schoolYear): array
{
    $stmtSheet = $pdo->prepare(
        'SELECT id FROM student_development_sheets
         WHERE student_id = :sid AND semester = :sem AND school_year = :sy LIMIT 1'
    );
    $stmtSheet->execute(['sid' => $studentId, 'sem' => $semester, 'sy' => $schoolYear]);
    $sheetId = $stmtSheet->fetchColumn();

    if (!$sheetId) {
        return ['initialized' => false, 'items' => []];
    }

    $stmtItems = $pdo->prepare(
        'SELECT section, label, predikat, absence_count, description, position
         FROM student_development_items WHERE sheet_id = :sheet_id
         ORDER BY section ASC, position ASC, id ASC'
    );
    $stmtItems->execute(['sheet_id' => $sheetId]);

    return ['initialized' => true, 'items' => $stmtItems->fetchAll()];
}

function rapor_pengembangan_sections(array $data): array
{
    $sections = [
        'development' => [],
        'absence' => [],
        'personality' => [],
        'habituation' => [],
    ];

    $items = $data['items'] ?? [];
    if (empty($data['initialized'])) {
        $items = rapor_pengembangan_default_items();
    }

    foreach ($items as $item) {
        $section = (string)($item['section'] ?? '');
        if (!array_key_exists($section, $sections)) {
            continue;
        }
        $sections[$section][] = [
            'label' => (string)($item['label'] ?? ''),
            'predikat' => (string)($item['predikat'] ?? ''),
            'absence_count' => $item['absence_count'] ?? null,
            'description' => (string)($item['description'] ?? ''),
        ];
    }

    return $sections;
}
