<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\ContentMessage;
use App\Models\User;
use App\Support\Conversations;
use App\Support\EditorialCalendar;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Takvim (Yayın İşleri Sorumlusu, mockup 5.0 — yalnız kendisine atananlar) ve Yayın Takvimi
 * (Süper Admin, mockup 6.0 — bütün eserler + "Tüm Sorumlular" filtresi). Tek görünüm,
 * App\Support\EditorialCalendar'dan: KPI'lar, Ay / 3 Ay / Liste, Gantt (telefonda liste), sağ
 * detay paneli (?eser=), Yaklaşan Tarihler, Dikkat Gerektirenler, aralıktaki görüşmeler.
 */
class EditorialCalendarController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $super = $request->routeIs('panel.adminpanel.*');

        $books = EditorialCalendar::books($super ? null : $user);
        $rows = $books->map(fn (Book $book) => EditorialCalendar::row($book));

        $view = in_array($request->query('gorunum'), ['ay', '3ay', 'liste'], true) ? $request->query('gorunum') : '3ay';
        [$from, $to, $months] = EditorialCalendar::range($view, $request->query('baslangic'));

        $kind = in_array($request->query('tur'), [Book::KIND_KITAP, Book::KIND_SOZLUK], true) ? $request->query('tur') : '';
        $health = array_key_exists((string) $request->query('durum'), EditorialCalendar::HEALTH) ? $request->query('durum') : '';
        $assignee = $super ? (string) $request->query('sorumlu', '') : '';
        $q = $request->string('q')->trim()->toString();

        $filtered = $rows
            ->when($kind !== '', fn ($c) => $c->filter(fn ($r) => $r['book']->kind === $kind))
            ->when($health !== '', fn ($c) => $c->where('health', $health))
            ->when($assignee === 'yok', fn ($c) => $c->filter(fn ($r) => $r['book']->assignee_id === null))
            ->when(ctype_digit($assignee), fn ($c) => $c->filter(fn ($r) => $r['book']->assignee_id === (int) $assignee))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['book']->title.' '.$r['book']->author?->name), mb_strtolower($q))))
            ->sortBy(fn ($r) => [
                ['riskli' => 0, 'dikkat' => 1, 'saglikli' => 2, 'plansiz' => 3][$r['health']],
                collect($r['milestones'])->first(fn ($m) => $m['date'] && ! $m['done'])['date']?->timestamp ?? PHP_INT_MAX,
            ])
            ->values();

        $selectedId = $request->integer('eser');
        $selected = $selectedId ? $rows->first(fn ($r) => $r['book']->id === $selectedId) : null;

        $meetings = EditorialCalendar::meetings($books, now()->subDays(1)->startOfDay(), now()->addDays(30)->endOfDay())->load('meetable', 'participants');
        $rangeMeetings = EditorialCalendar::meetings($books, $from, $to)->groupBy('meetable_id');

        return view('panel.takvim.index', [
            'super' => $super,
            'rows' => $filtered,
            'allCount' => $rows->count(),
            'kpis' => EditorialCalendar::kpis($rows),
            'view' => $view,
            'from' => $from,
            'to' => $to,
            'months' => $months,
            'header' => EditorialCalendar::header($from, $to),
            'today' => EditorialCalendar::position(now()->startOfDay(), $from, $to),
            'kind' => $kind,
            'health' => $health,
            'assignee' => $assignee,
            'q' => $q,
            'assignees' => $super ? $rows->pluck('book.assignee')->filter()->unique('id')->sortBy('name')->values() : collect(),
            'selected' => $selected,
            'selectedDetail' => $selected ? $this->detail($user, $selected['book']) : null,
            // Alt kartlar filtreye uyar (KPI'lar bütünü gösterir).
            'upcoming' => EditorialCalendar::upcoming($filtered),
            'attention' => EditorialCalendar::attention($filtered),
            'meetings' => $meetings,
            'rangeMeetings' => $rangeMeetings,
            'baseRoute' => $super ? 'panel.adminpanel.yayin-takvimi' : 'panel.yayinisleri.takvim',
        ]);
    }

    /** Sağ panelin Süreç / Yazışmalar / Görüşmeler sekmeleri. */
    private function detail(User $user, Book $book): array
    {
        $book->load(['reviews.reviewer', 'meetings.participants']);
        $messages = Conversations::canView($user, $book, ContentMessage::CHANNEL_AUTHOR)
            ? $book->messages()->where('channel', ContentMessage::CHANNEL_AUTHOR)->with('user')->latest('id')->take(3)->get()->reverse()->values()
            : collect();

        return [
            'reviews' => $book->reviews->sortByDesc('id')->take(6)->values(),
            'messages' => $messages,
            'meetings' => $book->meetings,
            'threadUrl' => $user->hasRole('super_admin')
                ? route('panel.adminpanel.yazismalar', ['yazisma' => Conversations::key($book, ContentMessage::CHANNEL_AUTHOR)])
                : route('panel.yayinisleri.yazismalar', ['yazisma' => Conversations::key($book, ContentMessage::CHANNEL_AUTHOR)]),
            'workUrl' => $user->hasRole('super_admin')
                ? route('panel.adminpanel.kitaplar.index', ['q' => $book->title, 'tur' => $book->kind])
                : route('panel.yayinisleri.eser', $book),
        ];
    }
}
