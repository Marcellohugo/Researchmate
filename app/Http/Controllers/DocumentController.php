<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessDocument;
use App\Jobs\PruneVectorIndex;
use App\Models\Document;
use App\Models\Paper;
use App\Models\ResearchProject;
use App\Services\Academic\PaperIdentity;
use App\Services\Academic\ProjectPaperMetadata;
use App\Services\Documents\EvidenceInvalidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Mengelola unggahan, unduhan, penghapusan, dan pengindeksan PDF privat dengan pengamanan proyek. */
class DocumentController extends Controller
{
    /** Memvalidasi PDF, menyimpan berkas privat dan metadata secara konsisten, lalu mengantrekan pengindeksan. */
    public function store(Request $request, ResearchProject $project, ProjectPaperMetadata $metadata): RedirectResponse
    {
        // Periksa izin mengubah proyek sebelum menerima unggahan.
        Gate::authorize('update', $project);
        // Batasi tipe, ekstensi, dan ukuran berkas sesuai konfigurasi maksimum PDF.
        $request->validate([
            'pdf' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:'.((int) config('ai.max_pdf_mb', 20) * 1024)],
            'allow_same_title' => ['sometimes', 'boolean'],
        ]);
        $allowSameTitle = $request->boolean('allow_same_title');
        // Ambil objek unggahan yang telah melewati validasi formulir.
        $file = $request->file('pdf');
        // Periksa MIME terdeteksi dan penanda biner PDF; ekstensi berkas saja belum membuktikan isi PDF.
        if ($file === null || ! in_array($file->getMimeType(), ['application/pdf', 'application/x-pdf'], true)
            || file_get_contents($file->getPathname(), false, null, 0, 5) !== '%PDF-') {
            throw ValidationException::withMessages(['pdf' => 'Berkas harus berupa PDF yang valid.']);
        }
        // Hitung sidik isi berkas untuk mendeteksi unggahan identik dalam proyek.
        $hash = hash_file('sha256', $file->getPathname());
        // Buang komponen direktori dari nama unggahan, termasuk pemisah jalur Windows.
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        // Tolak nama kosong, terlalu panjang, atau mengandung karakter kendali.
        if ($name === '' || mb_strlen($name) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $name) === 1) {
            throw ValidationException::withMessages(['pdf' => 'Nama berkas tidak valid atau melebihi 255 karakter.']);
        }
        // Simpan PDF pada disk lokal privat di bawah direktori proyek.
        $path = $file->store('projects/'.$project->id.'/documents', 'local');
        // Hentikan proses bila penyimpanan berkas tidak berhasil.
        if ($path === false) {
            throw ValidationException::withMessages(['pdf' => 'Berkas tidak dapat disimpan di penyimpanan privat.']);
        }
        // Gabungkan pembuatan artikel dan dokumen dalam transaksi; berkas dibersihkan bila transaksi gagal.
        try {
            $document = DB::transaction(function () use ($project, $file, $hash, $name, $path, $metadata, $allowSameTitle): Document {
                // Kunci proyek agar unggahan bersamaan tidak melampaui batas atau berlomba dengan perubahan alur.
                $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
                // Cegah koleksi PDF berubah ketika eksekusi belum selesai atau dibatalkan.
                if ($locked->runs()->blocking()->exists()) {
                    throw ValidationException::withMessages(['workflow' => 'PDF tidak dapat diubah saat alur riset masih berjalan.']);
                }
                // Tolak isi PDF yang sudah tercatat pada proyek yang sama.
                if ($locked->documents()->where('file_hash', $hash)->exists()) {
                    throw ValidationException::withMessages(['pdf' => 'PDF yang sama sudah ada di proyek ini.']);
                }
                // Pertahankan batas jumlah artikel walaupun beberapa unggahan berlangsung bersamaan.
                $collection = $metadata->forProject($locked);
                if ($collection->count() >= (int) config('ai.max_papers', 20)) {
                    throw ValidationException::withMessages(['pdf' => 'Batas jumlah artikel proyek telah tercapai.']);
                }
                $title = pathinfo($name, PATHINFO_FILENAME) ?: $name;
                if (! $allowSameTitle && PaperIdentity::match($collection, ['title' => $title])) {
                    throw ValidationException::withMessages(['duplicate_title' => 'Nama berkas cocok dengan judul artikel di koleksi. Jika artikelnya berbeda, pilih kembali PDF dan konfirmasikan di bawah.']);
                }
                // Buat metadata sementara dari nama berkas dan tandai bahwa metadata belum diverifikasi.
                $paper = Paper::query()->create([
                    'title' => $title, 'authors' => [],
                    'metadata_source' => 'uploaded_filename', 'metadata_verification_status' => 'metadata_unverified',
                ]);
                // Pilih artikel unggahan untuk analisis dan tandai analisis belum dimulai.
                $locked->papers()->attach($paper->id, ['is_selected' => true, 'analysis_status' => 'pending']);

                // Hubungkan rekaman dokumen dengan artikel, lokasi privat, ukuran, sidik berkas, dan status antrean.
                return $locked->documents()->create([
                    'paper_id' => $paper->id, 'original_filename' => $name, 'storage_path' => $path,
                    'mime_type' => 'application/pdf', 'file_size' => $file->getSize(), 'file_hash' => $hash,
                    'extraction_status' => 'queued',
                ]);
            });
        } catch (Throwable $exception) {
            // Hapus berkas yang terlanjur disimpan agar kegagalan database tidak meninggalkan berkas tanpa rekaman.
            Storage::disk('local')->delete($path);
            // Teruskan penyebab kesalahan agar penanganan HTTP tetap menggunakan kegagalan aslinya.
            throw $exception;
        }
        // Jalankan ekstraksi dan embedding melalui antrean setelah transaksi berhasil.
        ProcessDocument::dispatch($document->id)->afterCommit();

        // Kembalikan pengguna ke daftar PDF dengan penjelasan status antrean dan keterbatasan metadata.
        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'PDF tersimpan privat dan masuk antrean indeks. Judul sementara berasal dari nama berkas; metadata belum diverifikasi.');
    }

    /** Mengunduhkan PDF privat setelah memeriksa akses proyek, kepemilikan dokumen, dan keberadaan berkas. */
    public function show(ResearchProject $project, Document $document): StreamedResponse
    {
        // Periksa izin dan pastikan dokumen berasal dari proyek pada URL.
        $this->authorizeDocument($project, $document, 'view');
        // Kembalikan 404 bila rekaman dokumen tidak lagi memiliki berkas.
        abort_unless(Storage::disk('local')->exists($document->storage_path), 404);

        // Alirkan isi PDF dari penyimpanan privat menggunakan nama unggahan aslinya.
        return Storage::disk('local')->response($document->storage_path, $document->original_filename, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    /** Menghapus PDF dan membatalkan ketergantungan bukti secara transaksional sebelum membersihkan indeks dan berkas. */
    public function destroy(ResearchProject $project, Document $document, EvidenceInvalidationService $evidenceInvalidation): RedirectResponse
    {
        // Izinkan penghapusan hanya bagi pengguna yang dapat mengubah proyek pemilik PDF.
        $this->authorizeDocument($project, $document, 'update');
        // Simpan lokasi berkas sebelum rekaman dokumen dihapus.
        $path = $document->storage_path;
        // Satukan pembatalan bukti dan penghapusan rekaman agar tidak terjadi keadaan parsial.
        DB::transaction(function () use ($project, $document, $path, $evidenceInvalidation): void {
            // Kunci proyek untuk menyelaraskan penghapusan dengan alur riset dan penyimpanan jawaban.
            $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            // Lindungi sumber bukti ketika eksekusi belum selesai atau dibatalkan.
            if ($locked->runs()->blocking()->exists()) {
                throw ValidationException::withMessages(['workflow' => 'PDF tidak dapat diubah saat alur riset masih berjalan.']);
            }
            // Kunci ulang dokumen dengan pembatas proyek agar rekaman yang dihapus tetap sesuai URL.
            $lockedDocument = Document::query()->lockForUpdate()->where('project_id', $project->id)->findOrFail($document->id);
            // Tandai hasil yang bergantung pada dokumen sebagai tidak lagi didukung sumber yang berlaku.
            $evidenceInvalidation->invalidate($lockedDocument);
            // Hapus rekaman dokumen beserta relasi yang ditangani database.
            $lockedDocument->delete();
            // Antrekan pembersihan vektor hanya setelah perubahan database tersimpan.
            if (! config('ai.text_index_only', false)) {
                PruneVectorIndex::dispatch($project->id, $document->id)->afterCommit();
            }
            // Hapus berkas fisik setelah commit agar rollback tidak menghilangkan PDF yang masih direferensikan.
            DB::afterCommit(fn () => Storage::disk('local')->delete($path));
        });

        // Jelaskan bahwa PDF dihapus, vektor dibersihkan lewat antrean, dan metadata artikel tetap tersedia.
        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', config('ai.text_index_only', false)
            ? 'PDF dan indeks teks dihapus dari proyek. Metadata artikel tetap tersimpan.'
            : 'PDF dan indeks teks dihapus dari proyek. Pembersihan vektor masuk antrean. Metadata artikel tetap tersimpan.');
    }

    /** Mengantrekan ulang dokumen yang belum sedang diantrekan atau diproses tanpa bentrok dengan alur aktif. */
    public function reindex(ResearchProject $project, Document $document): RedirectResponse
    {
        // Periksa izin mengubah proyek dan keanggotaan dokumen.
        $this->authorizeDocument($project, $document, 'update');
        // Gunakan transaksi untuk mengambil keputusan antrean berdasarkan keadaan yang terkunci.
        $queued = DB::transaction(function () use ($project, $document): bool {
            // Kunci proyek agar indeks ulang tidak dimulai bersamaan dengan perubahan alur.
            $locked = ResearchProject::query()->lockForUpdate()->findOrFail($project->id);
            // Tolak penggantian sumber dokumen selama eksekusi belum selesai atau dibatalkan.
            if ($locked->runs()->blocking()->exists()) {
                throw ValidationException::withMessages(['workflow' => 'PDF tidak dapat diubah saat alur riset masih berjalan.']);
            }
            // Baca dan kunci dokumen terbaru yang benar-benar milik proyek.
            $lockedDocument = Document::query()->lockForUpdate()->where('project_id', $project->id)->findOrFail($document->id);
            // Hindari pekerjaan ganda untuk dokumen yang sudah diproses atau berada dalam antrean.
            if (in_array($lockedDocument->extraction_status, ['downloading', 'processing', 'queued'], true)) {
                return false;
            }
            // Tandai dokumen siap diproses ulang dan bersihkan pesan kesalahan sebelumnya.
            $lockedDocument->update(['extraction_status' => 'queued', 'error_message' => null]);

            // Laporkan bahwa perubahan status berhasil dan job baru perlu dikirim.
            return true;
        });
        // Berikan informasi tanpa mengirim job tambahan bila pekerjaan sudah aktif.
        if (! $queued) {
            return back()->with('status', 'Dokumen sedang diproses atau sudah ada dalam antrean.');
        }
        // Kirim pekerjaan setelah perubahan status tersimpan.
        ProcessDocument::dispatch($document->id)->afterCommit();

        // Kembali ke daftar dokumen dengan konfirmasi indeks ulang.
        return redirect()->to(route('projects.show', $project).'#project-literature')->with('status', 'Dokumen masuk antrean indeks ulang.');
    }

    /** Memusatkan pemeriksaan izin proyek dan kecocokan dokumen untuk mencegah akses lintas proyek. */
    private function authorizeDocument(ResearchProject $project, Document $document, string $ability): void
    {
        // Periksa kemampuan yang diminta terhadap proyek milik pengguna.
        Gate::authorize($ability, $project);
        // Samarkan dokumen dari proyek berbeda sebagai sumber yang tidak ditemukan.
        abort_unless($document->project_id === $project->id, 404);
    }
}
