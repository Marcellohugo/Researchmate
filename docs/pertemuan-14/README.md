# ResearchMate · Pertemuan 14 PBKK

ResearchMate membantu peneliti memilih artikel, memeriksa kutipan pada halaman PDF dan menyusun tinjauan pustaka. Demo bagian 6 memperlihatkan cara agen memilih alat, kemudian menguji lima perintah yang tetap berjalan di percakapan saat model tidak tersedia.

[Kontribusi dan jadwal mingguan](../../README.md#rencana-kerja-pbkk-minggu-1416) · [Diagram agen](../fp/alur-agen.svg) · [Alur percakapan](../fp/alur-chat.svg) · [ERD sesi dan log](../fp/erd-chat-log.svg)

## Alur keputusan agen

1. [DiscoveryAgent](../../app/Agents/DiscoveryAgent.php) menyusun konteks dari pertanyaan riset, mode proyek dan batas tahun. Qwen melalui Ollama mengusulkan nama alat dan argumen dalam `tool_calls`.
2. [ToolRegistry](../../app/Services/AI/ToolRegistry.php) memeriksa izin, mode, argumen dan batas eksekusi. Laravel menentukan proyek dari konteks eksekusi. Model tidak boleh menambahkan ID proyek sendiri.
3. [AbstractAgent](../../app/Services/AI/AbstractAgent.php) mengembalikan hasil alat ke model untuk putaran berikutnya. Normalisasi DOI saja belum memenuhi syarat pencarian. Agen memerlukan pencarian dokumen proyek dalam mode luring atau pencarian OpenAlex dalam mode daring. Laravel menyaring ID hasil terhadap koleksi dan rentang tahun.
4. Dalam [percakapan tentang PDF](../../app/Jobs/AnswerResearchQuestion.php), aplikasi lebih dahulu mengambil cuplikan untuk model. Sesi menghubungkan pertanyaan dengan jawaban. Setiap [log alat](../../app/Models/ToolExecutionLog.php) mengacu ke satu pesan atau satu langkah agen, sehingga status, durasi dan hasil bisa ditelusuri.

## Kontrak tiga alat

| Skema JSON | Masukan wajib | Keluaran |
| --- | --- | --- |
| [search_project_documents](schemas/search_project_documents.schema.json) | `query` berupa teks hingga 500 karakter | `papers[]` memuat metadata artikel proyek dan skor `topic_similarity`, yang bisa bernilai `null`. |
| [search_openalex](schemas/search_openalex.schema.json) | `query` berupa teks hingga 500 karakter, hanya untuk mode daring | `paper_ids[]` dan `papers[]` menghubungkan hasil pencarian agen dengan artikel yang disimpan. Pencarian manual menyimpan artikel setelah pengguna memilih impor. |
| [normalize_doi](schemas/normalize_doi.schema.json) | `doi` berupa teks hingga 255 karakter | `doi` berisi pengenal yang sudah dinormalkan atau `null` jika formatnya keliru. |

Setiap berkas menggunakan JSON Schema Draft 2020-12 untuk menguji pasangan `input` dan `output`. Hanya isi `input` yang menjadi argumen fungsi. Skema menolak bidang tambahan. Uji ini memeriksa kontrak dan contoh, sedangkan Laravel memvalidasi panggilan aktual di server.

## Demo terminal tanpa jaringan

Jika image aplikasi belum tersedia, jalankan `docker build -t researchmate:local .` dari akar repositori dengan koneksi internet. Setelah image tersedia, jalankan perintah berikut. Perintah ini tidak memerlukan basis data, model, atau GPU.

```powershell
docker run --rm --network none researchmate:local php artisan research:demo-tool "Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527"
```

Keluaran terminal menampilkan nama fungsi, argumen asli dan hasil.

```json
{"tool":"normalize_doi","arguments":{"doi":"https://doi.org/10.3389/FRAI.2025.1571527"},"result":{"doi":"10.3389/frai.2025.1571527"}}
```

## Percakapan dan Mock LLM Executor

Buka proyek yang berisi PDF dan tunggu sampai tertulis **PDF siap dibaca**. Klik **Percakapan**, lalu centang **Alat lokal**. Di panel mengambang, gunakan **Contoh perintah**. Ikon perluas membuka `/projects/{project}/chat` dengan riwayat pesan di kiri dan daftar contoh di kanan pada layar lebar. Pilih contoh, sesuaikan teksnya, lalu tekan **Jalankan**. Klik **Aktivitas alat** untuk memeriksa fungsi, status dan durasi.

| Perintah | Fungsi | Hasil di chat |
| --- | --- | --- |
| `Hitung jumlah artikel` | `count_project_papers` | Jumlah artikel dalam koleksi proyek saat ini. |
| `Tampilkan koleksi` | `list_project_papers` | Judul dan tahun untuk maksimal sepuluh artikel. |
| `Cari artikel tentang generative AI` | `search_paper_titles` | Kecocokan frasa pada judul koleksi, termasuk judul yang disunting. |
| `Cari kata critical thinking dalam PDF` | `search_pdf_text` | Maksimal lima cuplikan dengan tautan ke halaman sumber, satu cuplikan per halaman. |
| `Rapikan DOI 10.1234/ABC` | `normalize_doi` | DOI dalam bentuk `10.1234/abc`. Format keliru seperti `DOI: contoh` menghasilkan pesan kesalahan format. |

[ResearchChat](../../app/Livewire/ResearchChat.php) memeriksa hak pengguna atas proyek. [AskResearchQuestion](../../app/Actions/AskResearchQuestion.php) memeriksa batas frekuensi, menyimpan dua pesan dan satu log alat dalam satu transaksi untuk setiap eksekusi lokal. [Router](../../app/Services/AI/OfflineToolRouter.php) mencocokkan maksimal 500 karakter pada satu baris dengan regex. Hanya lima tindakan baca di tabel yang tersedia. Tool dan argumen dipilih dari pola masukan. Data proyek dibaca dari basis data. Potongan PDF yang dikembalikan tetap memiliki ID sumber yang dapat diperiksa.

Dalam mode biasa, perintah yang dikenali juga langsung dijalankan. Pertanyaan bebas masuk antrean untuk pencarian bukti dan jawaban model. Saat **Alat lokal** dicentang, coba `Buatkan kesimpulan`. Pesan yang tidak cocok ditolak, teks pertanyaan tetap ada, tidak ada pekerjaan AI atau pesan kosong yang tersimpan. Pemilihan alat dengan regex hanya digunakan di percakapan. Artisan menjalankan satu fungsi DOI secara langsung. Fungsi itu memeriksa format, tanpa mengecek keberadaan publikasi.

## NativePHP di Windows

[Panduan versi desktop](../../desktop/README.md) menjelaskan installer, profil data terpisah dan cara membangun ulang. SQLite menyimpan data milik instalasi tersebut. Unggah PDF sendiri jika profil baru. Lima alat chat dan pencarian literal dapat digunakan tanpa Ollama, PostgreSQL atau Qdrant. Pertanyaan generatif membutuhkan model chat. Gunakan aplikasi Docker untuk demo agen lengkap dan koleksi web yang sudah terisi.

## Presentasi minggu 15

| Waktu | Aksi Marco sebagai penyaji dan operator |
| --- | --- |
| 0:00–1:00 | Buka masalah penelitian, tunjukkan pertanyaan proyek dan salah satu PDF. |
| 1:00–1:50 | Telusuri diagram dari prompt, validasi masukan, keputusan model hingga hasil alat kembali ke model. |
| 1:50–2:30 | Tunjukkan masukan dan keluaran tiga alat penelusuran. |
| 2:30–3:30 | Jalankan hitung koleksi dan pencarian teks di chat. Buka bukti serta log, lalu jalankan CLI DOI tanpa jaringan. |
| 3:30–4:00 | Telusuri hubungan sesi, pesan, langkah dan log pada ERD. |
| 4:00–4:40 | Jelaskan tanggung jawab individu, versi Windows dan evaluasi jawaban berbasis sumber. |
| 4:40–5:00 | Cadangan perpindahan layar. Sediakan tiga menit lagi untuk tanya jawab. |

Bahan pengumpulan menurut halaman 43 adalah proposal PDF dan tautan [GitHub ResearchMate](https://github.com/Marcellohugo/Researchmate). Tenggat pada slide adalah H-1 kuliah minggu 15. Pastikan jadwal aktual dan status pengumpulan di LMS.

## Pengujian

Dengan Python 3 dan paket `jsonschema>=4.18`, jalankan uji skema dari akar repositori.

```sh
python -B docs/pertemuan-14/schemas/test_contracts.py -v
```

Di lingkungan pengujian Laravel dengan basis data uji terpisah, jalankan kedua tes fitur berikut.

```sh
php artisan test --filter=OfflineTool
```

[Tes router dan CLI](../../tests/Feature/OfflineToolRouterTest.php) memeriksa hasil normalisasi, batas masukan dan penolakan perintah. [Tes Livewire](../../tests/Feature/OfflineToolDemoTest.php) memeriksa akses dan perubahan tampilan. [Protokol evaluasi AI](../evaluation/README.md) membahas penilaian jawaban yang dihasilkan model secara terpisah.
