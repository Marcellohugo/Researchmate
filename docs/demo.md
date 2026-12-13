# Demo ResearchMate dan arsip pengujian

[Langsung ke skenario FP lima menit](#demo-fp-pada-antarmuka-terkini)

**Catatan historis:** hasil run 9 Oktober di bawah merupakan bukti pada konfigurasi saat itu, bukan hasil baru dari migrasi model. Runtime terkini memakai qwen3.5:2b dan qwen3-embedding:0.6b melalui container Ollama lokal. PDF dan hasil lama dipertahankan. Panduan operasi ada di [README](../README.md) dan [Qwen lokal](ollama.md).

## Tujuan dan status bukti

Pertanyaan demo: **“Bagaimana pengaruh penggunaan generative AI terhadap kemampuan berpikir kritis mahasiswa?”**

Demo mode offline telah dijalankan pada proyek/run 1 dengan lima PDF nyata: 78 halaman, 338 chunk, dan embedding 1024 dimensi. Enam agen selesai setelah satu revisi, kemudian persetujuan melalui GUI sebagai **uji fungsi** dicatat pada 9 Oktober 2026 pukul 22:02:06 +07. Run berstatus `completed`; dua jawaban RAG nyata selesai dan laporan berhasil diunduh dengan hash cocok. Persetujuan penguji membuktikan alur aplikasi, bukan pengesahan kesimpulan ilmiah. Hasil tidak disimpulkan dari test mock.

## Sumber dokumen

Pada komputer implementasi, PDF berada di `%LOCALAPPDATA%\ResearchMate\demo-papers`. Manifest privat ada pada `storage/app/private/demo-input/manifest.json`; manifest bukan hasil analisis model. Di komputer lain, unduh PDF melalui halaman arXiv sebelum memutus internet.

| Berkas / sumber | Judul asli | Penulis / tahun |
| --- | --- | --- |
| [2509.00167](https://arxiv.org/abs/2509.00167) | Pilot Study on Generative AI and Critical Thinking in Higher Education Classrooms | W. F. Lamberti, S. R. Lawrence, D. White, S. Kim, S. Abdullah / 2025 |
| [2507.00181](https://arxiv.org/abs/2507.00181) | ChatGPT produces more “lazy” thinkers: Evidence of cognitive engagement decline | Georgios P. Georgiou / 2025 |
| [2505.24126](https://arxiv.org/abs/2505.24126) | How Students (Really) Use ChatGPT: Uncovering Experiences Among Undergraduate Students | Tawfiq Ammari, Meilun Chen, S M Mehedi Zaman, Kiran Garimella / 2025 |
| [2310.03192](https://arxiv.org/abs/2310.03192) | Generative AI in the Classroom: Can Students Remain Active Learners? | Rania Abdelghani, Hélène Sauzéon, Pierre-Yves Oudeyer / 2023 |
| [2507.00007](https://arxiv.org/abs/2507.00007) | Integrating Universal Generative AI Platforms in Educational Labs to Foster Critical Thinking and Digital Literacy | Vasiliy Znamenskiy, Rafael Niyazov, Joel Hernandez / 2025 |

Dokumen arXiv dapat berupa preprint. Keberadaan PDF bukan bukti penelaahan sejawat. Dalam mode offline, metadata eksternal tetap `metadata_unverified`.

Upload biasa memberi judul sementara dari nama berkas dan penulis/tahun kosong; aplikasi tidak mengarang metadata. Tabel ini berasal dari manifest persiapan. Jangan mengklaim aplikasi otomatis mengekstrak semua metadata tersebut dari PDF. Jika demonstrasi memakai metadata yang diimpor dari manifest, nyatakan langkah persiapan itu secara terpisah.

## Demo FP pada antarmuka terkini

Siapkan aplikasi dengan **Mulai ResearchMate.cmd**. Tunggu status layanan siap, lalu masuk di [ResearchMate lokal](http://127.0.0.1:8001). Contoh ini memakai proyek 5 pada instalasi demo. Buka hasil yang sudah tersimpan agar audiens tidak perlu menunggu inferensi. Gunakan **Matikan ResearchMate.cmd** sesudah presentasi.

| Waktu | Aksi yang diperlihatkan | Inti penjelasan |
| --- | --- | --- |
| 0:00–0:30 | Buka **Detail penelitian** di [proyek demo](http://127.0.0.1:8001/projects/5). | Apa pengaruh AI generatif pada pembelajaran dan berpikir kritis di perguruan tinggi? |
| 0:30–1:00 | Tunjukkan **Cari OpenAlex** di bagian atas, lalu kembali ke **Koleksi literatur**. | Pratinjau belum menyimpan artikel. Peneliti dapat memasukkan artikel ke koleksi atau mengunggah PDF. Pencarian daring memerlukan internet. |
| 1:00–1:45 | Buka **Rencana penelitian**, lalu pilih judul artikel. Tunjukkan analisis dan bukti pendukung. | Model membaca teks terindeks secara bertahap. Tunjukkan jenis artikel Naqvi di halaman pertama. Artikel opini memuat pandangan penulis. |
| 1:45–2:30 | Bandingkan metode dan sampel Roy–Jony dan Zhang–Adnan pada [matriks](http://127.0.0.1:8001/projects/5#project-matrix). | Penelitian pertama memakai wawancara dengan 12 mahasiswa di Bangladesh. Penelitian kedua memakai kuesioner dari 320 mahasiswa. Tunjukkan sumber setiap angka. |
| 2:30–3:30 | Buka **Tinjauan pustaka**, pilih draf, telusuri satu nomor bukti hingga ke halaman PDF. | Jelaskan hubungan antartemuan dan satu batas kesimpulan. Perlihatkan riwayat draf serta unduhan PDF dan Word. |
| 3:30–4:10 | Buka **Percakapan**. Tanyakan “Berapa konsumsi listrik setiap peserta dalam kWh menurut koleksi ini?” | Respons yang aman menyatakan kekurangan bukti. Untuk pertanyaan faktual, periksa apakah rujukan mendukung isi jawaban. |
| 4:10–5:00 | Perlihatkan penilaian klaim pada draf dan hasil pengujian percakapan secara terpisah. | Bedakan kecocokan teks, cakupan artikel, waktu respons, dan ketepatan makna. Dua penilai perlu memeriksa isi secara mandiri. |

Gunakan [protokol evaluasi](evaluation/README.md) untuk mengulang pengujian. Satu kelompok pertanyaan yang diulang mengukur konsistensi. Laporkan juga kegagalan dan jumlah penilai yang selesai. Jangan memasukkan nama atau skor simulasi.

Pada proyek baru, pilih beberapa artikel yang PDF-nya sudah terindeks, lalu jalankan analisis pilihan. Setelah selesai, periksa hasil setiap artikel sebelum membuat draf. Bila koleksi berubah, perbarui draf agar cakupannya sesuai dengan sumber terbaru. Riwayat menyimpan versi sebelumnya.

## Konteks pengujian historis

Lima PDF pada catatan 9 Oktober berbeda dari empat PDF proyek demo FP. Perangkat uji historis memiliki RAM sekitar 16 GB dan RTX 3050 Ti 4 GB. Konteks saat itu 8192 token dan batas waktu HTTP 300 detik. Alur enam agen dalam catatan lama menggambarkan pengujian saat itu.

## Batas yang harus dijelaskan

`AnalysisAgent` membaca seluruh teks PDF terindeks melalui batch maksimal **12 chunk atau 14.400 karakter**. Chat mengambil cuplikan relevan dari Qdrant. Sintesis/celah mandiri memakai sumber pilihan atau analisis tersimpan dengan batas masukan 40.000 karakter. Hasil, tabel, dan angka tetap perlu diperiksa langsung. OCR belum tersedia. Konteks dan koleksi terbatas tidak mendukung klaim universal tentang seluruh literatur.

Metadata upload dapat tetap berupa nama file, dan bibliografi offline belum diverifikasi eksternal. Model kecil dapat gagal schema atau menghasilkan sintesis yang perlu revisi; aplikasi menyimpan error dan status bukti tanpa hasil sukses buatan.

Pada analisis nyata artikel pertama, tiga kutipan cocok dengan chunk, tetapi tujuan dan temuan masih memerlukan koreksi atribusi: sebagian temuan dari pengantar tentang studi lain tercampur dengan hasil pilot yang dianalisis. Output asli dipertahankan dalam jejak eksekusi. Prompt lalu diperjelas untuk membedakan hasil artikel sendiri dari literatur yang dikutip. Label **“Kutipan cocok — tinjau makna”** menjelaskan bahwa lolos pemeriksaan teks belum berarti seluruh isi analisis benar secara ilmiah; periksa setiap temuan pada sumber aslinya.

Percakapan awal gagal karena kutipan literal diubah model; pesan gagal tetap tersimpan. Jalur chat akhir memakai schema `citations: [{chunk_id}]`. Server menerima hanya ID dari retrieval proyek dan menyalin teks chunk asli sebagai kutipan; model tidak mentranskripsikan kutipan. Dua jawaban berikutnya selesai. Sumber yang sah tetap tidak membuktikan bahwa setiap penafsiran dalam jawaban tepat.

## Catatan eksekusi akhir

| Bukti | Status yang dicatat |
| --- | --- |
| Identitas dan waktu | Proyek 1, run 1; mode offline; selesai 9 Oktober 2026 pukul 22:02 +07 |
| PDF nyata dan manifest asal | Lima dokumen diunggah melalui UI; metadata asli diimpor dari manifest persiapan, tetap `metadata_unverified` |
| Ollama nyata | Chat JSON dan embedding lulus; panjang embedding 1024 |
| Indeks lima PDF melalui aplikasi | Proyek 1: 5 indexed, 78 halaman, 338 chunk, semua 1024 dimensi |
| Pemilihan artikel dan analisis | Lima artikel dipilih melalui GUI; lima analisis selesai setelah timeout diubah ke 300 detik. Tahap analisis pemulihan selesai 21:36:40, sekitar 7 menit 39 detik |
| Analisis artikel pertama | Tersimpan dengan tiga kutipan cocok; atribusi tujuan/temuan masih perlu tinjauan. Output asli dipertahankan, prompt diperjelas |
| Sintesis dan pemulihan | Percobaan lama timeout/truncated; input tahap dipersempit, sintesis berikutnya selesai sekitar 84 detik dan checkpoint lima analisis dipakai kembali |
| Enam agen dan verifikasi | Planner, Discovery, Analysis, Synthesis, ResearchGap, Verification selesai; verifikasi memicu satu siklus revisi sebelum `awaiting_approval` |
| Persetujuan uji fungsi | GUI pada akun penguji 1 mencatat `approved_by=1`, `approved_at=2026-10-09T22:02:06+07:00`, kemudian `completed`; bukan persetujuan ilmiah atas nama pengguna |
| RAG pertanyaan terfokus | Pesan asisten 6 selesai sekitar 23 detik; sumber chunk 1, 2, dan 20 |
| RAG pertanyaan utama demo | Pesan asisten 8 selesai sekitar 21 detik; sumber chunk 1, 302, 7, dan 39 |
| Matriks dan sumber | Lima baris; pencarian menghasilkan satu artikel yang sesuai, urutan tahun diperiksa, halaman bukti chunk 34 dibuka |
| PDF privat melalui GUI | Unduhan 146.082 byte; hash cocok dengan PDF asli |
| Laporan lengkap dan unduhan | Artifact 1/run 1, 32.570 byte; GUI berhasil mengunduh Markdown, hash sama dengan artifact privat |
| Monitor dan console | Desktop 1440×1000, lebar dokumen 1425 tanpa overflow; enam kartu agen selesai, run selesai, revisi 1/2; console warning/error kosong |

Laporan historis dapat [diunduh melalui aplikasi](http://127.0.0.1:8000/projects/1/reports/1) setelah masuk sebagai pemilik proyek. SHA-256 unduhan dan artifact privat identik:

```text
84BDD1E01CC1583FE4AA94D6B4465516877AEA4969AC37C8239C113CA1299B3C
```

Laporan mencantumkan status run `completed`, rencana, metadata dan statusnya, lima analisis, sintesis, kandidat celah, status klaim/kutipan, catatan verifikasi, serta batas konteks dan tinjauan makna. Kegagalan awal tetap tersimpan; status selesai tidak menghapus temuan yang perlu diperiksa.

![Monitor demo setelah enam agen selesai dan persetujuan uji fungsi](screenshots/demo-completed-desktop.jpg)

Catatan ini membuktikan alur lokal dan asal berkas. Metadata preprint serta atribusi temuan tetap memerlukan penilaian pengguna sebelum dipakai sebagai hasil akademik.
