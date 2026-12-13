<?php

declare(strict_types=1);

namespace App\Agents;

use App\Models\AgentStep;
use App\Models\Paper;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\AI\AbstractAgent;
use App\Services\AI\AgentContext;
use App\Services\AI\AgentResult;

/** Menelusuri artikel melalui alat yang sesuai mode daring/luring dan membatasi keluaran pada artikel proyek. */
class DiscoveryAgent extends AbstractAgent
{
    /** Menentukan nama prompt dan identitas agen penelusuran. */
    public function name(): string
    {
        return 'discovery';
    }

    /** Menyatakan alat pencarian akademik, dokumen proyek, dan normalisasi DOI yang boleh dipanggil. */
    public function permissions(): array
    {
        return ['search_openalex', 'search_project_documents', 'normalize_doi'];
    }

    /** Mewajibkan daftar ID artikel nyata, catatan pemeringkatan, dan metadata yang belum tersedia. */
    protected function schema(): array
    {
        return $this->objectSchema([
            'discovered_paper_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'ranking_notes' => ['type' => 'string'], 'missing_metadata' => $this->textList(),
        ]);
    }

    /** Menjalankan percakapan alat terbatas, memfilter koleksi berdasarkan tahun, lalu memvalidasi ID hasil model. */
    public function execute(AgentContext $context): AgentResult
    {
        $messages = $this->messages($context, $context->input);
        // Mode offline tidak diberi definisi alat API akademik walaupun agen mendukungnya pada mode online.
        $permissions = $context->project->research_mode === 'offline' ? ['search_project_documents', 'normalize_doi'] : $this->permissions();
        $lookup = $context->project->research_mode === 'offline' ? 'search_project_documents' : 'search_openalex';
        // Hasil pencarian tersimpan tetap sah saat permintaan JSON berikutnya perlu dicoba ulang.
        $searched = AgentStep::query()->where('run_id', $context->run->id)->where('agent_name', $this->name())
            ->where('step_name', 'like', 'tool:'.$lookup.':%')->where('status', 'completed')->exists();
        // Batasi putaran percakapan alat dan jumlah panggilan tiap putaran agar model tidak berjalan tanpa batas.
        for ($turn = 0; ! $searched && $turn < 4; $turn++) {
            $message = $this->ai->chat($messages, ['tools' => $this->tools->definitions($permissions)]);
            $calls = array_slice($message['tool_calls'] ?? [], 0, 4);
            if ($calls !== []) {
                $message['tool_calls'] = $calls;
            }
            $messages[] = $message + ['role' => 'assistant'];
            if ($calls === []) {
                break;
            }
            foreach ($calls as $call) {
                $name = $call['function']['name'] ?? '';
                $arguments = $call['function']['arguments'] ?? [];
                if (! is_string($name) || ! is_array($arguments) || ! in_array($name, $permissions, true)) {
                    throw new \RuntimeException('Permintaan alat agen penelusuran tidak valid.');
                }
                $result = $this->tools->execute($this, $name, $arguments, $context);
                // Kembalikan hasil alat dengan tool_call_id yang sama agar kontrak percakapan gateway tetap berpasangan.
                $toolMessage = ['role' => 'tool', 'tool_name' => $name, 'content' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
                if (isset($call['id'])) {
                    $toolMessage['tool_call_id'] = $call['id'];
                }
                $messages[] = $toolMessage;
                $searched = $searched || $name === $lookup;
            }
            if ($searched) {
                break;
            }
        }
        // Penelusuran wajib benar-benar terjadi melalui alat sebelum model menyatakan daftar hasil.
        if (! $searched) {
            throw new \RuntimeException('Model tidak meminta alat penelusuran. Gunakan model yang mendukung tool calling, lalu lanjutkan alur.');
        }
        $metadata = app(ProjectPaperMetadata::class);
        $papers = $context->project->papers()->limit((int) config('ai.max_papers', 20))->get()
            ->map(fn (Paper $paper): Paper => $metadata->apply($paper, $context->project))
            ->filter(fn (Paper $paper): bool => $paper->publication_year === null
                || (($context->project->year_from === null || $paper->publication_year >= $context->project->year_from)
                    && ($context->project->year_to === null || $paper->publication_year <= $context->project->year_to)))->values();
        $messages[] = ['role' => 'user', 'content' => 'Tulis hasil JSON. Pilih hanya ID dari artikel yang benar-benar tersedia berikut: '.$papers->map(fn ($paper) => $paper->only(['id', 'title', 'abstract', 'publication_year', 'doi']))->toJson()];
        $output = $this->ai->structuredChat($messages, $this->schema());
        // Cocokkan setiap ID keluaran dengan artikel nyata yang sudah difilter tahun dan kapasitas proyek.
        $ids = array_map('intval', $output['discovered_paper_ids']);
        if (array_diff($ids, $papers->modelKeys()) !== []) {
            throw new \RuntimeException('Agen mengembalikan artikel yang tidak ditemukan dalam proyek.');
        }

        return new AgentResult($output);
    }
}
