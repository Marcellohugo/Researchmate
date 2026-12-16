# ResearchMate

ResearchMate membantu peneliti mengolah PDF menjadi draf tinjauan pustaka yang dapat ditelusuri hingga ke kutipan sumber. Enam agen menangani alur riset dan satu agen tambahan, `LiteratureReviewAgent`, menyusun draf dari analisis teks lengkap. Percakapan mengambil cuplikan yang relevan dari PDF sebelum menyusun jawaban.

**Pemrosesan AI.** Web dan Windows 1.0.2 menggunakan `qwen3:14b` melalui Senopati. Pertanyaan bebas, analisis artikel, dan tugas agen mengirim prompt serta cuplikan sumber yang diperlukan ke gateway melalui internet. Gunakan hanya materi yang diizinkan untuk diproses layanan ini. Mode **dokumen lokal** membatasi penelusuran pada PDF proyek dan menonaktifkan OpenAlex/Crossref. Permintaan model tetap dikirim ke Senopati.

**Penyimpanan dan pencarian.** Aplikasi web menyimpan data proyek di PostgreSQL dan berkas PDF serta laporan di penyimpanan privat. Ollama lokal membuat embedding dengan `qwen3-embedding:0.6b` untuk pencarian semantik di Qdrant. Windows memakai SQLite dan indeks teks lokal. Di kedua aplikasi, lima perintah **Alat lokal** dapat digunakan tanpa internet.

## Final Project PBKK · Kelompok 11

[Laporan dan diagram](docs/fp/README.md) · [Kontrak lima tool](docs/fp/kontrak-tool.md) · [Panduan demo W16](docs/fp/demo.md) · [Evaluasi respons AI](docs/evaluation/README.md)

### Demo bagian 6

[Proposal PDF](docs/pertemuan-14/materi/Proposal-Arsitektur-ResearchMate-P14.pdf) · [PowerPoint dengan catatan penyaji](docs/pertemuan-14/materi/Pitch-P14-ResearchMate.pptx) · [Slide PDF](docs/pertemuan-14/materi/Pitch-P14-ResearchMate.pdf) · [PDF contoh untuk latihan](docs/pertemuan-14/materi/Generative%20AI%20dan%20evaluasi%20jawaban.pdf)

Buka proyek, pilih **Percakapan**, lalu centang **Alat lokal**. Ketik `Hitung jumlah artikel` atau `Cari kata critical thinking dalam PDF`. Dari jawaban, buka **Aktivitas alat** untuk melihat fungsi dan durasinya. Ikon perluas di kepala percakapan membuka tampilan dua panel dengan lima contoh perintah. [Panduan presentasi lima menit](docs/pertemuan-14/README.md) memuat contoh lain, pengujian dan perintah Artisan.

Untuk demo mandiri di Windows x64, ikuti [panduan NativePHP](desktop/README.md). Aplikasi desktop berjalan tanpa Docker dan Ollama. Installer tidak memuat kunci Senopati. Siapkan kunci terpisah pada setiap profil Windows yang akan memakai AI.

### Pembagian tugas dan bukti kontribusi

**Marco Marcello Hugo** ([@Marcellohugo](https://github.com/Marcellohugo)) adalah satu-satunya anggota Kelompok 11. Ia menangani seluruh bagian proyek berikut. Kolom terakhir menautkan perubahan di GitHub dan berkas yang dapat diperiksa pada versi saat ini.

| Bidang | Tanggung jawab Marco | Bukti kontribusi |
| --- | --- | --- |
| Aplikasi web dan data | Mengembangkan alur proyek, halaman koleksi dan skema data riset di atas starter Laravel Livewire. | [0eb8047](https://github.com/Marcellohugo/Researchmate/commit/0eb8047b2bc38850062739afeccd3899adeff4f7) · [Antarmuka proyek](resources/views/projects) · [Migrasi](database/migrations) |
| Agen dan tool | Menyusun alur agen, membatasi pemanggilan tool dan menjaga riwayat setiap eksekusi. | [51af052](https://github.com/Marcellohugo/Researchmate/commit/51af0525eb02febae60dfbdcfd035819f76dc9c4) · [Orkestrator](app/Services/AI/AgentOrchestrator.php) · [ToolRegistry](app/Services/AI/ToolRegistry.php) |
| Percakapan dan bukti | Memeriksa kepemilikan sumber dan perubahan cuplikan PDF sebelum menyimpan jawaban. | [3344bf8](https://github.com/Marcellohugo/Researchmate/commit/3344bf80af95d8a04212fca99d08ebd581062317) · [Pemrosesan pertanyaan](app/Jobs/AnswerResearchQuestion.php) |
| Analisis dan laporan | Mengolah teks artikel, menyusun analisis dan mengekspor hasil ke Word dan PDF. | [5da77e6](https://github.com/Marcellohugo/Researchmate/commit/5da77e6192135761752f8a6a55d62943dd349792) · [Agen analisis](app/Agents/AnalysisAgent.php) · [Ekspor](app/Services/Reports/ReportDocumentRenderer.php) |
| Pencarian dan infrastruktur | Mengintegrasikan pencarian vektor Qdrant dan menjalankan layanan lokal dengan Docker Compose. | [4e33492](https://github.com/Marcellohugo/Researchmate/commit/4e334924abc14fa403fd3766ca057b2d09b9d69f) · [Pencarian](app/Services/Documents/RetrievalService.php) · [Compose](compose.yaml) |
| Pengujian dan demo | Menyiapkan skenario pengujian, pengukuran respons AI, dokumentasi teknis, serta demonstrasi. | [Tes fitur](tests/Feature) · [Evaluasi](app/Services/AI/ResponseEvaluation.php) · [Materi FP](docs/fp/README.md) |

Riwayat pengembangan ResearchMate dimulai dari komit `0eb8047`. Komit terdahulu berasal dari starter Laravel Livewire. Status penilaian manusia atas hasil AI dicatat terpisah dalam [protokol evaluasi](docs/evaluation/README.md).

### Rencana kerja PBKK minggu 14–16

Marco mengerjakan proyek ini sendiri pada branch `main`. Tabel kontribusi di atas menghubungkan setiap bidang dengan kode dan riwayat Git. [Panduan Pertemuan 14](docs/pertemuan-14/README.md) memuat kontrak tiga alat, cara menjalankan demo luring dan skenario uji.

| Minggu | Pekerjaan Marco | Hasil yang dapat diperiksa |
| --- | --- | --- |
| 14 | Memetakan keputusan model, validasi argumen, pemanggilan alat dan penyimpanan log. | [Diagram agen](docs/fp/alur-agen.svg), [ERD](docs/fp/erd-chat-log.svg), [skema JSON](docs/pertemuan-14/schemas) dan proposal arsitektur. |
| 15 | Mendemokan lima alat di chat, menjalankan normalisasi DOI di terminal, menguji model lokal dan membuat paket Windows. | [Perintah Artisan](app/Console/Commands/DemoToolCommand.php), [chat Livewire](resources/views/livewire/research-chat.blade.php), [tes interaksi](tests/Feature/OfflineToolDemoTest.php) dan [build NativePHP](scripts/build-desktop.ps1). |
| 16 | Memeriksa kecocokan kutipan dengan PDF, mengukur waktu respons, menyusun laporan dan menyiapkan presentasi akhir. | [Protokol evaluasi](docs/evaluation/README.md), [laporan](docs/fp/README.md) dan [skenario demo](docs/fp/demo.md). |

## Fitur

- Autentikasi Laravel/Fortify, policy kepemilikan proyek, unggahan PDF privat dengan validasi/hash, parser halaman dan chunk.
- Embedding Qwen lokal, retrieval cosine Qdrant yang mempertimbangkan topik, pertanyaan, dan kata kunci dengan filter proyek/model/dimensi, serta chat dengan kutipan sumber asli. Discovery mengurutkan kandidat artikel berdasarkan relevansi terhadap proyek.
- Planner, Discovery, Analysis, Synthesis, ResearchGap, dan Verification; schema JSON, alat terbatas, workflow persisten, checkpoint pemilihan sumber dan persetujuan, retry/revisi terbatas, serta monitor Livewire.
- **Cari OpenAlex** di bagian atas menyediakan pratinjau. Artikel masuk ke koleksi saat ditambahkan dan PDF diunduh untuk diindeks. Aplikasi mencocokkan DOI, identitas OpenAlex, dan judul dalam proyek. Saat mengunggah PDF, aplikasi memeriksa isi berkas dan memakai nama berkas sebagai judul awal. Jika hanya judul yang cocok, periksa sumber sebelum mengonfirmasi bahwa kedua karya berbeda.
- Satu halaman proyek memuat koleksi literatur. **Detail penelitian** di samping judul membuka pop-up, dan **Ubah proyek** mengaktifkan formulir yang sama. **Informasi proyek** membuka pop-up status, jumlah sumber, dan waktu pembaruan. **Tambahkan PDF** membuka pop-up unggahan. Setiap judul artikel membuka sumber privat; artikel lama tanpa PDF tetap disimpan dan dapat mencoba **Ambil PDF lengkap**. Analisis, kutipan, kandidat celah per artikel, metadata khusus proyek, dan daftar pustaka APA/IEEE tetap tersedia.
- Di **Koleksi literatur**, centang satu atau beberapa artikel lalu jalankan analisis. Hanya PDF yang sudah diindeks yang diproses, satu per satu. Membatalkan antrean mempertahankan hasil yang sudah selesai. Jika satu artikel gagal, artikel berikutnya tetap diproses dan artikel yang gagal dapat dicoba lagi.
- **Bandingkan** muncul setelah dua artikel memiliki analisis teks lengkap. Pilih dua sumber dan filter menurut desain, sampel, metode, variabel, temuan, atau keterbatasan. Klik judul untuk membuka analisis beserta bukti. **Daftar pustaka** menyediakan unduhan teks APA/IEEE, BibTeX, dan RIS.
- **Tinjauan pustaka** menyusun draf dari analisis teks lengkap. Buka **Riwayat draf** untuk membaca versi terdahulu dan membandingkan cakupan, jawaban, sintesis, dan celah riset. Setiap versi mempertahankan kutipan dan penilaiannya.
- Pemeriksaan otomatis menandai indikasi klaim terlalu tegas, kesimpulan sebab akibat dari hubungan statistik, generalisasi di luar koleksi, serta persentase atau tahun yang tidak dijumpai di kutipan. Saat membuat draf, model mendapat satu kesempatan memperbaiki teks dengan rujukan yang sama. Catatan yang tersisa muncul pada draf dan unduhan. Pemeriksaan ini berbasis pola bahasa dan dapat melewatkan kesalahan atau menandai klaim yang benar.
- Buka **Penilaian klaim → Unduh evaluasi** untuk memperoleh PDF atau Word berisi durasi penyusunan, tingkat keberhasilan penyusunan tinjauan, dan jumlah kutipan yang dirujuk. Dua penilai mengisi secara bergantian pada akun pemilik proyek. Setelah keduanya selesai, laporan memuat proporsi klaim dengan dukungan penuh, klaim tanpa dukungan, tingkat kesepakatan, serta alasan dan catatan kualitatif yang mereka berikan. Kesepakatan juga menghitung kasus saat keduanya menolak klaim.

Analisis memproses teks terindeks secara bertahap dan menyimpan kemajuan. Setiap kelompok memuat paling banyak 12 potongan teks atau 14.400 karakter. Saat menganalisis PDF, seluruh teks terindeks artikel dapat terkirim ke Senopati dalam beberapa permintaan. Aplikasi menggabungkan maksimal tiga bagian ringkasan sekaligus. Batas `AI_MAX_DOCUMENT_CHUNKS` mencegah pengambilan sampel diam-diam.

PDF OpenAlex diambil dari penerbit/repository publik, tanpa melewati login atau paywall. Alamat privat, pengalihan tidak aman, berkas bukan PDF, dan berkas melebihi batas ditolak. Tautan penerbit bisa kedaluwarsa atau membatasi unduhan otomatis; status kegagalan tampil dan pengguna dapat mencoba lagi atau mengunggah PDF yang dapat diakses. PDF pindai tetap membutuhkan OCR di luar aplikasi.

Sintesis dan celah riset mandiri dibatasi 40.000 karakter masukan. Jika koleksi melebihi kapasitas tersebut, pilih lebih sedikit sumber atau analisis PDF per artikel dahulu. Aplikasi menolak masukan yang terlalu besar tanpa diam-diam memotong isi sumber.

## Menjalankan dengan Docker

Pasang Docker Engine/Desktop dengan Linux containers dan Docker Compose. GPU NVIDIA harus tersedia untuk container melalui Docker Desktop/WSL2 atau NVIDIA Container Toolkit pada Linux. PHP, Composer, Node, PostgreSQL, Qdrant, dan Ollama berjalan di Docker; instalasi Ollama/PHP pada host tidak diperlukan. Image aplikasi memakai PHP 8.3 Apache; aset Vite dibangun dalam tahap Node 22. PostgreSQL memakai versi mayor 16 dan Qdrant dipatok pada 1.15.5. Tidak ada extension pgvector yang perlu dipasang.

1. Salin contoh konfigurasi hanya jika `.env` belum ada.

```powershell
if (-not (Test-Path -LiteralPath '.env')) { Copy-Item -LiteralPath '.env.example' -Destination '.env' }
```

2. Isi berkas privat `.env` atau `.env.docker` sesuai profil yang dipakai. Jangan masukkan berkas ini ke Git.

```dotenv
APP_KEY=base64:isi_key_aplikasi
APP_URL=http://127.0.0.1:8000
APP_PORT=8000
DB_DATABASE=researchmate
DB_USERNAME=researchmate
DB_PASSWORD=isi_password_role_aplikasi
POSTGRES_PASSWORD=isi_password_admin_yang_berbeda
QDRANT_API_KEY=isi_kunci_qdrant
AI_CHAT_PROVIDER=senopati
SENOPATI_API_KEY=
OLLAMA_EMBED_MODEL=qwen3-embedding:0.6b
```

Isi `SENOPATI_API_KEY` dengan token saja, tanpa nama kelompok atau awalan `Bearer`. Laravel menambahkan header otorisasi saat memanggil `https://senopati.lab-alpro.com/llm-gateway/v1/chat/completions`. Gunakan kunci yang sama pada aplikasi web dan worker dengan menjalankan keduanya dari profil Compose yang sama. Jika profil memakai `.env.docker`, tetapkan `APP_ENV_FILE=.env.docker` di dalamnya dan ganti setiap `docker compose` di bawah dengan `docker compose --env-file .env.docker`.

Untuk web dengan model percakapan lokal, pilih `AI_CHAT_PROVIDER=ollama`, atur `OLLAMA_CHAT_MODEL=qwen3.5:2b` dan kosongkan `SENOPATI_API_KEY`. Perubahan penyedia percakapan saja tidak memerlukan pengindeksan ulang PDF.

Untuk instalasi baru, buat APP_KEY dengan perintah berikut, lalu salin hasilnya ke berkas konfigurasi privat. Pertahankan kunci instalasi yang sudah berisi data agar data terenkripsi tetap terbaca.

```powershell
docker run --rm php:8.3-cli php -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;'
```

3. Bangun image, jalankan migrasi dan siapkan indeks, lalu mulai aplikasi dan worker. Compose menyiapkan model lokal untuk embedding. Perintah `ai:check` memeriksa layanan menggunakan konfigurasi aktif.

```powershell
docker compose build app
docker compose run --rm init
docker compose up -d app worker
docker compose exec --user www-data app php artisan ai:check
```

Buka [ResearchMate](http://127.0.0.1:8000). Bila port sudah digunakan, ganti `APP_PORT` dan `APP_URL`, misalnya ke 8001. Compose memakai `postgres:5432`, `http://qdrant:6333`, dan `http://ollama:11434` di jaringan internal. Hanya port web yang dibuka pada `127.0.0.1`. Pastikan aplikasi dan worker dapat mengakses Senopati melalui HTTPS.

Worker memproses PDF, chat, dan alur agen. Migrasi tidak dijalankan otomatis oleh worker. Database aplikasi memakai role non-superuser; `POSTGRES_PASSWORD` hanya dipakai container PostgreSQL. Setup role/password/database pengujian dijalankan saat volume PostgreSQL pertama kali dibuat. Mengubah password dalam `.env` sesudahnya tidak mengubah role yang sudah ada; ubah password role di PostgreSQL dengan administrator lalu sesuaikan `.env`.

```powershell
docker compose ps
docker compose logs --tail=100 app worker
docker compose stop
docker compose up -d app worker
```

Setelah perubahan source, bangun ulang image, jalankan init untuk migrasi yang baru, lalu buat ulang container aplikasi/worker. Jangan memakai `docker compose down -v` untuk pembaruan karena opsi tersebut menghapus volume data.

```powershell
docker compose build app
docker compose run --rm init
docker compose up -d --force-recreate app worker
```

Volume `postgres_data` menyimpan data relasional; `qdrant_data` menyimpan indeks; `ollama_data` menyimpan model Qwen; `app_storage` dipakai bersama aplikasi/worker dan menyimpan PDF/laporan privat. Berkas lokal yang sudah ada **tidak otomatis disalin** ke volume baru. Saat memindahkan instalasi, cadangkan database, Qdrant, dan `storage/app/private`, pulihkan ke tujuan, lalu gunakan APP_KEY lama. Jangan menjalankan kedua instalasi sebagai penulis pada data yang sama.

Setelah mengubah kunci atau penyedia AI, jalankan `docker compose up -d --force-recreate app worker` dengan profil yang sama. Periksa kembali dengan `docker compose exec --user www-data app php artisan ai:check`.

### Pengujian Docker

Image pengujian terpisah menyertakan dependensi pengembangan. Suite memakai database `researchmate_testing` yang dibuat pada init volume PostgreSQL, bukan database aplikasi. Jangan mengganti DB_DATABASE pengujian menjadi database yang berisi data pengguna.

```powershell
docker compose --profile test build tests
docker compose --profile test run --rm tests
```

Suite memakai simulasi HTTP untuk pengujian gateway. Tes Ollama nyata bersifat opsional untuk konfigurasi lokal. Lihat [cakupan dan hasil pengujian](docs/testing.md) untuk pemeriksaan yang benar-benar dijalankan. Ketepatan ilmiah jawaban perlu dinilai secara terpisah.

## Startup melalui satu skrip

Pada Windows, klik dua kali **[Mulai ResearchMate.cmd](Mulai%20ResearchMate.cmd)**. Skrip menyalakan Docker Desktop jika diperlukan lalu menampilkan alamat aplikasi. Untuk menghentikan layanan proyek, klik **[Matikan ResearchMate.cmd](Matikan%20ResearchMate.cmd)**. Worker dapat menyelesaikan tugas aktif sebelum berhenti. Volume Docker menyimpan database, PDF, indeks, dan model untuk sesi berikutnya.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/researchmate.ps1 start
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/researchmate.ps1 stop
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/researchmate.ps1 status
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/researchmate.ps1 logs
# Setelah mengubah source atau dependency:
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/researchmate.ps1 start -Build
# Port khusus bila diperlukan:
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/researchmate.ps1 start -Port 8001
```

Skrip memilih `.env.docker` bila tersedia, selain itu `.env`; gunakan `-EnvFile` untuk memilih konfigurasi lain. Instalasi pertama membangun image otomatis. Startup berikutnya memakai image yang sudah ada, menjalankan migrasi/setup indeks, lalu menunggu aplikasi, worker, PostgreSQL, Qdrant, dan model Ollama siap. Tidak ada proses PHP, Node, worker, atau Ollama tambahan di host. Aset frontend dibangun dalam image; pengujian memakai service `tests`, dan benchmark AI memakai service `evaluate`.

Perubahan source memerlukan `start -Build`; perubahan `.env` cukup `start`. `scripts/start-local.ps1` tetap kompatibel dengan perintah lama dan selalu membangun ulang image. `scripts/start-ollama.ps1` hanya menyiapkan Ollama dan modelnya. `retry_after=1860` lebih besar daripada timeout worker 1800 detik. Jangan menjalankan server PHP, worker, atau Ollama host bersamaan untuk instalasi ini.

## Mengukur kualitas respons AI untuk FP

[Protokol evaluasi](docs/evaluation/README.md) menetapkan kasus acuan, pengulangan, rumus, ambang kelulusan, dan rubrik dua penilai manusia. Benchmark chat mengukur keberhasilan, validitas kutipan, kecocokan artikel acuan, kemampuan menyatakan bukti tidak cukup, keberhasilan alat, serta p50/p95 waktu respons. Penilaian ketepatan isi, relevansi, kelengkapan, dukungan bukti, dan kejelasan dilaporkan terpisah. Kutipan yang sah dan tes aplikasi yang lulus tidak dianggap bukti bahwa makna jawaban benar.

```powershell
docker compose --env-file .env.docker run --rm evaluate --project=5 --user=3 --cases=/evaluation/project-5-smoke.json --repeat=1 --output=smoke.json
```

Contoh di atas menggunakan ID instalasi demo ini; sesuaikan proyek, pemilik, dan artikel acuan untuk instalasi lain. Laporan berisi jawaban dan sumber asli, disimpan privat di `app_storage`. Pesan/log benchmark selalu di-rollback sehingga riwayat pengguna tetap utuh. Mode penilaian ulang memakai laporan tersimpan tanpa memanggil model lagi. Status belum dinyatakan lulus sebelum ulasan manusia lengkap; benchmark otomatis ini mencakup chat RAG, sedangkan enam agen memiliki matriks pengujian tersendiri pada protokol.

### Memutakhirkan indeks yang sudah ada

Cadangkan PostgreSQL dan PDF privat sebelum pembaruan. Migrasi mempertahankan data proyek; database/container baru tidak menarik data dari instalasi lama secara otomatis. `ai:setup-vector` menyinkronkan embedding yang sudah tersimpan ke Qdrant tanpa mengganti chunk:

```powershell
docker compose exec --user www-data app php artisan ai:setup-vector
```

Jika embedding belum tersedia atau model/dimensinya berubah, bangun ulang indeks proyek terkait:

```powershell
docker compose exec --user www-data app php artisan ai:reindex ID_PROYEK --force
```

Tunggu worker selesai dan pastikan status dokumen berhasil sebelum memulai riset. PDF asli tetap dipertahankan. Bukti dari chunk yang diganti ditandai perlu ditinjau. Koleksi Qdrant dipisahkan menurut model/dimensi dan retrieval tetap dibatasi pada proyek pemiliknya.

## Konfigurasi dan operasi

Simpan kunci Senopati, database, dan Qdrant di berkas konfigurasi privat yang diabaikan Git dan dikecualikan dari build Docker. Aplikasi mengirim token Senopati hanya ke endpoint percakapan gateway. Ollama internal menangani embedding tanpa token. Batas awal meliputi dua percobaan ulang, 20 artikel, 40 pemanggilan alat, 4.096 token keluaran, dan 1.000 potongan teks per dokumen. Unggahan dibatasi 20 MB. Pencarian mengambil enam sumber dengan ukuran potongan 1.200 karakter dan tumpang tindih 200 karakter.

PDF dan laporan diunduh melalui policy, tanpa symlink publik. Cadangkan PostgreSQL, Qdrant, model Ollama, dan storage privat secara bersamaan sebelum migrasi/pemindahan. Jika indeks Qdrant hilang, pulihkan snapshot atau jalankan `ai:setup-vector` untuk membangun kembali indeks dari embedding JSON yang tersimpan di PostgreSQL. Jika embedding belum tersedia, indeks ulang dari PDF; metadata artikel saja tidak cukup untuk mengembalikan pencarian semantik.

Perbaiki metadata artikel melalui **Koleksi literatur → Buka artikel → Ubah metadata**. Perubahan disimpan pada koleksi proyek, tidak mengubah metadata proyek lain. Satu penulis per baris; format `Nama keluarga, Nama depan` membantu penyusunan sitasi. Metadata yang diperbaiki ditandai telah ditinjau manusia. Penyuntingan dikunci selama workflow aktif.

Ekspor Markdown/Word/PDF dan APA/IEEE mengikuti run terbaru. Laporan saat menunggu persetujuan berstatus draf; laporan run selesai berstatus disetujui pengguna. Mengubah metadata tidak menulis ulang temuan run historis atau laporan yang sudah tersimpan. OpenAlex/Crossref hanya dipakai dalam mode penelusuran online. Mailer log menyimpan tautan reset password secara privat pada lingkungan lokal.

## Arsitektur

```mermaid
flowchart LR
    U[Pengguna] --> B[Blade / Livewire / Tailwind]
    B --> A[Laravel: sesi, CSRF, policy]
    A --> D[(PostgreSQL: data dan antrean)]
    A --> F[PDF / laporan privat]
    D --> W[Worker PHP]
    W --> P[Parser / chunker / retrieval]
    P --> Q[(Qdrant: indeks vektor)]
    P --> S[Ollama lokal: Qwen3 Embedding]
    W --> O[Orkestrator enam agen]
    O --> C[Senopati · qwen3:14b]
    W -->|Pertanyaan dan cuplikan PDF| C
    O -. penelusuran online .-> X[OpenAlex / Crossref]
```

```mermaid
flowchart LR
    P[Planner] --> D[Discovery]
    D --> H[Pemilihan sumber]
    H --> A[Analysis]
    A --> S[Synthesis]
    S --> G[ResearchGap]
    G --> V[Verification]
    V --> R{Revisi?}
    R -->|Maksimal dua siklus| S
    R -->|Selesai / batas tercapai| U[Tinjauan pengguna]
    U --> E[Laporan]
```

## Panduan dan pemecahan masalah

| Panduan | Isi |
| --- | --- |
| [Fase 1–2](docs/phase-1.md) / [Fase 3–4](docs/phase-3.md) | Fondasi, autentikasi, database, AI, PDF, RAG |
| [Fase 5–6](docs/phase-5.md) / [Fase 7–8](docs/phase-7.md) | Agen, workflow, fitur riset, UI, operasi |
| [Qwen lokal](docs/ollama.md) | Ollama, model, konfigurasi, kegagalan |
| [Demo](docs/demo.md) / [Testing](docs/testing.md) | Bukti nyata dan batas pemeriksaan |
| [Data pengujian](docs/test-data.md) | Proyek dan lima PDF untuk mencoba aplikasi |

| Gejala | Tindakan |
| --- | --- |
| Senopati menolak akses (401/403) | Periksa token dan izin kelompok. Perbarui konfigurasi privat lalu buat ulang container aplikasi dan worker. |
| Senopati tidak merespons | Periksa internet dan akses HTTPS. Gunakan **Alat lokal** untuk penelusuran koleksi selama gangguan. |
| Ollama tidak dapat dihubungi | Periksa `docker compose logs ollama` dan jalankan `scripts/start-ollama.ps1` untuk menyiapkan embedding. |
| Model lokal tidak ditemukan | Jalankan `scripts/start-ollama.ps1`, lalu periksa log `ollama-models`. |
| Memori model lokal penuh | Tutup aplikasi berat, batasi satu model aktif dan periksa log Ollama. |
| PDF tetap queued | Pastikan worker aktif; periksa log/status. |
| Indeks Qdrant tidak tersedia | Periksa QDRANT_URL/kunci; jalankan ai:setup-vector dan indeks ulang proyek. |
| Pencarian kosong sesudah ganti model embedding | Jalankan `ai:reindex ID_PROYEK --force` dan tunggu selesai. |
| PostgreSQL menolak koneksi | Periksa host/port/password. Host di dalam Docker adalah postgres, bukan 127.0.0.1. |
| Container belum sehat | Periksa docker compose ps dan log layanan terkait. |
| npm ditolak PowerShell | Gunakan npm.cmd. |
| Konfigurasi belum berlaku | config:clear lalu restart worker/container. |
| PDF berupa hasil pindai | Gunakan PDF teks; OCR belum tersedia. |

OCR dan pembacaan gambar/tabel yang gagal diekstrak belum tersedia. Evaluasi respons tersedia melalui benchmark dan rubrik manusia; penilaian ilmiah tetap memerlukan peninjau yang memahami sumber. `full_text` berarti akses teks PDF, bukan jaminan ketepatan. Kutipan yang cocok tidak menjamin atribusi atau kesimpulan benar. Kandidat celah hanya berlaku pada koleksi proyek. APA/IEEE membantu penyusunan daftar pustaka; kelengkapan metadata dan gaya institusi/penerbit perlu ditinjau manusia.

Kode utama mencakup [layanan AI](app/Services/AI/OllamaService.php), [orkestrator](app/Services/AI/AgentOrchestrator.php), [layanan dokumen](app/Services/Documents), dan [route](routes/web.php). Lisensi starter MIT.

## Tugas Pertemuan 9

Implementasi pemodelan relasi Agentic AI melanjutkan aplikasi ResearchMate yang sama. Acuan: `pertemuan_9_lengkap-ok_compressed.pdf`, halaman 39-43. Empat model wajib tersedia sebagai `User`, `ChatSession`, `ChatMessage`, dan `ToolExecutionLog`. Model `User` tetap memakai autentikasi Laravel/Fortify yang sudah ada.

| Model | Tabel | Peran |
| --- | --- | --- |
| `User` | `users` | Pemilik proyek dan sesi chat |
| `ChatSession` | `chat_sessions` | Satu sesi default per proyek milik pengguna |
| `ChatMessage` | `research_messages` | Pesan, status jawaban, dan referensi sumber |
| `ToolExecutionLog` | `tool_execution_logs` | Nama alat, status, durasi, dan ringkasan pemanggilan |
| `AgentStep` | `agent_steps` | Pemilik log alat pada workflow riset |

`ChatMessage` memakai tabel `research_messages` yang sudah ada. `ResearchMessage` tetap tersedia sebagai nama kompatibilitas untuk pemanggil/job lama. Migrasi mengisi `chat_session_id` pada pesan lama tanpa mengganti ID, isi, status, bukti, atau waktunya.

### ERD relasi percakapan dan log alat

Diagram berikut menampilkan foreign key relasional. `loggable_type` dan `loggable_id` menjadi relasi polimorfik ke `ChatMessage` atau `AgentStep`; pasangan tersebut dilengkapi foreign key eksplisit untuk menjaga cascade pada kedua jenis pemilik.

```mermaid
erDiagram
    users ||--o{ research_projects : "User.projects"
    users ||--o{ chat_sessions : "User.chatSessions"
    research_projects ||--o| chat_sessions : "ResearchProject.chatSession"
    chat_sessions ||--o{ research_messages : "ChatSession.messages"
    research_messages ||--o{ tool_execution_logs : "ChatMessage.toolExecutionLogs"
    research_projects ||--o{ research_runs : "ResearchProject.runs"
    research_runs ||--o{ agent_steps : "ResearchRun.steps"
    agent_steps ||--o{ tool_execution_logs : "AgentStep.toolExecutionLogs"

    users {
        bigint id PK
    }
    research_projects {
        bigint id PK
        bigint user_id FK
    }
    chat_sessions {
        bigint id PK
        bigint user_id FK
        bigint project_id FK,UK
        string title
    }
    research_messages {
        bigint id PK
        bigint project_id FK
        bigint chat_session_id FK
        string role
        text content
        string status
    }
    tool_execution_logs {
        bigint id PK
        bigint chat_message_id FK "nullable untuk log agen"
        bigint agent_step_id FK "nullable untuk log chat"
        string loggable_type "ChatMessage atau AgentStep"
        bigint loggable_id "ID pemilik polimorfik"
        string tool_name
        string status
        bigint duration_ms
        jsonb input_summary
        jsonb result_summary
    }
    research_runs {
        bigint id PK
        bigint project_id FK
    }
    agent_steps {
        bigint id PK
        bigint run_id FK
        string agent_name
    }
```

Relasi wajib mengikuti `User -> ChatSession -> ChatMessage -> ToolExecutionLog`, masing-masing satu-ke-banyak. Foreign key baru memakai `cascadeOnDelete()`. Log chat mengisi `chat_message_id`; log workflow mengisi `agent_step_id`. Model memeriksa bahwa foreign key tersebut sesuai dengan pemilik `loggable`. `morphs('loggable')` sendiri tidak membuat foreign key lintas tabel.

Factory dan `ChatRelationsSeeder` menyediakan data sintetis sesuai kebutuhan, terpisah dari proyek pengguna. [Panduan tugas dan bukti Pertemuan 9](docs/pertemuan-9.md) menjelaskan migrasi, pencatatan log, eager loading dan alur demo lima menit untuk tugas tersebut. Untuk presentasi akhir, gunakan [panduan demo W16](docs/fp/demo.md).
