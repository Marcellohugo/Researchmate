# Demo FP PBKK · ResearchMate

**Tujuan demo** — Perlihatkan bagaimana pertanyaan riset memicu pemilihan alat, bagaimana pengguna memeriksa bukti dari PDF, dan kapan jawaban model harus diragukan. Pilih jadwal lima atau sepuluh menit sesuai alokasi dosen.

[Alur keputusan agen](alur-agen.svg) · [Alur percakapan](alur-chat.svg) · [ERD](erd-chat-log.svg) · [Kontrak alat](kontrak-tool.md) · [Evaluasi respons](../evaluation/README.md)

## Demo tanpa Ollama

Buka **Percakapan** di proyek yang PDF-nya sudah siap dibaca. Centang **Alat lokal**, lalu jalankan `Hitung jumlah artikel` dan `Cari kata critical thinking dalam PDF`. Buka halaman sumber dan **Aktivitas alat**. Gunakan istilah lain jika dokumen Anda berbeda. Regex memilih alat di chat, lalu aplikasi membaca data proyek. Untuk memperlihatkan batasnya, coba `Buatkan kesimpulan`. Chat meminta perintah yang dikenali tanpa mengirim pertanyaan ke model.

[Lima contoh chat dan uji Artisan tanpa jaringan](../pertemuan-14/README.md) · [Versi Windows](../../desktop/README.md)

## Sebelum tampil

1. **Sehari sebelumnya**, siapkan Docker Desktop dengan Linux containers dan dukungan GPU NVIDIA. Ikuti [instalasi Docker](../../README.md#menjalankan-dengan-docker) untuk komputer baru. Unduh kedua model saat internet tersedia. Gunakan proyek demo yang tidak memuat data rahasia. Pastikan setidaknya dua PDF sudah terindeks dan dianalisis, lalu simpan satu draf tinjauan.
2. **Lima belas menit sebelumnya**, pasang pengisi daya, hubungkan proyektor, matikan notifikasi, dan buka PowerShell di direktori utama repositori. Gunakan [Mulai ResearchMate.cmd](../../Mulai%20ResearchMate.cmd) atau jalankan perintah di bawah. Tambahkan `-Build` pada perintah pertama jika kode berubah sejak pembuatan image terakhir.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\researchmate.ps1 start
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\researchmate.ps1 status
$env:APP_ENV_FILE = if (Test-Path -LiteralPath '.env.docker') { '.env.docker' } else { '.env' }
docker compose --env-file $env:APP_ENV_FILE exec -T app php artisan ai:check
docker compose --env-file $env:APP_ENV_FILE port app 80
```

3. Periksa bahwa `app`, `worker`, `postgres`, `qdrant` dan `ollama` berjalan. `init` dan `ollama-models` boleh berstatus `Exited (0)` setelah tugasnya selesai. Pastikan pemeriksaan menampilkan **Model AI, PostgreSQL, dan Qdrant siap.** Buka alamat dari perintah terakhir dengan awalan `http://`. Port bergantung pada konfigurasi setempat.
4. Masuk sebagai pemilik proyek sebelum berbagi layar. Siapkan tab proyek, draf, satu halaman PDF, diagram, dan terminal. Simpan salinan PDF presentasi, draf, serta catatan pengujian di laptop. Tutup berkas konfigurasi dan jendela yang menampilkan token atau data akun. Marco bertindak sebagai penyaji sekaligus operator. Siapkan tab sesuai urutan demo.

## Jadwal lima menit

| Waktu | Tindakan | Pokok penjelasan |
|---|---|---|
| 0:00–0:30 | Buka **Detail penelitian** dan mulai demo terminal di bawah. | Baca pertanyaan proyek dan sebutkan sumber yang tersedia. |
| 0:30–1:20 | Tampilkan alur agen sambil menunggu model. | Model mengusulkan nama alat beserta argumen. Laravel membatasi izin dan memvalidasi argumen sebelum eksekusi. |
| 1:20–2:00 | Tunjukkan keluaran terminal dan ERD. | Bedakan jumlah kandidat dari ID pilihan akhir. Telusuri satu langkah dan lognya. Jelaskan pembatalan transaksi demo. |
| 2:00–2:55 | Di **Koleksi literatur**, buka **Bandingkan**. | Bandingkan desain, sampel dan keterbatasan dua artikel. Buka halaman sumber salah satu angka. |
| 2:55–3:55 | Buka **Percakapan** dan periksa jawaban tersimpan. | Tunjukkan cuplikan pendukung, halaman PDF, lalu contoh saat informasi tidak tersedia. |
| 3:55–5:00 | Buka draf, pilih satu nomor bukti, lalu tampilkan hasil uji. | Tunjukkan unduhan dan **Penilaian klaim**. Jelaskan satu kesalahan makna meski sumbernya cocok. |

## Jadwal sepuluh menit

| Waktu | Tindakan |
|---|---|
| 0:00–1:00 | Jelaskan kesulitan membaca banyak artikel dan tunjukkan pertanyaan penelitian serta rencana yang sudah tersimpan. |
| 1:00–2:00 | Mulai terminal. Selama menunggu, tunjukkan alur keputusan agen serta tiga kontrak alat di dokumen teknis. |
| 2:00–3:00 | Cocokkan nama alat, kueri, durasi, kandidat, dan pilihan akhir dengan jejak aktual. Tunjukkan relasi sesi, pesan, langkah agen, dan log. |
| 3:00–4:00 | Tunjukkan pratinjau **Cari OpenAlex** jika terhubung internet. Jelaskan kapan artikel masuk koleksi dan bagaimana alternatif **Tambahkan PDF** bekerja. |
| 4:00–5:30 | Buka analisis tersimpan, sintesis per artikel, kandidat celah, lalu bandingkan dua metode pada matriks. |
| 5:30–6:30 | Kirim satu pertanyaan faktual melalui **Percakapan**. Sambil menunggu, tunjukkan alur pencarian cuplikan, inferensi, dan validasi sumber. |
| 6:30–7:30 | Buka kutipan dan periksa angka terhadap PDF. Tunjukkan jawaban tersimpan untuk pertanyaan di luar koleksi. |
| 7:30–8:45 | Buka **Tinjauan pustaka**, riwayat versi, sintesis lintas artikel, celah riset, peringatan otomatis, dan ekspor PDF atau Word. |
| 8:45–10:00 | Paparkan pengujian awal dan dua uji ulang terpisah. Tunjukkan rubrik, keterbatasan bukti, serta kontribusi tiap anggota melalui README dan commit terkait. |

Jika respons belum tiba saat giliran berpindah, lanjutkan ke bukti tersimpan dan kembali ke terminal setelah proses selesai. Hindari menjalankan analisis PDF besar saat presentasi.

## Demo terminal dengan agen sebenarnya

Perintah berikut menjalankan [skrip demo](../../scripts/demo-discovery.php) langsung di kontainer aplikasi. Gunakan PowerShell yang sama setelah langkah persiapan. Masukkan ID milik instalasi sendiri. Skrip memeriksa pasangan proyek dan pemilik serta ketersediaan PDF terindeks. Akses terminal Docker hanya untuk operator yang berwenang.

```powershell
$projectId = Read-Host 'ID proyek demo'
$ownerId = Read-Host 'ID pemilik proyek demo'
Get-Content -Raw -Encoding UTF8 .\scripts\demo-discovery.php |
    docker compose --env-file $env:APP_ENV_FILE exec -T -e "DEMO_PROJECT_ID=$projectId" -e "DEMO_USER_ID=$ownerId" app php
$LASTEXITCODE
```

**Yang terjadi.** [DiscoveryAgent](../../app/Agents/DiscoveryAgent.php) menerima konteks proyek dan rencana terakhir yang tersedia. Dalam mode luring, LLM dapat meminta `search_project_documents` atau `normalize_doi`. [ToolRegistry](../../app/Services/AI/ToolRegistry.php) memeriksa izin dan parameter, mengeksekusi alat, lalu mencatat langkah serta log. Hasil dikembalikan ke model. Agen memvalidasi ID artikel terhadap koleksi dan batas tahun. Skrip membatasi permintaan HTTP ke layanan Ollama dan pencarian Qdrant lokal. Mode proyek di basis data tetap sama.

**Catatan uji nyata pada 13 Desember 2026.** Instalasi demo memakai port 8001, proyek 5 dan pemilik 3. Angka tersebut hanya contoh lokal. Hasil dapat berubah ketika model, data, atau beban komputer berubah.

```text
1. Pertanyaan proyek: Bagaimana penggunaan AI generatif memengaruhi pembelajaran dan berpikir kritis di pendidikan tinggi?
2. DiscoveryAgent meminta keputusan LLM lokal. Alat tersedia: search_project_documents, normalize_doi.
3. tool_calls #1 → search_project_documents (langkah 133, log 193)
   query = AI generatif Pendidikan tinggi berpikir kritis 2023-2026
   completed · 8844 ms · 4 artikel
   Total: 1 langkah, 1 log alat.
4. ID artikel hasil LLM setelah validasi: [42]
Rollback terverifikasi. Tidak ada run, langkah, atau log demo tersisa. Durasi 48.0 detik.
```

Alat mengembalikan empat kandidat. Model menyertakan satu ID dalam keluaran akhir. Waktu alat 8,844 detik merupakan bagian dari total 48 detik. Langkah dan log di atas hanya ada selama transaksi. Jejak terminal adalah bukti uji. Nomor urut basis data dapat meloncat sesudah pembatalan transaksi.

## Pertanyaan uji dan cara memeriksa jawaban

Contoh berikut menggunakan empat PDF pada instalasi demo. Untuk koleksi lain, siapkan pertanyaan beserta halaman acuan dari dokumen sendiri.

| Pertanyaan | Bukti yang harus diperiksa |
|---|---|
| Benarkah Zhang dan Adnan menggunakan skala tujuh poin? Apa arti kedua ujung skala? | Halaman 6 menyatakan lima poin, dari 1 sangat tidak setuju hingga 5 sangat setuju. Tolak asumsi tujuh poin dan periksa angka tambahan. |
| Berapa mahasiswa dan pengajar dalam sampel akhir survei Chan dan Tsi? | Halaman 7 menyebut 384 mahasiswa dan 144 pengajar. Periksa kelompoknya. Periksa juga perbedaan judul katalog dan PDF sebelum menyitasi. |
| Apa perbedaan metode Roy dan Jony dengan Zhang dan Adnan? | Halaman pertama tiap PDF menunjukkan wawancara dengan 12 mahasiswa di Bangladesh dan kuesioner pada 320 mahasiswa. Periksa kedua rujukan. |
| Berapa konsumsi listrik perangkat per peserta dalam kWh menurut koleksi ini? | Model seharusnya menjelaskan bahwa bukti tidak memadai. Periksa agar tidak ada angka rekaan atau kutipan yang dipaksakan. |

## Pertanyaan dosen yang perlu diantisipasi

- **Di mana keputusan agen terlihat?** Pada `tool_calls` yang dihasilkan model dalam demo terminal. Pengguna dapat melihat nama alat, argumen kueri, dan hasil eksekusinya. Pada [percakapan RAG](../../app/Jobs/AnswerResearchQuestion.php), aplikasi memulai pencarian cuplikan sebelum LLM menyusun jawaban.
- **Mengapa ada dua jalur log?** Pesan percakapan terhubung ke `research_messages` melalui `chat_message_id`. Eksekusi agen terhubung ke `agent_steps` melalui `agent_step_id`. Kedua jalur memakai `tool_execution_logs` dengan satu pemilik per log.
- **Apakah kutipan valid menjamin isi benar?** Kecocokan teks dan lokasi memastikan cuplikan berasal dari PDF terkait. Model masih bisa salah mengaitkan pernyataan dengan penulis. Pada uji awal, 100 dari 100 kutipan cocok, tetapi satu respons menyebut skala tujuh poin. Pada uji ulang kedua, ketiga respons skala menyebut lima poin.
- **Bagaimana kualitas diukur?** Uji awal berisi 20 pertanyaan × 3 pengulangan. Masing-masing uji ulang memakai 4 pertanyaan × 3 pengulangan. Status bukti sesuai pada 10/12 lalu 12/12 respons. [Protokol evaluasi](../evaluation/README.md) memisahkan hasil teknis dari [penilaian dua orang](../evaluation/penilaian.html). Pada arsip awal, 0/60 respons sudah dinilai lengkap oleh dua orang. Penilaian klaim draf dilakukan terpisah melalui aplikasi.

## Cadangan dan penutupan

| Kendala | Tindakan |
|---|---|
| Internet terputus | Gunakan PDF dan model yang sudah tersedia. Lewati pencarian OpenAlex. |
| Terminal keluar dengan kode 2 | Model tidak meminta alat pencarian. Sampaikan hasil tersebut, tampilkan catatan uji terdahulu di atas dan perlihatkan koleksi secara manual. |
| Kode 1 atau aplikasi belum siap | Periksa ID proyek, pemilik, indeks PDF, status layanan dan `ai:check`. Bila rollback gagal diverifikasi, periksa basis data sebelum mengulang. |
| Model lambat atau laptop bermasalah | Gunakan draf ekspor, presentasi PDF, diagram, dan [contoh percakapan tersimpan](../evidence/pertemuan-9/chat-sumber-artikel-terverifikasi.jpg). Tandai tangkapan layar sebagai dokumentasi versi terdahulu. |

Setelah presentasi, tunggu tugas aktif selesai, keluar dari akun demo, lalu gunakan [Matikan ResearchMate.cmd](../../Matikan%20ResearchMate.cmd) atau perintah berikut. Volume data dan model tetap tersedia.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\researchmate.ps1 stop
```
