<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

/**
 * İşlem kaydı (spatie/laravel-activitylog, `activity_log` tablosu) — 12.10.2026 yönetim revizesi,
 * Faz I1. İleride Kullanıcılar › Hesap Geçmişi (Faz I6) ve Güvenlik ve İşlem Kayıtları (Faz I7)
 * bu kayıtları okuyacak. Tek giriş noktası burası: log adları, olay adları ve ortak özellikler
 * (IP, tarayıcı) tek yerde.
 *
 * Kayıt şekli: log_name = alan (hesap / rol / yayin), event = olay anahtarı, subject = ilgili
 * kayıt (kullanıcı, kitap…), causer = işlemi yapan (yoksa "Sistem": zamanlayıcı, başarısız giriş).
 */
class AuditLog
{
    public const LOG_ACCOUNT = 'hesap';

    public const LOG_ROLE = 'rol';

    public const LOG_PUBLICATION = 'yayin';

    /** Laravel kimlik doğrulama olaylarını dinler (AppServiceProvider::boot). */
    public static function listen(): void
    {
        Event::listen(Login::class, fn (Login $e) => $e->user instanceof User
            ? self::record(self::LOG_ACCOUNT, 'giris', 'Giriş yaptı', $e->user, $e->user)
            : null);

        Event::listen(Logout::class, fn (Logout $e) => $e->user instanceof User
            ? self::record(self::LOG_ACCOUNT, 'cikis', 'Çıkış yaptı', $e->user, $e->user)
            : null);

        // Başarısız giriş: işlemi yapan bilinmiyor (causer yok); e-posta kayıtlıysa subject o hesap.
        // Şüpheli olay sayımı (kısa sürede N başarısız deneme) Faz I7'de bu kayıtlardan yapılacak.
        Event::listen(Failed::class, fn (Failed $e) => self::record(
            self::LOG_ACCOUNT, 'giris_basarisiz', 'Başarısız giriş denemesi',
            $e->user instanceof User ? $e->user : null, null,
            ['email' => $e->credentials['email'] ?? null],
        ));

        Event::listen(Registered::class, fn (Registered $e) => $e->user instanceof User
            ? self::record(self::LOG_ACCOUNT, 'kayit', 'Hesap oluşturuldu', $e->user, $e->user)
            : null);

        Event::listen(PasswordReset::class, fn (PasswordReset $e) => $e->user instanceof User
            ? self::record(self::LOG_ACCOUNT, 'sifre_sifirlama', 'Şifresini sıfırladı', $e->user, $e->user)
            : null);
    }

    /**
     * Rol değişikliği — yalnız gerçekten değiştiyse kaydeder (syncRoles aynı rolleri yeniden
     * yazdığında boş kayıt düşmesin).
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public static function roleChanged(User $user, array $before, array $after, ?User $by = null): void
    {
        sort($before);
        sort($after);

        if ($before === $after) {
            return;
        }

        self::record(self::LOG_ROLE, 'rol_degisti', 'Rolü değiştirildi', $user, $by ?? auth()->user(), [
            'eski' => $before,
            'yeni' => $after,
            'eklenen' => array_values(array_diff($after, $before)),
            'kaldirilan' => array_values(array_diff($before, $after)),
        ]);
    }

    /**
     * İçerik durum değişikliği (kitap / sözlük / makale / dergi sayısı) — LogsStatusChanges trait'i
     * çağırır, yani durum hangi yoldan değişirse değişsin (onay, ret, yayın, zamanlayıcı) kayıt düşer.
     */
    public static function statusChanged(Model $subject, ?string $from, ?string $to): void
    {
        self::record(self::LOG_PUBLICATION, 'durum_degisti', 'Durum değişti', $subject, auth()->user(), [
            'eski' => $from,
            'yeni' => $to,
        ]);
    }

    /**
     * Editoryal akış adımı (Faz I2): sorumlu atama, yayın planı, nihai onaya gönderme, geri
     * gönderme, sorumlunun revizyon istemesi, yayın onayı, yazarın yayınevine göndermesi.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function editorial(Model $subject, string $event, string $description, ?User $by, array $properties = []): void
    {
        self::record(self::LOG_PUBLICATION, $event, $description, $subject, $by, $properties);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $log, string $event, string $description, ?Model $subject = null, ?Model $causer = null, array $properties = []): void
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $logger = activity($log)->event($event)->withProperties(array_filter([
            ...$properties,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ], fn ($value) => $value !== null && $value !== ''));

        if ($subject) {
            $logger->performedOn($subject);
        }

        // causedBy(null) spatie'de "giriş yapan kullanıcı"ya düşer; causer yoksa (Sistem) bilerek boş bırak.
        $causer ? $logger->causedBy($causer) : $logger->causedByAnonymous();

        $logger->log($description);
    }
}
