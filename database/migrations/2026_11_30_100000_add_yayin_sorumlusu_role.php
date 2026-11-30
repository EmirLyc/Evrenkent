<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Yönetim revizesi (12.10.2026), Faz I1: yeni rol "Yayın İşleri Sorumlusu" (kısa adı "Admin").
 * Railway'deki dolu veritabanında da çalışır: rol yoksa eklenir, varsa dokunulmaz. Demo hesapları
 * burada değil DemoContentSeeder'da (canlıya demo kullanıcı sızmasın).
 */
return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('roles')->where('name', 'yayin_sorumlusu')->where('guard_name', 'web')->exists();

        if (! $exists) {
            DB::table('roles')->insert([
                'name' => 'yayin_sorumlusu',
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Bilerek boş: rolü geri almak bu role atanmış kullanıcıların atamalarını da silerdi
     * (yıkıcı). Gerekirse elle kaldırılır.
     */
    public function down(): void
    {
        //
    }
};
