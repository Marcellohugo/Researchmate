<?php

declare(strict_types=1);

namespace App\Services\AI;

/** Menetapkan kontrak identitas, izin alat, dan eksekusi yang harus dipenuhi setiap agen riset. */
interface AgentInterface
{
    /** Mengembalikan identitas agen yang dipakai untuk prompt dan catatan langkah. */
    public function name(): string;

    /**
     * Mengembalikan nama alat yang diizinkan bagi agen ini.
     *
     * @return list<string>
     */
    public function permissions(): array;

    /** Menjalankan tahap berdasarkan konteks proyek dan mengembalikan hasil terstruktur. */
    public function execute(AgentContext $context): AgentResult;
}
