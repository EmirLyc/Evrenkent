<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountHistory;
use App\Support\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/**
 * Süper Admin › Kullanıcı Yönetimi (12.10.2026 revizesi, Faz I6 — mockup 10.1–10.5):
 * Kullanıcılar listesi (rol sekmeleri, KPI, filtreler, önizleme paneli), Kullanıcıyı Görüntüle,
 * Rolü Düzenle (tek rol), Hesap Geçmişi, askıya alma. Kalıcı silme yok — yerine askıya alma.
 * Bilgileri Düzenle / Yeni Kullanıcı formu Faz 5'ten (madde 31) kaldı, yeni alanlarla.
 */
class AdminUserController extends Controller
{
    /** Liste üstündeki rol sekmeleri: sekme anahtarı (?rol=) → başlık. */
    public const ROLE_TABS = [
        'okur' => 'Okurlar',
        'yazar' => 'Yazarlar',
        'dergi_editoru' => 'Dergi Editörleri',
        User::ROLE_EDITORIAL => 'Yayın İşleri Sorumluları',
        'super_admin' => 'Süper Admin',
    ];

    /** Kayıt Tarihi filtresi. */
    public const REGISTERED_FILTERS = [
        '7' => 'Son 7 gün',
        '30' => 'Son 30 gün',
        'ay' => 'Bu ay',
        'yil' => 'Bu yıl',
    ];

    public const PER_PAGE = [20, 50, 100];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $filters = [
            'q' => trim($request->string('q')->toString()),
            'rol' => in_array($request->query('rol'), array_keys(User::ROLE_LABELS), true) ? $request->query('rol') : '',
            'durum' => in_array($request->query('durum'), ['aktif', 'askida'], true) ? $request->query('durum') : '',
            'premium' => in_array($request->query('premium'), ['aktif', 'pasif'], true) ? $request->query('premium') : '',
            'kayit' => array_key_exists((string) $request->query('kayit'), self::REGISTERED_FILTERS) ? (string) $request->query('kayit') : '',
        ];
        $sort = in_array($request->query('sirala'), ['ad', '-ad', 'kayit', '-kayit', 'giris'], true) ? $request->query('sirala') : 'ad';
        $perPage = in_array((int) $request->query('adet'), self::PER_PAGE, true) ? (int) $request->query('adet') : 20;

        $query = User::query()->with('roles');
        $this->applyFilters($query, $filters);

        match ($sort) {
            '-ad' => $query->orderByDesc('name'),
            'kayit' => $query->orderByDesc('created_at')->orderByDesc('id'),
            '-kayit' => $query->orderBy('created_at')->orderBy('id'),
            // Hiç giriş yapmamışlar sona (MySQL ve SQLite'ta null önce gelir).
            'giris' => $query->orderByRaw('last_login_at is null')->orderByDesc('last_login_at'),
            default => $query->orderBy('name'),
        };

        $users = $query->paginate($perPage)->withQueryString();

        return view('panel.admin.kullanicilar.index', [
            'users' => $users,
            'filters' => $filters,
            'sort' => $sort,
            'perPage' => $perPage,
            'roleCounts' => $this->roleCounts(),
            'totalUsers' => User::count(),
            'kpis' => $this->kpis(),
            'hasFilters' => array_filter($filters) !== [],
        ]);
    }

    /** Listedeki sağ önizleme paneli (masaüstü, Turbo Frame içinde yüklenir — mockup 10.1). */
    public function preview(User $user): View
    {
        $this->authorize('view', $user);

        $user->load('roles');

        return view('panel.admin.kullanicilar._onizleme', [
            'user' => $user,
            'premium' => $this->premiumInfo($user),
            'publications' => $this->publications($user)->take(3),
            'activities' => AccountHistory::query($user)->limit(3)->get(),
        ]);
    }

    /** Kullanıcıyı Görüntüle (mockup 10.3) — sekmeler ?sekme= ile. */
    public function show(Request $request, User $user): View
    {
        $this->authorize('view', $user);

        $tabs = [
            'genel' => 'Genel Bakış',
            'roller' => 'Roller ve Yetkiler',
            'yayinlar' => 'İlgili Yayınlar',
            'satin-alimlar' => 'Satın Alımlar',
            'etkinlik' => 'Etkinlik Geçmişi',
            'guvenlik' => 'Güvenlik',
            'notlar' => 'Notlar',
        ];
        $tab = array_key_exists((string) $request->query('sekme'), $tabs) ? (string) $request->query('sekme') : 'genel';

        $user->load(['roles', 'suspendedBy']);
        $publications = $this->publications($user);
        $purchases = $user->purchases()->with('book')->latest('purchased_at')->get();
        $security = AccountHistory::whereCategory(AccountHistory::query($user), 'guvenlik');

        return view('panel.admin.kullanicilar.show', [
            'user' => $user,
            'tab' => $tab,
            'tabs' => $tabs,
            'premium' => $this->premiumInfo($user),
            'online' => $this->isOnline($user),
            'publications' => $publications,
            'purchases' => $purchases,
            'activities' => AccountHistory::query($user)->limit($tab === 'etkinlik' ? 50 : 5)->get(),
            'securityLogs' => $security->limit($tab === 'guvenlik' ? 50 : 4)->get(),
            'sessions' => $tab === 'guvenlik' ? $this->sessions($user) : collect(),
            'subscriptions' => $tab === 'satin-alimlar' ? $user->subscriptions()->latest('starts_at')->get() : collect(),
            // Rol atanma tarihi: rol tablosunda tarih yok; son rol değişikliği kaydı (yoksa bilinmiyor).
            'roleAssignedAt' => Activity::query()->where('log_name', AuditLog::LOG_ROLE)
                ->where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey())
                ->latest('id')->value('created_at'),
        ]);
    }

    /** Hesap Geçmişi (mockup 10.5): kategori, dönem ve tarih aralığı filtreleri. */
    public function history(Request $request, User $user): View
    {
        $this->authorize('view', $user);

        $category = array_key_exists((string) $request->query('islem'), AccountHistory::CATEGORIES) ? (string) $request->query('islem') : '';
        $period = array_key_exists((string) $request->query('donem'), AccountHistory::PERIODS) ? (string) $request->query('donem') : '';
        $from = $this->parseDate($request->query('baslangic'));
        $to = $this->parseDate($request->query('bitis'));

        $query = AccountHistory::query($user);
        if ($category !== '') {
            AccountHistory::whereCategory($query, $category);
        }
        if ($period !== '') {
            $query->where('created_at', '>=', now()->subDays((int) $period)->startOfDay());
        }
        if ($from) {
            $query->where('created_at', '>=', $from->startOfDay());
        }
        if ($to) {
            $query->where('created_at', '<=', $to->endOfDay());
        }

        $user->load('roles');

        return view('panel.admin.kullanicilar.gecmis', [
            'user' => $user,
            'activities' => $query->paginate(20)->withQueryString(),
            'filters' => [
                'islem' => $category,
                'donem' => $period,
                'baslangic' => $from?->toDateString() ?? '',
                'bitis' => $to?->toDateString() ?? '',
            ],
        ]);
    }

    /**
     * Roller ve Yetkiler — rol başına gerçek kullanıcı sayısı + yetki özeti (madde 31). Yeni
     * menüde kalemi yok; Kullanıcılar sayfasındaki bağlantıdan açılır.
     */
    public function roles(): View
    {
        $this->authorize('viewAny', User::class);

        $roleSummaries = [
            'super_admin' => [
                'label' => 'Süper Admin',
                'description' => 'Tüm içerikleri (Kitap/Dergi Sayısı/Makale) onaylar, reddeder, yayınlar. Kitap/Dergi/Kategori/Kullanıcı yönetimine tam erişimi var. Rolü Düzenle\'den atanamaz.',
            ],
            User::ROLE_EDITORIAL => [
                'label' => User::roleLabel(User::ROLE_EDITORIAL),
                'description' => 'Kısaca "Admin". '.User::ROLE_DESCRIPTIONS[User::ROLE_EDITORIAL].' Yayımlayamaz; finans, kullanıcı ve platform yönetimine erişemez, kimsenin rolünü değiştiremez.',
            ],
            'dergi_editoru' => [
                'label' => 'Dergi Editörü',
                'description' => User::ROLE_DESCRIPTIONS['dergi_editoru'].' Kendi dergisine ayrıca atanmadan makale yazabilir.',
            ],
            'yazar' => [
                'label' => 'Yazar',
                'description' => User::ROLE_DESCRIPTIONS['yazar'],
            ],
            'okur' => [
                'label' => 'Okur',
                'description' => User::ROLE_DESCRIPTIONS['okur'],
            ],
        ];

        $counts = $this->roleCounts();

        foreach ($roleSummaries as $name => &$summary) {
            $summary['count'] = $counts->get($name, 0);
        }

        return view('panel.admin.kullanicilar.roller', ['roleSummaries' => $roleSummaries]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('panel.admin.kullanicilar.form', ['user' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $data = $request->validate($this->validationRules(create: true));

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'is_premium' => $request->boolean('is_premium'),
            'premium_until' => $data['premium_until'] ?? null,
            'quota_overrides' => $this->quotaOverrides($data),
            ...$this->profileAttributes($request, $data),
        ]);
        $user->syncRoles(array_slice($data['roles'] ?? [], 0, 1));
        AuditLog::record(AuditLog::LOG_ACCOUNT, 'hesap_olusturuldu', 'Hesap oluşturuldu', $user, $request->user());
        AuditLog::roleChanged($user, [], $user->getRoleNames()->all(), $request->user());

        return redirect()->route('panel.adminpanel.kullanicilar.duzenle', $user)->with('status', 'Kullanıcı oluşturuldu.');
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        $user->load('roles');

        return view('panel.admin.kullanicilar.form', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $data = $request->validate($this->validationRules(create: false, user: $user));

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'is_premium' => $request->boolean('is_premium'),
            'premium_until' => $data['premium_until'] ?? null,
            'quota_overrides' => $this->quotaOverrides($data),
            ...$this->profileAttributes($request, $data),
        ]);
        $changed = array_keys($user->getDirty());
        $passwordChanged = filled($data['password'] ?? null);
        if ($passwordChanged) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();

        AccountHistory::profileUpdated($user, $changed, $request->user());
        if ($passwordChanged) {
            AccountHistory::passwordChanged($user, $request->user());
        }

        // Tek rol kuralı (Faz I6): formdan gelen ilk rol; Süper Admin'in rolü buradan da değişmez.
        if (! $user->hasRole('super_admin') && array_key_exists('roles', $data)) {
            $this->syncSingleRole($user, $data['roles'][0] ?? null, $request->user());
        }

        return redirect()->route('panel.adminpanel.kullanicilar.duzenle', $user)->with('status', 'Kullanıcı güncellendi.');
    }

    /** Rolü Düzenle pop-up'ı (mockup 10.4): tek rol; çoklu rollü eski hesap da tek role iner. */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $this->authorize('changeRole', $user);

        $data = $request->validate([
            'role' => ['required', Rule::in(User::ASSIGNABLE_ROLES)],
        ], [
            'role.required' => 'Bir rol seçin.',
            'role.in' => 'Bu rol atanamaz.',
        ]);

        $this->syncSingleRole($user, $data['role'], $request->user());

        return back()->with('status', $user->name.' artık '.User::roleLabel($data['role']).'.');
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        $this->authorize('suspend', $user);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'until' => ['nullable', 'date', 'after:today'],
        ], [
            'reason.required' => 'Askıya alma sebebini yazın.',
            'until.after' => 'Bitiş tarihi bugünden sonra olmalı.',
        ], [
            'reason' => 'sebep',
            'until' => 'bitiş tarihi',
        ]);

        $user->suspend($request->user(), $data['reason'], isset($data['until']) ? Carbon::parse($data['until'])->endOfDay() : null);
        AccountHistory::suspended($user, $request->user());

        return redirect()->route('panel.adminpanel.kullanicilar.goster', $user)->with('status', 'Hesap askıya alındı; kullanıcı giriş yapamaz.');
    }

    public function unsuspend(Request $request, User $user): RedirectResponse
    {
        $this->authorize('suspend', $user);

        if ($user->status === User::STATUS_SUSPENDED) {
            $user->liftSuspension();
            AccountHistory::unsuspended($user, $request->user());
        }

        return redirect()->route('panel.adminpanel.kullanicilar.goster', $user)->with('status', 'Askı kaldırıldı; hesap yeniden aktif.');
    }

    private function syncSingleRole(User $user, ?string $role, User $by): void
    {
        $before = $user->getRoleNames()->all();
        $user->syncRoles($role ? [$role] : []);
        AuditLog::roleChanged($user, $before, $user->fresh()->getRoleNames()->all(), $by);
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['q'] !== '', function (Builder $query) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when($filters['rol'] !== '', fn (Builder $query) => $query->role($filters['rol']))
            ->when($filters['durum'] === 'aktif', fn (Builder $query) => $query->notSuspended())
            ->when($filters['durum'] === 'askida', fn (Builder $query) => $query->suspended())
            ->when($filters['premium'] === 'aktif', fn (Builder $query) => $query->premium())
            ->when($filters['premium'] === 'pasif', fn (Builder $query) => $query->whereNotIn('id', User::premium()->select('id')))
            ->when($filters['kayit'] !== '', fn (Builder $query) => $query->where('created_at', '>=', match ($filters['kayit']) {
                'ay' => now()->startOfMonth(),
                'yil' => now()->startOfYear(),
                default => now()->subDays((int) $filters['kayit'])->startOfDay(),
            }));
    }

    /** Rol başına kullanıcı sayısı (birden çok rolü olan eski hesap her rolünde sayılır). */
    private function roleCounts(): Collection
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->selectRaw('roles.name as name, count(distinct model_has_roles.model_id) as total')
            ->groupBy('roles.name')
            ->pluck('total', 'name')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * KPI kartları — yalnız gerçek veriden hesaplanabilenler. Önceki aya göre değişim yalnız
     * geçmişi bilinen ölçüde (toplam ve yeni kayıt: created_at); "Aktif" ve "Premium" için
     * geçmiş anlık görüntü tutulmadığından yüzde gösterilmez.
     *
     * @return list<array{label: string, value: int, hint: string, trend: float|null, icon: string, tone: string}>
     */
    private function kpis(): array
    {
        $monthStart = now()->startOfMonth();
        $total = User::count();
        $totalBefore = User::where('created_at', '<', $monthStart)->count();
        $newThisMonth = User::where('created_at', '>=', $monthStart)->count();
        $newLastMonth = User::whereBetween('created_at', [$monthStart->copy()->subMonth(), $monthStart])->where('created_at', '<', $monthStart)->count();

        $trend = fn (int $now, int $before) => $before > 0 ? round(($now - $before) / $before * 100, 1) : null;

        return [
            ['label' => 'Toplam Kullanıcı', 'value' => $total, 'hint' => 'Önceki aya göre', 'trend' => $trend($total, $totalBefore), 'icon' => 'users', 'tone' => 'sky'],
            ['label' => 'Aktif Kullanıcı', 'value' => User::notSuspended()->count(), 'hint' => 'Askıda olmayan hesaplar', 'trend' => null, 'icon' => 'user', 'tone' => 'emerald'],
            ['label' => 'Premium Abone', 'value' => User::premium()->count(), 'hint' => 'Geçerli premium üyelik', 'trend' => null, 'icon' => 'sparkles', 'tone' => 'amber'],
            ['label' => 'Bu Ay Yeni Kayıt', 'value' => $newThisMonth, 'hint' => 'Önceki aya göre', 'trend' => $trend($newThisMonth, $newLastMonth), 'icon' => 'user-plus', 'tone' => 'sky'],
        ];
    }

    /**
     * Premium durumu: aktif (plan + bitiş), süresi dolmuş ya da hiç olmamış.
     *
     * @return array{state: string, label: string, detail: string|null}
     */
    private function premiumInfo(User $user): array
    {
        $latest = $user->subscriptions()->latest('ends_at')->first();

        if ($user->isPremium()) {
            $plan = $latest && $latest->ends_at?->equalTo($user->premium_until) ? $latest->plan->label() : null;

            return [
                'state' => 'aktif',
                'label' => $plan ? "Aktif ({$plan})" : 'Aktif',
                'detail' => $user->premium_until ? 'Bitiş: '.$user->premium_until->translatedFormat('j M Y') : 'Süresiz',
            ];
        }

        if ($user->is_premium || $latest) {
            $ended = $user->premium_until ?? $latest?->ends_at;

            return ['state' => 'bitti', 'label' => 'Sona erdi', 'detail' => $ended ? 'Bitiş: '.$ended->translatedFormat('j M Y') : null];
        }

        return ['state' => 'yok', 'label' => 'Pasif', 'detail' => 'Premium üyeliği olmadı'];
    }

    /**
     * Kullanıcının eserleri: kitap / sözlük, makale ve editörü olduğu dergi sayıları — en son
     * güncellenen önce.
     *
     * @return Collection<int, array{title: string, type: string, role: string, status: \App\Enums\ContentStatus, date: \Illuminate\Support\Carbon|null, url: string, cover: mixed}>
     */
    private function publications(User $user): Collection
    {
        $books = $user->books()->latest('updated_at')->get()->map(fn ($book) => [
            'title' => $book->title,
            'type' => $book->isDictionary() ? 'Sözlük' : 'Kitap',
            'role' => 'Yazar',
            'status' => $book->status,
            'date' => $book->published_at ?? $book->updated_at,
            'url' => route('panel.adminpanel.kitaplar.duzenle', $book),
            'book' => $book,
        ]);

        $articles = $user->articles()->latest('updated_at')->get()->map(fn ($article) => [
            'title' => $article->title,
            'type' => 'Makale',
            'role' => 'Yazar',
            'status' => $article->status,
            'date' => $article->published_at ?? $article->updated_at,
            'url' => route('panel.adminpanel.makaleler.duzenle', $article),
            'book' => null,
        ]);

        $issues = $user->editedMagazineIssues()->latest('updated_at')->get()->map(fn ($issue) => [
            'title' => $issue->title,
            'type' => 'Dergi Sayısı',
            'role' => 'Editör',
            'status' => $issue->status,
            'date' => $issue->publish_date ?? $issue->updated_at,
            'url' => route('panel.adminpanel.sayilar.duzenle', $issue),
            'book' => null,
        ]);

        return $books->concat($articles)->concat($issues)->sortByDesc(fn ($item) => $item['date']?->timestamp ?? 0)->values();
    }

    /** "● Çevrimiçi": son 5 dakikada etkin veritabanı oturumu (yalnız database oturum sürücüsünde). */
    private function isOnline(User $user): bool
    {
        if (config('session.driver') !== 'database') {
            return false;
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->where('last_activity', '>=', now()->subMinutes(5)->getTimestamp())
            ->exists();
    }

    /** Güvenlik sekmesi: açık oturumlar (veritabanı oturum sürücüsünde). */
    private function sessions(User $user): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($row) => [
                'ip' => $row->ip_address,
                'device' => AccountHistory::parseUserAgent($row->user_agent),
                'last' => Carbon::createFromTimestamp($row->last_activity),
            ]);
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function validationRules(bool $create, ?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user),
            ],
            'password' => $create ? ['required', 'string', 'min:8'] : ['nullable', 'string', 'min:8'],
            // Tek rol kuralı (Faz I6): dizi olarak gelir (eski form / testler) ama en fazla bir rol.
            'roles' => ['nullable', 'array', 'max:1'],
            'roles.*' => [Rule::in(User::ASSIGNABLE_ROLES)],
            'is_premium' => ['nullable', 'boolean'],
            'premium_until' => ['nullable', 'date'],
            'quota' => ['nullable', 'array'],
            'quota.defter' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'quota.not' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'quota.alinti' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'quota.defter_words' => ['nullable', 'integer', 'min:100', 'max:1000000'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\s-]+$/'],
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'locale' => ['nullable', Rule::in(array_keys(AccountHistory::LOCALES))],
            'newsletter_opt_in' => ['nullable', Rule::in(['', '0', '1'])],
            'marketing_opt_in' => ['nullable', Rule::in(['', '0', '1'])],
        ];
    }

    /**
     * Kullanıcı Bilgileri alanları (mockup 10.3). Formda olmayan alan gönderilmezse dokunulmaz
     * (eski testler / istemciler yalnız ad + e-posta gönderiyor). İzinlerde boş = bilinmiyor.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function profileAttributes(Request $request, array $data): array
    {
        $attributes = [];

        foreach (['phone', 'birth_date', 'country', 'city', 'locale'] as $field) {
            if ($request->has($field)) {
                $attributes[$field] = filled($data[$field] ?? null) ? trim((string) $data[$field]) : null;
            }
        }

        foreach (['newsletter_opt_in', 'marketing_opt_in'] as $field) {
            if ($request->has($field)) {
                $value = $data[$field] ?? '';
                $attributes[$field] = $value === '' || $value === null ? null : $value === '1';
            }
        }

        return $attributes;
    }

    /**
     * Hesaba özel çalışma alanı sınırları — boş bırakılan genel ayarı (Premium Sistemi) kullanır;
     * hepsi boşsa alan tamamen temizlenir.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, int>|null
     */
    private function quotaOverrides(array $data): ?array
    {
        $overrides = collect(User::QUOTA_OVERRIDES)
            ->keys()
            ->mapWithKeys(fn (string $key) => [$key => $data['quota'][$key] ?? null])
            ->filter(fn ($value) => $value !== null && $value !== '')
            ->map(fn ($value) => (int) $value)
            ->all();

        return $overrides ?: null;
    }
}
