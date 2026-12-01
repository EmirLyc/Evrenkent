<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Book;
use App\Models\ContentMessage;
use App\Models\ConversationRead;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Yazışmalar (Faz I4) — "Admine Dair" izin matrisinin tek adresi. Yazışma eser bazlı; bir eserde
 * iki kanal var:
 *
 *   yazar  — yazar ↔ eserin sorumlusu (kitap: atanmış Yayın İşleri Sorumlusu, Süper Admin kendini
 *            atadıysa o; makale: sayının/derginin Dergi Editörü). Süper Admin salt-okur görür.
 *   ic     — eserin sorumlusu ↔ Süper Admin'ler (yalnız kitap, sorumlusu varken). Yazar görmez.
 *
 * Matris: okur kimseye yazamaz (hiçbir eserin tarafı değil); yazar yalnız kendi eserinin
 * sorumlusuna / makale gönderdiği derginin editörüne; yazar → başka yazar, ilgisiz editör,
 * Süper Admin ❌ (Süper Admin yazar kanalına yazamaz — kendini sorumlu atamadıkça). Eski (G1)
 * Süper Admin–yazar mesajları "yazar" kanalında kalır, silinmez.
 */
class Conversations
{
    public const CHANNELS = [ContentMessage::CHANNEL_AUTHOR, ContentMessage::CHANNEL_INTERNAL];

    /**
     * Eserin yazar kanalındaki "karşı taraf"ı: kitapta sorumlu, makalede dergi editörü.
     *
     * @return Collection<int, User>
     */
    public static function handlers(Book|Article $item): Collection
    {
        if ($item instanceof Book) {
            return collect([$item->assignee])->filter()->values();
        }

        $issue = $item->magazineIssue;

        return collect([$issue?->editor, $issue?->magazine?->editor])
            ->filter(fn ($user) => $user && $user->hasRole('dergi_editoru'))
            ->unique('id')
            ->values();
    }

    /**
     * Kanalın yazabilen tarafları (bildirim alacaklar).
     *
     * @return Collection<int, User>
     */
    public static function participants(Book|Article $item, string $channel): Collection
    {
        if ($channel === ContentMessage::CHANNEL_INTERNAL) {
            if (! $item instanceof Book || ! $item->assignee) {
                return collect();
            }

            return User::role('super_admin')->get()->push($item->assignee)->unique('id')->values();
        }

        $handlers = self::handlers($item);

        return $handlers->isEmpty()
            ? collect()
            : $handlers->push($item->author)->filter()->unique('id')->values();
    }

    public static function isParticipant(User $user, Book|Article $item, string $channel): bool
    {
        return self::participants($item, $channel)->contains('id', $user->id);
    }

    /** Görebilir mi: taraflar + Süper Admin (yazar kanalını salt-okur, denetim). */
    public static function canView(User $user, Book|Article $item, string $channel = ContentMessage::CHANNEL_AUTHOR): bool
    {
        if (! in_array($channel, self::CHANNELS, true)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return $channel === ContentMessage::CHANNEL_AUTHOR || ($item instanceof Book && $item->assignee_id !== null);
        }

        if ($channel === ContentMessage::CHANNEL_AUTHOR && $item->author_id === $user->id) {
            // Yazar kendi eserinin geçmişini her zaman okur (yazacak kimse olmasa da).
            return true;
        }

        return self::isParticipant($user, $item, $channel);
    }

    public static function canWrite(User $user, Book|Article $item, string $channel = ContentMessage::CHANNEL_AUTHOR): bool
    {
        if ($item->trashed()) {
            return false;
        }

        return self::isParticipant($user, $item, $channel);
    }

    /** @return list<string> Kullanıcının bu eserde görebildiği kanallar. */
    public static function channelsFor(User $user, Book|Article $item): array
    {
        return array_values(array_filter(self::CHANNELS, fn ($channel) => self::canView($user, $item, $channel)));
    }

    public static function channelLabel(string $channel): string
    {
        return $channel === ContentMessage::CHANNEL_INTERNAL ? 'Süper Admin ile' : 'Yazarla';
    }

    // --- Gelen kutusu ----------------------------------------------------------------------

    /**
     * Kullanıcının yazışma listesi: her satır bir eser + kanal. Sorumlu: atanmış her eserin yazar
     * ve iç kanalı. Süper Admin: mesajı olan bütün yazar kanalları (salt-okur) + sorumlusu olan
     * kitapların iç kanalları (mesajı olan ya da kendi atadığı). Yazar / dergi editörü: kendi
     * eserleri ve dergisine gelen makaleler.
     *
     * @return Collection<int, array{item: Book|Article, channel: string, last: ?ContentMessage, unread: int, writable: bool, key: string}>
     */
    public static function threadsFor(User $user): Collection
    {
        $threads = collect();
        $add = function (Book|Article $item, string $channel) use (&$threads, $user) {
            $key = self::key($item, $channel);
            if (! $threads->has($key) && self::canView($user, $item, $channel)) {
                $threads->put($key, ['item' => $item, 'channel' => $channel]);
            }
        };

        $isSuper = $user->hasRole('super_admin');

        if ($isSuper || $user->isEditorialManager()) {
            Book::query()->where('assignee_id', $user->id)->with(['author', 'assignee'])->get()
                ->each(function (Book $book) use ($add) {
                    $add($book, ContentMessage::CHANNEL_AUTHOR);
                    $add($book, ContentMessage::CHANNEL_INTERNAL);
                });
        }

        if ($isSuper) {
            $withMessages = ContentMessage::query()->select('messageable_type', 'messageable_id', 'channel')->distinct()->get();
            $books = Book::withTrashed()->with(['author', 'assignee'])->findMany($withMessages->where('messageable_type', Book::class)->pluck('messageable_id'))->keyBy('id');
            $articles = Article::withTrashed()->with(['author', 'magazineIssue.editor', 'magazineIssue.magazine.editor'])->findMany($withMessages->where('messageable_type', Article::class)->pluck('messageable_id'))->keyBy('id');
            foreach ($withMessages as $row) {
                $item = $row->messageable_type === Book::class ? $books->get($row->messageable_id) : $articles->get($row->messageable_id);
                if ($item) {
                    $add($item, $row->channel);
                }
            }
        }

        if ($user->canAuthor()) {
            Book::query()->where('author_id', $user->id)->whereNotNull('assignee_id')->with(['author', 'assignee'])->get()
                ->each(fn (Book $book) => $add($book, ContentMessage::CHANNEL_AUTHOR));
            Book::query()->where('author_id', $user->id)->whereHas('messages')->with(['author', 'assignee'])->get()
                ->each(fn (Book $book) => $add($book, ContentMessage::CHANNEL_AUTHOR));
            Article::query()->where('author_id', $user->id)->whereNotNull('magazine_issue_id')
                ->where('status', '!=', \App\Enums\ContentStatus::Taslak)
                ->with(['author', 'magazineIssue.editor', 'magazineIssue.magazine.editor'])->get()
                ->each(fn (Article $article) => $add($article, ContentMessage::CHANNEL_AUTHOR));
        }

        if ($user->hasRole('dergi_editoru')) {
            Article::query()
                ->where('status', '!=', \App\Enums\ContentStatus::Taslak)
                ->whereHas('magazineIssue', fn ($q) => $q->where('editor_id', $user->id)->orWhereHas('magazine', fn ($m) => $m->where('editor_id', $user->id)))
                ->with(['author', 'magazineIssue.editor', 'magazineIssue.magazine.editor'])->get()
                ->each(fn (Article $article) => $add($article, ContentMessage::CHANNEL_AUTHOR));
        }

        return $threads->map(function (array $thread) use ($user) {
            $last = self::messages($thread['item'], $thread['channel'])->last();
            $writable = self::canWrite($user, $thread['item'], $thread['channel']);

            return $thread + [
                'key' => self::key($thread['item'], $thread['channel']),
                'last' => $last,
                'unread' => $writable ? self::unreadCount($user, $thread['item'], $thread['channel']) : 0,
                'writable' => $writable,
            ];
        })
            ->sortByDesc(fn (array $thread) => $thread['last']?->created_at?->timestamp ?? 0)
            ->values();
    }

    /**
     * "Yeni Yazışma" seçenekleri: kullanıcının yazabildiği bütün eser kanalları (henüz mesajı
     * olmayanlar dahil). Süper Admin için sorumlusu olan her kitabın iç kanalı (adminlerle yazışma).
     *
     * @return Collection<int, array{item: Book|Article, channel: string, key: string, label: string}>
     */
    public static function startable(User $user): Collection
    {
        $options = self::threadsFor($user)->where('writable', true)->map(fn ($t) => ['item' => $t['item'], 'channel' => $t['channel'], 'key' => $t['key']]);

        if ($user->hasRole('super_admin')) {
            Book::query()->whereNotNull('assignee_id')->where('assignee_id', '!=', $user->id)
                ->with(['author', 'assignee'])->orderBy('title')->get()
                ->each(function (Book $book) use (&$options) {
                    $key = self::key($book, ContentMessage::CHANNEL_INTERNAL);
                    if (! $options->contains('key', $key)) {
                        $options->push(['item' => $book, 'channel' => ContentMessage::CHANNEL_INTERNAL, 'key' => $key]);
                    }
                });
        }

        return $options->map(fn ($o) => $o + [
            'label' => $o['item']->title.' — '.self::counterpartName($user, $o['item'], $o['channel'])
                .($o['channel'] === ContentMessage::CHANNEL_INTERNAL && ! $user->hasRole('super_admin') ? ' (iç yazışma)' : ''),
        ])->sortBy('label')->values();
    }

    /** Anahtardan eser + kanal ("kitap-12-yazar"); bulunamazsa null. */
    public static function resolve(?string $key): ?array
    {
        if (! $key || ! preg_match('/^(kitap|makale)-(\d+)-(yazar|ic)$/', $key, $m)) {
            return null;
        }

        $item = $m[1] === 'kitap' ? Book::withTrashed()->find($m[2]) : Article::withTrashed()->find($m[2]);

        return $item ? ['item' => $item, 'channel' => $m[3]] : null;
    }

    /** "kitap-12-yazar" — liste / adres anahtarı. */
    public static function key(Book|Article $item, string $channel): string
    {
        return ($item instanceof Book ? 'kitap' : 'makale').'-'.$item->id.'-'.$channel;
    }

    /** @return Collection<int, ContentMessage> */
    public static function messages(Book|Article $item, string $channel): Collection
    {
        if ($item->relationLoaded('messages')) {
            return $item->messages->where('channel', $channel)->values();
        }

        return $item->messages()->where('channel', $channel)->with('user')->get();
    }

    // --- Okundu bilgisi ----------------------------------------------------------------------

    public static function lastRead(User $user, Book|Article $item, string $channel): ?\Illuminate\Support\Carbon
    {
        return ConversationRead::query()
            ->where('user_id', $user->id)
            ->where('readable_type', $item->getMorphClass())
            ->where('readable_id', $item->id)
            ->where('channel', $channel)
            ->value('last_read_at');
    }

    public static function markRead(User $user, Book|Article $item, string $channel): void
    {
        ConversationRead::query()->updateOrCreate(
            ['user_id' => $user->id, 'readable_type' => $item->getMorphClass(), 'readable_id' => $item->id, 'channel' => $channel],
            ['last_read_at' => now()],
        );
    }

    public static function unreadCount(User $user, Book|Article $item, string $channel): int
    {
        $since = self::lastRead($user, $item, $channel);

        return $item->messages()
            ->where('channel', $channel)
            ->where('user_id', '!=', $user->id)
            ->when($since, fn ($q) => $q->where('created_at', '>', $since))
            ->count();
    }

    /** Sidebar / zarf rozeti: yazabildiği yazışmalardaki okunmamış mesaj sayısı. */
    public static function totalUnread(User $user): int
    {
        return (int) self::threadsFor($user)->sum('unread');
    }

    /**
     * Mesajı okuyan diğer taraflar (✓✓): yazan dışındaki katılımcıların en son okuma anı mesajdan
     * sonraysa okunmuş sayılır.
     */
    public static function readersOf(ContentMessage $message, Book|Article $item, Collection $reads): bool
    {
        return $reads
            ->reject(fn ($read) => $read->user_id === $message->user_id)
            ->contains(fn ($read) => $read->last_read_at && $read->last_read_at->gte($message->created_at));
    }

    /** @return Collection<int, ConversationRead> Kanal katılımcılarının okuma kayıtları. */
    public static function participantReads(Book|Article $item, string $channel): Collection
    {
        $ids = self::participants($item, $channel)->pluck('id');

        return ConversationRead::query()
            ->where('readable_type', $item->getMorphClass())
            ->where('readable_id', $item->id)
            ->where('channel', $channel)
            ->whereIn('user_id', $ids)
            ->get();
    }

    /** Thread başlığındaki karşı taraf adı (liste satırı). */
    public static function counterpartName(User $user, Book|Article $item, string $channel): string
    {
        if ($channel === ContentMessage::CHANNEL_INTERNAL) {
            return $user->hasRole('super_admin') ? ($item->assignee?->name ?? 'Sorumlu') : 'Süper Admin';
        }

        if ($user->id === $item->author_id) {
            return self::handlers($item)->pluck('name')->implode(', ') ?: 'Henüz sorumlu yok';
        }

        if ($user->hasRole('super_admin') && ! self::isParticipant($user, $item, $channel)) {
            return $item->author?->name.' ↔ '.(self::handlers($item)->pluck('name')->implode(', ') ?: 'Yayınevi');
        }

        return (string) $item->author?->name;
    }
}
