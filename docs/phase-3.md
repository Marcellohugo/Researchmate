# Fase 3 — Integrasi Qwen lokal

Dokumentasi runtime diperbarui pada 27 Oktober 2026. Integrasi gateway terdahulu diganti oleh Ollama lokal. Panduan operasional ada di [Qwen lokal](ollama.md).

## Kontrak layanan

[OllamaService](../app/Services/AI/OllamaService.php) memakai Laravel HTTP Client untuk chat, JSON terstruktur, tool calling, embedding, daftar model, dan pemeriksaan koneksi. Model awal ialah `qwen3.5:2b` dan `qwen3-embedding:0.6b`. URL service internal Docker dikonfigurasi melalui `OLLAMA_URL`; aplikasi tidak memakai token AI eksternal atau fallback remote.

JSON divalidasi dengan [JsonSchemaValidator](../app/Services/AI/JsonSchemaValidator.php), termasuk batas perbaikan. Tool call diperiksa sebelum eksekusi. Embedding harus memiliki jumlah/indeks yang sesuai, nilai finite, norma bukan nol, serta dimensi konsisten. Error tidak diteruskan mentah sebagai respons pengguna.

## Konfigurasi dan pemeriksaan

`OLLAMA_CHAT_MODEL`, `OLLAMA_EMBED_MODEL`, dan `OLLAMA_TIMEOUT` menentukan model serta batas tunggu. Setelah perubahan, bersihkan cache dan restart worker. `ai:check` memeriksa koneksi, model, embedding nyata, dan penyimpanan vektor. Pergantian model embedding memerlukan indeks ulang dokumen; PDF asli tetap dipertahankan.

```powershell
docker compose exec --user www-data app php artisan ai:check
docker compose --profile test run --rm tests php vendor/bin/phpunit tests/Feature/OllamaServiceTest.php
docker compose --profile test run --rm -e RUN_OLLAMA_TESTS=1 tests php vendor/bin/phpunit --group ollama
```

Test standar memakai HTTP mock. Grup `ollama` membutuhkan server/model lokal dan memproses inferensi nyata. Tidak ada angka hasil pengujian baru yang disimpulkan dari perubahan dokumentasi ini. Lihat [cakupan dan bukti pengujian](testing.md).
