<?php

declare(strict_types=1);

namespace App\Services\AI;

/** Membungkus keluaran terstruktur agen sebagai nilai hasil yang propertinya tidak dapat diganti. */
final readonly class AgentResult
{
    /**
     * Menyimpan payload keluaran agen untuk dipakai orkestrator pada tahap berikutnya.
     *
     * @param  array<string, mixed>  $output
     */
    public function __construct(public array $output) {}
}
