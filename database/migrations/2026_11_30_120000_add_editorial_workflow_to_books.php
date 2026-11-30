<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yönetim revizesi (12.10.2026), Faz I2 — yeni yayın akışı (kitaplar).
 *
 * books: o anki sorumlu (assignee_id — Yayın İşleri Sorumlusu ya da Süper Admin), atanma anı,
 * editoryal aşama (App\Enums\ReviewStage; ContentStatus'a dokunmadan ayrı sütun), Süper Admin'in
 * yayın planındaki iki hedef tarih (yayın tarihi mevcut scheduled_publish_at) ve planın girildiği
 * an (girildiyse yazarın "önerilen yayın tarihi" artık onu ezemez).
 *
 * editorial_assignments: atama geçmişi, polimorfik (ileride makale / dergi sayısı / sözlük de).
 * Bir eserin açık (ended_at boş) tek ataması olur; sorumlu değişince eskisi kapatılır.
 *
 * Yıkıcı değil: yalnız sütun/tablo ekler; mevcut kayıtların aşaması durumlarından doldurulur.
 * MySQL ve SQLite uyumlu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->foreignId('assignee_id')->nullable()->after('author_id')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('assignee_id');
            $table->string('review_stage', 32)->nullable()->after('status')->index();
            $table->date('editorial_review_due_at')->nullable()->after('scheduled_publish_at');
            $table->date('ready_due_at')->nullable()->after('editorial_review_due_at');
            $table->timestamp('publication_planned_at')->nullable()->after('ready_due_at');
        });

        Schema::create('editorial_assignments', function (Blueprint $table) {
            $table->id();
            $table->morphs('assignable');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ended_at']);
        });

        // Mevcut kayıtlar: aşama durumdan (ReviewStage::forStatus ile aynı eşleme).
        foreach ([
            'gonderildi' => 'ilk_degerlendirme',
            // Kitapta "İncelemede" eski akışta kullanılmıyordu; atanmamış olduğu için ilk değerlendirme.
            'incelemede' => 'ilk_degerlendirme',
            'revizyon_istendi' => 'revizyonda',
            'onaylandi' => 'yayina_hazir',
        ] as $status => $stage) {
            DB::table('books')->where('status', $status)->whereNull('review_stage')->update(['review_stage' => $stage]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('editorial_assignments');

        Schema::table('books', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assignee_id');
            $table->dropIndex(['review_stage']);
            $table->dropColumn(['assigned_at', 'review_stage', 'editorial_review_due_at', 'ready_due_at', 'publication_planned_at']);
        });
    }
};
