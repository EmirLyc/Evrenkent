<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use App\Support\AuditLog;
use App\Support\BookDetails;
use App\Support\DictionaryDocument;
use App\Support\EditorialWorkflow;
use App\Support\PlatformSettings;
use App\Support\VideoEmbed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Kitap Bilgilerini Düzenle (12.10.2026 revizesi, Faz I3 — görsel 3.1.1–3.1.5): tek form, beş sekme
 * (Temel Bilgiler · Tanıtım Bilgileri · Kapak ve Ön Okuma · Yayın Bilgileri · Fiyatlandırma). Eski
 * düzenleme formundaki her alan bir sekmeye taşındı. Yalnız Süper Admin (route grubu + policy);
 * fiyat ve satış durumu yalnız burada.
 *
 * Yalnız istekte gelen alanlar yazılır (eksik alan mevcut değeri silmez) — onay kutuları formda gizli
 * "0" alanıyla birlikte gönderiliyor.
 */
class AdminBookDetailsController extends Controller
{
    use Concerns\ResolvesBookPrice;

    public function edit(Request $request, Book $book): View
    {
        $this->authorize('update', $book);

        $book->load(['categories', 'author', 'assignee']);

        // Doğrulama hatası olan sekme görünümde öne alınır (BookDetails::tabForErrors).
        $tab = array_key_exists((string) $request->query('sekme'), BookDetails::TABS) ? $request->query('sekme') : 'temel';

        $attached = $book->categories->pluck('id')->all();

        return view('panel.admin.kitaplar.duzenle', [
            'book' => $book,
            'tab' => $tab,
            'authors' => User::authors()->orderBy('name')->get(['id', 'name']),
            'categoryTree' => Category::tree(activeOnly: true, includeIds: $attached),
            'canPlan' => $request->user()->can('assign', $book),
            'globalPremiumPercent' => (int) PlatformSettings::get('premium_discount_percent'),
            'listTab' => $this->listTab($book),
        ]);
    }

    public function update(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('update', $book);

        $tab = array_key_exists((string) $request->input('sekme'), BookDetails::TABS) ? $request->input('sekme') : 'temel';
        $canPlan = $request->user()->can('assign', $book);

        $data = $request->validate($this->rules($request, $book, $canPlan), $this->messages());
        $data = $this->resolveBookPrice($request, $data);
        unset($data['is_free'], $data['status']);

        if (empty($data['discount_price']) && array_key_exists('discount_price', $data)) {
            $data['discount_price'] = null;
            $data['discount_ends_at'] = null;
        }

        foreach (['co_authors', 'keywords'] as $list) {
            if (array_key_exists($list, $data)) {
                $data[$list] = $this->cleanList($data[$list] ?? []) ?: null;
            }
        }
        if (array_key_exists('target_audiences', $data)) {
            $data['target_audiences'] = array_values(array_intersect(BookDetails::AUDIENCES, $data['target_audiences'] ?? [])) ?: null;
        }

        // Kapak: yeni dosya ya da "Kapağı Kaldır".
        $disk = Storage::disk(config('filesystems.covers_disk'));
        unset($data['cover_image']);
        if ($request->hasFile('cover_image')) {
            $old = $book->cover_image;
            $data['cover_image'] = $request->file('cover_image')->store('covers/books', config('filesystems.covers_disk'));
            if ($old) {
                $disk->delete($old);
            }
        } elseif ($request->boolean('remove_cover') && $book->cover_image) {
            $disk->delete($book->cover_image);
            $data['cover_image'] = null;
        }

        if (array_key_exists('preview_enabled', $data) && ! $data['preview_enabled']) {
            // Kapalıyken sayı saklanır (yeniden açınca kaldığı yerden) ama doğrulanmaz.
            unset($data['preview_page_count']);
        }

        // Premium indirimi: özel oran yalnız "özel" modda anlamlı.
        if (($data['premium_discount_mode'] ?? null) && $data['premium_discount_mode'] !== BookDetails::PREMIUM_CUSTOM) {
            $data['premium_discount_percent'] = null;
        }

        // Satış durumu (Satışta / Pasif) — değişimde tarih + sebep + işlem kaydı.
        $saleChange = null;
        if (array_key_exists('is_on_sale', $data)) {
            $onSale = (bool) $data['is_on_sale'];
            if ($onSale && ! $book->is_on_sale) {
                $data['sales_closed_at'] = null;
                $data['sales_closed_reason'] = null;
                $saleChange = 'acildi';
            } elseif (! $onSale && $book->is_on_sale) {
                $data['sales_closed_at'] = now();
                $saleChange = 'kapatildi';
            } elseif ($onSale) {
                unset($data['sales_closed_reason']);
            }
        }

        $planDates = array_intersect_key($data, array_flip(['editorial_review_due_at', 'ready_due_at', 'scheduled_publish_at']));
        unset($data['editorial_review_due_at'], $data['ready_due_at'], $data['scheduled_publish_at']);

        $priceBefore = [
            'fiyat' => $book->price,
            'premium' => $book->premium_discount_mode,
            'premium_oran' => $book->premium_discount_percent,
        ];

        $book->update($data);

        if ($request->has('categories') || $request->boolean('categories_present')) {
            $book->categories()->sync($request->input('categories', []));
        }
        if ($book->wasChanged('kind')) {
            DictionaryDocument::sync($book);
        }

        if ($canPlan && $planDates !== []) {
            $this->updatePlanIfChanged($book, $planDates, $request->user());
        }

        $this->auditPricing($book, $priceBefore, $saleChange, $request->user());

        return redirect()
            ->route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => $tab])
            ->with('status', ($book->isDictionary() ? 'Sözlük' : 'Kitap').' bilgileri kaydedildi.');
    }

    /**
     * @return array<string, array<mixed>>
     */
    private function rules(Request $request, Book $book, bool $canPlan): array
    {
        $date = ['nullable', 'date'];

        return [
            // Temel Bilgiler
            'kind' => ['sometimes', Rule::in([Book::KIND_KITAP, Book::KIND_SOZLUK])],
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', Rule::in(array_keys(BookDetails::LANGUAGES))],
            'series' => ['nullable', 'string', 'max:255'],
            'author_id' => ['required', 'exists:users,id'],
            'co_authors' => ['nullable', 'array', 'max:10'],
            'co_authors.*' => ['nullable', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('books', 'slug')->ignore($book)],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'short_summary' => ['nullable', 'string', 'max:500'],

            // Tanıtım Bilgileri — uzun açıklama 3000 sınırı yalnız değiştirildiyse (eski uzun metinler kaydı kilitlemesin).
            'description' => ['nullable', 'string', ...($request->input('description') !== $book->description ? ['max:3000'] : [])],
            'back_cover_text' => ['nullable', 'string', 'max:500'],
            'keywords' => ['nullable', 'array', 'max:20'],
            'keywords.*' => ['nullable', 'string', 'max:60'],
            'target_audiences' => ['nullable', 'array'],
            'target_audiences.*' => ['nullable', 'string', Rule::in(BookDetails::AUDIENCES)],
            'promo_video_url' => ['nullable', 'url', 'max:500', function ($attribute, $value, $fail) {
                if ($value && VideoEmbed::parse($value) === null) {
                    $fail('Tanıtım videosu için bir YouTube ya da Vimeo bağlantısı girin.');
                }
            }],
            'is_editors_pick' => ['sometimes', 'boolean'],
            'average_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'review_count' => ['nullable', 'integer', 'min:0'],
            'map_count' => ['nullable', 'integer', 'min:0'],
            'author_note_count' => ['nullable', 'integer', 'min:0'],
            'source_count' => ['nullable', 'integer', 'min:0'],

            // Kapak ve Ön Okuma
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_cover' => ['nullable', 'boolean'],
            'preview_enabled' => ['sometimes', 'boolean'],
            'preview_page_count' => [
                Rule::requiredIf(fn () => $request->boolean('preview_enabled')), 'nullable', 'integer',
                'min:'.BookDetails::PREVIEW_MIN, 'max:'.BookDetails::PREVIEW_MAX,
            ],

            // Yayın Bilgileri
            'isbn' => ['nullable', 'string', 'max:32', 'regex:/^[0-9Xx\- ]+$/'],
            'publication_type' => ['nullable', Rule::in(array_keys(BookDetails::PUBLICATION_TYPES))],
            'edition_number' => ['nullable', 'integer', 'min:1', 'max:999'],
            'publication_year' => ['nullable', 'integer', 'min:1000', 'max:'.(now()->year + 5)],
            'page_count' => ['nullable', 'integer', 'min:0'],
            'print_language' => ['nullable', Rule::in(array_keys(BookDetails::LANGUAGES))],
            'format' => ['nullable', Rule::in(array_keys(BookDetails::FORMATS))],
            'original_language' => ['nullable', Rule::in(array_keys(BookDetails::LANGUAGES))],
            'dimensions' => ['nullable', 'string', 'max:64'],
            'translator' => ['nullable', 'string', 'max:255'],
            'publication_notes' => ['nullable', 'string', 'max:2000'],
            'published_at' => $date,
            // Yayın planı (Faz I2 kuralları — AdminEditorialController::plan ile aynı sıra kuralı).
            ...($canPlan ? [
                'editorial_review_due_at' => $date,
                'ready_due_at' => ['nullable', 'date', 'after_or_equal:editorial_review_due_at'],
                'scheduled_publish_at' => ['nullable', 'date', 'after_or_equal:ready_due_at', 'after_or_equal:editorial_review_due_at'],
            ] : []),

            // Fiyatlandırma
            'price' => ['nullable', 'numeric', 'min:0'],
            'discount_price' => ['nullable', 'numeric', 'min:0', 'lt:price'],
            'discount_ends_at' => $date,
            'is_free' => ['nullable', 'boolean'],
            'premium_discount_mode' => ['sometimes', Rule::in([BookDetails::PREMIUM_GLOBAL, BookDetails::PREMIUM_CUSTOM, BookDetails::PREMIUM_OFF])],
            'premium_discount_percent' => [
                Rule::requiredIf(fn () => $request->input('premium_discount_mode') === BookDetails::PREMIUM_CUSTOM),
                'nullable', 'integer', 'min:1', 'max:90',
            ],
            'is_on_sale' => ['sometimes', 'boolean'],
            'sales_closed_reason' => [
                Rule::requiredIf(fn () => $request->has('is_on_sale') && ! $request->boolean('is_on_sale')),
                'nullable', 'string', 'max:500',
            ],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'ready_due_at.after_or_equal' => 'Yayına Hazır tarihi, İlk Editoryal İnceleme Bitişi\'nden önce olamaz.',
            'scheduled_publish_at.after_or_equal' => 'Yayın Tarihi, önceki iki tarihten önce olamaz.',
            'preview_page_count.required' => 'Ön okuma açıkken ücretsiz gösterilecek sayfa sayısını girin.',
            'premium_discount_percent.required' => 'Özel premium indirim oranını seçin.',
            'sales_closed_reason.required' => 'Kitabı satıştan kaldırma sebebini yazın (ör. yazarın cayma hakkı).',
            'isbn.regex' => 'ISBN yalnız rakam, tire ve X içerebilir.',
            'description.max' => 'Tanıtım yazısı en fazla 3000 karakter olabilir.',
        ];
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function cleanList(array $items): array
    {
        return collect($items)
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->unique(fn ($item) => mb_strtolower($item))
            ->values()
            ->all();
    }

    /**
     * Yayın Bilgileri'ndeki 3 tarih — yalnız değiştiyse EditorialWorkflow::updatePlan (işlem geçmişi +
     * işlem kaydı), Yayın Planı penceresiyle aynı yol.
     *
     * @param  array<string, string|null>  $dates
     */
    private function updatePlanIfChanged(Book $book, array $dates, User $by): void
    {
        $parse = fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null;
        $new = [
            'editorial_review_due_at' => $parse($dates['editorial_review_due_at'] ?? null),
            'ready_due_at' => $parse($dates['ready_due_at'] ?? null),
            'scheduled_publish_at' => $parse($dates['scheduled_publish_at'] ?? null),
        ];

        $changed = collect($new)->contains(fn (?Carbon $date, string $field) => $date?->toDateString() !== $book->{$field}?->toDateString());

        if ($changed) {
            EditorialWorkflow::updatePlan($book, $new['editorial_review_due_at'], $new['ready_due_at'], $new['scheduled_publish_at'], $by);
        }
    }

    /**
     * Fiyat / premium / satış durumu değişikliklerini işlem kaydına yazar (log "yayin").
     *
     * @param  array<string, mixed>  $before
     */
    private function auditPricing(Book $book, array $before, ?string $saleChange, User $by): void
    {
        if ($saleChange === 'kapatildi') {
            AuditLog::record(AuditLog::LOG_PUBLICATION, 'satistan_kaldirildi', 'Satıştan kaldırıldı (pasif)', $book, $by, [
                'sebep' => $book->sales_closed_reason,
            ]);
        } elseif ($saleChange === 'acildi') {
            AuditLog::record(AuditLog::LOG_PUBLICATION, 'satisa_acildi', 'Yeniden satışa açıldı', $book, $by);
        }

        $after = ['fiyat' => $book->price, 'premium' => $book->premium_discount_mode, 'premium_oran' => $book->premium_discount_percent];
        if ((string) $before['fiyat'] !== (string) $after['fiyat'] || $before['premium'] !== $after['premium'] || $before['premium_oran'] !== $after['premium_oran']) {
            AuditLog::record(AuditLog::LOG_PUBLICATION, 'fiyat_degisti', 'Fiyatlandırma değişti', $book, $by, [
                'eski' => $before,
                'yeni' => $after,
            ]);
        }
    }

    /** Breadcrumb'daki Kitaplar başlığı (Hazırlık / Yayına Hazır / Yayınlanmış / Taslak). */
    private function listTab(Book $book): array
    {
        if ($book->isDictionary()) {
            return ['Sözlükler', route('panel.adminpanel.kitaplar.index', ['tur' => Book::KIND_SOZLUK])];
        }

        return match ($book->status) {
            ContentStatus::Gonderildi, ContentStatus::Incelemede, ContentStatus::RevizyonIstendi => ['Hazırlık Aşamasındaki Kitaplar', route('panel.adminpanel.kitaplar.index')],
            ContentStatus::Onaylandi => ['Yayına Hazır Kitaplar', route('panel.adminpanel.kitaplar.index', ['sekme' => 'yayina-hazir'])],
            ContentStatus::Yayinda => ['Yayınlanmış Kitaplar', route('panel.adminpanel.kitaplar.index', ['sekme' => 'yayinlanmis'])],
            ContentStatus::Taslak => ['Yazar Taslakları', route('panel.adminpanel.kitaplar.index', ['sekme' => 'taslak'])],
            default => ['Tüm Kitaplar', route('panel.adminpanel.kitaplar.index', ['sekme' => 'tum'])],
        };
    }
}
