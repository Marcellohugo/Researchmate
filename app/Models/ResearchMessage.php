<?php

namespace App\Models;

/** Nama lama tetap berlaku bagi job antrean, pemanggil, dan pesan yang sudah tersimpan. */
class ResearchMessage extends ChatMessage
{
    public function getMorphClass(): string
    {
        return (new ChatMessage)->getMorphClass();
    }
}
