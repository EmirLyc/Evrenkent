<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Book;
use App\Models\ContentMessage;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\ContentMessageReceived;
use App\Support\Conversations;
use App\Support\EditorialWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yazışmalar (Faz G1'deki esere bağlı "Sohbet / Mesajlar"; Faz I4'te gelen kutusu — mockup 4.0).
 * Yazışma eser bazlı; her eserde "yazar" (yazar ↔ sorumlu / dergi editörü) ve "ic" (sorumlu ↔
 * Süper Admin) kanalı. İzin matrisi App\Support\Conversations'da; Süper Admin yazar kanalını
 * salt-okur görür. Aynı görünüm üç kitleye kendi düzeninde açılır: Yayın İşleri paneli, Süper
 * Admin paneli, yazar / dergi editörü paneli. Sayfada inceleme kararları ve görüşmeler de
 * mesajlarla aynı zaman çizelgesinde.
 */
class ContentMessageController extends Controller
{
    /** Ek dosya: PDF, DOCX (DOC) ve görsel; en çok 10 MB (documents diski, yalnız katılımcılar indirir). */
    public const ATTACHMENT_MAX_KB = 10240;

    public const ATTACHMENT_MIMES = 'pdf,doc,docx,jpg,jpeg,png,webp,gif';

    /** Gelen kutusu — /panel/yazismalar, /panel/yayin-isleri/yazismalar, /panel/admin-panel/yazismalar. */
    public function index(Request $request): View
    {
        $selected = Conversations::resolve($request->query('yazisma'));

        if ($selected && ! Conversations::canView($request->user(), $selected['item'], $selected['channel'])) {
            abort(403);
        }

        return $this->inbox($request, $selected, (bool) $selected);
    }

    public function showBook(Request $request, Book $book): View
    {
        return $this->showItem($request, $book);
    }

    public function showArticle(Request $request, Article $article): View
    {
        return $this->showItem($request, $article->load('magazineIssue.magazine'));
    }

    public function storeBook(Request $request, Book $book): RedirectResponse
    {
        return $this->store($request, $book);
    }

    public function storeArticle(Request $request, Article $article): RedirectResponse
    {
        return $this->store($request, $article);
    }

    /** Ek dosya indirme — yalnız o kanalı görebilenler (katılımcılar + Süper Admin denetimi). */
    public function attachment(Request $request, ContentMessage $message): StreamedResponse
    {
        $item = $message->messageable;
        abort_unless($item && $message->hasAttachment() && Conversations::canView($request->user(), $item, $message->channel), 403);

        $disk = Storage::disk(config('filesystems.documents_disk'));
        abort_unless($disk->exists($message->attachment_path), 404);

        return $disk->download($message->attachment_path, $message->attachment_name);
    }

    // --- iç işler ---------------------------------------------------------------------------

    private function showItem(Request $request, Book|Article $item): View
    {
        $channel = $request->query('kanal') === ContentMessage::CHANNEL_INTERNAL ? ContentMessage::CHANNEL_INTERNAL : ContentMessage::CHANNEL_AUTHOR;
        $this->authorize('converse', $item);
        abort_unless(Conversations::canView($request->user(), $item, $channel), 403);

        return $this->inbox($request, ['item' => $item, 'channel' => $channel], true);
    }

    /**
     * @param  array{item: Book|Article, channel: string}|null  $selected
     */
    private function inbox(Request $request, ?array $selected, bool $explicit): View
    {
        $user = $request->user();
        [$layout, $layoutData, $inboxRoute] = $this->layoutFor($user, $request);

        $threads = Conversations::threadsFor($user);
        $q = $request->string('q')->trim()->toString();
        $filter = in_array($request->query('filtre'), ['okunmamis', 'yazar', 'ic'], true) ? $request->query('filtre') : 'tumu';
        // Listede yalnız mesajı olan yazışmalar; boşları "Yeni Yazışma"dan açılır.
        $list = $threads
            ->filter(fn ($t) => $t['last'] !== null)
            ->when($filter === 'okunmamis', fn ($c) => $c->where('unread', '>', 0))
            ->when(in_array($filter, ['yazar', 'ic'], true), fn ($c) => $c->where('channel', $filter))
            ->when($q !== '', fn ($c) => $c->filter(fn ($t) => Str::contains(
                mb_strtolower($t['item']->title.' '.$t['item']->author?->name.' '.Conversations::counterpartName($user, $t['item'], $t['channel'])),
                mb_strtolower($q),
            )))
            ->values();

        // Seçili yazışma yoksa masaüstünde ilki açılır (telefonda liste görünür kalır).
        if (! $selected && $list->isNotEmpty()) {
            $selected = ['item' => $list->first()['item'], 'channel' => $list->first()['channel']];
        }

        $thread = $selected ? $this->thread($user, $selected['item'], $selected['channel'], $explicit) : null;

        // Açılan yazışma okundu sayıldı: listedeki rozeti de sıfırla.
        if ($thread && $explicit) {
            $openKey = Conversations::key($thread['item'], $thread['channel']);
            $list = $list->map(fn ($t) => $t['key'] === $openKey ? ['unread' => 0] + $t : $t);
        }

        return view('panel.yazismalar.index', [
            'layout' => $layout,
            'layoutData' => $layoutData,
            'inboxUrl' => route($inboxRoute),
            'threads' => $list,
            'hasThreads' => $threads->contains(fn ($t) => $t['last'] !== null),
            'thread' => $thread,
            'explicit' => $explicit,
            'q' => $q,
            'filter' => $filter,
            'startable' => Conversations::startable($user),
            'isEditorialSide' => $user->hasRole('super_admin') || $user->isEditorialManager(),
        ]);
    }

    /** Sağ panel: başlık, zaman çizelgesi, okundu bilgisi, yazma alanı. */
    private function thread(User $user, Book|Article $item, string $channel, bool $markRead = true): array
    {
        $item->loadMissing(['author', 'messages.user', 'reviews.reviewer']);
        if ($item instanceof Book) {
            $item->loadMissing(['assignee', 'meetings.participants', 'meetings.organizer']);
        }

        $writable = Conversations::canWrite($user, $item, $channel);
        // Telefonda liste açıkken kendiliğinden seçilen ilk yazışma okunmuş sayılmaz.
        if ($writable && $markRead) {
            Conversations::markRead($user, $item, $channel);
        }

        $messages = Conversations::messages($item, $channel);
        $reads = Conversations::participantReads($item, $channel);
        $seesInternal = $user->hasRole('super_admin') || ($item instanceof Book && $item->assignee_id === $user->id);

        $timeline = $messages->map(fn (ContentMessage $m) => [
            'type' => 'message', 'at' => $m->created_at, 'model' => $m,
            'read' => $m->user_id === $user->id && Conversations::readersOf($m, $item, $reads),
        ]);

        if ($channel === ContentMessage::CHANNEL_AUTHOR) {
            $reviews = $seesInternal ? $item->reviews : $item->reviews->whereNotIn('action', EditorialWorkflow::INTERNAL_ACTIONS);
            $timeline = $timeline->concat($reviews->map(fn ($r) => ['type' => 'review', 'at' => $r->created_at, 'model' => $r]));
        }

        if ($item instanceof Book) {
            $meetings = $item->meetings->filter(fn (Meeting $m) => $seesInternal || $m->involves($user));
            $timeline = $timeline->concat($meetings->map(fn (Meeting $m) => ['type' => 'meeting', 'at' => $m->created_at, 'model' => $m]));
        }

        $timeline = $timeline
            ->sortBy(fn ($entry) => [$entry['at']->timestamp, ['review' => 0, 'meeting' => 1, 'message' => 2][$entry['type']]])
            ->values();

        return [
            'item' => $item,
            'isBook' => $item instanceof Book,
            'channel' => $channel,
            'channels' => Conversations::channelsFor($user, $item),
            'writable' => $writable,
            'readOnlyReason' => $writable ? null : $this->readOnlyReason($user, $item, $channel),
            'timeline' => $timeline,
            'counterpart' => Conversations::counterpartName($user, $item, $channel),
            'participants' => Conversations::participants($item, $channel),
            'postUrl' => $item instanceof Book ? route('panel.mesajlar.kitap.gonder', $item) : route('panel.mesajlar.makale.gonder', $item),
            'workUrl' => $this->workUrl($user, $item),
            'canSchedule' => $item instanceof Book && $user->can('scheduleMeeting', $item),
            'meetingCandidates' => $item instanceof Book ? $this->meetingCandidates($item, $user) : collect(),
        ];
    }

    private function store(Request $request, Book|Article $item): RedirectResponse
    {
        $channel = $request->input('kanal') === ContentMessage::CHANNEL_INTERNAL ? ContentMessage::CHANNEL_INTERNAL : ContentMessage::CHANNEL_AUTHOR;
        $user = $request->user();

        abort_unless(Conversations::canWrite($user, $item, $channel), 403);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:ek'],
            'ek' => ['nullable', 'file', 'max:'.self::ATTACHMENT_MAX_KB, 'mimes:'.self::ATTACHMENT_MIMES],
        ], [
            'body.required_without' => 'Boş mesaj gönderilemez.',
            'ek.max' => 'Ek dosya en çok 10 MB olabilir.',
            'ek.mimes' => 'Yalnız PDF, DOCX ya da görsel (JPG, PNG, WEBP, GIF) eklenebilir.',
        ]);

        $attributes = ['user_id' => $user->id, 'body' => trim((string) ($data['body'] ?? '')), 'channel' => $channel];

        if ($file = $request->file('ek')) {
            $folder = 'yazismalar/'.($item instanceof Book ? 'kitap' : 'makale').'-'.$item->id;
            $attributes += [
                'attachment_path' => $file->store($folder, config('filesystems.documents_disk')),
                'attachment_name' => Str::limit($file->getClientOriginalName(), 180, ''),
                'attachment_size' => $file->getSize(),
                'attachment_mime' => $file->getMimeType(),
            ];
        }

        $message = $item->messages()->create($attributes);
        Conversations::markRead($user, $item, $channel);

        $threadUrl = $this->threadUrl($item, $channel);
        Conversations::participants($item, $channel)
            ->reject(fn (User $participant) => $participant->is($user))
            ->each(fn (User $participant) => $participant->notify(new ContentMessageReceived($message, $this->threadUrlFor($participant, $item, $channel))));

        return redirect()->to($this->safeReturn($request, $threadUrl).'#son')->with('status', 'Mesaj gönderildi.');
    }

    private function threadUrl(Book|Article $item, string $channel): string
    {
        $params = $channel === ContentMessage::CHANNEL_INTERNAL ? ['kanal' => $channel] : [];

        return $item instanceof Book ? route('panel.mesajlar.kitap', [$item] + $params) : route('panel.mesajlar.makale', [$item] + $params);
    }

    /** Bildirimdeki bağlantı: yönetim tarafı kendi gelen kutusunda açar. */
    private function threadUrlFor(User $user, Book|Article $item, string $channel): string
    {
        $key = Conversations::key($item, $channel);

        return match (true) {
            $user->hasRole('super_admin') => route('panel.adminpanel.yazismalar', ['yazisma' => $key]),
            $user->isEditorialManager() => route('panel.yayinisleri.yazismalar', ['yazisma' => $key]),
            default => $this->threadUrl($item, $channel),
        };
    }

    /** Formdaki "donus" yalnız aynı sitedeki bir adresse kullanılır. */
    private function safeReturn(Request $request, string $fallback): string
    {
        $back = (string) $request->input('donus', '');

        return $back !== '' && str_starts_with($back, url('/')) ? $back : $fallback;
    }

    /** @return array{0: string, 1: array, 2: string} */
    private function layoutFor(User $user, Request $request): array
    {
        $route = $request->route()?->getName() ?? '';

        return match (true) {
            $route === 'panel.yayinisleri.yazismalar' || (! str_starts_with($route, 'panel.adminpanel.') && $user->isEditorialManager() && ! $user->hasRole('super_admin'))
                => ['layouts.admin-panel', ['panel' => 'yayin-isleri'], 'panel.yayinisleri.yazismalar'],
            $user->hasRole('super_admin') => ['layouts.admin-panel', [], 'panel.adminpanel.yazismalar'],
            default => ['layouts.panel', [], 'panel.yazismalar'],
        };
    }

    private function workUrl(User $user, Book|Article $item): ?string
    {
        if ($item instanceof Article) {
            return match (true) {
                $user->id === $item->author_id => route('panel.yayinlarim.makale.detay', $item),
                $user->hasRole('dergi_editoru') => route('panel.dergi.makale-havuzu.goster', $item),
                default => null,
            };
        }

        return match (true) {
            $user->id === $item->author_id => route('panel.yayinlarim.kitap.detay', $item),
            $user->isEditorialManager() && $item->assignee_id === $user->id => route('panel.yayinisleri.eser', $item),
            $user->hasRole('super_admin') => route('kitaplar.oku', $item),
            default => null,
        };
    }

    private function readOnlyReason(User $user, Book|Article $item, string $channel): string
    {
        if ($user->hasRole('super_admin') && $channel === ContentMessage::CHANNEL_AUTHOR) {
            return 'Yazar yazışmalarını yalnız okuyabilirsiniz. Sorumluyla iç yazışmadan görüşebilirsiniz.';
        }

        if ($user->id === $item->author_id) {
            return $item instanceof Book
                ? 'Eseriniz bir Yayın İşleri Sorumlusu\'na atandığında onunla buradan yazışabilirsiniz.'
                : 'Makaleniz bir derginin sayısına bağlandığında derginin editörüyle buradan yazışabilirsiniz.';
        }

        return 'Bu yazışmaya yazma yetkiniz yok.';
    }

    /** @return Collection<int, User> Görüşmeye çağrılabilecekler: yazar + Süper Admin'ler (düzenleyen hariç). */
    private function meetingCandidates(Book $book, User $user): Collection
    {
        return collect([$book->author])->merge(User::role('super_admin')->get())
            ->filter()->unique('id')->reject(fn (User $u) => $u->is($user))->values();
    }
}
