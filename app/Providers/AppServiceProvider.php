<?php

namespace App\Providers;

use App\Support\AccountHistory;
use App\Support\AuditLog;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // İşlem kaydı: giriş / çıkış / başarısız giriş / kayıt / şifre sıfırlama (Faz I1).
        AuditLog::listen();
        AccountHistory::listen();
    }
}
