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
