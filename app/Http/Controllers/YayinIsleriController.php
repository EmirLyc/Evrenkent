<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Book;
use App\Models\ContentReview;
use App\Models\User;
use App\Support\EditorialWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Yayın İşleri Sorumlusu ("Admin") paneli — 12.10.2026 yönetim revizesi. I1'de iskelet, Faz I2'de
 * gerçek veri: Süper Admin'in bu kullanıcıya atadığı kitaplar (books.assignee_id). Kullanıcı yalnız
 * kendisine atananları görür (sorgular assignedTo ile, tekil sayfa BookPolicy::review ile).
 * Erişim route'ta (role:yayin_sorumlusu); finans, kullanıcı ve platform sayfaları Süper Admin
 * grubunda kaldığı için bu rol oralara giremez. Yazışmalar ve Takvim Faz I4'te.
 */
class YayinIsleriController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): View
    {
        $user = $request->user();
        $active = $this->assigned($user)->editoriallyActive()->get();

        // Yaklaşan hedef tarihler: önümüzdeki 30 gün (son 7 günde kaçırılanlar da görünsün).
        $window = [now()->subDays(7)->startOfDay(), now()->addDays(30)->endOfDay()];
        $milestones = $active->flatMap(fn (Book $book) => collect([
            ['İlk Editoryal İnceleme Bitişi', $book->review_stage?->isActionableByReviewer() || $book->review_stage === ReviewStage::Revizyonda ? $book->editorial_review_due_at : null],
            ['Yayına Hazır', $book->status === ContentStatus::Onaylandi ? null : $book->ready_due_at],
            ['Yayın Tarihi', $book->scheduled_publish_at],
        ])->filter(fn ($m) => $m[1] && $m[1]->between(...$window))
            ->map(fn ($m) => ['book' => $book, 'label' => $m[0], 'date' => $m[1]]))
            ->sortBy(fn ($m) => $m['date']->timestamp)
            ->take(6)
            ->values();

        return view('panel.yayin-isleri.index', [
            'user' => $user,
            'stats' => [
                'queue' => $active->filter(fn (Book $b) => $b->review_stage?->isActionableByReviewer())->count(),
                'near' => $active->filter(fn (Book $b) => $b->isDeadlineNear())->count(),
                'waiting' => $active->where('review_stage', ReviewStage::Revizyonda)->count(),
                'final' => $active->where('review_stage', ReviewStage::NihaiOnayda)->count(),
                'active' => $active->count(),
                'published' => $this->assigned($user)->where('status', ContentStatus::Yayinda)->count(),
            ],
            'milestones' => $milestones,
        ]);
    }

    /**
     * İnceleme Kuyruğu (görsel 2.0): işlem yapılması gereken atanmış eserler — İnceleme bekliyor,
     * Yeniden inceleme, Yazardan bekleniyor (+ filtreyle Nihai onayda). Son tarih ve "yaklaşan"
     * hesaplanan değerler olduğu için filtre/sıralama koleksiyonda (sorumlu başına kayıt az).
     */
    public function incelemeKuyrugu(Request $request): View
    {
        $user = $request->user();
        $all = $this->assigned($user)
            ->whereIn('status', [ContentStatus::Incelemede, ContentStatus::RevizyonIstendi])
            ->get();

        $statusFilters = [
            'inceleme' => ['İnceleme bekliyor', fn (Book $b) => $b->review_stage === ReviewStage::EditoryalSurec],
            'yeniden' => ['Yeniden inceleme', fn (Book $b) => $b->review_stage === ReviewStage::YenidenInceleme],
            'yazardan' => ['Yazardan bekleniyor', fn (Book $b) => $b->review_stage === ReviewStage::Revizyonda],
            'yaklasan' => ['Son tarih yaklaşıyor', fn (Book $b) => $b->isDeadlineNear()],
            'nihai' => ['Nihai onayda', fn (Book $b) => $b->review_stage === ReviewStage::NihaiOnayda],
        ];
        $typeFilters = [
            Book::KIND_KITAP => ['Kitap', fn (Book $b) => ! $b->isDictionary()],
            Book::KIND_SOZLUK => ['Sözlük', fn (Book $b) => $b->isDictionary()],
        ];

        $tabs = [
            'tumu' => ['Tümü', fn (Book $b) => $b->review_stage !== ReviewStage::NihaiOnayda],
            'yeni' => ['Yeni Atananlar', $statusFilters['inceleme'][1]],
            'revize' => ['Revize Dosyalar', $statusFilters['yeniden'][1]],
            'yaklasan' => ['Son Tarihi Yaklaşanlar', $statusFilters['yaklasan'][1]],
        ];
        $tab = array_key_exists((string) $request->query('sekme'), $tabs) ? $request->query('sekme') : 'tumu';

        $selectedStatuses = array_values(array_intersect(array_keys($statusFilters), (array) $request->query('durum', [])));
        $selectedTypes = array_values(array_intersect(array_keys($typeFilters), (array) $request->query('tur', [])));
        $q = $request->string('q')->trim()->toString();
        $from = $this->dateParam($request, 'baslangic');
        $to = $this->dateParam($request, 'bitis');
        $sort = in_array($request->query('sirala'), ['son-tarih', 'atanma'], true) ? $request->query('sirala') : 'son-islem';

        $items = $all
            // "Durum" filtresi seçildiyse sekmenin yerine geçer (Nihai onayda da seçilebilsin).
            ->filter($selectedStatuses
                ? fn (Book $b) => collect($selectedStatuses)->contains(fn ($key) => $statusFilters[$key][1]($b))
                : $tabs[$tab][1])
            ->when($selectedTypes, fn ($c) => $c->filter(fn (Book $b) => collect($selectedTypes)->contains(fn ($key) => $typeFilters[$key][1]($b))))
            ->when($q !== '', fn ($c) => $c->filter(fn (Book $b) => $this->matches($b, $q)))
            ->when($from, fn ($c) => $c->filter(fn (Book $b) => $b->editorialDeadline()?->gte($from)))
            ->when($to, fn ($c) => $c->filter(fn (Book $b) => $b->editorialDeadline()?->lte($to)));

        $items = $this->sortBooks($items, $sort);

        $todayDone = ContentReview::query()
            ->where('reviewer_id', $user->id)
            ->where('action', 'nihai_onaya_gonderildi')
            ->whereDate('created_at', today())
            ->count();

        return view('panel.yayin-isleri.inceleme-kuyrugu', [
            'books' => $this->paginate($items, $request),
            'hasAny' => $all->isNotEmpty(),
            'cards' => [
                ['inceleme', 'İnceleme bekliyor', $all->filter($statusFilters['inceleme'][1])->count(), 'document-text', 'bg-sky-50 text-sky-600', ['sekme' => 'yeni'], 'Listeyi Gör'],
                ['yeniden', 'Yeniden inceleme', $all->filter($statusFilters['yeniden'][1])->count(), 'arrow-path', 'bg-orange-50 text-orange-600', ['sekme' => 'revize'], 'Listeyi Gör'],
                ['yaklasan', 'Son tarihi yaklaşan', $all->filter($statusFilters['yaklasan'][1])->count(), 'exclamation-circle', 'bg-red-50 text-red-600', ['sekme' => 'yaklasan'], 'Listeyi Gör'],
                ['bugun', 'Bugün tamamlanan', $todayDone, 'check-circle', 'bg-emerald-50 text-emerald-600', ['durum' => ['nihai']], 'Nihai onaydakiler'],
            ],
            'tabs' => collect($tabs)->map(fn ($t) => ['label' => $t[0], 'count' => $all->filter($t[1])->count()]),
            'tab' => $selectedStatuses ? null : $tab,
            'statusFilters' => collect($statusFilters)->map(fn ($f) => ['label' => $f[0], 'count' => $all->filter($f[1])->count()]),
            'typeFilters' => collect($typeFilters)->map(fn ($f) => ['label' => $f[0], 'count' => $all->filter($f[1])->count()]),
            'selectedStatuses' => $selectedStatuses,
            'selectedTypes' => $selectedTypes,
            'q' => $q,
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'sort' => $sort,
        ]);
    }

    /** Sorumlu Olduğum Eserler (görsel 3.0) — Word: "iki üst başlık: Aktif eserler ve Yayınlanmış eserler." */
    public function eserlerim(Request $request): View
    {
        $user = $request->user();
        $tab = $request->query('sekme') === 'yayinlanmis' ? 'yayinlanmis' : 'aktif';

        $all = $this->assigned($user)->get();
        $active = $all->filter(fn (Book $b) => in_array($b->status, [ContentStatus::Gonderildi, ContentStatus::Incelemede, ContentStatus::RevizyonIstendi, ContentStatus::Onaylandi], true));
        $published = $all->where('status', ContentStatus::Yayinda);

        $stages = collect(ReviewStage::cases())
            ->reject(fn (ReviewStage $s) => $s === ReviewStage::IlkDegerlendirme)
            ->mapWithKeys(fn (ReviewStage $s) => [$s->value => $s->reviewerLabel()]);
        $surec = $stages->has((string) $request->query('surec')) ? $request->query('surec') : '';
        $authorId = $request->integer('yazar');
        $q = $request->string('q')->trim()->toString();
        $sort = in_array($request->query('sirala'), ['son-tarih', 'atanma'], true) ? $request->query('sirala') : 'son-islem';

        $items = ($tab === 'aktif' ? $active : $published)
            ->when($surec !== '', fn ($c) => $c->filter(fn (Book $b) => $b->review_stage?->value === $surec))
            ->when($authorId > 0, fn ($c) => $c->where('author_id', $authorId))
            ->when($q !== '', fn ($c) => $c->filter(fn (Book $b) => $this->matches($b, $q)));

        return view('panel.yayin-isleri.eserlerim', [
            'tab' => $tab,
            'books' => $this->paginate($this->sortBooks($items, $sort), $request),
            'counts' => ['aktif' => $active->count(), 'yayinlanmis' => $published->count()],
            'cards' => [
                ['Toplam Eser', $all->count(), 'Tüm süreçler dahil', 'document-text', 'bg-sky-50 text-sky-600'],
                ['Aktif Süreç', $active->filter(fn (Book $b) => $b->review_stage?->isActionableByReviewer())->count(), 'İnceleme aşamasında', 'arrow-path', 'bg-orange-50 text-orange-600'],
                ['Yazardan Bekleniyor', $active->where('review_stage', ReviewStage::Revizyonda)->count(), 'Revizyon beklenen eserler', 'user-group', 'bg-violet-50 text-violet-600'],
                ['Nihai Onayda', $active->where('review_stage', ReviewStage::NihaiOnayda)->count(), 'Süper Admin onayında', 'clock', 'bg-emerald-50 text-emerald-600'],
            ],
            'stages' => $stages,
            'authors' => $all->pluck('author')->filter()->unique('id')->sortBy('name')->values(),
            'surec' => $surec,
            'authorId' => $authorId,
            'q' => $q,
            'sort' => $sort,
        ]);
    }

    /**
     * Atanmış kitabın inceleme sayfası ("İncele" / "Görüntüle"): künye, yayın planı, geçmiş ve
     * sorumlunun kararları. Okuma modunda inceleme BookController::read'de (satın almadan, kayıt
     * tutmadan); düzeltme önerileri / metne bağlı notlar Faz I4.
     */
    public function eser(Book $book): View
    {
        $this->authorize('review', $book);

        $book->load(['author', 'categories', 'reviews.reviewer', 'editorialAssignments.user', 'editorialAssignments.assigner',
            'suggestions.user', 'revisions', 'meetings.participants', 'meetings.organizer']);

        return view('panel.yayin-isleri.eser', [
            'book' => $book,
            'reviews' => $book->reviews->sortByDesc('id')->values(),
            'chapterCount' => $book->chapters()->count(),
            'calendar' => \App\Support\EditorialCalendar::row($book),
            'meetingCandidates' => collect([$book->author])->merge(User::role('super_admin')->get())->filter()->unique('id')
                ->reject(fn (User $u) => $u->is(request()->user()))->values(),
        ]);
    }

    public function requestRevision(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('reviewerAct', $book);

        // Faz I4: taslak düzeltme önerileri varsa not isteğe bağlı (öneriler toplu iletilir).
        $drafts = EditorialWorkflow::draftSuggestionCount($book);
        $data = $request->validate(
            ['note' => [$drafts > 0 ? 'nullable' : 'required', 'string', 'max:2000']],
            ['note.required' => 'Yazarın neyi düzelteceğini bilmesi için bir not yazın ya da okuma modunda düzeltme önerisi ekleyin.'],
        );

        EditorialWorkflow::requestRevision($book, $request->user(), $data['note'] ?? null);

        return redirect()->to($this->safeReturn($request, route('panel.yayinisleri.eser', $book)))
            ->with('status', 'Revizyon talebi yazara gönderildi'.($drafts ? " ({$drafts} öneri ile)" : '').'. Yazar düzeltip gönderdiğinde kitap size geri gelecek.');
    }

    public function sendToFinal(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('reviewerAct', $book);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        EditorialWorkflow::sendToFinalApproval($book, $request->user(), $data['note'] ?? null);

        return redirect()->to($this->safeReturn($request, route('panel.yayinisleri.eser', $book)))
            ->with('status', 'Kitap Süper Admin\'in nihai onayına gönderildi.');
    }

    /** Okuma modundaki alt bardan gelinirse oraya dön (yalnız aynı site). */
    private function safeReturn(Request $request, string $fallback): string
    {
        $back = (string) $request->input('donus', '');

        return $back !== '' && str_starts_with($back, url('/')) ? $back : $fallback;
    }

    public function ayarlar(): View
    {
        return view('panel.yayin-isleri.ayarlar');
    }

    // --- yardımcılar ---------------------------------------------------------

    private function assigned(User $user)
    {
        return Book::query()->assignedTo($user)->with(['author', 'categories', 'latestReview.reviewer']);
    }

    private function matches(Book $book, string $q): bool
    {
        $needle = mb_strtolower($q);

        return str_contains(mb_strtolower($book->title.' '.$book->subtitle.' '.$book->author?->name), $needle);
    }

    /** @param Collection<int, Book> $items */
    private function sortBooks(Collection $items, string $sort): Collection
    {
        $sorted = match ($sort) {
            'son-tarih' => $items->sortBy(fn (Book $b) => $b->editorialDeadline()?->timestamp ?? PHP_INT_MAX),
            'atanma' => $items->sortByDesc(fn (Book $b) => $b->assigned_at?->timestamp ?? 0),
            default => $items->sortByDesc(fn (Book $b) => $b->latestReview?->id ?? 0),
        };

        return $sorted->values();
    }

    /** @param Collection<int, Book> $items */
    private function paginate(Collection $items, Request $request): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values(),
            $items->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')],
        );
    }

    private function dateParam(Request $request, string $key): ?Carbon
    {
        $value = $request->query($key);

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
