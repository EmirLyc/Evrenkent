<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faz I4 (12.10.2026 yönetim revizesi): inceleme ve iletişim katmanı. Yıkıcı değil — yalnız yeni
 * tablolar ve content_messages'a boş/varsayılanlı sütunlar (eski yazışma geçmişi "yazar" kanalında
 * aynen kalır). MySQL ve SQLite uyumlu.
 *
 *  - review_suggestions: metne bağlı düzeltme önerisi / yorum (polimorfik: kitap şimdi, makale I5).
 *  - content_revisions: yazarın her gönderiminde bölümlerin anlık görüntüsü (sürüm karşılaştırma).
 *  - content_messages: kanal (yazar | ic), ek dosya.
 *  - conversation_reads: kullanıcının bir yazışmayı en son okuduğu an (okunmamış rozeti, ✓✓).
 *  - meetings + meeting_participants: görüşme (Zoom bağlantısı + tarih + gündem + not).
 *  - editorial_alerts: kaçırılan hedef tarih için Süper Admin'e bir kez bildirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_suggestions', function (Blueprint $table) {
            $table->id();
            $table->morphs('suggestable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('status', 20)->default('taslak')->index();
            $table->text('quote');
            $table->json('anchor')->nullable();
            $table->unsignedInteger('chapter_order')->nullable();
            $table->string('chapter_title')->nullable();
            $table->string('page', 20)->nullable();
            $table->text('suggested_text')->nullable();
            $table->text('explanation')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('author_reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('content_revisions', function (Blueprint $table) {
            $table->id();
            $table->morphs('revisable');
            $table->unsignedInteger('number');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('snapshot');
            $table->timestamps();
            $table->unique(['revisable_type', 'revisable_id', 'number']);
        });

        Schema::table('content_messages', function (Blueprint $table) {
            $table->string('channel', 20)->default('yazar')->index();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
            $table->string('attachment_mime', 120)->nullable();
        });

        Schema::create('conversation_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('readable');
            $table->string('channel', 20)->default('yazar');
            $table->timestamp('last_read_at');
            $table->unique(['user_id', 'readable_type', 'readable_id', 'channel'], 'conversation_reads_unique');
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->morphs('meetable');
            $table->foreignId('organizer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->dateTime('starts_at')->index();
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->string('join_url', 500)->nullable();
            $table->text('agenda')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('planlandi');
            $table->timestamps();
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['meeting_id', 'user_id']);
        });

        Schema::create('editorial_alerts', function (Blueprint $table) {
            $table->id();
            $table->morphs('alertable');
            $table->string('milestone', 30);
            $table->date('due_on');
            $table->timestamps();
            $table->unique(['alertable_type', 'alertable_id', 'milestone', 'due_on'], 'editorial_alerts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('editorial_alerts');
        Schema::dropIfExists('meeting_participants');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('conversation_reads');
        Schema::table('content_messages', function (Blueprint $table) {
            $table->dropIndex(['channel']);
            $table->dropColumn(['channel', 'attachment_path', 'attachment_name', 'attachment_size', 'attachment_mime']);
        });
        Schema::dropIfExists('content_revisions');
        Schema::dropIfExists('review_suggestions');
    }
};
