<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Yönetim revizesi (12.10.2026), Faz I3 — Kitap Bilgilerini Düzenle (5 sekme), kitap bazlı premium
 * indirimi, satıştan kaldırma (pasif) ve 3 seviyeli kategoriler.
 *
 * books: görsellerdeki (3.1.1–3.1.5) yeni alanlar — hepsi boş bırakılabilir. Premium indirimi
 * varsayılan olarak "global" (Premium Sistemi'ndeki oran); is_on_sale varsayılan true (mevcut
 * kitapların hepsi satışta kalır).
 *
 * categories: parent_id + level (1–3) + sıra + aktif/pasif + açıklama + son güncelleyen. Mevcut
 * (düz) kategoriler kök (level 1) olarak kalır — veri kaybı yok.
 *
 * Yıkıcı değil; MySQL ve SQLite uyumlu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            // Temel Bilgiler
            $table->string('language', 8)->nullable()->after('subtitle');
            $table->string('series', 255)->nullable()->after('language');
            $table->json('co_authors')->nullable()->after('series');
            $table->string('short_summary', 500)->nullable()->after('description');

            // Tanıtım Bilgileri
            $table->string('back_cover_text', 500)->nullable()->after('short_summary');
            $table->json('keywords')->nullable()->after('back_cover_text');
            $table->json('target_audiences')->nullable()->after('keywords');
            $table->string('promo_video_url', 500)->nullable()->after('target_audiences');

            // Kapak ve Ön Okuma (okura gösterimi sonraki iş — şimdilik yalnız ayar)
            $table->boolean('preview_enabled')->default(false)->after('cover_image');
            $table->unsignedSmallInteger('preview_page_count')->nullable()->after('preview_enabled');

            // Yayın Bilgileri (bibliyografik)
            $table->string('isbn', 32)->nullable()->after('preview_page_count');
            $table->string('publication_type', 32)->nullable()->after('isbn');
            $table->unsignedSmallInteger('edition_number')->nullable()->after('publication_type');
            $table->unsignedSmallInteger('publication_year')->nullable()->after('edition_number');
            $table->string('print_language', 8)->nullable()->after('publication_year');
            $table->string('format', 32)->nullable()->after('print_language');
            $table->string('original_language', 8)->nullable()->after('format');
            $table->string('dimensions', 64)->nullable()->after('original_language');
            $table->string('translator', 255)->nullable()->after('dimensions');
            $table->text('publication_notes')->nullable()->after('translator');

            // Fiyatlandırma
            $table->string('premium_discount_mode', 10)->default('global')->after('discount_ends_at');
            $table->unsignedTinyInteger('premium_discount_percent')->nullable()->after('premium_discount_mode');
            $table->boolean('is_on_sale')->default(true)->after('premium_discount_percent')->index();
            $table->timestamp('sales_closed_at')->nullable()->after('is_on_sale');
            $table->string('sales_closed_reason', 500)->nullable()->after('sales_closed_at');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('categories')->nullOnDelete();
            $table->unsignedTinyInteger('level')->default(1)->after('parent_id');
            $table->unsignedInteger('position')->default(0)->after('level');
            $table->boolean('is_active')->default(true)->after('position');
            $table->text('description')->nullable()->after('slug');
            $table->foreignId('updated_by')->nullable()->after('description')->constrained('users')->nullOnDelete();

            $table->index(['parent_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['parent_id', 'position']);
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['level', 'position', 'is_active', 'description']);
        });

        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex(['is_on_sale']);
            $table->dropColumn([
                'language', 'series', 'co_authors', 'short_summary', 'back_cover_text', 'keywords',
                'target_audiences', 'promo_video_url', 'preview_enabled', 'preview_page_count', 'isbn',
                'publication_type', 'edition_number', 'publication_year', 'print_language', 'format',
                'original_language', 'dimensions', 'translator', 'publication_notes',
                'premium_discount_mode', 'premium_discount_percent', 'is_on_sale', 'sales_closed_at',
                'sales_closed_reason',
            ]);
        });
    }
};
