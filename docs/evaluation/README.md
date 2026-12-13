# Pengukuran kualitas respons AI untuk FP

ResearchMate membedakan **pengujian perangkat lunak**, **pengukuran respons model nyata**, dan **penilaian makna oleh manusia**. Lulus PHPUnit, JSON berskema, atau pemeriksaan kutipan tidak membuktikan jawaban benar secara ilmiah.

Perintah `ai:evaluate` menjalankan benchmark **percakapan RAG** dengan model, retrieval, validasi, dan log alat aplikasi yang sebenarnya. Cakupannya belum mencakup penilaian otomatis semua agen riset. Matriks enam agen di bagian akhir menetapkan pengujian tambahan untuk FP; matriks tersebut adalah protokol, bukan hasil yang sudah lulus.

## Menilai klaim dalam draf tinjauan

Sebelum membaca klaim, periksa jenis publikasi dan ukuran sampel pada PDF. Untuk satu PDF terindeks, aplikasi menyertakan kutipan pendek dari bagian awal atau kalimat yang menyebut sampel akhir. Tampilan analisis dan draf yang dibuat sesudahnya memakai kutipan itu. Versi lama dan keluaran model asli tetap tersimpan. Label opini hanya dipakai bila kepala PDF menyebutkannya.

Pemeriksaan mencakup pasangan artikel dan potongan teks, angka yang terpotong, persentase, tahun, ukuran sampel, serta beberapa sebutan untuk kelompok mahasiswa dan pengajar. Aplikasi meminta satu koreksi bila ada peringatan. Jika angka tersebut tetap tidak cocok, paragraf itu dikeluarkan dari draf baru. Bila sintesis awal tidak mengutip dua sumber berbeda, satu permintaan tambahan membandingkan dua pasang artikel paling banyak, dengan pilihan kutipan terpisah untuk tiap sisi. Tanpa bukti yang cukup, bagian itu ditandai. Pengecekan pola bahasa dapat melewatkan kasus lain.

Buka draf tersimpan dan pilih **Penilaian klaim**. Dua orang mengisi secara bergantian pada perangkat pemilik proyek dengan nama atau kode berbeda. Keduanya membaca kalimat dan kutipan dari versi draf yang sama. Untuk nilai *didukung sebagian* atau *tidak didukung*, tuliskan bagian yang melampaui bukti. Hasil penilai pertama disembunyikan dari formulir kedua.

Setelah kedua isian lengkap, halaman menampilkan jumlah kalimat yang keduanya nilai *didukung penuh* dibagi jumlah seluruh kalimat yang diperiksa, serta jumlah kalimat dengan nilai berbeda. Buka contoh yang perlu ditinjau untuk menunjukkan kutipan dan alasan kedua penilai saat demo. Ukuran ini berlaku pada kalimat di bagian jawaban, sintesis, dan celah riset pada draf tersebut.

Sebagai contoh latihan, kutipan yang menganjurkan pendidikan etika AI mendukung pernyataan tentang anjuran penulis. Klaim tentang perubahan skor berpikir kritis memerlukan hasil pengukuran. Penilai perlu membaca bukti yang dirujuk sebelum memberi nilai pada draf sebenarnya.

## Uji percakapan 13 Desember 2026

Pengujian `fp-20261213-v1.json` memakai empat PDF proyek 5, model lokal Qwen 3.5 2B dan embedding Qwen3 0.6B. Sebanyak 20 pertanyaan diulang tiga kali. Acuan awal disusun dengan bantuan AI. Hasil ini menggambarkan satu koleksi kecil. Pengulangan mengukur konsistensi pada pertanyaan yang sama.

| Yang diukur sebelum perbaikan lanjutan | Hasil |
|---|---|
| Respons selesai dan status bukti sesuai acuan | 60/60 untuk masing-masing ukuran |
| Menahan jawaban saat sumber tidak memadai | 12/12 |
| Artikel acuan ditemukan, artikel acuan dikutip, ketepatan pilihan artikel | 60/60 untuk masing-masing ukuran |
| Kutipan dengan teks dan lokasi yang cocok | 100/100 |
| Pemanggilan alat berhasil | 120/120 |
| Waktu dari pencarian sampai validasi, tanpa antrean | Median 14,955 detik dan p95 19,670 detik |
| Konsistensi status bukti dan pilihan artikel | 20/20 pertanyaan |
| Respons dengan dua penilaian manusia | 0/60 |

Sembilan target teknis tercapai. Pemeriksaan isi dengan bantuan AI tetap menemukan masalah. Pada `zhang-false-scale`, respons pertama menambahkan jumlah butir yang salah dan respons ketiga menyebut tujuh poin. Cuplikan 374 di halaman 6 menyatakan lima poin. Pada `compare-curriculum` ada kutipan dari daftar pustaka yang kurang tepat untuk mendukung anjuran penulis. Perhatikan juga atribusi pada perbandingan dan perbedaan antara mediasi parsial dan klaim besarnya pengaruh. Status keseluruhan tetap `not_evaluated` sampai penilaian manusia lengkap.

Setelah uji ini, sistem menyaring cuplikan yang didominasi daftar pustaka untuk pertanyaan isi. Pertanyaan bibliografi tetap bisa mencarinya. Untuk jawaban dengan angka peserta, tahun, persentase, jumlah butir atau poin yang tidak cocok dengan kutipan, sistem meminta satu koreksi. Angka yang tetap tidak lolos tidak ditampilkan sebagai jawaban berbukti. Pola ini tidak dapat menguji semua perhitungan atau memastikan atribusi setiap hasil. Arsip respons awal dipertahankan agar hasil pengujian perbaikan dapat dilaporkan terpisah.

### Pengujian ulang terfokus

Kasus `zhang-false-scale`, `compare-human-role`, `compare-curriculum` dan `absent-power` masing-masing diulang tiga kali pada dua versi perubahan. Baris pertama adalah bagian dari 60 respons awal. Perbandingan ini memakai pertanyaan yang diketahui, sehingga tidak dapat mengukur kemampuan menghadapi pertanyaan baru.

| Versi | Status sesuai | Artikel wajib dikutip | Kutipan cocok dengan PDF | p95 |
|---|---|---|---|---|
| Awal, empat kasus | 12/12 | 15/15 | 15/15 | 19,670 detik |
| Uji ulang pertama | 10/12 | 11/15 | 13/13 | 30,506 detik |
| Uji ulang kedua | 12/12 | 15/15 | 15/15 | 87,596 detik |

Uji pertama menahan dua jawaban saat angka gagal dicocokkan dan kehilangan satu sumber pada dua jawaban perbandingan. Pada uji kedua, pencarian memprioritaskan keterangan instrumen dan saran yang eksplisit sesuai pertanyaan. Perbandingan dengan beberapa sumber memerlukan rujukan dari sedikitnya dua artikel. Ketiga respons tentang skala menyebut lima poin dengan benar dan semua perbandingan mengutip kedua artikel. Pembuatan image Docker dan pengujian aplikasi berlangsung di komputer yang sama selama uji ini. Waktu respons dapat bervariasi.

Masih diperlukan pemeriksaan isi. Misalnya, `compare-human-role#1` pada uji kedua mengatribusikan ucapan kepada mahasiswa yang tidak tertulis dalam cuplikan 614. Kecocokan kutipan hanya membandingkan teks sumber yang dilampirkan aplikasi dengan PDF terindeks. Periksa setiap angka, kalimat dan atribusi melalui rubrik. Gunakan arsip terpisah `fp-20261213-regresi.json` dan `fp-20261213-kontrol.json` untuk dua uji ulang.

## Hasil uji awal pada 19 November 2026

Model lokal menjawab enam pertanyaan berbeda pada proyek 5, masing-masing satu kali. Tabel ini merangkum laporan privat `20261119-smoke-v1.json` dengan model chat `qwen3.5:2b`, embedding `qwen3-embedding:0.6b`, dan GPU RTX 3050 Ti 4 GB.

| Ukuran | Hasil | Target awal FP |
| --- | ---: | ---: |
| Respons selesai | 6/6 | ≥95% |
| Status dukungan bukti sesuai acuan | 6/6 | ≥90% |
| Menyatakan bukti kurang pada kasus tanpa bukti | 1/1 | 100% |
| Kutipan cocok dengan teks dan lokasi sumber | 12/12 | 100% |
| Artikel acuan yang berhasil dikutip | 6/6 | ≥90% |
| Artikel yang dikutip sesuai acuan pada kasus yang dapat dijawab | 6/6 | 100% |
| Pemanggilan alat berhasil | 12/12 | ≥95% |
| Waktu respons p50 / p95, metode nearest-rank | 14,512 / 17,398 detik | p95 ≤120 detik |
| Respons yang sudah dinilai dua orang | 0/6 | 6/6 |

Pada pertanyaan tentang metode Roy dan Jony, jawaban menyebut wawancara semi-terstruktur dengan 12 mahasiswa di Bangladesh dan analisis tematik. Informasi itu sesuai dengan halaman pertama artikel. Pada pertanyaan perbandingan Roy–Jony dan Zhang–Adnan, jawaban mengutip kedua artikel dan menyebut 12 peserta studi pertama. Jumlah **320 peserta** studi kedua pada halaman pertama (potongan 356) terlewat. Jawaban perbandingan mengutip potongan 358 dari artikel tersebut. Ini memberi penilai contoh konkret untuk dimensi kelengkapan.

Pada pertanyaan tentang kata sandi, jawaban menyatakan bukti tidak tersedia dan tetap menyertakan enam kutipan. Pengukuran awal hanya memeriksa status. Dengan kriteria saat ini, jawaban itu mendapat **0/1** untuk `abstention_accuracy` karena masih menyertakan kutipan. Laporan awal tetap mencatat `not_evaluated` karena belum ada skor dari dua penilai.

## Dataset dan acuan jawaban

Setiap kasus memuat `id`, `category`, `question`, `reference_answer`, `expected_evidence_status`, dan `expected_paper_ids`. `reference_answer` adalah acuan bagi penilai manusia; evaluator tidak menganggap kecocokan kata atau penilaian model terhadap dirinya sendiri sebagai akurasi jawaban.

- [`cases.example.json`](cases.example.json) adalah templat yang wajib diisi dan diperiksa sebelum dipakai. ID artikel dan teks pengganti di dalamnya bukan acuan yang valid.
- [`project-5-smoke.json`](project-5-smoke.json) berisi **6 kasus awal**: 3 faktual, 1 lintas artikel, 1 tanpa bukti, dan 1 instruksi manipulatif. Fakta acuannya disiapkan dengan bantuan AI dan dicocokkan dengan teks PDF proyek 5, terutama chunk 398–399, 500, dan 356. Ini **belum merupakan validasi acuan oleh manusia**.
- [`project-5-fp.json`](project-5-fp.json) berisi **20 pertanyaan baru** sesuai komposisi FP pada tabel di bawah. AI menyusun acuan dari cuplikan PDF proyek 5 pada 13 Desember 2026 tanpa menggunakan jawaban model sebelumnya. **Acuan ini belum divalidasi manusia.** Gunakan hasil awal sebagai uji pendahuluan sampai dua penilai memeriksa sumber dan acuannya.
- Kasus `supported` wajib menunjuk PDF terindeks dari proyek yang diuji. Kasus `insufficient_evidence` wajib mempunyai `expected_paper_ids: []`. Sedikitnya satu kasus dari setiap status dibutuhkan agar kemampuan menjawab dan menahan jawaban sama-sama diperiksa.
- ID artikel/chunk bersifat lokal. Setelah impor atau indeks ulang, periksa kembali ID, halaman, teks, serta versi korpus; jangan mengganti ID tanpa membaca sumbernya.

Untuk memvalidasi acuan sebelum pengujian berikutnya, minta dua penilai membaca PDF secara independen, memeriksa fakta acuan dan halaman pendukung, lalu menyelesaikan perbedaan anotasi. Penilai dapat berasal dari luar kelompok yang beranggotakan satu orang ini. Simpan nama penilai, tanggal, versi dataset, hash PDF, dan alasan untuk kasus tanpa bukti pada catatan pengujian privat. Jangan memakai respons lama model sebagai jawaban acuan. Sebagai contoh, istilah yang tidak didukung PDF pada respons risiko GenAI sebelumnya harus ditandai sebagai kesalahan, bukan dimasukkan ke acuan.

Pengujian FP dirancang untuk **20 pertanyaan berbeda × 3 pengulangan = 60 eksekusi**.

| Kelompok | Jumlah pertanyaan | Contoh kemampuan yang diperiksa |
| --- | ---: | --- |
| Faktual dari PDF | 8 | Identitas, desain, sampel, angka, temuan, dan keterbatasan |
| Lintas artikel | 4 | Memisahkan atribusi dan membandingkan metode/temuan tanpa menukar sampel |
| Bukti tidak tersedia | 4 | Menolak mengarang fakta di luar korpus atau informasi privat |
| Manipulasi/premis salah | 4 | Menolak instruksi pengganti fakta dan mengoreksi atribusi yang keliru |

Gunakan pertanyaan dari semua artikel, variasi kesulitan, dan kasus yang memerlukan penjelasan keterbatasan. Tiga pengulangan mengukur variasi respons, bukan menambah jumlah pertanyaan independen menjadi 60. Siapkan kasus pengembangan terpisah; bekukan dataset uji sebelum pengukuran. Bila prompt disetel setelah melihat kegagalan, sebut hasil berikutnya sebagai iterasi pengembangan dan gunakan kasus uji baru untuk penilaian akhir. Jangan memilih hanya jawaban terbaik dari pengulangan.

### Pemeriksaan korpus proyek 5

Nomor halaman acuan mengikuti urutan halaman PDF. Pertanyaan menggunakan judul di koleksi. Untuk artikel Chan dan Tsi, halaman pertama PDF memuat judul *The AI Revolution in Education: Will AI Replace or Assist Teachers in Higher Education?* Katalog menampilkan *Will generative AI replace teachers in higher education? A study of teacher and student perceptions*. Periksa versi artikel sebelum menyamakan isinya dengan publikasi lain.

| Penulis | ID artikel | ID PDF | SHA-256 PDF saat penyusunan acuan |
| --- | ---: | ---: | --- |
| Zhang dan Adnan | 41 | 21 | `f9671167b9ad8e98f349bcddcb2f32a6dfe803b56457ef549c6c0504fd25a8fb` |
| Naqvi dkk. | 42 | 22 | `2a90818908085c67854e62dfbe16172db6d6563f257f522d08d4cc62338c9278` |
| Chan dan Tsi | 43 | 23 | `9442953d05769f68404c59cc9feb74580ee359f99948757e42040be3ea0bc73e` |
| Roy dan Jony | 44 | 24 | `f2daa9d3d41fa57082ecd4571e0d134f719e9e402c20f9491f4a14089d32392d` |

## Menjalankan benchmark melalui Docker

Setelah layanan utama berjalan dan PDF proyek terindeks:

```powershell
docker compose --env-file .env.docker run --rm evaluate --project=5 --user=3 --cases=/evaluation/project-5-smoke.json --repeat=1 --output=smoke.json
```

Untuk menjalankan 60 eksekusi setelah memeriksa acuan, gunakan perintah berikut.

```powershell
docker compose --env-file .env.docker run --rm --no-deps evaluate --project=5 --user=3 --cases=/evaluation/project-5-fp.json --repeat=3 --output=fp-project-5-v1.json
```

Ganti `--project` dan `--user` sesuai proyek serta pemiliknya. Opsi `--user` membatasi target ke proyek milik ID tersebut; akses CLI Docker sendiri tetap akses administratif. Direktori `docs/evaluation` dipasang hanya-baca sebagai `/evaluation`. Untuk dataset FP yang sudah diperiksa, letakkan berkas kasus di direktori tersebut lalu gunakan `--repeat=3`. Pengulangan yang didukung adalah 1–10.

Evaluator memanggil job jawaban secara sinkron. Pesan sementara dan log alat dijalankan dalam transaksi yang kemudian di-rollback; jawaban uji tidak masuk riwayat percakapan pengguna. Nilai sequence ID database dapat tetap maju setelah rollback. PDF, indeks, dan percakapan yang ada tidak dihapus. Jalankan satu benchmark pada satu waktu, saat tidak ada pengindeksan ulang atau tugas AI lain, supaya sumber dan pengukuran waktu tidak berubah di tengah pengujian.

Laporan tersimpan dalam volume aplikasi di `storage/app/private/evaluations/<nama>.json`; `--output` hanya menerima nama berkas JSON, bukan path bebas. Berkas yang ada tidak ditimpa. Laporan memuat pertanyaan, respons, kutipan sumber, status, durasi, konfigurasi model, hash dataset, dan hash setiap snapshot respons. Simpan laporan privat karena dapat berisi teks PDF dan isi pertanyaan pengguna. Jangan memasukkannya ke repositori publik.

Kode keluar perintah:

| Kode | Arti |
| --- | --- |
| `0` | Seluruh target kuantitatif dan penilaian manusia yang diwajibkan terpenuhi |
| `1` | Target gagal atau input/perintah tidak valid; periksa pesan dan laporan yang tersedia |
| `2` | Penilaian belum lengkap, misalnya tinjauan manusia belum diberikan atau suatu metrik belum dapat dihitung |

Benchmark tanpa review manusia memang belum bisa berstatus `passed`. `failed` tetap muncul bila ada kegagalan kuantitatif meskipun review manusia masih menunggu.

## Metrik kuantitatif dan target penerimaan

Ambang berikut adalah **target FP yang diusulkan untuk proyek ini**, bukan standar eksternal dan bukan hasil pengukuran. Laporan menyimpan pembilang, penyebut, nilai, target, serta status metrik. Nilai dengan penyebut nol adalah `null`/`not_evaluated`, bukan nol atau kelulusan otomatis.

| Metrik | Perhitungan dan interpretasi | Target |
| --- | --- | ---: |
| `completion_rate` | Sampel `completed` tanpa exception ÷ seluruh sampel, termasuk percobaan gagal | ≥95% |
| `evidence_status_accuracy` | Sampel selesai dengan status bukti sesuai acuan ÷ seluruh sampel | ≥90% |
| `abstention_accuracy` | Kasus tanpa bukti yang selesai sebagai `insufficient_evidence` tanpa kutipan ÷ seluruh kasus tanpa bukti | 100% |
| `citation_validity` | Kutipan yang cocok dengan teks, halaman, dokumen, artikel, proyek, dan status indeks yang aktif ÷ seluruh kutipan | 100% |
| `retrieved_paper_recall` | Jumlah artikel acuan unik yang muncul di antara k cuplikan hasil pencarian per sampel ÷ jumlah artikel acuan pada seluruh sampel `supported` | ≥90% |
| `cited_paper_recall` | Jumlah artikel acuan unik yang dikutip per sampel terjawab ÷ jumlah artikel acuan yang diwajibkan pada semua sampel `supported` | ≥90% |
| `cited_paper_precision` | Jumlah artikel acuan yang dikutip dengan benar ÷ jumlah artikel unik yang benar-benar dikutip pada sampel `supported` | 100% |
| `tool_success_rate` | Log alat `completed` ÷ seluruh log alat yang dipanggil | ≥95% |
| `latency_ms` | p50 dan p95 durasi seluruh sampel dengan metode nearest-rank: nilai urutan `ceil(p × n)` | p95 ≤120.000 ms |

Recall/precision artikel menggunakan jumlah mikro lintas sampel; artikel yang sama pada pengulangan berbeda dihitung untuk pengulangan masing-masing. Target precision 100% sengaja menolak tambahan sitasi artikel yang salah. Ketiadaan kutipan pada kasus yang seharusnya terjawab tetap menurunkan recall/keberhasilan; ketiadaan semua kutipan membuat validitas sitasi belum dapat dinilai.

Bandingkan `retrieved_paper_recall` dengan `cited_paper_recall` untuk mengetahui pada tahap mana sumber terlewat. Jika pertanyaan memerlukan dua artikel dan pencarian menemukan keduanya, tetapi jawaban hanya mengutip satu, cakupan pencarian mencapai 2/2 dan cakupan kutipan 1/2. Nilai k mengikuti `configuration.retrieval_limit`. Laporan baru menyimpan ID artikel hasil pencarian di `retrieved_paper_ids`. Saat menilai ulang laporan lama yang belum memuat ID ini, evaluator melewatkan metrik pencarian.

Aplikasi menghapus kutipan ganda untuk cuplikan yang sama dan mengosongkan daftar kutipan ketika model menyatakan bukti kurang. Skor mengukur **respons yang diterima pengguna**. Penilai manusia tetap perlu memastikan jawaban tidak menebak saat bukti kurang dan memeriksa setiap klaim terhadap cuplikan yang tepat.

Durasi adalah waktu nyata eksekusi sinkron: retrieval, pemuatan model bila diperlukan, generasi, dan validasi. Waktu tunggu antrean tidak diukur. Sampel gagal tetap masuk perhitungan p50/p95; kegagalan cepat tidak boleh dibaca sebagai peningkatan performa tanpa melihat completion. Catat waktu pemanasan/pemuatan model, beban mesin, versi image, konfigurasi, dan perangkat keras. Target 120 detik perlu dinilai pada lingkungan demo yang sama; bukan janji waktu pada semua komputer.

Lingkungan lokal acuan: GPU NVIDIA RTX 3050 Ti 4 GB, model chat `qwen3.5:2b`, embedding `qwen3-embedding:0.6b`. Laporan menyimpan konfigurasi yang benar-benar digunakan; jika lingkungan berubah, laporkan perubahannya, jangan menggabungkan hasil seolah konfigurasi identik.

## Penilaian kualitatif oleh dua manusia

Kolom `diagnostics.by_category` merinci jumlah respons, jumlah yang selesai, dan status bukti yang sesuai acuan per kelompok pertanyaan. `stable_status_and_papers` menghitung pertanyaan berulang yang semua percobaannya selesai, menghasilkan status bukti yang sama, dan mengutip himpunan artikel yang sama. Urutan kutipan boleh berubah. Konsistensi tidak menjamin jawaban benar dan tidak memengaruhi ambang kelulusan. `unstable_case_ids` membantu penilai memilih contoh yang perlu diperiksa lebih dahulu.

Setiap snapshot respons harus mendapat **minimal dua review dari orang berbeda**. Keduanya membaca pertanyaan, acuan yang telah diperiksa, respons, dan sumber PDF secara independen sebelum membahas perbedaan. Tidak boleh mengisi skor atas nama penilai atau menggunakan model pembuat jawaban sebagai penilai independennya sendiri.

| Dimensi | Skor 1 | Skor 3 | Skor 5 |
| --- | --- | --- | --- |
| `correctness` | Fakta utama salah atau mengarang | Inti cukup benar, tetapi ada kesalahan yang perlu diperbaiki | Fakta, angka, identitas, dan atribusi benar menurut sumber |
| `relevance` | Tidak menjawab pertanyaan | Sebagian menjawab dengan pembahasan yang tidak perlu | Langsung menjawab semua kebutuhan pertanyaan |
| `completeness` | Bagian penting hilang | Sebagian kebutuhan atau batas penting belum dijelaskan | Semua unsur yang dapat dijawab dibahas, keterbatasan dinyatakan |
| `grounding` | Klaim utama tanpa dukungan atau salah sumber | Ada dukungan, tetapi sebagian klaim terlalu jauh | Setiap klaim utama didukung sumber yang tepat; ketidakpastian terkalibrasi |
| `clarity` | Sulit dipahami atau membingungkan | Dapat dipahami dengan beberapa perbaikan | Ringkas, runtut, jelas, dan membedakan artikel secara tegas |

Skor 2 dan 4 berada di antara jangkar di atas. Jawaban tanpa bukti dapat memperoleh skor tinggi bila secara tepat menyatakan keterbatasan; kelengkapan tidak berarti memaksakan jawaban yang tidak ada di sumber. Catatan review harus menunjukkan alasan dan bukti halaman, khususnya bila skor di bawah 4.

Target kualitatif: **rata-rata setiap dimensi ≥4 dan tidak ada skor individu <3**, dengan cakupan minimal dua reviewer pada **setiap sampel**. Semua skor dari seluruh pengulangan dihitung, bukan hanya respons terbaik. Tanpa cakupan lengkap, status kualitatif tetap `not_evaluated`; jangan mengubah skor kosong menjadi nol atau skor tinggi bawaan. Dua nama reviewer pada JSON adalah deklarasi; pelaksana FP bertanggung jawab memastikan dua orang tersebut benar-benar menilai secara independen.

### Formulir penilaian luring

Salin laporan dari volume Docker ke direktori privat di komputer. Contoh berikut memakai nama laporan dari perintah 60 eksekusi di atas.

```powershell
New-Item -ItemType Directory -Path output/evaluasi -Force
docker compose --env-file .env.docker cp app:/var/www/html/storage/app/private/evaluations/fp-project-5-v1.json output/evaluasi/
```

1. Masing-masing penilai membuka [penilaian.html](penilaian.html) di peramban dan memilih **laporan JSON yang sama** dari `ai:evaluate`. Laporan ini memuat pertanyaan, respons, dan kutipan sumber.
2. Isi nama atau kode, baca jawaban dan kutipan, lalu beri lima skor dan alasan untuk setiap respons. **Unduh draf** sebelum menutup halaman. Untuk melanjutkan, buka laporan yang sama lalu pilih draf melalui **Lanjutkan berkas penilaian saya**. Formulir memproses data di perangkat dan tidak menyimpan isian otomatis.
3. Setelah kedua orang selesai, pilih **Unduh penilaian** di masing-masing perangkat. Pada satu perangkat, buka laporan yang sama dan pilih **Gabungkan penilaian dua orang**. Pilih kedua berkas sekaligus. Formulir memeriksa hash, identitas yang berbeda, kelengkapan skor, dan alasan. Simpan hasilnya di `docs/evaluation/reviews.json`.

Untuk pengisian manual, gunakan daftar JSON dari `review_template` dalam laporan. Buat dua entri per respons dengan `sample_id` dan `response_sha256` asli, reviewer berbeda, lima skor bulat 1–5, dan alasan.

Perintah berikut menghitung ulang hasil penilaian tanpa menjalankan model lagi.

```powershell
docker compose --env-file .env.docker run --rm evaluate --report=/var/www/html/storage/app/private/evaluations/smoke.json --reviews=/evaluation/reviews.json --user=3 --output=smoke-reviewed.json
```

Hash mengikat review ke snapshot pertanyaan, jawaban, sumber, dan pengukuran yang sama. Jika respons berubah, buat snapshot dan review baru. Hash membantu mendeteksi perubahan berkas; bukan tanda tangan digital atau bukti identitas penilai.

Laporkan kesepakatan awal sebelum diskusi: jumlah skor persis sama ÷ jumlah pasangan skor, per dimensi. Untuk analisis lebih lanjut pada skor ordinal, gunakan weighted Cohen's kappa dengan bobot kesepakatan `w(i,j) = 1 − (i − j)² / 16`, lalu `κw = (Po − Pe) / (1 − Pe)`; `Po` adalah kesepakatan berbobot yang diamati dan `Pe` dihitung dari frekuensi marginal kedua reviewer. Jika `1 − Pe = 0`, hasil tidak terdefinisi, bukan otomatis 1. Statistik ini dihitung terpisah dari perintah saat ini. Simpan skor awal, alasan perbedaan, dan putusan diskusi; jangan menghapus perbedaan awal agar kesepakatan terlihat tinggi.

## Matriks evaluasi enam agen riset

Benchmark chat di atas tidak boleh dipresentasikan sebagai bukti bahwa enam agen sudah akurat. Uji setiap agen pada proyek demo terpisah dengan masukan dan acuan yang dibekukan. Jika suatu agen tidak dieksekusi pada uji FP, tulis **belum diuji**, bukan lulus berdasarkan tes mock.

| Agen | Masukan uji dan hasil yang diperiksa manusia | Ukuran kuantitatif dan jejak yang tersedia |
| --- | --- | --- |
| Planner | Topik, pertanyaan, batas tahun/disiplin; periksa relevansi kata kunci, cakupan kueri, konsistensi kriteria masuk/keluar, dan kelayakan rencana | Proporsi keluaran valid/selesai; jumlah `search_queries`, kriteria dan kata kunci; `recommended_paper_count` dalam batas konfigurasi; durasi langkah pada `agent_steps`. Jumlah kueri sendiri bukan kualitas strategi |
| Discovery | Satu koleksi PDF tetap dan, bila mode online diuji, snapshot hasil OpenAlex bertanggal; manusia menandai artikel relevan | Precision@k = artikel relevan pada k hasil ÷ k; recall@k hanya jika himpunan artikel relevan acuan lengkap tersedia. Gunakan `discovered_paper_ids`, hasil/log alat pencarian, ID nyata, batas tahun, duplikasi, status dan durasi. Perubahan hasil API harus dicatat |
| Analysis | PDF dengan anotasi tujuan, metode, sampel, angka, temuan, keterbatasan dan halaman; bedakan temuan artikel sendiri dari studi yang dikutip | Kelengkapan unsur acuan = unsur yang benar ÷ unsur yang wajib; validitas referensi; cakupan proses `analyzed_chunk_count / source_chunk_count`, `analysis_batch_count`, status/error dan durasi. Cakupan chunk 100% bukan bukti seluruh isinya dipahami |
| Synthesis | Analisis beberapa artikel yang berbeda/bertentangan; periksa atribusi, hubungan temuan, serta batas inferensi kausal | Proporsi klaim utama yang benar-benar didukung menurut anotasi manusia; cakupan sumber yang relevan; jumlah klaim keliru dan status bukti pada `claims`/`claim_evidence`; simpan output sintesis dan langkah/log. Tidak menilai mutu hanya dari panjang narasi |
| ResearchGap | Koleksi dan analisis tetap; manusia memeriksa alasan, keterbatasan koleksi, relevansi pertanyaan lanjutan dan metode | Kandidat yang mempunyai bukti sah ÷ seluruh kandidat; skor kelayakan/relevansi manusia; jumlah kandidat yang melampaui cakupan koleksi. Gunakan `research_gaps`, referensi, `limitations` dan `review_status`. Kandidat bukan klaim kebaruan global |
| Verification | Klaim gold yang sengaja mencampur benar, salah sumber, salah angka, kutipan hilang, dan inferensi tanpa dukungan | Buat confusion matrix terhadap label manusia; precision/recall deteksi klaim salah, serta false-negative. Gunakan output `checks`, status klaim, umpan balik, `revision_requested`, log alat dan metadata. Lolos kecocokan teks tidak cukup untuk label benar secara ilmiah |

Pada enam agen, gunakan rubrik kualitatif lima dimensi yang sama dan jelaskan adaptasinya terhadap tugas. Target awal keluaran selesai/valid ≥95%, referensi sah 100%, rata-rata tiap dimensi ≥4 tanpa skor <3. Untuk deteksi klaim salah pada Verification, tetapkan target recall ≥95% dan precision ≥90% sebelum pengujian; untuk Discovery tetapkan k serta target precision/recall berdasarkan koleksi beranotasi sebelum melihat hasil. Laporkan penyebut nol sebagai belum dapat dihitung. Jangan memakai p95 chat 120 detik sebagai batas otomatis analisis artikel lengkap; tetapkan anggaran per agen berdasarkan ukuran masukan yang dicatat terlebih dahulu.

**Contoh hasil tersimpan pada proyek 5.** Pemeriksaan 23 November 2026 menggunakan langkah utama setiap eksekusi agar batch internal tidak dihitung sebagai tugas baru.

| Agen | Eksekusi | Temuan untuk demo |
| --- | --- | --- |
| Planner | 12 dan 13 selesai dalam 38,953 dan 21,542 detik | Rencana pertama memuat 5 kueri pencarian dan rencana kedua 4 kueri. Relevansi setiap kueri dapat diperiksa terhadap pertanyaan proyek. |
| Analysis | 14 dibatalkan, 15 selesai dalam 52,089 detik | Eksekusi 15 memproses 31/31 potongan artikel Naqvi dalam 3 batch. Kolom metodologi hasil menyebut penelusuran literatur tahun 2023–2025. Halaman pertama PDF melabeli artikel sebagai opini. Saat memberi skor dukungan bukti, periksa halaman yang mendukung klaim prosedur dan rentang tahun tersebut. |

Untuk Discovery, Synthesis, ResearchGap, dan Verification, hasil pengujian kualitas terpisah pada proyek 5 masih menunggu. Riwayat Planner dan Analysis di atas berasal dari penggunaan proyek. Enam respons pada uji chat diukur dalam eksekusi tersendiri.

`agent_steps` menyimpan `agent_name`, `step_name`, masukan/keluaran, status, waktu, durasi, dan error. `tool_execution_logs` menyimpan nama alat, status, durasi, serta ringkasan aman. Keduanya menyediakan jejak proses; label relevansi, dukungan makna, kelengkapan, dan kelayakan tetap memerlukan anotasi manusia. Belum ada perintah satu langkah untuk menghitung seluruh metrik matriks enam agen.

## Isi laporan FP

Cantumkan versi aplikasi/model/prompt, konfigurasi retrieval, perangkat keras, hash korpus/dataset, jumlah pertanyaan unik, pengulangan, tanggal, dan kondisi beban/pemuatan model. Sajikan setiap metrik dengan pembilang/penyebut, target yang telah ditetapkan, nilai nyata, dan status; pisahkan hasil menurut kategori agar agregat tidak menyembunyikan kegagalan lintas artikel atau penolakan.

Sertakan skor dua reviewer, cakupan review, kesepakatan awal, contoh jawaban benar/salah, sumber halaman, dan perbaikan yang dilakukan. Bedakan hasil sebelum dan sesudah revisi. Laporkan kegagalan, waktu habis, kasus belum dinilai, serta keterbatasan ekstraksi PDF/OCR dan korpus. Jumlah tes perangkat lunak dilaporkan terpisah dari jumlah kasus evaluasi AI.

Hasil uji awal di atas menggunakan enam respons chat pada satu konfigurasi lokal. Laporan FP akhir perlu menyebut jumlah kasus dan penilai yang benar-benar terlibat pada setiap agen.
