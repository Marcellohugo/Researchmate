# ResearchMate untuk Windows x64

## Menyiapkan AI Senopati

Versi Windows 1.0.2 memakai `qwen3:14b` melalui Senopati. **Buat rencana**, **Analisis artikel**, tinjauan pustaka, dan pertanyaan bebas memerlukan internet. Saat memakai fitur tersebut, aplikasi mengirim prompt dan cuplikan sumber melalui HTTPS. Analisis artikel dapat memproses seluruh teks PDF secara bertahap. Pilih dokumen yang boleh dikirim ke layanan tersebut.

Installer tidak memuat kunci Senopati. Jika kunci belum dikonfigurasi pada akun Windows ini, lakukan langkah berikut.

1. Tutup ResearchMate. Buka `%LOCALAPPDATA%` di File Explorer dan buat folder `ResearchMate` jika belum ada.
2. Simpan token sebagai satu baris teks UTF-8 di `%LOCALAPPDATA%\ResearchMate\senopati.key`. Tulis hanya token, tanpa nama kelompok, tanda kutip, atau awalan `Bearer`. Pastikan nama berkas tidak berakhiran `.txt`.
3. Buka kembali aplikasi. Jika akses ditolak, periksa izin kelompok dan perbarui token di berkas yang sama. Jangan sertakan berkas kunci dalam paket demo atau repositori.

Indeks teks PDF dan lima perintah **Alat lokal** tetap tersedia tanpa internet atau kunci. Aplikasi Windows tidak memerlukan Docker atau Ollama.

## Demo mandiri

1. Jalankan `output\Desktop\ResearchMate-1.0.2-setup.exe` dari paket distribusi Windows. Installer demo ini belum ditandatangani secara digital. Berkas `SHA256.txt` di sebelahnya memuat sidik berkas.
2. Masuk dengan akun desktop atau daftarkan akun lokal. Buat proyek dan tambahkan PDF berisi teks. Tunggu hingga muncul **PDF siap dibaca**. Data profil desktop berada di SQLite dan penyimpanan lokal, terpisah dari aplikasi web.
3. Untuk bertanya tentang isi dokumen, biarkan **Alat lokal** tidak dicentang. Dengan PDF simulasi `Generative AI dan evaluasi jawaban.pdf`, tanyakan “Berdasarkan metode simulasi di PDF, berapa jumlah mahasiswa yang membaca satu jawaban yang sama?” Periksa jawaban 40 mahasiswa melalui tautan ke halaman 1.
4. Untuk demo tanpa model, centang **Alat lokal**. Coba `Hitung jumlah artikel`, `Tampilkan koleksi`, `Cari artikel tentang generative AI`, `Cari kata critical thinking dalam PDF`, dan `Rapikan DOI 10.1234/ABC`. Periksa **Aktivitas alat** dan tautan halaman. Kelima perintah dan pengindeksan teks PDF dapat berjalan tanpa internet dan tanpa Ollama. Pencarian OpenAlex membutuhkan internet.

Jika memperbarui aplikasi, tutup jendela lama lebih dahulu. Setelah pembaruan, Anda mungkin diminta masuk kembali. Gunakan akun desktop yang sama untuk membuka proyek lama. Akun dan data web tetap terpisah.

Untuk membuka koleksi web dan memakai pencarian vektor, ikuti [panduan Docker](../README.md#menjalankan-dengan-docker). [Panduan presentasi](../docs/pertemuan-14/README.md) memuat contoh perintah dan pengujian terpisah.

## Membangun installer

Gunakan Windows x64 dengan PHP CLI 8.5 beserta ekstensi Laravel, SQLite, curl, mbstring, intl, openssl dan zip, Composer 2, serta Node.js 22 dan npm. Proses build mengunduh dependensi dan runtime. Jalankan dari direktori utama repositori di PowerShell.

```powershell
composer install
.\scripts\build-desktop.ps1
Get-FileHash .\output\Desktop\ResearchMate-1.0.2-setup.exe -Algorithm SHA256
```

Skrip membangun aset frontend dan menyiapkan proyek sementara di direktori temp Windows. Composer memasang NativePHP Desktop 2.6.0 di sana. [stage.php](stage.php) menyalin sumber yang diizinkan, menambahkan [penyedia jendela](NativeAppServiceProvider.php) dan membuat `APP_KEY` Laravel baru dari [templat desktop](desktop.env.example). Akun, berkas PDF, konfigurasi rahasia dan direktori vendor dari instalasi web tidak disalin. Jalankan build ini untuk demo internal dengan data contoh. Installer memuat kode aplikasi yang bisa dibaca.

Sebelum menyalin installer dan checksum ke `output\Desktop`, skrip menguji ekspor DOCX dan PDF dengan PHP dari paket. Jika ekstensi XMLWriter tidak ada, versi desktop menggunakan DOM untuk menulis teks dan tabel laporan Word. Direktori sementara tetap tersedia untuk memeriksa log dan menguji aplikasi sebelum distribusi. Jalankan `php scripts/tests/desktop-sqlite.php` untuk memeriksa migrasi SQLite dan relasi dalam memori.

Rujukan pengembang tersedia dalam [panduan instalasi NativePHP](https://nativephp.com/docs/desktop/2/getting-started/installation) dan [panduan build](https://nativephp.com/docs/desktop/2/publishing/building).
