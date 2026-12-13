# Kontrak lima tool ResearchMate

Pada tahap penelusuran, DiscoveryAgent mengirim daftar tool yang diizinkan ke LLM. Model mengusulkan nama fungsi dan argumen melalui `tool_calls`. Server memeriksa izin agen, bentuk argumen, mode proyek, status pembatalan dan batas panggilan. Server mengambil identitas proyek dan eksekusi dari `AgentContext`.

Satu penelusuran dapat mencakup hingga empat putaran dengan paling banyak empat panggilan per putaran. Batas bawaan untuk seluruh alur ialah 40 panggilan. Hasil tool kembali ke percakapan dengan peran `tool` dan `tool_call_id` yang sama bila tersedia. Model memilih ID artikel dari koleksi yang telah disaring, lalu server memeriksa kembali ID tersebut.

Untuk panggilan melalui `ToolRegistry::execute`, argumen tingkat teratas di luar skema ditolak sebelum eksekusi. Setelah pemeriksaan awal lolos, `agent_steps` menyimpan argumen dan hasil. Tabel `tool_execution_logs` mencatat nama tool, status, durasi dan ringkasan. Jika pelaksanaan gagal, status menjadi `failed` dan kesalahan diteruskan ke pemanggil.

Kontrak ini merujuk pada `ToolRegistry.php`, `DiscoveryAgent.php`, `OpenAlexService.php` dan `VectorSearchService.php`. Semua contoh berikut memakai data sintetis. Nama bidang mengikuti objek JSON yang diterima dan dikembalikan tool. Tanda `[]` menyatakan elemen daftar. Tipe yang mengizinkan `null` tetap dicantumkan pada keluaran meski nilainya belum tersedia.

## search_openalex

DiscoveryAgent memakai tool ini untuk penelusuran daring. Server mengambil rentang tahun dari proyek dan membatasi jumlah artikel sesuai `ai.max_papers` dengan nilai bawaan 20. Permintaan menyaring artikel akses terbuka dengan PDF. Server memproses rekaman berjudul dengan ID OpenAlex dan URL PDF yang lolos pemeriksaan.

| Arah dan bidang | Tipe | Aturan dan arti |
| --- | --- | --- |
| Masuk · query | string | Wajib diisi, maksimal 500 karakter. Berisi topik yang dicari. |
| Keluar · paper_ids | integer[] | ID unik artikel lokal yang terkait dengan proyek. |
| Keluar · papers | object[] | Metadata artikel setelah koreksi khusus proyek. Cocokkan berdasarkan ID. |
| papers[].id | integer | Kunci artikel pada tabel papers. |
| papers[].title | string | Judul artikel. |
| papers[].abstract | string atau null | Abstrak jika tersedia. |
| papers[].authors | array atau null | Daftar nama penulis. Daftar dapat kosong. |
| papers[].publication_year | integer atau null | Tahun publikasi. |
| papers[].doi | string atau null | DOI dalam bentuk yang sudah dinormalisasi. |

Contoh masukan

```json
{"query": "literasi informasi mahasiswa"}
```

Contoh keluaran

```json
{
  "paper_ids": [81],
  "papers": [{
    "id": 81, "title": "Literasi informasi di kelas",
    "abstract": null, "authors": ["Penulis Contoh"],
    "publication_year": 2025, "doi": "10.1234/contoh.81"
  }]
}
```

Pada alur agen, tool ini menyatukan hasil yang terduplikasi dan mengaitkan artikel ke koleksi melalui transaksi. Hasil kosong menghasilkan dua daftar kosong. Mode luring, penolakan autentikasi, batas permintaan API atau respons rusak dapat menggagalkan panggilan.

Pada halaman Cari OpenAlex, pencarian dan pratinjau tidak menambahkan artikel ke koleksi. Impor berlangsung setelah pengguna memilih untuk menyimpan artikel. Keberadaan tautan PDF belum menjamin berkas berhasil diunduh dan diindeks.

## search_project_documents

DiscoveryAgent memakai tool ini sebagai pencarian utama dalam mode luring. Tool ini juga tersedia dalam mode daring. Sistem membatasi kandidat pada artikel yang memiliki dokumen di proyek aktif, lalu mengurutkannya berdasarkan skor terbaik dari cuplikan yang ditemukan.

| Arah dan bidang | Tipe | Aturan dan arti |
| --- | --- | --- |
| Masuk · query | string | Wajib diisi, maksimal 500 karakter. Berisi topik atau pertanyaan. |
| Keluar · papers | object[] | Kandidat dari proyek, dibatasi sebelum pemeringkatan sesuai ai.max_papers. |
| papers[].id | integer | ID artikel lokal. |
| papers[].title | string | Judul efektif untuk proyek ini. |
| papers[].abstract | string atau null | Abstrak artikel jika tersedia. |
| papers[].authors | array atau null | Nama penulis bila tersedia. |
| papers[].publication_year | integer atau null | Tahun publikasi bila diketahui. |
| papers[].doi | string atau null | Identitas DOI bila diketahui. |
| papers[].topic_similarity | number atau null | Skor kosinus tertinggi dari cuplikan yang ditemukan untuk artikel ini. |

Contoh masukan

```json
{"query": "cara mahasiswa memeriksa sumber"}
```

Contoh keluaran

```json
{
  "papers": [{
    "id": 81, "title": "Literasi informasi di kelas",
    "abstract": null, "authors": ["Penulis Contoh"],
    "publication_year": 2025, "doi": "10.1234/contoh.81",
    "topic_similarity": 0.87
  }]
}
```

Jika tidak ada artikel berdokumen, daftar `papers` kosong. Jika tidak ada cuplikan yang ditemukan untuk suatu artikel, skornya `null` dan artikel berada di akhir urutan. Skor tersebut menunjukkan kemiripan topik dan tidak mengukur kebenaran ilmiah. Tool ini hanya membaca koleksi. Gangguan layanan embedding atau indeks vektor saat pencarian dapat menggagalkan panggilan.

## normalize_doi

DiscoveryAgent dapat membersihkan format DOI secara lokal pada kedua mode. Tool ini membantu pencocokan identitas artikel. Penelusuran tetap memerlukan tool pencarian yang sesuai dengan mode proyek.

| Arah dan bidang | Tipe | Aturan dan arti |
| --- | --- | --- |
| Masuk · doi | string | Wajib diisi, maksimal 255 karakter. Dapat berupa DOI, URL doi.org atau DOI dengan label. |
| Keluar · doi | string atau null | DOI berhuruf kecil tanpa awalan. Format yang tidak cocok menghasilkan null. |

Contoh masukan

```json
{"doi": "https://doi.org/10.1234/CONTOH.81"}
```

Contoh keluaran

```json
{"doi": "10.1234/contoh.81"}
```

Nilai yang diterima memiliki awalan `10.`, empat hingga sembilan digit, garis miring dan sufiks tanpa spasi atau karakter kontrol. Kolom yang hilang, kosong, terlalu panjang atau bertipe salah memicu kesalahan validasi. Masukan teks seperti `contoh` lolos pemeriksaan tipe tetapi menghasilkan `null`.

Tool ini tidak mengubah artikel dan tidak menghubungi penerbit. DOI yang lolos normalisasi masih perlu diperiksa bila identitas publikasinya diragukan.

## retrieve_document_chunks

Tool ini tercantum dalam izin AnalysisAgent. Sistem mencari cuplikan dengan embedding pertanyaan dan indeks Qdrant. PostgreSQL membatasi sumber pada dokumen proyek yang terindeks dengan model dan dimensi vektor yang sesuai. Batas bawaan `ai.retrieval_limit` ialah enam cuplikan.

| Arah dan bidang | Tipe | Aturan dan arti |
| --- | --- | --- |
| Masuk · query | string | Wajib diisi, maksimal 1.000 karakter pada kontrak tool. |
| Keluar · chunks | object[] | Daftar cuplikan yang tersedia sebagai konteks model. |
| chunks[].chunk_id | integer | ID potongan teks yang dapat dirujuk kembali. |
| chunks[].document_id | integer | ID berkas dalam proyek aktif. |
| chunks[].paper_id | integer atau null | ID artikel jika dokumen telah terhubung ke artikel. |
| chunks[].title | string | Judul artikel atau nama berkas asli bila artikel tidak tersedia. |
| chunks[].authors | array atau null | Daftar penulis. Tanpa artikel, nilainya daftar kosong. |
| chunks[].publication_year | integer atau null | Tahun publikasi jika diketahui. |
| chunks[].page_number | integer atau null | Halaman PDF bila posisi tersedia. |
| chunks[].content | string | Teks yang dibaca ulang dari basis data proyek. |
| chunks[].score | number | Skor kemiripan kosinus dari pencarian vektor. |

Contoh masukan

```json
{"query": "Berapa mahasiswa yang memeriksa sumber?"}
```

Contoh keluaran

```json
{
  "chunks": [{
    "chunk_id": 903, "document_id": 206, "paper_id": 81,
    "title": "Literasi informasi di kelas",
    "authors": ["Penulis Contoh"], "publication_year": 2025,
    "page_number": 4, "score": 0.87,
    "content": "Sebanyak 24 mahasiswa memeriksa sumber."
  }]
}
```

Tanpa dokumen terindeks atau hasil yang sesuai, `chunks` kosong. Vektor tidak valid atau layanan pencarian yang gagal dapat memicu kesalahan. Tool ini tidak mengubah isi PDF.

Dalam percakapan, job `AnswerResearchQuestion` memanggil layanan pencarian langsung sebelum LLM menjawab dan mencatat langkah tersebut dengan nama tool yang sama. Jika hasil kosong, aplikasi menyimpan status `insufficient_evidence` tanpa memanggil model percakapan.

## verify_claim_evidence

Tool ini tersedia bagi agen sintesis, celah riset dan verifikasi. Pada aksi mandiri, server membatasi sumber pada ID artikel dalam eksekusi. Pada alur bertahap, server memeriksa artikel terpilih. Alur analisis dan tinjauan juga dapat memanggil metode `verifyEvidence` secara langsung.

| Arah dan bidang | Tipe | Aturan dan arti |
| --- | --- | --- |
| Masuk · references | object[] | Wajib ada. Nol sampai 30 referensi per panggilan tool. |
| references[].paper_id | integer | Wajib, minimal 1. ID artikel dalam cakupan eksekusi. |
| references[].chunk_id | integer atau null | Wajib dalam skema model. ID minimal 1 untuk PDF. Nilai null memilih abstrak asli. |
| references[].quote | string | Wajib, 8 sampai 5.000 karakter. Kutipan harus cocok dengan sumber. |
| Keluar · valid | object[] | Referensi yang dapat dicocokkan. |
| valid[].paper_id | integer | ID artikel yang telah diperiksa. |
| valid[].chunk_id | integer atau null | ID cuplikan yang cocok atau null untuk abstrak. |
| valid[].document_id | integer atau null | ID dokumen sumber atau null untuk abstrak. |
| valid[].page_number | integer atau null | Nomor halaman jika tersedia. |
| valid[].quote | string | Teks kutipan sebagaimana dikirim pemanggil. |
| Keluar · invalid | object[] | Referensi asal yang gagal dicocokkan, dengan bidang masukan yang sama. |

Contoh masukan

```json
{
  "references": [
    {"paper_id": 81, "chunk_id": 903, "quote": "24 mahasiswa"},
    {"paper_id": 81, "chunk_id": 903, "quote": "4 mahasiswa"}
  ]
}
```

Contoh keluaran

```json
{
  "valid": [{
    "paper_id": 81, "chunk_id": 903, "document_id": 206,
    "page_number": 4, "quote": "24 mahasiswa"
  }],
  "invalid": [
    {"paper_id": 81, "chunk_id": 903, "quote": "4 mahasiswa"}
  ]
}
```

Daftar referensi kosong menghasilkan dua daftar kosong. Nilai di luar batas memicu kesalahan validasi. Kutipan yang bentuknya benar tetapi mengambil sebagian digit, salah memasangkan artikel dan cuplikan, atau memakai sumber di luar cakupan masuk ke `invalid`. Pencocokan mengabaikan kapitalisasi dan perbedaan jarak spasi.

Metode ini tidak menyimpan penilaian ilmiah. Kutipan yang cocok secara tekstual tetap perlu dibaca dalam konteksnya untuk menilai apakah klaim penulis didukung.
