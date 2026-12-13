<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\TestCase;

/** Memeriksa ExampleTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class ExampleTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Assertion dasar PHPUnit bahwa nilai true bernilai benar.
    public function test_that_true_is_true(): void
    {
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertTrue(true);
    }
}
