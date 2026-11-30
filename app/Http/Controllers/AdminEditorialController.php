<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\User;
use App\Support\EditorialWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Süper Admin'in editoryal akış işlemleri (12.10.2026 revizesi, Faz I2) — Kitaplar listesindeki
 * ⋮ menüden: Sorumlu Ata / Değiştir (görsel 3.2), Yayın Planı (3 tarih; Word: "Yayın Bilgileri"nde
 * belirlenir — 5 sekmeli düzenleme Faz I3'te gelince oraya da taşınacak) ve nihai onaydan Geri Gönder.
 * Yayın onayının kendisi mevcut onay ekranından (ContentApprovalController) geçer.
 */
class AdminEditorialController extends Controller
{
    public function assign(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('assign', $book);

        $data = $request->validate(
            ['assignee_id' => ['required', 'integer', 'exists:users,id']],
            ['assignee_id.required' => 'Yeni sorumluyu seçin.'],
        );

        $assignee = User::findOrFail($data['assignee_id']);

        if (! EditorialWorkflow::isCandidate($assignee, $book)) {
            throw ValidationException::withMessages([
                'assignee_id' => 'Yalnız Yayın İşleri Sorumlusu ya da Süper Admin atanabilir; yazar kendi kitabına sorumlu olamaz.',
            ]);
        }

        $changed = $book->assignee_id !== $assignee->id;
        EditorialWorkflow::assign($book, $assignee, $request->user());

        return back()->with('status', $changed
            ? "\"{$book->title}\" artık {$assignee->name} sorumluluğunda."
            : "{$assignee->name} zaten bu kitabın sorumlusu.");
    }

    public function plan(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('assign', $book);

        $data = $request->validate([
            'editorial_review_due_at' => ['nullable', 'date'],
            'ready_due_at' => ['nullable', 'date', 'after_or_equal:editorial_review_due_at'],
            'scheduled_publish_at' => ['nullable', 'date', 'after_or_equal:ready_due_at', 'after_or_equal:editorial_review_due_at'],
        ], [
            'ready_due_at.after_or_equal' => 'Yayına Hazır tarihi, İlk Editoryal İnceleme Bitişi\'nden önce olamaz.',
            'scheduled_publish_at.after_or_equal' => 'Yayın Tarihi, önceki iki tarihten önce olamaz.',
        ]);

        $date = fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null;

        EditorialWorkflow::updatePlan(
            $book,
            $date($data['editorial_review_due_at'] ?? null),
            $date($data['ready_due_at'] ?? null),
            $date($data['scheduled_publish_at'] ?? null),
            $request->user(),
        );

        return back()->with('status', "\"{$book->title}\" için yayın planı kaydedildi.");
    }

    public function returnToAssignee(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('returnToAssignee', $book);

        $data = $request->validate(
            ['note' => ['required', 'string', 'max:2000']],
            ['note.required' => 'Sorumlunun neyi düzelteceğini bilmesi için bir not yazın.'],
        );

        EditorialWorkflow::returnToAssignee($book, $request->user(), $data['note']);

        return back()->with('status', "\"{$book->title}\" sorumlusuna geri gönderildi.");
    }
}
