# ResearchMate untuk Windows x64

## Demo mandiri

1. Jalankan `output\Desktop\ResearchMate-1.0.0-setup.exe` dari paket distribusi Windows. Installer demo ini belum ditandatangani secara digital. Berkas `SHA256.txt` di sebelahnya memuat sidik berkas.
2. Daftarkan akun lokal di jendela ResearchMate. Buat proyek dan tambahkan PDF berisi teks. Tunggu hingga muncul **PDF siap dibaca**. Data profil desktop berada di SQLite dan penyimpanan lokal, terpisah dari aplikasi web.
3. Buka **Percakapan**, centang **Alat lokal**, lalu pilih perintah. Coba `Hitung jumlah artikel` dan `Tampilkan koleksi`. Untuk PDF contoh, jalankan `Cari artikel tentang generative AI` dan `Cari kata critical thinking dalam PDF`. Klik tautan halaman dan periksa **Aktivitas alat**. Coba juga `Rapikan DOI 10.1234/ABC`.
4. Tunjukkan batas mode lokal dengan `Buatkan kesimpulan`. Pertanyaan bebas memerlukan Ollama dan model yang sesuai. Pencarian OpenAlex memerlukan internet. Lima perintah chat di atas dan pengindeksan teks PDF dapat berjalan tanpa keduanya.

Untuk demo yang memakai koleksi web, pencarian vektor dan agen lengkap, gunakan [Docker](../README.md#menjalankan-dengan-docker). [Urutan presentasi dan contoh perintah](../docs/pertemuan-14/README.md) juga memuat perintah Artisan untuk pengujian terpisah.

## Membangun installer

Gunakan Windows x64 dengan PHP CLI 8.5 beserta ekstensi Laravel, SQLite, curl, mbstring, intl, openssl dan zip, Composer 2, serta Node.js 22 dan npm. Proses build mengunduh dependensi dan runtime. Jalankan dari direktori utama repositori di PowerShell.

```powershell
composer install
.\scripts\build-desktop.ps1
Get-FileHash .\output\Desktop\ResearchMate-1.0.0-setup.exe -Algorithm SHA256
```

Skrip membangun aset frontend dan menyiapkan proyek sementara di direktori temp Windows. Composer memasang NativePHP Desktop 2.6.0 di sana. [stage.php](stage.php) menyalin sumber yang diizinkan, menambahkan [penyedia jendela](NativeAppServiceProvider.php) dan membuat kunci baru dari [templat desktop](desktop.env.example). Akun, berkas PDF, konfigurasi rahasia dan direktori vendor dari instalasi web tidak disalin. Jalankan build ini untuk demo internal dengan data contoh. Installer memuat kode aplikasi yang bisa dibaca.

Hasil `php artisan native:build win x64` dan checksum disalin ke `output\Desktop`. Direktori sementara tetap tersedia untuk memeriksa log dan menguji aplikasi sebelum distribusi. Untuk menguji pengindeksan teks dengan instalasi PHP lokal, jalankan `php scripts/tests/desktop-sqlite.php`.

Rujukan pengembang tersedia dalam [panduan instalasi NativePHP](https://nativephp.com/docs/desktop/2/getting-started/installation) dan [panduan build](https://nativephp.com/docs/desktop/2/publishing/building).
