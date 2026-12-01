<?php

use App\Http\Controllers\ContentMessageController;
use App\Http\Controllers\EditorialCalendarController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\ReviewSuggestionController;
use App\Http\Controllers\RevisionController;
use Illuminate\Support\Facades\Route;

/*
 * Faz I4 (12.10.2026 yönetim revizesi) — inceleme ve iletişim: düzeltme önerileri, sürümler,
 * yazışmalar (gelen kutusu, ek dosya), görüşmeler, takvimler. Ana panel route'larından ayrı
 * dosyada (routes/panel.php'ye dokunmadan büyüyebilsin); adlar panel.* altında.
 * Erişim kuralları policy'lerde (BookPolicy::suggest / viewSuggestions / scheduleMeeting /
 * converse / message) ve App\Support\Conversations'da.
 */
Route::middleware('auth')->prefix('panel')->as('panel.')->group(function () {
    // Düzeltme önerileri: sorumlu inceleme okumasında (JSON), yazar detay sayfasında.
    Route::post('/oneriler/kitap/{book}', [ReviewSuggestionController::class, 'store'])->name('oneriler.store');
    Route::patch('/oneriler/{suggestion}', [ReviewSuggestionController::class, 'update'])->name('oneriler.update');
    Route::delete('/oneriler/{suggestion}', [ReviewSuggestionController::class, 'destroy'])->name('oneriler.destroy');
    Route::post('/oneriler/{suggestion}/cozuldu', [ReviewSuggestionController::class, 'resolve'])->name('oneriler.cozuldu');
    Route::post('/oneriler/{suggestion}/yanit', [ReviewSuggestionController::class, 'reply'])->name('oneriler.yanit');

    // Sürüm karşılaştırma (sorumlu + Süper Admin).
    Route::get('/surumler/kitap/{book}', [RevisionController::class, 'show'])->name('surumler.kitap');

    // Yazışmalar: yazar / dergi editörü gelen kutusu + ek dosya indirme.
    Route::get('/yazismalar', [ContentMessageController::class, 'index'])->name('yazismalar');
    Route::get('/mesajlar/ek/{message}', [ContentMessageController::class, 'attachment'])->name('mesajlar.ek');

    // Görüşmeler (sorumlu planlar).
    Route::post('/gorusmeler/kitap/{book}', [MeetingController::class, 'store'])->name('gorusmeler.store');
    Route::put('/gorusmeler/{meeting}', [MeetingController::class, 'update'])->name('gorusmeler.update');

    // Süper Admin: Yayın Takvimi ve Yazışmalar (salt-okur denetim + sorumlularla iç yazışma).
    Route::middleware('role:super_admin')->prefix('admin-panel')->as('adminpanel.')->group(function () {
        Route::get('/yayin-takvimi', [EditorialCalendarController::class, 'index'])->name('yayin-takvimi');
        Route::get('/yazismalar', [ContentMessageController::class, 'index'])->name('yazismalar');
    });
});
