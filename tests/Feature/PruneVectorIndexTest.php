<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PruneVectorIndex;
use App\Services\Documents\QdrantService;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/** Memeriksa PruneVectorIndexTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class PruneVectorIndexTest extends TestCase
{
    // Skenario: Pembersihan menarget dokumen atau proyek yang telah dihapus sesuai argumen job.
    public function test_cleanup_targets_the_deleted_document_or_project(): void
    {
        $qdrant = Mockery::mock(QdrantService::class);
        $qdrant->shouldReceive('deleteDocument')->once()->with(12);
        $qdrant->shouldReceive('deleteProject')->once()->with(5);

        (new PruneVectorIndex(5, 12))->handle($qdrant);
        (new PruneVectorIndex(5))->handle($qdrant);
    }

    // Skenario: Exception pembersihan diteruskan agar mekanisme retry antrean bekerja.
    public function test_cleanup_failure_reaches_queue_retry(): void
    {
        $qdrant = Mockery::mock(QdrantService::class);
        $qdrant->shouldReceive('deleteProject')->once()->with(5)->andThrow(new RuntimeException('Qdrant unavailable'));

        // Kegagalan berikut diharapkan; test lulus bila exception yang ditentukan muncul.
        $this->expectException(RuntimeException::class);
        (new PruneVectorIndex(5))->handle($qdrant);
    }
}
