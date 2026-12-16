<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LiteratureController;
use App\Http\Controllers\OpenAlexController;
use App\Http\Controllers\ResearchActionController;
use App\Http\Controllers\ResearchApiController;
use App\Http\Controllers\ResearchChatController;
use App\Http\Controllers\ResearchProjectController;
use App\Http\Controllers\ResearchResultsController;
use App\Http\Controllers\ResearchWorkflowController;
use App\Http\Controllers\ReviewAssessmentController;
use Illuminate\Support\Facades\Route;

// Halaman pengantar dapat dibuka tanpa sesi login.
Route::view('/', 'welcome')->name('home');

// Seluruh fitur riset di dalam grup ini memerlukan pengguna yang sudah masuk.
Route::middleware(['auth'])->group(function () {
    // Dasbor menghitung ringkasan proyek milik pengguna aktif.
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    // Pertahankan tautan dari materi demo terdahulu tanpa memilih proyek pengguna secara otomatis.
    Route::redirect('demo/alat', '/dashboard');
    Route::get('openalex', [OpenAlexController::class, 'index'])->middleware('throttle:20,1')->name('openalex.index');
    Route::post('openalex/import', [OpenAlexController::class, 'store'])->middleware('throttle:10,1')->name('openalex.store');
    // Endpoint polling mengembalikan status proyek dengan batas 60 permintaan per menit.
    // Penyegaran progres otomatis tidak boleh menghabiskan jatah aksi pengguna.
    Route::get('api/projects/{project}/status', [ResearchApiController::class, 'status'])->middleware('throttle:60,1,project-status:')->name('api.projects.status');
    Route::get('projects', fn () => to_route('dashboard'));
    // Daftar proyek berada di dasbor; resource tetap melayani pengelolaan proyek.
    Route::resource('projects', ResearchProjectController::class)->except('index');
    // Duplikasi menyalin pengaturan proyek melalui pemeriksaan kepemilikan pada controller.
    Route::post('projects/{project}/duplicate', [ResearchProjectController::class, 'duplicate'])->name('projects.duplicate');
    Route::redirect('settings/ai', '/dashboard');
    // Prefix membawa proyek yang sama ke setiap fitur; scoped binding membatasi model anak pada proyeknya.
    Route::prefix('projects/{project}')->name('projects.')->scopeBindings()->group(function () {
        Route::post('ai', [ResearchActionController::class, 'store'])->middleware('throttle:10,1,research-ai:')->name('ai.store');
        Route::post('ai/{run}/retry', [ResearchActionController::class, 'retry'])->middleware('throttle:10,1,research-ai:')->name('ai.retry');
        Route::post('ai/{run}/cancel', [ResearchActionController::class, 'cancel'])->name('ai.cancel');
        // Route dokumen melayani daftar, unggahan privat, pembacaan, penghapusan, dan pengindeksan ulang PDF.
        Route::get('documents', [LiteratureController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:20,1')->name('documents.store');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
        Route::post('documents/{document}/reindex', [DocumentController::class, 'reindex'])->name('documents.reindex');
        // Route literatur melayani pencarian, daftar pustaka, dan koreksi metadata khusus proyek.
        Route::get('literature', [LiteratureController::class, 'index'])->name('literature.index');
        Route::delete('literature', [LiteratureController::class, 'destroy'])->name('literature.destroy');
        Route::post('literature/search', [LiteratureController::class, 'search'])->middleware('throttle:10,1')->name('literature.search');
        Route::get('literature/references', [LiteratureController::class, 'references'])->name('literature.references');
        Route::get('literature/{paper}', [LiteratureController::class, 'show'])->name('literature.show');
        Route::get('literature/{paper}/edit', [LiteratureController::class, 'edit'])->name('literature.edit');
        Route::put('literature/{paper}', [LiteratureController::class, 'update'])->name('literature.update');
        Route::post('literature/{paper}/pdf', [LiteratureController::class, 'fetchPdf'])->middleware('throttle:10,1')->name('literature.pdf');
        // Pemilihan artikel menjadi checkpoint pengguna sebelum workflow melanjutkan analisis.
        Route::post('literature/select', [ResearchWorkflowController::class, 'select'])->name('literature.select');
        // URL bagian lama diarahkan ke ruang proyek; unduhan hasil lama tetap tersedia.
        Route::get('matrix', [ResearchResultsController::class, 'matrix'])->name('matrix');
        Route::get('gaps', [LiteratureController::class, 'index'])->name('gaps');
        Route::get('reports', [ResearchResultsController::class, 'matrix'])->name('reports');
        Route::post('reports', [ResearchResultsController::class, 'export'])->name('reports.export');
        Route::get('reports/{artifact}', [ResearchResultsController::class, 'download'])->name('reports.download');
        Route::get('reviews/{run}/assessments', [ReviewAssessmentController::class, 'show'])->name('reviews.assessments');
        Route::post('reviews/{run}/assessments', [ReviewAssessmentController::class, 'store'])->name('reviews.assessments.store');
        Route::get('reviews/{run}/assessments/report/{format}', [ReviewAssessmentController::class, 'download'])->whereIn('format', ['pdf', 'docx'])->name('reviews.assessments.download');
        Route::get('reviews/{run}/{format?}', [ResearchResultsController::class, 'review'])->whereIn('format', ['docx', 'pdf', 'markdown'])->name('reviews.show');
        // Chunk tidak berelasi langsung pada binding proyek; controller memeriksa lingkup dokumen dan proyeknya.
        Route::get('evidence/{chunk}', [ResearchResultsController::class, 'evidence'])->withoutScopedBindings()->name('evidence');
        // Tautan lama tetap membuka agen di ruang analisis.
        Route::get('agents', [ResearchResultsController::class, 'matrix'])->name('agents');
        // Chat membaca riwayat proyek dan mengantrekan jawaban dengan batas permintaan.
        Route::get('chat', [ResearchChatController::class, 'index'])->name('chat.index');
        Route::post('chat', [ResearchChatController::class, 'store'])->middleware('throttle:10,1')->name('chat.store');
        // Setiap aksi workflow memakai POST dan diteruskan ke metode controller dengan nama yang sama.
        foreach (['start', 'resume', 'approve', 'cancel'] as $action) {
            Route::post('workflow/'.$action, [ResearchWorkflowController::class, $action])->name('workflow.'.$action);
        }
    });
});

// Muat route profil, tampilan, dan keamanan akun setelah route riset.
require __DIR__.'/settings.php';
