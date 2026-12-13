# Pengujian ResearchMate

## Evaluasi respons dan pengelolaan Docker — 19 November 2026

`composer ci:check` melalui image pengujian Docker lulus: **354 tes, 1 dilewati, 3.120 assertion**. Pint dan PHPStan juga lulus. Enam tes baru memeriksa metrik evaluasi, perlakuan kegagalan/nilai kosong, pembatasan pemilik/sumber proyek, rollback percakapan, review dua penilai, hash snapshot, serta laporan privat yang tidak ditimpa. HTTP pada suite ini memakai mock; angka tes bukan angka akurasi AI.

`scripts/tests/researchmate-lifecycle.ps1` lulus untuk startup dengan image tersedia/hilang, rebuild, stop/status/logs, kegagalan init/Docker, dan pemulihan lingkungan pemanggil. Siklus mati–nyala layanan asli juga berhasil: aplikasi, worker, PostgreSQL, Qdrant, dan Ollama kembali berjalan pada port 8001. Pemeriksaan `ai:check` berhasil dengan embedding 1.024 dimensi. Data tetap **1 proyek, 4 PDF, 12 pesan** setelah siklus tersebut. Penghentian mempertahankan volume; tidak menggunakan penghapusan volume.

[Protokol FP](evaluation/README.md) memisahkan benchmark respons nyata, penilaian dua manusia, dan matriks pengujian enam agen. Perintah `ai:evaluate` berjalan dalam service Docker `evaluate`; hasilnya hanya mencakup chat RAG. Kasus awal berjumlah enam, dan acuan yang disiapkan dengan bantuan AI tetap perlu divalidasi manusia sebelum benchmark final FP. Laporan asli berisi jawaban/kutipan dan disimpan privat.

## Verifikasi Qwen lokal — 27 Oktober 2026

Suite PostgreSQL lulus **239 tes / 1.648 assertion**; satu integrasi nyata dilewati pada suite standar, lalu dijalankan terpisah di jaringan Docker dan lulus **10 assertion** untuk koneksi, embedding, JSON berskema, serta pemanggilan alat dan balasannya. Pint, PHPStan, dan build Vite juga lulus. Tes antarmuka memeriksa pelestarian data audit dan tombol hapus dengan konfirmasi pada Proyek. Rencana, alur, agen, dan laporan berada di Analisis; hasil artikel dan celah terkait berada di Sumber. Pengujian DOM memastikan hasil terbaru ditempatkan pada artikel yang benar, celah lintas artikel tidak terduplikasi dalam satu artikel, kandidat tanpa tautan tetap terlihat, dan hasil historis/proyek lain tidak tercampur.

Seluruh runtime berada di Docker: aplikasi, worker, PostgreSQL, Qdrant, dan Ollama 0.40.1 dengan akses GPU NVIDIA. Model `qwen3.5:2b` dan `qwen3-embedding:0.6b` tersimpan di volume `ollama_data`; aplikasi/worker memakai `http://ollama:11434`. Proses Ollama Windows dihentikan dan port inferensi tidak dipublikasikan. Bootstrap model teruji memakai cache tanpa unduhan ulang dan menghentikan startup jika unduhan gagal. Pemeriksaan `ai:check` memastikan model, PostgreSQL, serta Qdrant siap.

Berkas model yang disalin ke volume Docker diverifikasi SHA-256. Tiga chunk dibandingkan dengan vektor sebelum pemindahan dan menghasilkan cosine 1,0000000000; pergantian lokasi layanan tidak memerlukan indeks ulang atau penggantian ID kutipan. Agen Planner di Docker menghasilkan lima kueri yang lolos validasi. Chat RAG dari PDF selesai dengan status supported dan lima sitasi; pesan uji dibatalkan melalui rollback agar riwayat pengguna tidak berubah. Retrieval empat proyek ber-PDF juga telah diuji sebelum pemindahan container.

Migrasi 20 PDF / 353 chunk ke embedding Qwen 1.024 dimensi selesai. ID dan teks chunk, kutipan, hasil historis, serta status workflow diverifikasi tetap sama; hanya kolom embedding/model/dimensi diganti. Database dicadangkan sebelum migrasi dan koleksi Qdrant lama dipertahankan. Pengujian ini membuktikan integrasi, bukan akurasi ilmiah seluruh keluaran model. Pemeriksaan visual browser langsung belum dapat dijalankan karena akses browser lokal nonaktif.

## Lingkungan

Suite standar memakai PostgreSQL pada database khusus **researchmate_testing**, HTTP mock, cache/session array, dan queue sync. Test menolak database yang tidak berakhiran `_test` atau `_testing` serta DB_URL yang terisi sebelum menjalankan migrasi test. Jangan memakai database pengguna sebagai target pengujian.

Mock menguji kontrak REST Qdrant dan Ollama, validasi vektor, filter proyek/model/dimensi, rollback indeks, serta retry pembersihan. PostgreSQL menguji FK, JSONB, dan transaksi sebenarnya. Mock tidak membuktikan server Qdrant atau Ollama nyata tersedia. Integrasi nyata dijalankan terpisah.

Ekspor Word/PDF memakai PHPWord dan Dompdf. Test renderer memeriksa isi DOCX/XML dan teks PDF. Pemeriksaan struktur bukan pengganti pemeriksaan visual.

## Perintah standar di Docker

Image test menyertakan Composer, Pint, PHPStan, PHPUnit, dan dependensi pengembangan. Tidak memerlukan PHP, Composer, atau Node pada host:

```powershell
docker compose --profile test build tests
docker compose --profile test run --rm tests
```

Perintah bawaan menjalankan pemeriksaan Composer, gaya kode, analisis statis, dan suite PostgreSQL. Pengujian terarah:

```powershell
docker compose --profile test run --rm tests php vendor/bin/phpunit tests/Feature/OllamaServiceTest.php tests/Feature/AiServiceTest.php
docker compose --profile test run --rm tests php vendor/bin/phpunit tests/Feature/DocumentRagTest.php tests/Feature/ResearchWorkflowTest.php
```

Tambahkan `--env-file .env.docker` pada perintah Compose bila memakai konfigurasi tersebut. Bootstrap model/layanan mengikuti dependensi Compose; test standar tetap memakai HTTP mock.

## PostgreSQL khusus

Service test memakai database **researchmate_testing**, terpisah dari database aplikasi, tanpa volume storage produksi. Skrip init PostgreSQL membuat database ini saat volume pertama kali diinisialisasi. Untuk instalasi lama yang belum memilikinya, administrator membuat database khusus milik role aplikasi di container PostgreSQL. Jangan mengganti database test menjadi database pengguna.

Retrieval Qdrant memfilter proyek, model, dimensi, dan ID chunk aktif. PostgreSQL memeriksa kembali sumber dan status dokumen. Tidak ada backend pencarian khusus untuk test.

## Ollama nyata

Mulai layanan Docker dan pastikan bootstrap kedua model berhasil. Test ini menjalankan inferensi lokal nyata dalam container test:

```powershell
docker compose --profile test run --rm -e RUN_OLLAMA_TESTS=1 tests php vendor/bin/phpunit --group ollama
docker compose exec --user www-data app php artisan ai:check
```

**Catatan historis sebelum migrasi Qwen lokal:** pada 11 Oktober 2026, test gateway nyata lulus **1 test / 7 assertion**. Model embedding gateway embeddinggemma:latest menghasilkan **768 dimensi**. Chat qwen3:14b, JSON schema, dan siklus alat dengan hasil diteruskan ke model telah diuji nyata. Retrieval nyata berhasil mengembalikan enam sumber milik proyek. Data indeks demo dimigrasikan ke 338 vector gateway tanpa mengganti ID/teks chunk; status run historis tetap completed. Gateway sempat timeout/429; checkpoint dan transaksi mencegah indeks campuran.

Bukti Senopati historis di bawah tidak membuktikan hasil integrasi Ollama pada 27 Oktober. Pemeriksaan migrasi lokal dicatat terpisah setelah dijalankan.

## Cakupan

| Area | Pemeriksaan |
| --- | --- |
| Auth/proyek | Registrasi/login/logout/password, input, policy, isolasi pengguna, CRUD, duplikasi/riwayat/cascade |
| Ollama | URL lokal, tanpa token, timeout/HTTP/redirect, schema/perbaikan, argumen dan ID alat |
| Embedding | Respons sesuai input/index, finite/nonzero, dimensi konsisten, urutan respons |
| PDF/RAG | MIME/header/ukuran/hash, parsing/halaman, chunk, indeks atomik, cosine/scoping, sumber asli, citation palsu |
| Workflow | Enam agen, allowlist/budget, checkpoint, bounded revision, retry/recovery/cancel/approval |
| Analisis artikel | Seluruh chunk terindeks, batas batch/teks, penggabungan hierarkis, satu generasi per eksekusi, checkpoint/retry, pembatalan, kutipan sesuai lingkup sumber |
| Akademik | OpenAlex/Crossref, cache/timeout/dedup, mode dokumen lokal tidak mengakses API akademik |
| Metadata/sitasi | Override per proyek, validasi DOI/URL/penulis, penguncian saat workflow aktif, APA/IEEE, metadata tidak lengkap, isolasi artikel bersama |
| Ekspor | Markdown terbaca, DOCX/XML, teks PDF, run terbaru, status draf, metadata proyek, jenis berkas/MIME, unduhan privat dan policy |
| UI/API | Halaman terhubung, hitungan nyata, policy, laporan privat, JSON status tanpa path privat |

## Hasil historis sebelum migrasi Qwen lokal

Pada 17 Oktober 2026, suite PostgreSQL lulus **176 test**, dengan **1 test gateway opsional dilewati**, dari **177 test** dan **1.035 assertions**. Composer validate --strict, Pint, PHPStan level 7, dan build Vite berhasil. Cakupan tambahan meliputi kontrak Qdrant, penulisan indeks gagal, input topik yang berubah, pengurutan artikel sesuai hasil retrieval, serta antrean pembersihan dokumen/proyek/akun.

Suite yang sama juga lulus dalam image Docker PHP 8.3.35 dengan PostgreSQL terpisah: 176 lulus, 1 dilewati, 1.035 assertions, tanpa warning. Pint dan PHPStan lulus dalam image pengujian. Image produksi tidak memuat `.env` atau `.env.docker`, dan tidak menerima kata sandi administrator PostgreSQL.

Pemeriksaan layanan nyata pada Docker berhasil: aplikasi dan PostgreSQL/Qdrant sehat, worker berjalan, `ai:setup-vector` menyinkronkan 348 embedding tersimpan, dan `ai:check` mendeteksi embedding Senopati 768 dimensi. Pencarian vektor yang sama mengembalikan sumber terdekat dengan skor sekitar 1. Pencarian dengan topik serta pertanyaan riset mengembalikan enam sumber yang tetap berada dalam proyeknya.

Pemindahan data memverifikasi jumlah tetap 2 akun, 3 proyek, 15 dokumen, 348 chunk, 2 run, dan 1 laporan. Seluruh 15 PDF cocok dengan hash aslinya dan laporan tersedia dalam storage Docker. Backup sebelum dan setelah perubahan tipe embedding tersimpan privat di direktori backup runtime. Pemeriksaan ini membuktikan integrasi dan pelestarian data, bukan akurasi akademik atau mutu ranking untuk seluruh topik.

CI menjalankan build, pemeriksaan gaya, analisis statis, dan suite PostgreSQL pada setiap push ke main; hasil tiap commit tersedia di GitHub Actions. Suite standar melewati test Ollama nyata opsional. Semua test database memakai PostgreSQL. Docker menyediakan profile test dengan database terpisah sesuai README.

Regresi mencakup hasil terpisah per run, riwayat analisis artikel yang sama, pemulihan checkpoint historis tanpa menebak run, rollback yang menjaga riwayat, pembatalan saat inferensi, sumber chat yang berubah, larangan perubahan saat workflow aktif, batas koleksi OpenAlex, dan retry embedding yang memakai ulang batch berhasil. Checkpoint embedding memakai cache aplikasi selama 24 jam, kemudian dibersihkan setelah indeks berhasil diganti; gunakan cache database/file yang persisten untuk mempertahankannya antar-worker.

Analisis bertahap menyimpan checkpoint batch dan penggabungan ringkasan pada `agent_steps`, dengan tanda tangan sumber untuk menghindari pemakaian hasil dari input berbeda. Test mencakup artikel melebihi 12 chunk, kelanjutan job yang tidak dihitung sebagai kegagalan/retry, penggunaan ulang batch berhasil, penolakan kutipan dari luar batch atau hasil penggabungan yang sah, dan batas sumber. Hasil final mencatat jumlah chunk sumber/teranalisis, jumlah batch, serta tingkat penggabungan. Metadata suntingan disimpan khusus pada `project_papers`; test memeriksa proyek lain dan artikel global tetap terisolasi. Ekspor diuji dalam ketiga format dengan metadata proyek dan sumber pada run terbaru.

Bukti demo akademik 9 Oktober ada di [demo](demo.md) dan merupakan run historis sebelum seluruh AI dipindahkan ke gateway. Bukti tersebut tidak menguji mutu peringkasan seluruh teks yang ditambahkan kemudian. Mutu atribusi temuan tidak dapat dinyatakan lulus hanya berdasarkan test perangkat lunak. Analisis baru membaca seluruh chunk terindeks dalam batas konfigurasi; run historis tetap memiliki batas maksimal 12 cuplikan. OCR belum tersedia, gambar/tabel yang gagal diekstrak tidak diperiksa, dan detail dapat terlewat saat penggabungan ringkasan. Chat memakai retrieval seluruh indeks yang cocok model/dimensi. APA/IEEE tetap memerlukan tinjauan metadata dan aturan penerbit; unduhan daftar pustaka teks tidak memiliki italic atau hanging indent.
