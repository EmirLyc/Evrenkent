<?php

namespace App\Support;

use App\Enums\ContentStatus;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

/**
 * Faz I6 — Kullanıcı Yönetimi'nin hesap geçmişi (mockup 10.5) ve hesap olayları. Kayıtlar
 * I1'deki `AuditLog::record` ile `activity_log`'a düşer; burası (a) I1'in kaydetmediği hesap
 * olaylarını ekler (son giriş, e-posta doğrulama, profil / şifre değişikliği, askıya alma) ve
 * (b) kayıtları ekranda gösterilecek hâle çevirir (kategori, başlık, açıklama, işlemi yapan,
 * cihaz).
 *
 * Bir kullanıcının geçmişi = konusu (subject) o kullanıcı olan kayıtlar + işlemi (causer) onun
 * yaptığı kayıtlar — görselde hem kendi girişleri / yayın gönderimi hem Süper Admin'in ona
 * yaptığı rol ataması var.
 */
class AccountHistory
{
    /** Filtrede ve "İlgili Bilgi" etiketinde görünen kategoriler. */
    public const CATEGORIES = [
        'guvenlik' => 'Güvenlik',
        'hesap' => 'Hesap',
        'rol' => 'Rol',
        'yayin' => 'Yayın',
    ];

    /** `hesap` log'undaki güvenlik olayları (geri kalanı "Hesap" kategorisi). */
    public const SECURITY_EVENTS = ['giris', 'cikis', 'giris_basarisiz', 'sifre_sifirlama', 'sifre_degisti'];

    /** "Tüm Zamanlar" açılır listesinin seçenekleri (gün). */
    public const PERIODS = [
        '7' => 'Son 7 gün',
        '30' => 'Son 30 gün',
        '90' => 'Son 90 gün',
        '365' => 'Son 1 yıl',
    ];

    /** Profil alanlarının ekrandaki adları (değişen alanlar açıklamasında). */
    public const FIELD_LABELS = [
        'name' => 'Ad Soyad',
        'email' => 'E-posta',
        'phone' => 'Telefon',
        'birth_date' => 'Doğum Tarihi',
        'country' => 'Ülke',
        'city' => 'Şehir',
        'locale' => 'Dil Tercihi',
        'newsletter_opt_in' => 'Bülten Aboneliği',
        'marketing_opt_in' => 'Pazarlama İletişimi',
        'is_premium' => 'Premium',
        'premium_until' => 'Premium Bitiş Tarihi',
        'quota_overrides' => 'Hesaba özel sınırlar',
    ];

    /** Dil Tercihi seçenekleri. */
    public const LOCALES = ['tr' => 'Türkçe', 'en' => 'İngilizce'];

    /** Son giriş zamanı / IP'si ve e-posta doğrulama kaydı (AppServiceProvider::boot). */
    public static function listen(): void
    {
        Event::listen(Login::class, function (Login $event) {
            if (! $event->user instanceof User) {
                return;
            }

            // updated_at'e dokunmadan (giriş bir profil değişikliği değil).
            DB::table('users')->where('id', $event->user->getKey())->update([
                'last_login_at' => now(),
                'last_login_ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
            ]);
        });

        Event::listen(Verified::class, fn (Verified $event) => $event->user instanceof User
            ? AuditLog::record(AuditLog::LOG_ACCOUNT, 'eposta_dogrulandi', 'E-posta doğrulandı', $event->user, $event->user)
            : null);
    }

    /**
     * Profil alanları değişti — yalnız gerçekten değişen alanlar varsa kaydeder.
     *
     * @param  list<string>  $fields
     */
    public static function profileUpdated(User $user, array $fields, ?User $by = null): void
    {
        $fields = array_values(array_intersect($fields, array_keys(self::FIELD_LABELS)));

        if ($fields === []) {
            return;
        }

        AuditLog::record(AuditLog::LOG_ACCOUNT, 'profil_guncellendi', 'Profil bilgileri güncellendi', $user, $by ?? $user, [
            'alanlar' => $fields,
        ]);
    }

    public static function passwordChanged(User $user, ?User $by = null): void
    {
        AuditLog::record(AuditLog::LOG_ACCOUNT, 'sifre_degisti', 'Şifre değiştirildi', $user, $by ?? $user);
    }

    public static function suspended(User $user, User $by): void
    {
        AuditLog::record(AuditLog::LOG_ACCOUNT, 'askiya_alindi', 'Hesap askıya alındı', $user, $by, array_filter([
            'sebep' => $user->suspension_reason,
            'bitis' => $user->suspended_until?->toDateString(),
        ]));
    }

    public static function unsuspended(User $user, User $by): void
    {
        AuditLog::record(AuditLog::LOG_ACCOUNT, 'askidan_cikarildi', 'Askı kaldırıldı', $user, $by);
    }

    /** Kullanıcının geçmişi: konusu ya da yapanı o olan kayıtlar, en yeni önce. */
    public static function query(User $user): Builder
    {
        return Activity::query()
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey()))
                ->orWhere(fn (Builder $q) => $q->where('causer_type', $user->getMorphClass())->where('causer_id', $user->getKey())))
            ->with(['causer', 'subject'])
            ->latest('id');
    }

    /** Kategori filtresi (Tüm İşlemler ▾). */
    public static function whereCategory(Builder $query, string $category): Builder
    {
        return match ($category) {
            'guvenlik' => $query->where('log_name', AuditLog::LOG_ACCOUNT)->whereIn('event', self::SECURITY_EVENTS),
            'hesap' => $query->where('log_name', AuditLog::LOG_ACCOUNT)->whereNotIn('event', self::SECURITY_EVENTS),
            'rol' => $query->where('log_name', AuditLog::LOG_ROLE),
            'yayin' => $query->where('log_name', AuditLog::LOG_PUBLICATION),
            default => $query,
        };
    }

    public static function category(Activity $activity): string
    {
        return match ($activity->log_name) {
            AuditLog::LOG_ROLE => 'rol',
            AuditLog::LOG_PUBLICATION => 'yayin',
            default => in_array($activity->event, self::SECURITY_EVENTS, true) ? 'guvenlik' : 'hesap',
        };
    }

    /** Kategori etiketinin renkleri (mockup 10.5: Güvenlik yeşil, Hesap mavi, Rol lila, Yayın sarı). */
    public static function categoryClasses(string $category): string
    {
        return match ($category) {
            'guvenlik' => 'bg-emerald-50 text-emerald-700',
            'rol' => 'bg-violet-50 text-violet-700',
            'yayin' => 'bg-amber-50 text-amber-700',
            default => 'bg-sky-50 text-sky-700',
        };
    }

    /** Satır başındaki ikon (heroicon adı) ve rengi. */
    public static function icon(Activity $activity): array
    {
        return match ($activity->event) {
            'giris' => ['arrow-right-end-on-rectangle', 'bg-emerald-50 text-emerald-600'],
            'cikis' => ['arrow-left-start-on-rectangle', 'bg-slate-100 text-slate-500'],
            'giris_basarisiz' => ['exclamation-triangle', 'bg-red-50 text-red-600'],
            'sifre_sifirlama', 'sifre_degisti' => ['key', 'bg-amber-50 text-amber-600'],
            'eposta_dogrulandi' => ['envelope', 'bg-sky-50 text-sky-600'],
            'askiya_alindi' => ['no-symbol', 'bg-red-50 text-red-600'],
            'askidan_cikarildi' => ['check-circle', 'bg-emerald-50 text-emerald-600'],
            'rol_degisti' => ['shield-check', 'bg-violet-50 text-violet-600'],
            'durum_degisti' => ['book-open', 'bg-amber-50 text-amber-600'],
            'kayit', 'hesap_olusturuldu' => ['user-plus', 'bg-emerald-50 text-emerald-600'],
            default => ['pencil-square', 'bg-sky-50 text-sky-600'],
        };
    }

    /** "İşlem" sütunu. */
    public static function title(Activity $activity): string
    {
        return match ($activity->event) {
            'giris' => 'Başarılı giriş',
            'cikis' => 'Oturum kapatıldı',
            'giris_basarisiz' => 'Başarısız giriş denemesi',
            'kayit', 'hesap_olusturuldu' => 'Hesap oluşturuldu',
            'sifre_sifirlama' => 'Şifre sıfırlandı',
            'sifre_degisti' => 'Şifre değiştirildi',
            'eposta_dogrulandi' => 'E-posta doğrulandı',
            'profil_guncellendi' => 'Profil bilgileri güncellendi',
            'askiya_alindi' => 'Hesap askıya alındı',
            'askidan_cikarildi' => 'Askı kaldırıldı',
            'hesap_silindi' => 'Hesap silindi',
            'rol_degisti' => self::roleTitle($activity),
            'durum_degisti' => 'Yayın durumu değişti',
            default => (string) $activity->description,
        };
    }

    /** "Açıklama" sütunu. */
    public static function detail(Activity $activity): string
    {
        $props = $activity->properties;

        return match ($activity->event) {
            'giris' => 'Hesaba yeni oturum açıldı.',
            'cikis' => 'Hesaptan çıkış yapıldı.',
            'giris_basarisiz' => 'Hatalı bilgilerle ya da askıdaki hesaba giriş denendi.',
            'kayit' => 'Yeni kullanıcı kaydoldu.',
            'hesap_olusturuldu' => 'Hesap Süper Admin tarafından açıldı.',
            'sifre_sifirlama' => 'Şifre sıfırlama bağlantısıyla yeni şifre belirlendi.',
            'sifre_degisti' => $activity->causer_id === $activity->subject_id ? 'Hesap sahibi tarafından şifre değiştirildi.' : 'Şifre yönetici tarafından değiştirildi.',
            'eposta_dogrulandi' => 'E-posta adresi doğrulandı.',
            'profil_guncellendi' => 'Değişen alanlar: '.collect($props->get('alanlar', []))->map(fn ($f) => self::FIELD_LABELS[$f] ?? $f)->implode(', ').'.',
            'askiya_alindi' => trim('Sebep: '.($props->get('sebep') ?: '—').'.'.($props->get('bitis') ? ' Bitiş: '.\Illuminate\Support\Carbon::parse($props->get('bitis'))->translatedFormat('j M Y').'.' : ' Süresiz.')),
            'askidan_cikarildi' => 'Hesap yeniden aktif.',
            'hesap_silindi' => (string) $props->get('email'),
            'rol_degisti' => self::roleDetail($activity),
            'durum_degisti' => self::publicationDetail($activity),
            default => '',
        };
    }

    /** "İşlemi Yapan" sütunu. */
    public static function actor(Activity $activity, User $user): string
    {
        $causer = $activity->causer;

        if (! $causer instanceof User) {
            return $activity->event === 'giris_basarisiz' ? 'Bilinmiyor' : 'Sistem';
        }

        if ($causer->is($user)) {
            return 'Kullanıcı (kendi)';
        }

        return $causer->name.' ('.$causer->primaryRoleLabel().')';
    }

    /** "IP / Cihaz" sütunu — [ip, "Chrome / Windows"]; konsoldan gelen kayıtta ikisi de null. */
    public static function device(Activity $activity): array
    {
        return [$activity->properties->get('ip'), self::parseUserAgent($activity->properties->get('user_agent'))];
    }

    /** Kaba tarayıcı / işletim sistemi tespiti ("Chrome / Windows"). */
    public static function parseUserAgent(?string $agent): ?string
    {
        if (! $agent) {
            return null;
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        $parts = array_filter([$browser, $os]);

        return $parts ? implode(' / ', $parts) : mb_substr($agent, 0, 40);
    }

    private static function roleTitle(Activity $activity): string
    {
        $new = (array) $activity->properties->get('yeni', []);

        if (count($new) === 1) {
            return User::roleLabel($new[0]).' rolü atandı';
        }

        return $new === [] ? 'Rolü kaldırıldı' : 'Rolleri değiştirildi';
    }

    private static function roleDetail(Activity $activity): string
    {
        $labels = fn ($roles) => collect((array) $roles)->map(fn ($r) => User::roleLabel($r))->implode(', ') ?: 'rol yok';
        $old = (array) $activity->properties->get('eski', []);
        $new = (array) $activity->properties->get('yeni', []);

        return $old === []
            ? 'Kullanıcının rolü "'.$labels($new).'" olarak belirlendi.'
            : 'Kullanıcının rolü "'.$labels($old).'" → "'.$labels($new).'" olarak güncellendi.';
    }

    private static function publicationDetail(Activity $activity): string
    {
        $subject = $activity->subject;
        $title = $subject?->title ? '"'.$subject->title.'"' : 'Silinmiş eser';
        $from = ContentStatus::tryFrom((string) $activity->properties->get('eski'))?->label() ?? '—';
        $to = ContentStatus::tryFrom((string) $activity->properties->get('yeni'))?->label() ?? '—';

        return "{$title}: {$from} → {$to}.";
    }
}
