<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Support\Revisions;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Önceki sürümle karşılaştır" (Faz I4): yazarın iki gönderimi arasındaki fark, bölüm bazında
 * eklenen / silinen satırlar. Kitabın sorumlusu ve Süper Admin görür.
 */
class RevisionController extends Controller
{
    public function show(Request $request, Book $book): View
    {
        $this->authorize('viewSuggestions', $book);

        $revisions = $book->revisions()->with('submitter')->get();
        $new = $revisions->firstWhere('number', $request->integer('yeni')) ?? $revisions->first();
        $old = $revisions->firstWhere('number', $request->integer('eski'))
            ?? $revisions->first(fn ($r) => $new && $r->number < $new->number);

        $user = $request->user();

        return view('panel.yayin-isleri.surumler', [
            'book' => $book,
            'revisions' => $revisions,
            'new' => $new,
            'old' => $old,
            'diff' => $new && $old ? Revisions::compare($old, $new) : null,
            'panel' => $user->isEditorialManager() && ! $user->hasRole('super_admin') ? 'yayin-isleri' : null,
            'backUrl' => $user->isEditorialManager() && ! $user->hasRole('super_admin')
                ? route('panel.yayinisleri.eser', $book)
                : route('panel.adminpanel.kitaplar.index', ['q' => $book->title, 'tur' => $book->kind]),
        ]);
    }
}
