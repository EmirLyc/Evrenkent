<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\ReviewSuggestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Düzeltme önerileri / yorumlar (Faz I4, mockup 2.1 / 2.2).
 *  - Sorumlu, inceleme okumasında metin seçip kaydeder (JSON; okuma sayfası fetch ile) — taslak.
 *    "Revizyon Talebini Gönder" taslakları toplu olarak yazara iletir (EditorialWorkflow).
 *    Taslağı düzenleyebilir / silebilir; iletilmiş öneriyi geri çekemez (yazar görmüş olabilir).
 *  - Yazar eserin detay sayfasında iletilmiş önerileri görür, metni kendisi düzeltir, "Çözüldü"
 *    işaretler ve yanıt yazar. Admin metni değiştiremez.
 */
class ReviewSuggestionController extends Controller
{
    public function store(Request $request, Book $book): JsonResponse
    {
        $this->authorize('suggest', $book);

        $data = $request->validate([
            'kind' => ['required', Rule::in([ReviewSuggestion::KIND_DUZELTME, ReviewSuggestion::KIND_YORUM])],
            'quote' => ['required', 'string', 'max:2000'],
            'suggested_text' => ['nullable', 'string', 'max:'.ReviewSuggestion::MAX_TEXT, 'required_if:kind,'.ReviewSuggestion::KIND_DUZELTME],
            'explanation' => ['nullable', 'string', 'max:'.ReviewSuggestion::MAX_TEXT, 'required_if:kind,'.ReviewSuggestion::KIND_YORUM],
            'anchor' => ['required', 'array'],
            'anchor.chapter' => ['required', 'integer'],
            'anchor.start' => ['required', 'integer', 'min:0'],
            'anchor.end' => ['required', 'integer', 'gt:anchor.start'],
            'anchor.prefix' => ['nullable', 'string', 'max:200'],
            'anchor.suffix' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'string', 'max:20'],
            'chapter_title' => ['nullable', 'string', 'max:255'],
        ], [
            'suggested_text.required_if' => 'Önerilen yeni metni yazın.',
            'explanation.required_if' => 'Yorumunuzu yazın.',
        ]);

        $chapter = $book->chapters()->where('order', $data['anchor']['chapter'])->first();
        abort_unless($chapter, 422, 'Seçilen bölüm bulunamadı.');

        $suggestion = $book->suggestions()->create([
            'user_id' => $request->user()->id,
            'kind' => $data['kind'],
            'status' => ReviewSuggestion::STATUS_TASLAK,
            'quote' => $data['quote'],
            'anchor' => [
                'chapter' => (int) $data['anchor']['chapter'],
                'start' => (int) $data['anchor']['start'],
                'end' => (int) $data['anchor']['end'],
                'prefix' => (string) ($data['anchor']['prefix'] ?? ''),
                'suffix' => (string) ($data['anchor']['suffix'] ?? ''),
            ],
            'chapter_order' => (int) $chapter->order,
            'chapter_title' => $data['chapter_title'] ?? ($chapter->is_preface ? $book->title : $chapter->title),
            'page' => $data['page'] ?? null,
            'suggested_text' => $data['kind'] === ReviewSuggestion::KIND_DUZELTME ? $data['suggested_text'] : null,
            'explanation' => $data['explanation'] ?? null,
        ]);

        return response()->json($suggestion->load('user')->toMark(), 201);
    }

    /** Sorumlu taslağı düzenler (iletilmeden önce). */
    public function update(Request $request, ReviewSuggestion $suggestion): JsonResponse|RedirectResponse
    {
        $book = $this->bookOf($suggestion);
        $this->authorize('suggest', $book);
        abort_unless($suggestion->status === ReviewSuggestion::STATUS_TASLAK, 403);

        $data = $request->validate([
            'suggested_text' => ['nullable', 'string', 'max:'.ReviewSuggestion::MAX_TEXT, Rule::requiredIf($suggestion->isCorrection())],
            'explanation' => ['nullable', 'string', 'max:'.ReviewSuggestion::MAX_TEXT, Rule::requiredIf(! $suggestion->isCorrection())],
        ]);

        $suggestion->update([
            'suggested_text' => $suggestion->isCorrection() ? $data['suggested_text'] : null,
            'explanation' => $data['explanation'] ?? null,
        ]);

        return $request->expectsJson()
            ? response()->json($suggestion->load('user')->toMark())
            : back()->with('status', 'Öneri güncellendi.');
    }

    /** Sorumlu taslağı siler. */
    public function destroy(Request $request, ReviewSuggestion $suggestion): JsonResponse|RedirectResponse
    {
        $book = $this->bookOf($suggestion);
        $this->authorize('suggest', $book);
        abort_unless($suggestion->status === ReviewSuggestion::STATUS_TASLAK, 403);

        $suggestion->delete();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Öneri silindi.');
    }

    /** Yazar: "Çözüldü" işaretler (ya da geri alır). */
    public function resolve(Request $request, ReviewSuggestion $suggestion): RedirectResponse
    {
        $book = $this->bookOf($suggestion);
        abort_unless($request->user()->id === $book->author_id, 403);
        abort_if($suggestion->status === ReviewSuggestion::STATUS_TASLAK, 404);

        $resolved = $suggestion->status === ReviewSuggestion::STATUS_COZULDU;
        $suggestion->update($resolved
            ? ['status' => ReviewSuggestion::STATUS_ACIK, 'resolved_at' => null, 'resolved_by' => null]
            : ['status' => ReviewSuggestion::STATUS_COZULDU, 'resolved_at' => now(), 'resolved_by' => $request->user()->id]);

        return back()->with('status', $resolved ? 'Öneri yeniden açıldı.' : 'Öneri çözüldü olarak işaretlendi.');
    }

    /** Yazar önerinin altına yanıt yazar (sorumlu eserin sayfasında görür). */
    public function reply(Request $request, ReviewSuggestion $suggestion): RedirectResponse
    {
        $book = $this->bookOf($suggestion);
        abort_unless($request->user()->id === $book->author_id, 403);
        abort_if($suggestion->status === ReviewSuggestion::STATUS_TASLAK, 404);

        $data = $request->validate(['author_reply' => ['nullable', 'string', 'max:1000']]);
        $reply = trim((string) ($data['author_reply'] ?? ''));

        $suggestion->update(['author_reply' => $reply !== '' ? $reply : null, 'replied_at' => $reply !== '' ? now() : null]);

        return back()->with('status', 'Yanıtınız kaydedildi.');
    }

    private function bookOf(ReviewSuggestion $suggestion): Book
    {
        $book = $suggestion->suggestable;
        abort_unless($book instanceof Book, 404);

        return $book;
    }
}
