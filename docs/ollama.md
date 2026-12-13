# Qwen lokal di Docker

Chat dan keenam agen memakai `qwen3.5:2b`. Pengindeksan serta pencarian memakai `qwen3-embedding:0.6b`. Ollama berjalan sebagai container privat dalam jaringan Compose, bersama aplikasi, worker, PostgreSQL, dan Qdrant. Instalasi Ollama pada Windows tidak diperlukan, dan inferensi tidak memakai token atau fallback AI eksternal.

## Menyiapkan layanan dan model

Docker harus dapat mengakses GPU NVIDIA. Jalankan seluruh proyek melalui:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/start-local.ps1
```

Bila hanya menyiapkan AI:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/start-ollama.ps1
```

Kedua skrip memilih `.env.docker` bila tersedia, selain itu `.env`; gunakan `-EnvFile` untuk memilih konfigurasi lain. Service `ollama-models` memeriksa nama/tag model lalu mengunduh yang belum tersedia. Internet diperlukan untuk unduhan awal; file model disimpan pada volume `ollama_data` sehingga tidak diunduh lagi pada startup berikutnya. Aplikasi/worker menunggu bootstrap model berhasil.

Compose mematok Ollama 0.40.1 dengan konteks 16.384 token, satu permintaan bersamaan, satu model aktif, dan `OLLAMA_NO_CLOUD=1`. `OLLAMA_GO_TEMPLATE=false` memakai template GGUF/Jinja agar kontrol thinking dan tool call Qwen3.5 bekerja. Model chat dan embedding dimuat bergantian untuk membatasi memori; pergantian dapat menambah waktu tunggu.

## Konfigurasi aplikasi

```dotenv
OLLAMA_URL=http://ollama:11434
OLLAMA_CHAT_MODEL=qwen3.5:2b
OLLAMA_EMBED_MODEL=qwen3-embedding:0.6b
OLLAMA_TIMEOUT=600
```

Alamat `ollama:11434` hanya tersedia di jaringan internal Docker. Port inferensi tidak dipublikasikan ke host. API memakai jalur kompatibel OpenAI `/v1/chat/completions`, `/v1/embeddings`, dan `/v1/models`; redirect dinonaktifkan. Mode thinking dimatikan agar token keluaran digunakan untuk jawaban atau JSON hasil.

Setelah konfigurasi berubah, jalankan kembali startup atau buat ulang aplikasi/worker. Pemeriksaan langsung:

```powershell
docker compose exec --user www-data app php artisan ai:check
docker compose ps
docker compose logs --tail=100 ollama ollama-models
```

Tambahkan `--env-file .env.docker` pada perintah Compose bila konfigurasi menggunakan berkas tersebut.

## Dokumen dan pergantian model

Mode dokumen lokal hanya memakai PDF proyek dan tidak mengakses OpenAlex/Crossref. Setelah model terunduh, inferensi dapat berjalan tanpa internet. Penelusuran artikel online tetap membutuhkan layanan akademik. PDF/laporan disimpan privat pada storage Docker; prompt dan cuplikan sumber diproses container Ollama di komputer yang sama.

Embedding divalidasi berdasarkan jumlah, indeks, nilai finite/nonzero, dan konsistensi dimensi. Koleksi Qdrant dipisahkan menurut model/dimensi. Setelah berganti model embedding, indeks ulang proyek:

```powershell
docker compose exec --user www-data app php artisan ai:reindex ID_PROYEK --force
```

Tunggu worker dan status dokumen siap sebelum analisis. PDF asli dipertahankan. Bukti yang merujuk chunk hasil penggantian ditandai perlu ditinjau; hasil historis tidak diklaim sebagai keluaran model baru. Volume data/model tidak boleh dihapus ketika memperbarui container.

## Bila gagal

- **Container belum siap:** periksa `docker compose ps` dan log service terkait.
- **Model belum tersedia:** jalankan `scripts/start-ollama.ps1`, lalu periksa log `ollama-models` dan koneksi unduhan.
- **GPU tidak tersedia:** periksa dukungan GPU Docker Desktop/WSL2 atau NVIDIA Container Toolkit pada Linux.
- **Lambat atau memori penuh:** tutup aplikasi berat; satu model/permintaan membatasi memori dan model chat 2B dipilih untuk VRAM terbatas.
- **JSON atau embedding tidak valid:** tahap menyimpan kegagalan; validasi tetap berlaku tanpa hasil buatan.
- **Retrieval kosong sesudah ganti model:** periksa indeks ulang, Qdrant, dan status dokumen.

Pengujian nyata opsional tersedia melalui `RUN_OLLAMA_TESTS=1` dan grup `ollama`; lihat [testing](testing.md). Hasil pengujian perangkat lunak tidak membuktikan ketepatan kesimpulan ilmiah. Referensi API: [dokumentasi Ollama](https://docs.ollama.com/api/openai-compatibility).
