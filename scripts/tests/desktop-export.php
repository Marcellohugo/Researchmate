<?php

declare(strict_types=1);

// Jalankan dengan PHP bawaan paket agar ekstensi PHP mesin build tidak menutupi masalah.
use App\Services\Reports\ReportDocumentRenderer;

require $argv[1].'/vendor/autoload.php';

$report = [
    'title' => 'Analisis & <sintesis>',
    'subtitle' => 'Riset pendidikan',
    'sections' => [[
        'heading' => 'Temuan',
        'paragraphs' => ['Mahasiswa membaca sumber yang sama.'],
        'table' => ['headers' => ['Kelas', 'Jumlah'], 'rows' => [['A & B', '40']]],
    ]],
];
$renderer = new ReportDocumentRenderer;
$docx = $renderer->render($report, 'docx');
$path = tempnam(sys_get_temp_dir(), 'rm-export-');
if ($path === false) {
    throw new RuntimeException('Gagal menyiapkan pengujian ekspor.');
}
try {
    file_put_contents($path, $docx);
    $zip = new ZipArchive;
    if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('Arsip Word tidak valid.');
    }
    try {
        $document = new DOMDocument;
        if (! $document->loadXML((string) $zip->getFromName('word/document.xml'), LIBXML_NONET)
            || ! str_contains($document->textContent, $report['title'])
            || ! str_contains($document->textContent, 'A & B')
            || $document->getElementsByTagName('tbl')->length !== 1) {
            throw new RuntimeException('Judul, karakter khusus, atau tabel Word tidak sesuai.');
        }
    } finally {
        $zip->close();
    }
} finally {
    unlink($path);
}
$pdf = $renderer->render($report, 'pdf');
if (! str_starts_with($pdf, '%PDF-') || ! str_ends_with(rtrim($pdf), '%%EOF')) {
    throw new RuntimeException('Dokumen PDF tidak valid.');
}
echo "Ekspor Word dan PDF dengan runtime desktop berhasil.\n";
