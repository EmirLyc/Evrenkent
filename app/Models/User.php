<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\NoteType;
use App\Enums\SubscriptionPlan;
use App\Support\PlatformSettings;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'email', 'password', 'is_premium', 'premium_until', 'quota_overrides',
    // Faz I6 — Kullanıcı Bilgileri (Süper Admin düzenler; kayıt formunda yok).
    'phone', 'birth_date', 'country', 'city', 'locale', 'newsletter_opt_in', 'marketing_opt_in',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Yazarlık (Yayın Yönetimi) yetkisi olan roller. Rol PDF'i: Dergi Editörü "Yazar'ın paneline
     * ek olarak" Dergi Yönetimi'ne sahip — editöre ayrıca yazar rolü atamak gerekmiyor.
     */
    public const AUTHOR_ROLES = ['yazar', 'dergi_editoru'];

    /**
     * Yayın İşleri Sorumlusu (12.10.2026 yönetim revizesi; belgelerde kısaca "Admin"): Süper Admin'in
     * atadığı eserleri inceler, yazarla yazışır, nihai onaya gönderir. Finans, kullanıcı ve platform
     * yönetimine erişemez, yayımlayamaz.
     */
    public const ROLE_EDITORIAL = 'yayin_sorumlusu';

    /** Rollerin ekranda görünen adları (sıra = yetki sırası, en yetkili önce). */
    public const ROLE_LABELS = [
        'super_admin' => 'Süper Admin',
        self::ROLE_EDITORIAL => 'Yayın İşleri Sorumlusu',
        'dergi_editoru' => 'Dergi Editörü',
        'yazar' => 'Yazar',
        'okur' => 'Okur',
    ];

    /**
     * Faz I6 — Rolü Düzenle pop-up'ındaki açıklamalar (mockup 10.4). Sıra = pop-up sırası.
     * Süper Admin standart yetkilendirmeyle atanamaz (pop-up'ta kilitli).
     */
    public const ROLE_DESCRIPTIONS = [
        'okur' => 'Kitap satın alma, okuma ve kişisel kütüphane kullanma.',
        'yazar' => 'Okur yetkileri + eser gönderme ve kendi eserlerini yönetme.',
        'dergi_editoru' => 'Okur ve yazar yetkileri + dergi yönetimi, makale toplama ve yayın süreçlerini yönetme.',
        self::ROLE_EDITORIAL => 'Okur yetkileri + atanmış eserlerin editoryal incelemesi ve yayın süreci takibi.',
        'super_admin' => 'Bu rol standart kullanıcı yetkilendirmesiyle atanamaz.',
    ];

    /** Rolü Düzenle'de seçilebilen roller (tek rol kuralı — "her kullanıcı yalnızca bir role sahip olabilir"). */
    public const ASSIGNABLE_ROLES = ['okur', 'yazar', 'dergi_editoru', self::ROLE_EDITORIAL];

    /**
     * Bir rolün kapsadığı alt rol (listede "Yazar · Okur" gibi ikinci rozet — mockup 10.1).
     * Yetki zinciri: Dergi Editörü ⊃ Yazar ⊃ Okur; Yayın İşleri Sorumlusu ⊃ Okur.
     */
    public const ROLE_IMPLIES = [
        'yazar' => 'okur',
        'dergi_editoru' => 'yazar',
        self::ROLE_EDITORIAL => 'okur',
    ];

    public const STATUS_ACTIVE = 'aktif';

    public const STATUS_SUSPENDED = 'askida';

    public static function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? $role;
    }

    public function isEditorialManager(): bool
    {
        return $this->hasRole(self::ROLE_EDITORIAL);
    }

    /** Yönetim panellerinin üst barında adın altında görünen rol adı (en yetkili rol). */
    public function primaryRoleLabel(): string
    {
        return self::roleLabel($this->primaryRole() ?? 'okur');
    }

    /**
     * En yetkili rol (tek rol kuralından önce birden çok rol atanmış eski hesaplarda da tek
     * sonuç). Rolsüz hesapta null.
     */
    public function primaryRole(): ?string
    {
        $names = $this->getRoleNames();

        foreach (array_keys(self::ROLE_LABELS) as $role) {
            if ($names->contains($role)) {
                return $role;
            }
        }

        return $names->first();
    }

    /**
     * Listede ve profilde gösterilecek rol rozetleri: tek rollü hesapta rol + kapsadığı alt rol
     * (mockup: "Yazar · Okur"), birden çok rolü olan eski hesapta atanmış rollerin hepsi.
     *
     * @return list<array{role: string, label: string, implied: bool}>
     */
    public function roleBadges(): array
    {
        $names = $this->getRoleNames()->sortBy(fn ($role) => array_search($role, array_keys(self::ROLE_LABELS), true))->values();

        if ($names->count() > 1) {
            return $names->map(fn ($role) => ['role' => $role, 'label' => self::roleLabel($role), 'implied' => false])->all();
        }

        $role = $names->first();
        if ($role === null) {
            return [];
        }

        $badges = [['role' => $role, 'label' => self::roleLabel($role), 'implied' => false]];
        if (isset(self::ROLE_IMPLIES[$role])) {
            $badges[] = ['role' => self::ROLE_IMPLIES[$role], 'label' => self::roleLabel(self::ROLE_IMPLIES[$role]), 'implied' => true];
        }

        return $badges;
    }

    /**
     * Hesap askıda mı — süreli askının bitiş tarihi geçtiyse kendiliğinden aktif sayılır
     * (ayrı bir zamanlayıcı gerekmesin).
     */
    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED
            && ($this->suspended_until === null || $this->suspended_until->isFuture());
    }

    /** Şu an askıdaki hesaplar (isSuspended ile aynı koşul, sorgu olarak). */
    public function scopeSuspended(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUSPENDED)
            ->where(fn (Builder $q) => $q->whereNull('suspended_until')->orWhere('suspended_until', '>', now()));
    }

    /** Askıda olmayan hesaplar. */
    public function scopeNotSuspended(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', '!=', self::STATUS_SUSPENDED)
            ->orWhere(fn (Builder $q) => $q->whereNotNull('suspended_until')->where('suspended_until', '<=', now())));
    }

    /**
     * Hesabı askıya alır: giriş yapamaz, açık oturumları düşer (veritabanı oturumları silinir,
     * "beni hatırla" anahtarı yenilenir; dosya / çerez sürücüsünde de `EnsureAccountIsActive`
     * bir sonraki istekte çıkış yaptırır).
     */
    public function suspend(self $by, string $reason, ?\DateTimeInterface $until = null): void
    {
        $this->forceFill([
            'status' => self::STATUS_SUSPENDED,
            'suspension_reason' => $reason,
            'suspended_at' => now(),
            'suspended_until' => $until,
            'suspended_by' => $by->getKey(),
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $this->getKey())
                ->delete();
        }
    }

    public function liftSuspension(): void
    {
        $this->forceFill([
            'status' => self::STATUS_ACTIVE,
            'suspension_reason' => null,
            'suspended_at' => null,
            'suspended_until' => null,
            'suspended_by' => null,
        ])->save();
    }

    public function suspendedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'suspended_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_premium' => 'boolean',
            'premium_until' => 'datetime',
            'quota_overrides' => 'array',
            'suspended_at' => 'datetime',
            'suspended_until' => 'datetime',
            'last_login_at' => 'datetime',
            'birth_date' => 'date',
            'newsletter_opt_in' => 'boolean',
            'marketing_opt_in' => 'boolean',
        ];
    }

    /**
     * Süper Admin'in bu hesaba özel verebildiği sınırlar (ücretsiz hesap) — anahtar → etiket.
     * Boş olan genel ayarı (Premium Sistemi) kullanır.
     */
    public const QUOTA_OVERRIDES = [
        'defter' => 'Defter sayısı',
        'defter_words' => 'Defter başına kelime',
        'not' => 'Not',
        'alinti' => 'Alıntı',
    ];

    private function quotaOverride(string $key): ?int
    {
        $value = $this->quota_overrides[$key] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'author_id');
    }

    /** Faz I2: sorumlusu olduğu (kendisine atanmış) kitaplar / sözlükler. */
    public function assignedBooks(): HasMany
    {
        return $this->hasMany(Book::class, 'assignee_id');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'author_id');
    }

    public function editedMagazineIssues(): HasMany
    {
        return $this->hasMany(MagazineIssue::class, 'editor_id');
    }

    /** Editörü olduğu dergiler (Süper Admin atar). */
    public function editedMagazines(): HasMany
    {
        return $this->hasMany(Magazine::class, 'editor_id');
    }

    /** Makale gönderebildiği dergiler (Süper Admin atar). */
    public function authoredMagazines(): BelongsToMany
    {
        return $this->belongsToMany(Magazine::class, 'magazine_author');
    }

    /** Kitap/makale yazabilir mi (Yayın Yönetimi) — yazar ya da dergi editörü. */
    public function canAuthor(): bool
    {
        return $this->hasAnyRole(self::AUTHOR_ROLES);
    }

    /** Yazarlık yetkisi olan kullanıcılar (canAuthor ile aynı koşul, sorgu olarak). */
    public function scopeAuthors(Builder $query): Builder
    {
        return $query->role(self::AUTHOR_ROLES);
    }

    /**
     * Makale gönderebildiği dergiler: yazar olarak atandıkları + editörü oldukları (editör kendi
     * dergisine de yazar — mockup'taki "Editörün Makalesi").
     *
     * @return Collection<int, int>
     */
    public function writableMagazineIds(): Collection
    {
        return $this->authoredMagazines()->pluck('magazines.id')
            ->merge($this->editedMagazines()->pluck('id'))
            ->unique()
            ->values();
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function readingListItems(): HasMany
    {
        return $this->hasMany(ReadingListItem::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Premium şu an geçerli mi — is_premium tek başına yetmez, bitiş tarihi de geçmemiş
     * olmalı (önceden premium_until hiçbir yerde kontrol edilmiyordu, süresi dolan üye
     * premium sayılmaya devam ediyordu). premium_until boşsa süresiz premium (Süper Admin
     * elle verebiliyor).
     */
    public function isPremium(): bool
    {
        return $this->is_premium
            && ($this->premium_until === null || $this->premium_until->isFuture());
    }

    /** Şu an geçerli premium üyeler (isPremium ile aynı koşul, sorgu olarak). */
    public function scopePremium(Builder $query): Builder
    {
        return $query->where('is_premium', true)
            ->where(fn (Builder $q) => $q->whereNull('premium_until')->orWhere('premium_until', '>', now()));
    }

    /**
     * Premium abonelik satın alır (mock ödeme — gerçek gateway gelene kadar purchase() ile
     * aynı yaklaşım). Zaten premium olan üyenin süresi bitiş tarihinin üzerine eklenir,
     * yani erken yenileme kalan günleri yakmaz.
     */
    public function subscribe(SubscriptionPlan $plan): Subscription
    {
        $startsAt = $this->isPremium() && $this->premium_until !== null ? $this->premium_until : now();
        $endsAt = $plan->endsAt($startsAt);

        $subscription = $this->subscriptions()->create([
            'plan' => $plan,
            'amount' => $plan->price(),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'payment_status' => 'completed',
        ]);

        $this->update(['is_premium' => true, 'premium_until' => $endsAt]);

        return $subscription;
    }

    /**
     * Çalışma alanındaki (Defter/Not/Alıntı) kayıt sınırı — premium üyede sınırsız (null),
     * ücretsiz hesapta Süper Admin'in ayarladığı kota (her alan ayrı, varsayılan 10). Fosforun
     * sınırı yok (Faz H3).
     */
    public function noteQuota(NoteType $type): ?int
    {
        if ($this->isPremium() || ! in_array($type, NoteType::quotaTypes(), true)) {
            return null;
        }

        return $this->quotaOverride($type->value) ?? PlatformSettings::noteQuota($type);
    }

    /**
     * Okuma sayfasında metinde gösterilecek alıntı / not / fosforlar (Faz H3). Konumsuz eski
     * kayıtlar (elle eklenenler) metinde görünmez, listelerde durur.
     *
     * @return list<array<string, mixed>>
     */
    public function readingMarksFor(Model $work): array
    {
        return $this->notes()
            ->where('noteable_type', $work::class)
            ->where('noteable_id', $work->getKey())
            ->whereIn('type', NoteType::readingMarks())
            ->whereNotNull('anchor')
            ->oldest()
            ->get()
            ->map->toReadingMark()
            ->all();
    }

    /** Bir defterin kelime sınırı — ücretsiz hesapta Süper Admin'in ayarı (varsayılan 1.000; hesaba özel verilebilir), premiumda yok. */
    public function notebookWordLimit(): ?int
    {
        return $this->isPremium() ? null : ($this->quotaOverride('defter_words') ?? (int) PlatformSettings::get('quota_defter_words'));
    }

    public function canCreateNote(NoteType $type): bool
    {
        $quota = $this->noteQuota($type);

        return $quota === null || $this->notes()->where('type', $type)->count() < $quota;
    }

    public function hasFavorited(Model $favoritable): bool
    {
        return $this->favorites()
            ->where('favoritable_type', $favoritable::class)
            ->where('favoritable_id', $favoritable->getKey())
            ->exists();
    }

    public function hasPurchased(Book $book): bool
    {
        return $this->purchases()->where('book_id', $book->id)->exists();
    }

    public function hasInCart(Book $book): bool
    {
        return $this->cartItems()->where('book_id', $book->id)->exists();
    }

    /**
     * Gerçek ödeme entegrasyonu (Stripe/iyzico) gelecek bir faz — bu metod ödeme
     * sorulmadan anında/mock tamamlanmış bir satın alma kaydı oluşturur. Hem tekil
     * "Satın Al" (PurchaseController) hem sepet ödemesi (CartController) bunu kullanır.
     * Tutar Book::priceFor()'dan gelir (geçerli kampanya indirimi varsa o).
     */
    public function purchase(Book $book): Purchase
    {
        return $this->purchases()->firstOrCreate([
            'book_id' => $book->id,
        ], [
            'amount' => $book->priceFor($this),
            'purchased_at' => now(),
            'payment_status' => 'completed',
        ]);
    }

    public function readingListItemFor(Model $readable): ?ReadingListItem
    {
        return $this->readingListItems()
            ->where('readable_type', $readable::class)
            ->where('readable_id', $readable->getKey())
            ->first();
    }

    /**
     * Giriş / kayıt sonrası yönlendirilecek yol: rolden bağımsız herkes anasayfaya
     * gelir (2026-09-30 müşteri isteği — panele doğrudan düşürülmek istenmiyor,
     * panel sidebar'da bir tık uzakta). Korumalı bir linke tıklayıp girişe
     * yönlenen kullanıcı yine redirect()->intended() ile o sayfaya döner.
     *
     * İstisnalar (12.10.2026): Yayın İşleri Sorumlusu'nun okur tarafında işi yok,
     * tek işi kendi paneli — doğrudan oraya gelir (Faz I1). Süper Admin de girişte
     * paneline, Genel Bakış'a düşer ("Süper Admin'e Dair": varsayılan açılış sayfası).
     */
    public function redirectPath(): string
    {
        if ($this->hasRole('super_admin') || $this->isEditorialManager()) {
            return $this->panelPath();
        }

        return '/';
    }

    /**
     * Kullanıcının rolüne göre kendi paneli (eski /admin yer imleri buraya düşer).
     * Süper Admin -> kendi dashboard'u, Yayın İşleri Sorumlusu -> kendi paneli,
     * Dergi Editörü -> kendi dashboard'u, Yazar -> Taslaklarım, Okur -> Anasayfa.
     */
    public function panelPath(): string
    {
        if ($this->hasRole('super_admin')) {
            return '/panel/admin-panel';
        }

        if ($this->isEditorialManager()) {
            return '/panel/yayin-isleri';
        }

        if ($this->hasRole('dergi_editoru')) {
            return '/panel/dergi';
        }

        if ($this->hasRole('yazar')) {
            return '/panel/yayinlarim/taslaklarim';
        }

        return '/';
    }
}
