<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use App\Support\DictionaryDocument;
use App\Support\EditorialWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Süper Admin'in Kitaplar yönetimi (liste/oluştur/düzenle/sil). Durum sadece İçerik
 * Onayları ve editoryal akışla (Faz I2, AdminEditorialController) değişir.
 */
class AdminBookController extends Controller
{
    use Concerns\ResolvesBookPrice;

/**
     * Kitaplar (12.10.2026 revizesi, Faz I2 — görsel 3.0/3.1): üç üst başlık
     *   Hazırlık Aşamasındaki Kitaplar (gönderilmiş, nihai onay verilmemiş) · Yayına Hazır Kitaplar
     *   (yayın onayı verilmiş, tarihini bekliyor) · Yayınlanmış Kitaplar
     * + alt sekmede Yazar Taslakları; arama sekme verilmeden yapılırsa bütün kitaplarda arar.
     * Durum kartları seçili başlığın alt aşamaları (tıklanınca filtre). Sözlükler (?tur=sozluk)
     * kendi tasarımına (Faz I5) kadar eski düz listede.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Book::class);

        // Menüde "Kitaplar" ve "Sözlükler" (Faz G3) aynı controller, ?tur=sozluk ile.
        $tur = $request->query('tur') === Book::KIND_SOZLUK ? Book::KIND_SOZLUK : Book::KIND_KITAP;
        $q = $request->string('q')->trim()->toString();
        $durum = $request->string('durum')->toString();
        $legacyStatus = ContentStatus::tryFrom($durum);

        if ($tur === Book::KIND_SOZLUK) {
            $books = Book::query()
                ->where('kind', $tur)
                ->when($q !== '', fn ($query) => $query->where('title', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->when($legacyStatus, fn ($query) => $query->where('status', $legacyStatus))
                ->with('author')
                ->withCount('entries')
                ->latest('updated_at')
                ->paginate(20)
                ->withQueryString();

            return view('panel.admin.kitaplar.sozlukler', compact('books', 'tur', 'q', 'durum'));
        }

        $sekme = $request->query('sekme');
        if (! array_key_exists((string) $sekme, self::TABS)) {
            // Eski bağlantılar (?durum=taslak…) ve sekmesiz arama: bütün kitaplar.
            $sekme = ($q !== '' || $legacyStatus) ? 'tum' : 'hazirlik';
        }

        $base = fn () => Book::query()->where('kind', Book::KIND_KITAP);
        $counts = collect(self::TABS)->map(fn ($label, $key) => $this->tabScope($base(), $key)->count());

        $stageCards = match ($sekme) {
            'hazirlik' => [
                ['ilk_degerlendirme', 'İlk Değerlendirme', 'inbox-arrow-down', 'bg-slate-100 text-slate-600'],
                ['incelemede', 'İncelemede', 'clipboard-document-check', 'bg-orange-50 text-orange-600'],
                ['revizyonda', 'Revizyonda', 'pencil-square', 'bg-sky-50 text-sky-600'],
                ['nihai_onayda', 'Nihai Onayda', 'check-badge', 'bg-violet-50 text-violet-600'],
            ],
            'yayina-hazir' => [
                ['yayina_hazir', 'Yayına Hazır', 'check-circle', 'bg-emerald-50 text-emerald-600'],
                ['planlandi', 'Planlandı', 'calendar-days', 'bg-blue-50 text-blue-600'],
            ],
            default => [],
        };
        $stageCards = array_map(fn (array $card) => [
            'key' => $card[0], 'label' => $card[1], 'icon' => $card[2], 'tone' => $card[3],
            'count' => $this->stageFilter($this->tabScope($base(), $sekme), $card[0])->count(),
        ], $stageCards);

        $sorumlu = $request->string('sorumlu')->toString();
        $kategori = $request->integer('kategori');
        $sirala = $request->string('sirala')->toString();

        $books = $this->tabScope($base(), $sekme)
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn ($w) => $w->where('title', 'like', $like)
                    ->orWhere('subtitle', 'like', $like)
                    ->orWhereHas('author', fn ($a) => $a->where('name', 'like', $like)));
            })
            ->when($durum !== '' && ! $legacyStatus, fn ($query) => $this->stageFilter($query, $durum))
            ->when($legacyStatus, fn ($query) => $query->where('status', $legacyStatus))
            ->when($sorumlu === 'yok', fn ($query) => $query->whereNull('assignee_id'))
            ->when(ctype_digit($sorumlu), fn ($query) => $query->where('assignee_id', (int) $sorumlu))
            ->when($kategori > 0, fn ($query) => $query->whereHas('categories', fn ($c) => $c->whereKey($kategori)))
            ->with(['author', 'assignee', 'categories', 'latestReview.reviewer'])
            ->tap(fn ($query) => match ($sirala) {
                'yayin' => $query->orderByRaw('scheduled_publish_at is null')->orderBy('scheduled_publish_at'),
                'inceleme' => $query->orderByRaw('editorial_review_due_at is null')->orderBy('editorial_review_due_at'),
                'baslik' => $query->orderBy('title'),
                default => $query->latest('updated_at'),
            })
            ->paginate(20)
            ->withQueryString();

        return view('panel.admin.kitaplar.index', [
            'books' => $books,
            'sekme' => $sekme,
            'tabs' => self::TABS,
            'counts' => $counts,
            'stageCards' => $stageCards,
            'q' => $q,
            'durum' => $durum,
            'sorumlu' => $sorumlu,
            'kategori' => $kategori,
            'sirala' => $sirala,
            'candidates' => EditorialWorkflow::candidates(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Kitaplar sayfasının başlıkları (taslak ve tum alt/yardımcı görünümler). */
    public const TABS = [
        'hazirlik' => 'Hazırlık Aşamasındaki Kitaplar',
        'yayina-hazir' => 'Yayına Hazır Kitaplar',
        'yayinlanmis' => 'Yayınlanmış Kitaplar',
        'taslak' => 'Yazar Taslakları',
        'tum' => 'Tüm Kitaplar',
    ];

    private function tabScope(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'hazirlik' => $query->inPreparation(),
            'yayina-hazir' => $query->where('status', ContentStatus::Onaylandi),
            'yayinlanmis' => $query->where('status', ContentStatus::Yayinda),
            'taslak' => $query->where('status', ContentStatus::Taslak),
            default => $query,
        };
    }

    /** Durum kartı / "Tüm Durumlar" filtresi: editoryal aşama (+ Planlandı). */
    private function stageFilter(Builder $query, string $key): Builder
    {
        return match ($key) {
            'incelemede' => $query->whereIn('review_stage', [ReviewStage::EditoryalSurec, ReviewStage::YenidenInceleme]),
            'planlandi' => $query->where('status', ContentStatus::Onaylandi)->where('scheduled_publish_at', '>', now()),
            'yayina_hazir' => $query->where('status', ContentStatus::Onaylandi)
                ->where(fn ($w) => $w->whereNull('scheduled_publish_at')->orWhere('scheduled_publish_at', '<=', now())),
            default => ReviewStage::tryFrom($key) ? $query->where('review_stage', $key) : $query,
        };
    }

    public function create(): View
    {
        $this->authorize('create', Book::class);

        return view('panel.admin.kitaplar.form', [
            'book' => null,
            'authors' => User::authors()->orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Book::class);

        $data = $this->bookData($request, $this->validationRules(create: true));

        if ($request->hasFile('cover_image')) {
            // x-book-cover bileşeni bu disk/dizinden okuyor. Disk adı sabit değil, config'ten
            // (bkz. config/filesystems.php -> covers_disk) — S3'e geçiş tek satırlık env değişikliği olsun diye.
            $data['cover_image'] = $request->file('cover_image')->store('covers/books', config('filesystems.covers_disk'));
        }

        $data['is_editors_pick'] = $request->boolean('is_editors_pick');
        $data['status'] = $data['status'] ?? ContentStatus::Taslak->value;
        $data['kind'] = $data['kind'] ?? Book::KIND_KITAP;

        $book = Book::create($data);
        $book->categories()->sync($request->input('categories', []));

        return redirect()->route('panel.adminpanel.kitaplar.duzenle', $book)->with('status', 'Kitap oluşturuldu.');
    }

    public function edit(Book $book): View
    {
        $this->authorize('update', $book);

        $book->load('categories');

        return view('panel.admin.kitaplar.form', [
            'book' => $book,
            'authors' => User::authors()->orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('update', $book);

        $data = $this->bookData($request, $this->validationRules(create: false, book: $book));

        if ($request->hasFile('cover_image')) {
            $data['cover_image'] = $request->file('cover_image')->store('covers/books', config('filesystems.covers_disk'));
        } else {
            unset($data['cover_image']);
        }

        $data['is_editors_pick'] = $request->boolean('is_editors_pick');
        // Durum sadece İçerik Onayları akışıyla (Faz 1) değişir — düzenleme formundan
        // gelen olası bir "status" değeri (yoksa da) burada bilerek yok sayılıyor.
        unset($data['status']);

        $book->update($data);
        $book->categories()->sync($request->input('categories', []));
        // Tür değiştiyse maddeler de (sözlükten çıkan kitabın maddeleri silinir, sözlük olan üretilir).
        if ($book->wasChanged('kind')) {
            DictionaryDocument::sync($book);
        }

        return redirect()->route('panel.adminpanel.kitaplar.duzenle', $book)->with('status', ($book->isDictionary() ? 'Sözlük' : 'Kitap').' güncellendi.');
    }

    public function destroy(Book $book): RedirectResponse
    {
        $this->authorize('delete', $book);

        // Admin silmesi kalıcı (kapak ve belgeler model olaylarında temizleniyor); yazarın
        // silmesi çöp kutusuna gider (Faz G1).
        $book->forceDelete();

        return redirect()->route('panel.adminpanel.kitaplar.index')->with('status', 'Kitap silindi.');
    }

    /**
     * Doğrulama + fiyat kuralı (0 TL ancak "Ücretsiz" işaretiyle). is_free bir sütun değil,
     * sadece formdaki onay işareti — kayda girmesin diye çıkarılıyor.
     *
     * @param  array<string, array<mixed>>  $rules
     * @return array<string, mixed>
     */
    private function bookData(Request $request, array $rules): array
    {
        $data = $this->resolveBookPrice($request, $request->validate($rules));
        unset($data['is_free']);

        // İndirim kaldırıldıysa (alan boşaltıldıysa) eski bitiş tarihi de kalmasın.
        if (empty($data['discount_price'])) {
            $data['discount_price'] = null;
            $data['discount_ends_at'] = null;
        }

        return $data;
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function validationRules(bool $create, ?Book $book = null): array
    {
        return [
            'kind' => [$create ? 'nullable' : 'sometimes', Rule::in([Book::KIND_KITAP, Book::KIND_SOZLUK])],
            'author_id' => ['required', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255', 'alpha_dash',
                Rule::unique('books', 'slug')->ignore($book),
            ],
            'description' => ['nullable', 'string'],
            'cover_image' => ['nullable', 'image', 'max:5120'],
            // nullable: "Ücretsiz" işaretliyken fiyat alanı devre dışı, gönderilmiyor —
            // fiyatın dolu olması kuralı resolveBookPrice()'ta (0 ise ücretsiz işareti şart).
            'price' => ['nullable', 'numeric', 'min:0'],
            'discount_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'discount_ends_at' => ['nullable', 'date'],
            'is_free' => ['nullable', 'boolean'],
            'status' => $create ? ['required', 'in:'.implode(',', array_column(ContentStatus::cases(), 'value'))] : ['sometimes'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['exists:categories,id'],
            'published_at' => ['nullable', 'date'],
            'average_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'review_count' => ['nullable', 'integer', 'min:0'],
            'page_count' => ['nullable', 'integer', 'min:0'],
            // document_count / video_count bilerek yok: metinden otomatik (Book::refreshContentCounts).
            'map_count' => ['nullable', 'integer', 'min:0'],
            'author_note_count' => ['nullable', 'integer', 'min:0'],
            'source_count' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
