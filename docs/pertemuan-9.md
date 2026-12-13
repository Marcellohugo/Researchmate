# Tugas Pertemuan 9 - Pemodelan Relasi Agentic AI

Kelompok 11 · Marco Marcello Hugo

Acuan tugas: `pertemuan_9_lengkap-ok_compressed.pdf`, halaman 39-43. Implementasi melanjutkan aplikasi ResearchMate dan mempertahankan tabel, pesan, proyek, serta job yang sudah ada. ERD tersedia pada [README](../README.md#tugas-pertemuan-9).

## Pemetaan ketentuan tugas

| Ketentuan | Implementasi |
| --- | --- |
| Empat model utama | `User`, `ChatSession`, `ChatMessage`, `ToolExecutionLog` |
| User memiliki banyak sesi | `User::chatSessions()` / `ChatSession::user()` |
| Sesi memiliki banyak pesan | `ChatSession::messages()` / `ChatMessage::chatSession()` |
| Pesan memiliki banyak log | `ChatMessage::toolExecutionLogs()` / `ToolExecutionLog::chatMessage()` |
| Foreign key dan cascade | Migrasi sesi, relasi pesan, dan log memakai `constrained()` serta `cascadeOnDelete()` |
| Factory relasional | `ChatSessionFactory`, `ChatMessageFactory`, `ToolExecutionLogFactory`, dan factory pengguna/proyek/agen |
| Challenge polimorfik | `morphs('loggable')`, `morphMany()`, dan `morphTo()` untuk `ChatMessage` serta `AgentStep` |
| Eager loading bertingkat | Riwayat memuat sesi, pesan, dan seluruh log pesan dalam pemuatan relasi bertingkat |
| ERD di README | Diagram Mermaid memakai nama tabel sebenarnya dan nama relasi model |
| Pitch maksimal 5 halaman | [Alur demo lima menit](#alur-demo-maksimal-5-menit) untuk presentasi Pertemuan 9 |

Rubrik PDF: skema/migrasi 35%, model/ORM 25%, eager loading 20%, challenge polimorfik 10%, dan kerapian kode/PSR 10%. Persentase tersebut adalah bobot tugas, bukan hasil penilaian proyek.

## Skema dan kompatibilitas data

Migrasi: [`2026_11_02_000001_add_chat_sessions_and_tool_execution_logs.php`](../database/migrations/2026_11_02_000001_add_chat_sessions_and_tool_execution_logs.php).

`chat_sessions` menyimpan `user_id`, `project_id`, dan judul. `project_id` unik: ruang proyek yang ada tetap mempunyai satu sesi default. Seorang pengguna dapat memiliki banyak sesi melalui proyek yang berbeda. Model memeriksa kepemilikan proyek dan mencegah sesi yang sudah tersimpan dipindahkan ke pengguna/proyek lain.

Model [`ChatMessage`](../app/Models/ChatMessage.php) memakai tabel `research_messages`, bukan membuat tabel pesan kedua. Migrasi membuat sesi bagi proyek yang ada, mengisi `chat_session_id` pada pesan lama, lalu menjadikannya wajib. ID, isi pesan, referensi bukti, status, dan timestamp pesan tidak ditulis ulang. [`ResearchMessage`](../app/Models/ResearchMessage.php) menjadi turunan kompatibilitas `ChatMessage`, sehingga nama kelas lama tetap dapat digunakan oleh pemanggil dan job.

`tool_execution_logs` menyimpan nama alat, status, durasi milidetik, ringkasan masukan/hasil, pesan kesalahan, dan waktu mulai/selesai. Log mempunyai pasangan `loggable_type`/`loggable_id` serta dua foreign key opsional: `chat_message_id` dan `agent_step_id`.

Pada jalur Eloquent, model `ToolExecutionLog` memastikan pemilik log valid dan foreign key sesuai dengan pemilik polimorfiknya. Log chat mengisi `chat_message_id`; log agen mengisi `agent_step_id`. Relasi `loggable` mendukung `ChatMessage` dan `AgentStep` yang benar-benar dipakai aplikasi.

## Cascade dan penghapusan

| Foreign key | Saat induk dihapus |
| --- | --- |
| `chat_sessions.user_id -> users.id` | Sesi ikut terhapus |
| `chat_sessions.project_id -> research_projects.id` | Sesi proyek ikut terhapus |
| `research_messages.chat_session_id -> chat_sessions.id` | Pesan sesi ikut terhapus |
| `tool_execution_logs.chat_message_id -> research_messages.id` | Log pesan ikut terhapus |
| `tool_execution_logs.agent_step_id -> agent_steps.id` | Log langkah agen ikut terhapus |

`morphs('loggable')` membuat kolom jenis/ID dan indeks, tanpa foreign key yang dapat menunjuk dua tabel sekaligus. Cascade dijamin oleh foreign key eksplisit di atas, termasuk penghapusan lewat query builder atau cascade induk yang tidak memanggil event model. Pemeriksaan kesesuaian jenis pemilik dan foreign key pada model berlaku untuk penulisan melalui Eloquent; penulisan SQL langsung harus menjaga pasangan tersebut sendiri.

Rollback menghapus tabel log dan sesi serta kolom relasi baru, sambil mempertahankan tabel pesan lama. Rollback tetap menghilangkan data sesi dan log yang dibuat setelah migrasi. Cadangkan database dan storage privat sebelum memigrasikan instalasi yang berisi data.

## Factory dan seeder

[`ChatRelationsSeeder`](../database/seeders/ChatRelationsSeeder.php) bersifat opt-in dan tidak dipanggil oleh `DatabaseSeeder`. Seeder membuat pengguna/proyek/sesi/pesan sintetis baru, satu log chat, serta satu langkah agen dengan log polimorfiknya. Data ini adalah fixture relasi, bukan hasil inferensi AI nyata. Nilai durasi pada factory bersifat sintetis.

Jalankan hanya pada database demo/pengujian yang terpisah. Perintah berikut menambahkan data dummy; perintah ini tidak diperlukan untuk mempertahankan atau membuka data pengguna yang sudah ada.

```powershell
docker compose --env-file .env.docker --profile test run --rm tests php artisan db:seed --class=ChatRelationsSeeder
```

Nama database test tetap `researchmate_testing` sesuai Compose. Seeder tidak mengunduh PDF, memanggil model, atau membuktikan kualitas keluaran AI.

## Alur demo maksimal 5 menit

| Slide | Materi | Durasi |
| --- | --- | --- |
| 1 | ResearchMate dan ruang lingkup tugas | 35 detik |
| 2 | Empat model dan ERD | 65 detik |
| 3 | Log polimorfik chat dan agen | 60 detik |
| 4 | Eager loading dan bukti Debugbar | 70 detik |
| 5 | Bukti implementasi dan demo singkat | 70 detik |

Total 300 detik. Buka proyek demo milik akun yang sedang masuk, tampilkan riwayat dan log alat, lalu periksa Queries pada Debugbar. Tanggal Pertemuan 10 tidak diberikan pada PDF. Pengumpulan tautan repositori kelompok melalui LMS ITS adalah H-1 sebelum pertemuan tersebut.

## Hasil verifikasi

- Suite penuh setelah pengujian browser: **348 tes lulus, 1 dilewati, 3.063 assertion**. Tes memakai database `researchmate_testing` dan HTTP mock; hasil ini bukan penilaian ketepatan ilmiah model.
- Regresi retrieval mencakup metadata koreksi proyek, isolasi sumber asing, judul lengkap, judul utama sebelum titik dua, judul ambigu, beberapa artikel, dan artikel yang belum terindeks. Metadata judul, penulis, dan tahun diambil dari PostgreSQL beserta koreksi khusus proyek, bukan payload Qdrant.
- PHPStan lulus tanpa kesalahan; pemeriksaan gaya kode lulus.
- [Pengukuran controller](evidence/pertemuan-9/query-count.json): **1 pesan + 1 log** maupun **50 pesan + 50 log** sama-sama memerlukan **3 query relasi**. Pemuatan mencakup sesi, pesan terbaru (maksimal 100), dan log alat.
- [Screenshot Debugbar](evidence/pertemuan-9/debugbar-50-pesan.jpg): request lokal nyata menampilkan **5 query**, yaitu pengguna, proyek, sesi, pesan, dan log. Dua query pertama berada di luar pengukuran relasi controller. Screenshot menggunakan 50 pesan sintetis khusus pengukuran, bukan jawaban AI.
- Browser lokal: dasbor, detail penelitian, informasi proyek, edit lalu batal, accordion abstrak, pengiriman chat, tautan bukti, serta rincian dua aktivitas alat diperiksa. Pencarian sumber dan Qwen lokal benar-benar berjalan.
- Uji ulang browser selesai pada 3 November 2026. Instruksi model saja belum mencegah pencampuran sumber; pencarian kini dibatasi ke artikel yang disebut dengan jelas dan unik sebelum cuplikan dikirim ke model. Pencocokan menerima judul lengkap atau judul utama sebelum titik dua dengan minimal empat kata dan 24 karakter, tanpa membedakan kapitalisasi/tanda baca. Singkatan, parafrasa, judul ambigu, atau beberapa artikel tetap memakai pencarian seluruh proyek.
- Pertanyaan risiko tentang artikel Naqvi kini mengutip artikel yang diminta (halaman 1 dan 3), bukan artikel Roy. Namun, jawaban masih memuat istilah yang tidak didukung kutipan. Hasil tersebut serta jawaban pengujian yang keliru sebelumnya ditandai perlu tinjauan manusia. Pemeriksaan sumber yang sah tidak menjamin ketepatan makna seluruh jawaban.
- Pertanyaan identitas artikel menghasilkan lima penulis yang sesuai PDF, tahun 2025, serta jenis opini, dengan sumber potongan #398 halaman 1. [Cuplikan pengujian chat dan aktivitas alat](evidence/pertemuan-9/chat-sumber-artikel-terverifikasi.jpg) memperlihatkan jawaban dan dua pemanggilan alat nyata.
- Rincian aktivitas alat tetap terbuka saat polling berikutnya; `wire:ignore.self` mempertahankan keadaan accordion tanpa menghentikan pembaruan isi log. Empat artikel dan empat PDF dalam koleksi pengguna tetap tersedia; percakapan uji disimpan sebagai riwayat.

Debugbar hanya tersedia di image pengembangan dan pengujian. Untuk demo akhir PBKK, gunakan [panduan W16](fp/demo.md).
