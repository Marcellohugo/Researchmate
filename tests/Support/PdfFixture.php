<?php

namespace Tests\Support;

/** Membuat PDF kecil yang sah untuk parser tanpa menyimpan berkas biner tambahan. */
class PdfFixture
{
    // Bentuk byte PDF minimal dengan objek, xref, serta trailer agar diuji melalui parser PDF sebenarnya.
    public static function make(string $text = 'Teks bukti riset untuk pengujian.'): string
    {
        // Escape backslash dan tanda kurung agar teks fixture tetap menjadi operand literal PDF.
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        // Catat offset byte setiap objek untuk tabel xref yang akan dibaca parser PDF sebenarnya.
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }
        // Tabel xref dan trailer menunjuk lokasi objek serta katalog utama sehingga PDF bukan sekadar header palsu.
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
