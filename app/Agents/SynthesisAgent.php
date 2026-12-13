<?php

declare(strict_types=1);

namespace App\Agents;

use App\Services\AI\AbstractAgent;

/** Menggabungkan hasil analisis menjadi sintesis, kelompok temuan, dan klaim dengan referensi sumber. */
class SynthesisAgent extends AbstractAgent
{
    /** Menentukan nama prompt dan identitas agen sintesis. */
    public function name(): string
    {
        return 'synthesis';
    }

    /** Mengizinkan pembacaan matriks literatur dan pemeriksaan bukti klaim. */
    public function permissions(): array
    {
        return ['get_literature_matrix', 'verify_claim_evidence'];
    }

    /** Mendefinisikan topik, metode, kesesuaian temuan, narasi sintesis, dan daftar klaim berbukti. */
    protected function schema(): array
    {
        return $this->objectSchema([
            'common_topics' => $this->textList(), 'methodology_groups' => $this->textList(),
            'consistent_findings' => $this->textList(), 'inconsistent_findings' => $this->textList(),
            'synthesis' => ['type' => 'string'],
            'claims' => ['type' => 'array', 'items' => $this->objectSchema(['claim_text' => ['type' => 'string'], 'evidence_references' => $this->evidenceSchema()])],
        ]);
    }
}
