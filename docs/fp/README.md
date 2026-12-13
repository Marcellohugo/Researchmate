# ResearchMate · Final Project PBKK

ResearchMate membantu peneliti menelusuri artikel, membaca PDF, memeriksa sumber jawaban dan menyusun draf tinjauan pustaka. Contoh yang diuji membahas AI generatif dan berpikir kritis di perguruan tinggi.

[Demo 5 atau 10 menit](demo.md) · [Kontrak lima tool](kontrak-tool.md) · [Protokol evaluasi dan hasil](../evaluation/README.md) · [Kontribusi dan instalasi](../../README.md)

## Keputusan model saat mencari artikel

![Dari pertanyaan penelitian ke keputusan LLM, pemanggilan tool, log dan pemeriksaan ID](alur-agen.svg)

[DiscoveryAgent](../../app/Agents/DiscoveryAgent.php) membentuk percakapan dari pertanyaan proyek dan rencana riset. Mode luring menyediakan pencarian koleksi dan normalisasi DOI. Mode daring juga mengizinkan pencarian OpenAlex. Jika model hanya meminta normalisasi, agen masih memerlukan pencarian sesuai mode. Laravel menolak hasil akhir yang menyebut artikel di luar daftar yang diizinkan.

[ToolRegistry](../../app/Services/AI/ToolRegistry.php) menerima konteks dari server. Model hanya mengusulkan nama fungsi dan argumen. Server membatasi izin, validitas argumen dan jumlah panggilan. Hasil yang lolos dikembalikan kepada model. Satu langkah pemanggilan dapat ditelusuri melalui log berisi status dan waktu.

### Satu eksekusi lokal pada 13 Desember 2026

| Tahap | Hasil yang diamati |
| --- | --- |
| Pertanyaan | Bagaimana penggunaan AI generatif memengaruhi pembelajaran dan berpikir kritis di pendidikan tinggi? |
| Keputusan LLM | `search_project_documents` dengan `query` bernilai “AI generatif Pendidikan tinggi berpikir kritis 2023-2026”. |
| Keluaran tool | Empat artikel. Sistem mencatat satu langkah dan satu log. Panggilan tool memerlukan 8,844 detik. |
| Keluaran agen | `discovered_paper_ids` berisi `[42]`. ID ini lolos pemeriksaan keanggotaan proyek. |
| Batas pengamatan | Keseluruhan proses memerlukan 48 detik. Peringkat dan waktu dapat berubah. Pengujian ini membuktikan satu pemanggilan aktual. Relevansi pilihan masih memerlukan penilaian terpisah. |

[Skrip demo](../../scripts/demo-discovery.php) memeriksa pemilik, membatasi jaringan pada layanan lokal dan membatalkan transaksi setelah mencetak hasil. Pengujian dengan identitas pemilik yang salah ditolak. Log demo bersifat sementara.

## Pertanyaan tentang isi PDF

![Alur pertanyaan, pengambilan cuplikan oleh aplikasi, jawaban dan pencatatan sumber](alur-chat.svg)

[Komponen Livewire](../../app/Livewire/ResearchChat.php) menerima pertanyaan. [Pekerjaan antrean](../../app/Jobs/AnswerResearchQuestion.php) menjalankan pencarian sebelum meminta jawaban. [Layanan pencarian](../../app/Services/Documents/VectorSearchService.php) memadukan indeks Qdrant dengan pembacaan ulang teks di PostgreSQL. Jika cuplikan tidak tersedia, aplikasi memberi status bukti kurang. Pada jalur ini urutan pengambilan sumber ditentukan oleh aplikasi.

## Penyimpanan sesi dan log

![ERD sesi chat dan log dengan kunci primer, kunci asing dan kardinalitas](erd-chat-log.svg)

PK menandai kunci primer, FK menandai kunci asing, dan UK menunjukkan batasan unik. Setiap proyek memiliki paling banyak satu sesi. Setiap pesan terikat ke satu sesi dan satu proyek. Jalur agen menghubungkan satu proyek ke banyak eksekusi dan langkah.

[Migrasi](../../database/migrations/2026_11_02_000001_add_chat_sessions_and_tool_execution_logs.php) mendefinisikan kunci asing ke pesan dan langkah agen. Saat penyimpanan, [model log](../../app/Models/ToolExecutionLog.php) memeriksa agar tepat satu pemilik sesuai dengan pasangan `loggable_type` dan `loggable_id`. Setiap pemilik dapat memiliki banyak log.

[Pengukuran pengambilan riwayat](../evidence/pertemuan-9/query-count.json) mencatat tiga kueri untuk satu pesan dan tiga kueri untuk 50 pesan, masing-masing dengan satu log per pesan. Pengukuran mencakup sesi, pesan, dan log melalui eager loading. Autentikasi, routing, serta render halaman berada di luar pengukuran.

## Batas hasil evaluasi

Pada uji awal 20 pertanyaan yang diulang tiga kali, 60 respons selesai dan 100 kutipan cocok dengan lokasi sumber. Dalam pemeriksaan isi, salah satu jawaban menyebut tujuh poin pada instrumen lima poin. Setelah dua putaran perbaikan pada empat kasus, ketiga jawaban tentang skala menyebut lima poin. Satu jawaban perbandingan masih memuat ucapan yang tidak tertulis pada cuplikan rujukan. Pemeriksaan manusia oleh dua penilai per respons masih tertunda.

Gunakan [pertanyaan uji](../evaluation/project-5-fp.json), [formulir penilaian](../evaluation/penilaian.html) dan [panduan](../evaluation/README.md) untuk membedakan keberhasilan teknis, mutu isi dan batas generalisasi. PDF koleksi dan arsip jawaban lengkap disimpan lokal.
