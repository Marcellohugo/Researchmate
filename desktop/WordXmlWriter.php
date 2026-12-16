<?php

declare(strict_types=1);

/**
 * Bagian API XMLWriter yang dipakai PHPWord untuk laporan teks dan tabel.
 * Hanya dimuat melalui classmap desktop jika PHP tidak menyediakan XMLWriter.
 * Semua isi laporan ditulis sebagai node teks dengan escaping XML oleh DOM.
 */
class XMLWriter
{
    private DOMDocument $document;

    private DOMNode $current;

    public function openMemory(): bool
    {
        $this->document = new DOMDocument('1.0', 'UTF-8');
        $this->current = $this->document;

        return true;
    }

    public function setIndent(bool $enable): bool
    {
        $this->document->formatOutput = $enable;

        return true;
    }

    public function setIndentString(string $indentation): bool
    {
        // DOM memakai dua spasi, sama dengan indentasi standar PHPWord.
        return $indentation === '' || $indentation === '  ';
    }

    public function startDocument(string $version = '1.0', ?string $encoding = null, ?string $standalone = null): bool
    {
        $this->document->xmlVersion = $version;
        $this->document->encoding = $encoding ?? 'UTF-8';
        if ($standalone !== null) {
            $this->document->xmlStandalone = $standalone === 'yes';
        }

        return true;
    }

    public function startElement(string $name): bool
    {
        $this->current = $this->current->appendChild($this->document->createElement($name));

        return true;
    }

    public function endElement(): bool
    {
        $this->current = $this->current->parentNode ?? throw new LogicException('Elemen XML sudah tertutup.');

        return true;
    }

    public function writeAttribute(string $name, mixed $value)
    {
        if (! $this->current instanceof DOMElement) {
            throw new LogicException('Atribut XML membutuhkan elemen aktif.');
        }
        $this->current->setAttribute($name, (string) $value);

        return true;
    }

    public function text(string $content): bool
    {
        $this->current->appendChild($this->document->createTextNode($content));

        return true;
    }

    public function writeElement(string $name, ?string $content = null): bool
    {
        $this->startElement($name);
        if ($content !== null) {
            $this->text($content);
        }

        return $this->endElement();
    }

    public function outputMemory(bool $flush = true): string
    {
        $xml = $this->document->saveXML();
        if ($flush) {
            $this->openMemory();
        }

        return $xml;
    }
}
