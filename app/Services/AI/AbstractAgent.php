<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Support\Facades\Validator;

/** Menyediakan alur bersama pemuatan prompt, keluaran JSON terstruktur, validasi, dan skema bukti bagi agen. */
abstract class AbstractAgent implements AgentInterface
{
    /** Menyuntikkan gateway AI dan registry alat untuk seluruh agen turunan. */
    public function __construct(protected OllamaService $ai, protected ToolRegistry $tools) {}

    /**
     * Mewajibkan agen turunan menentukan struktur JSON keluaran yang dapat diterima.
     *
     * @return array<string, mixed>
     */
    abstract protected function schema(): array;

    /**
     * Menyediakan aturan Laravel tambahan; agen turunan dapat memperketat validasi keluaran.
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [];
    }

    /** Menjalankan pembangkitan standar dengan input yang dibawa konteks alur. */
    public function execute(AgentContext $context): AgentResult
    {
        return $this->generate($context, $context->input);
    }

    /**
     * Meminta keluaran sesuai skema lalu menjalankan aturan validasi tambahan sebelum membungkus hasilnya.
     *
     * @param  array<string, mixed>  $input
     */
    protected function generate(AgentContext $context, array $input): AgentResult
    {
        // Keluaran gateway harus lolos skema JSON dan aturan Laravel sebelum diterima sebagai hasil agen.
        $output = $this->ai->structuredChat($this->messages($context, $input), $this->schema());
        Validator::make($output, $this->rules())->validate();

        return new AgentResult($output);
    }

    /** @param array<string, mixed> $input
     * @return list<array<string, mixed>>
     */
    // Muat prompt system dan serialisasikan konteks proyek serta data tahap sebagai pesan user.
    protected function messages(AgentContext $context, array $input): array
    {
        // Nama agen memilih berkas prompt; kegagalan baca harus terlihat agar agen tidak berjalan tanpa instruksi.
        $prompt = file_get_contents(resource_path('prompts/agents/'.$this->name().'.md'));
        if ($prompt === false) {
            throw new \RuntimeException('Prompt agen tidak tersedia.');
        }

        return [
            ['role' => 'system', 'content' => $prompt],
            ['role' => 'user', 'content' => json_encode([
                // Kirim pengaturan riset yang diperlukan dan input tahap sebagai data JSON, bukan seluruh model beserta relasinya.
                'project' => $context->project->only(['title', 'research_question', 'objectives', 'keywords', 'year_from', 'year_to', 'research_mode', 'language', 'target_papers', 'settings']),
                'data' => $input,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
        ];
    }

    /** @param array<string, mixed> $properties
     * @return array<string, mixed>
     */
    // Bentuk objek skema tertutup: semua properti wajib ada dan properti tambahan tidak diperbolehkan.
    protected function objectSchema(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    /**
     * Mendefinisikan skema daftar string yang dipakai ulang untuk bidang naratif.
     *
     * @return array<string, mixed>
     */
    protected function textList(): array
    {
        return ['type' => 'array', 'items' => ['type' => 'string']];
    }

    /**
     * Mendefinisikan maksimal 30 referensi artikel, potongan opsional, dan kutipan dengan batas panjang.
     *
     * @return array<string, mixed>
     */
    protected function evidenceSchema(): array
    {
        return ['type' => 'array', 'maxItems' => 30, 'items' => $this->objectSchema([
            'paper_id' => ['type' => 'integer', 'minimum' => 1],
            'chunk_id' => ['type' => ['integer', 'null'], 'minimum' => 1],
            'quote' => ['type' => 'string', 'maxLength' => 5000],
        ])];
    }

    /** Secara bawaan tidak memberikan izin alat sampai agen turunan menyatakannya. */
    public function permissions(): array
    {
        return [];
    }
}
