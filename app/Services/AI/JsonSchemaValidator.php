<?php

declare(strict_types=1);

namespace App\Services\AI;

use RuntimeException;
use stdClass;

/** Memvalidasi subset skema JSON yang digunakan keluaran AI secara rekursif sambil melaporkan jalur kesalahan. */
class JsonSchemaValidator
{
    /**
     * Memeriksa kombinasi skema, tipe, enum, properti wajib, isi daftar, panjang teks, dan rentang angka.
     *
     * @param  array<string, mixed>  $schema
     */
    public function validate(mixed $value, array $schema, string $path = '$'): void
    {
        // anyOf memerlukan setidaknya satu skema cocok; oneOf memerlukan tepat satu, dengan validasi kandidat secara rekursif.
        foreach (['anyOf', 'oneOf'] as $combination) {
            if (isset($schema[$combination])) {
                $matches = 0;
                foreach ($schema[$combination] as $candidate) {
                    try {
                        $this->validate($value, $candidate, $path);
                        $matches++;
                    } catch (RuntimeException) {
                    }
                }
                if ($matches === 0 || ($combination === 'oneOf' && $matches !== 1)) {
                    throw new RuntimeException("Struktur JSON tidak cocok pada {$path}.");
                }

                return;
            }
        }

        // Petakan tipe JSON ke tipe PHP tanpa coercion agar integer, string, objek, daftar, dan null tetap berbeda.
        $types = (array) ($schema['type'] ?? []);
        $valid = $types === [];
        foreach ($types as $type) {
            $valid = $valid || match ($type) {
                'object' => $value instanceof stdClass,
                'array' => is_array($value) && array_is_list($value),
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => throw new RuntimeException("Tipe skema JSON tidak didukung: {$type}."),
            };
        }
        if (! $valid || (isset($schema['enum']) && ! in_array($value, $schema['enum'], true))) {
            throw new RuntimeException("Nilai JSON tidak valid pada {$path}.");
        }
        // Objek diperiksa untuk field wajib dan properti tambahan, lalu setiap nilai divalidasi memakai jalur error lengkap.
        if ($value instanceof stdClass) {
            $properties = $schema['properties'] ?? [];
            foreach ($schema['required'] ?? [] as $field) {
                if (! property_exists($value, $field)) {
                    throw new RuntimeException("Kolom JSON wajib tidak ditemukan: {$path}.{$field}.");
                }
            }
            foreach (get_object_vars($value) as $field => $item) {
                if (isset($properties[$field])) {
                    $this->validate($item, $properties[$field], "{$path}.{$field}");
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    throw new RuntimeException("Kolom JSON tidak dikenal: {$path}.{$field}.");
                }
            }
        }
        // Daftar diperiksa batas jumlah elemen dan skema setiap item sebelum batas string/numerik diterapkan.
        if (is_array($value)) {
            if (count($value) < ($schema['minItems'] ?? 0) || count($value) > ($schema['maxItems'] ?? PHP_INT_MAX)) {
                throw new RuntimeException("Jumlah elemen JSON tidak valid pada {$path}.");
            }
            if (isset($schema['items'])) {
                foreach ($value as $index => $item) {
                    $this->validate($item, $schema['items'], "{$path}[{$index}]");
                }
            }
        }
        if (is_string($value) && (mb_strlen($value) < ($schema['minLength'] ?? 0) || mb_strlen($value) > ($schema['maxLength'] ?? PHP_INT_MAX))) {
            throw new RuntimeException("Panjang teks JSON tidak valid pada {$path}.");
        }
        if ((is_int($value) || is_float($value)) && ($value < ($schema['minimum'] ?? -INF) || $value > ($schema['maximum'] ?? INF))) {
            throw new RuntimeException("Angka JSON di luar batas pada {$path}.");
        }
    }
}
