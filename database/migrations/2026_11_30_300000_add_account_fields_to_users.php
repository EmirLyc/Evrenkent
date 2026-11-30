<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faz I6 — Kullanıcı Yönetimi: hesap durumu (askıya alma), son giriş ve profil alanları.
 * Hepsi nullable ya da varsayılanlı; dolu Railway MySQL'de veri değiştirmeden eklenir.
 * Mevcut kullanıcılar "aktif" başlar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 16)->default('aktif')->after('remember_token');
            $table->text('suspension_reason')->nullable()->after('status');
            $table->timestamp('suspended_at')->nullable()->after('suspension_reason');
            $table->timestamp('suspended_until')->nullable()->after('suspended_at');
            $table->foreignId('suspended_by')->nullable()->after('suspended_until')->constrained('users')->nullOnDelete();

            $table->timestamp('last_login_at')->nullable()->after('suspended_by');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');

            $table->string('phone', 32)->nullable()->after('email');
            $table->date('birth_date')->nullable()->after('phone');
            $table->string('country', 80)->nullable()->after('birth_date');
            $table->string('city', 80)->nullable()->after('country');
            $table->string('locale', 8)->nullable()->after('city');
            $table->boolean('newsletter_opt_in')->nullable()->after('locale');
            $table->boolean('marketing_opt_in')->nullable()->after('newsletter_opt_in');

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status', 'suspension_reason', 'suspended_at', 'suspended_until',
                'last_login_at', 'last_login_ip',
                'phone', 'birth_date', 'country', 'city', 'locale', 'newsletter_opt_in', 'marketing_opt_in',
            ]);
        });
    }
};
