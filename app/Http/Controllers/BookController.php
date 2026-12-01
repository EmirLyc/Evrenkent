<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Enums\ReadingStatus;
use App\Models\Book;
use App\Models\Chapter;
use App\Support\RichText;
use App\Support\WorkOutline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class BookController extends Controller
{
    public function show(Book $book): View
    {
        $user = auth()->user();

        abort_unless($book->isVisibleTo($user), 404);

        $book->load(['author', 'categories']);

        $isUpcoming = $book->status === ContentStatus::Onaylandi && $book->scheduled_publish_at !== null;
        $hasFavorited = $user?->hasFavorited($book) ?? false;
        $readingListItem = $user?->readingListItemFor($book);
        // Satın alma kaydının kendisi (sadece var/yok değil) — satın alındı kartında
        // "Bu kitabı X tarihinde satın aldınız" yazabilmek için tarihi gerekiyor.
        $purchase = $user?->purchases()->where('book_id', $book->id)->first();
        $hasPurchased = $purchase !== null;
        $hasInCart = $user?->hasInCart($book) ?? false;
        $chapterCount = $book->chapters()->count();

        // Öneri şeridi: önce aynı kategorideki başka yayınlanmış kitaplar; yeterli sayıda yoksa
        // aynı yazarın diğer kitaplarıyla tamamlanır (hiçbiri yoksa şerit hiç gösterilmez, uydurma yok).
        $relatedBooks = collect();

        if ($book->categories->isNotEmpty()) {
            $relatedBooks = Book::listed()
                ->where('kind', $book->kind)
                ->where('id', '!=', $book->id)
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $book->categories->pluck('id')))
                ->with('author')
                ->latest('published_at')
                ->take(6)
                ->get();
        }

        if ($relatedBooks->count() < 6) {
            $relatedBooks = $relatedBooks->concat(
                Book::listed()
                    ->where('kind', $book->kind)
                    ->where('id', '!=', $book->id)
                    ->where('author_id', $book->author_id)
                    ->whereNotIn('id', $relatedBooks->pluck('id'))
                    ->with('author')
                    ->latest('published_at')
                    ->take(6 - $relatedBooks->count())
                    ->get()
            );
        }

        return view('books.show', compact('book', 'isUpcoming', 'hasFavorited', 'readingListItem', 'purchase', 'hasPurchased', 'hasInCart', 'chapterCount', 'relatedBooks'));
    }

    public function read(Book $book, ?int $chapterNumber = null): View|RedirectResponse
    {
        $user = auth()->user();
        $isAuthor = $user && $user->id === $book->author_id;
        // Faz I2: Süper Admin ve kitaba atanmış Yayın İşleri Sorumlusu yayımlanmamış kitabı da
        // okuma modunda açar (inceleme). Başkasına atanmış kitap sorumluya 404 — varlığı bile görünmez.
        $isReviewer = $book->isReviewableBy($user);

        abort_unless($book->status === ContentStatus::Yayinda || $isAuthor || $isReviewer, 404);

        if (! $book->isReadableBy($user)) {
            return redirect()->route('kitaplar.show', $book)
                ->with('status', 'Bu kitabı okumak için satın almanız gerekiyor.');
        }

        $chapters = $book->chapters;
        // İnceleme okuması (satın almadan, okur olarak erişimi yok): okuma listesi / ilerleme /
        // Kitaplığım kaydı oluşmaz, okur araçları (işaret, "tamamlandı") kapalı.
        $reviewMode = $isReviewer && ! $book->isReadableAsReader($user);
        $readingListItem = $reviewMode ? null : $user?->readingListItemFor($book);

        // Kaldığı bölüm sonradan silinmiş olabilir (editör kitabı her kayıtta bölümlere yeniden
        // ayırıyor, fazla bölümler gidiyor) — o zaman kitabın başından açılır, 404 değil.
        if ($chapterNumber === null) {
            $saved = $readingListItem?->last_chapter_number;
            $chapterNumber = $saved !== null && $chapters->contains('order', $saved)
                ? $saved
                : $chapters->first()?->order;
        }

        $chapter = $chapterNumber ? $chapters->firstWhere('order', $chapterNumber) : null;

        if ($chapterNumber !== null && ! $chapter) {
            abort(404);
        }

        // Yazarın kendi taslağını önizlemesi okuma listesine / Kitaplığım'a girmesin.
        if ($user && $chapter && $book->status === ContentStatus::Yayinda && ! $reviewMode) {
            $readingListItem = $user->readingListItems()->firstOrCreate([
                'readable_type' => Book::class,
                'readable_id' => $book->id,
            ], [
                'status' => ReadingStatus::Listede,
            ]);
            $readingListItem->update(['last_chapter_number' => $chapter->order]);
        }

        // Faz G4 — sayfalı okuma: bütün kitap tek akışta, yazarın sayfa oranında sayfalara
        // bölünüyor (tarayıcıda); sayfa numaraları kitap boyunca sürüyor, istenen bölüm açılış
        // sayfası. Bölüm başlığı numarası editördeki gibi (Başlık 1 → "I.").
        $book->load('documents');
        $chapters->each->setRelation('book', $book);
        $outline = WorkOutline::for($book);
        $sections = $chapters->map(fn (Chapter $item) => [
            'chapter' => $item,
            'number' => ! $item->is_preface && $book->heading_numbering ? RichText::roman($outline->chapterNumber($item)).'.' : null,
            'html' => $item->renderedIn($outline),
        ]);

        $contents = $outline->contents;
        // Faz H3: okurun bu kitaptaki alıntı / not / fosforları metinde gösterilsin.
        $marks = $reviewMode ? null : $user?->readingMarksFor($book);

        // Faz I4: inceleme notları — sorumlu / Süper Admin hepsini (taslaklar dahil), yazar iletilmiş
        // olanları metinde görür; sorumlu editoryal süreçteyken metin seçip öneri ekler.
        [$review, $suggestions] = $this->reviewContext($book, $user, $isReviewer, $isAuthor);

        return view('books.read', compact('book', 'chapters', 'chapter', 'sections', 'readingListItem', 'contents', 'marks', 'reviewMode', 'review', 'suggestions'));
    }

    /** @return array{0: ?array, 1: array} */
    private function reviewContext(Book $book, ?\App\Models\User $user, bool $isReviewer, bool $isAuthor): array
    {
        if (! $user || (! $isReviewer && ! $isAuthor)) {
            return [null, []];
        }

        $query = $book->suggestions()->with('user');
        if (! $isReviewer) {
            $query->sent();
        }
        $suggestions = $query->get()->map->toMark()->all();

        if (! $isReviewer) {
            return [null, $suggestions];
        }

        $readUrl = request()->fullUrl();

        return [[
            'canSuggest' => $user->can('suggest', $book),
            'canAct' => $user->can('reviewerAct', $book),
            'storeUrl' => route('panel.oneriler.store', $book),
            'deleteUrl' => route('panel.oneriler.destroy', ['suggestion' => '__ID__']),
            'revisionUrl' => route('panel.yayinisleri.eser.revizyon', $book),
            'finalUrl' => route('panel.yayinisleri.eser.nihai-onay', $book),
            'returnUrl' => $readUrl,
            'eserUrl' => $user->isEditorialManager() && $book->assignee_id === $user->id ? route('panel.yayinisleri.eser', $book) : null,
            'bookTitle' => $book->title,
            'authorName' => $book->author?->name,
        ], $suggestions];
    }

    /**
     * Sayfalı okumada okur sayfa çevirdikçe okuma listesindeki konum güncelleniyor: "kaldığın
     * yerden devam et" bölüm bazında, Kitaplığım'daki "%45 okundu" sayfa bazında (sayfa /
     * toplam sayfa — kitap her cihazda aynı sayfalara bölünüyor).
     */
    public function position(Request $request, Book $book): Response
    {
        $user = $request->user();
        abort_unless($book->isReadableBy($user), 403);

        $data = $request->validate([
            'bolum' => ['required', 'integer'],
            'sayfa' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'toplam' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        abort_unless($book->chapters()->where('order', $data['bolum'])->exists(), 422);

        // Yazarın kendi taslağını önizlemesi ve inceleme okuması (Faz I2) kaydedilmez (bkz. read()).
        if ($book->status !== ContentStatus::Yayinda || ! $book->isReadableAsReader($user)) {
            return response()->noContent();
        }

        $user->readingListItems()->firstOrCreate(
            ['readable_type' => Book::class, 'readable_id' => $book->id],
            ['status' => ReadingStatus::Listede],
        )->recordPosition($data['bolum'], $data['sayfa'] ?? null, $data['toplam'] ?? null);

        return response()->noContent();
    }
}
