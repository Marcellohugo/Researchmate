# ResearchMate · Pertemuan 14 PBKK

ResearchMate membantu peneliti memilih artikel, memeriksa kutipan pada halaman PDF dan menyusun tinjauan pustaka. Demo ini memperlihatkan satu langkah yang bisa diuji tanpa model, yaitu mengubah beberapa cara penulisan DOI menjadi satu bentuk yang mudah dibandingkan.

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

## Demo dua panel

Jalankan aplikasi sesuai [panduan Docker](../../README.md), masuk, lalu buka [Uji normalisasi DOI](http://127.0.0.1:8001/demo/alat). Sesuaikan port bila konfigurasi berbeda. Tekan **Jalankan alat** untuk memeriksa contoh. Pada ponsel, hasil tampil di bawah formulir.

| Masukan | Hasil yang diharapkan | Kode keluar CLI |
| --- | --- | --- |
| `Rapikan DOI 10.1234/ABC` | Alat mengembalikan `10.1234/abc`. | 0 |
| `DOI: contoh` | Alat berjalan dan mengembalikan `null`. | 0 |
| `Cari artikel di OpenAlex` | Router menolak perintah dan halaman menghapus hasil lama. | 1 |

[Router luring](../../app/Services/AI/OfflineToolRouter.php) memakai ekspresi reguler untuk meniru pemilihan alat pada demo. Router menerima satu perintah hingga 500 karakter dan satu DOI hingga 255 karakter. [Komponen Livewire](../../app/Livewire/OfflineToolDemo.php) dan [perintah Artisan](../../app/Console/Commands/DemoToolCommand.php) memakai router yang sama.

Fungsi [OpenAlexService::normalizeDoi](../../app/Services/Academic/OpenAlexService.php) hanya memeriksa bentuk DOI. Fungsi ini tidak memeriksa keberadaan publikasi di penerbit. Demo tidak mengubah koleksi, menjalankan alur riset, atau menulis log agen. Jalur demo terpisah dari alur Qwen. Aplikasi berjalan di Docker. Pengemasan desktop dengan NativePHP masih direncanakan.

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
