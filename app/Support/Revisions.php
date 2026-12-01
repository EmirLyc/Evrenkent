<?php

namespace App\Support;

use App\Models\Book;
use App\Models\ContentRevision;
use App\Models\User;

/**
 * Sürümler (Faz I4; varsayılan karar: yazar revizyonu platform editöründe yapar, "yeni sürüm" =
 * gönderim anının anlık görüntüsü). Her "Yayınevine Gönder"de bölümlerin içeriği saklanır;
 * admin iki sürüm arasındaki farkı bölüm bazında satır satır görür (eklenen / silinen).
 */
class Revisions
{
    /** Gönderim anının anlık görüntüsü — içerik bir öncekiyle aynıysa yeni sürüm açılmaz. */
    public static function snapshot(Book $book, ?User $by): ContentRevision
    {
        $chapters = $book->chapters()->orderBy('order')->get()
            ->map(fn ($chapter) => [
                'order' => (int) $chapter->order,
                'title' => (string) $chapter->title,
                'content' => (string) $chapter->content,
            ])->values()->all();

        $latest = $book->revisions()->first();
        if ($latest && $latest->chapters() === $chapters) {
            return $latest;
        }

        return $book->revisions()->create([
            'number' => ($latest?->number ?? 0) + 1,
            'submitted_by' => $by?->id,
            'snapshot' => $chapters,
        ]);
    }

    /**
     * İki sürüm arasındaki fark, bölüm bazında. Bölümler başlıktan eşlenir (yoksa sıradan); her
     * bölüm için satır listesi: ['type' => same|add|del, 'text' => …]. Değişmeyen bölümler
     * changed=false ile döner (ekranda katlanır).
     *
     * @return list<array{title: string, status: string, changed: bool, added: int, removed: int, lines: list<array{type: string, text: string}>}>
     */
    public static function compare(ContentRevision $old, ContentRevision $new): array
    {
        $oldChapters = collect($old->chapters());
        $result = [];
        $used = [];

        foreach ($new->chapters() as $chapter) {
            $match = $oldChapters->first(fn ($c, $i) => ! in_array($i, $used, true) && $c['title'] === $chapter['title'])
                ?? $oldChapters->first(fn ($c, $i) => ! in_array($i, $used, true) && $c['order'] === $chapter['order']);
            if ($match) {
                $used[] = $oldChapters->search($match, true);
            }

            $lines = self::diffLines(self::lines($match['content'] ?? ''), self::lines($chapter['content']));
            $added = count(array_filter($lines, fn ($l) => $l['type'] === 'add'));
            $removed = count(array_filter($lines, fn ($l) => $l['type'] === 'del'));

            $result[] = [
                'title' => $chapter['title'] !== '' ? $chapter['title'] : 'Giriş',
                'status' => $match ? (($added || $removed) ? 'degisti' : 'ayni') : 'yeni',
                'changed' => ! $match || $added || $removed,
                'added' => $added,
                'removed' => $removed,
                'lines' => self::withContext($lines),
            ];
        }

        foreach ($oldChapters as $i => $chapter) {
            if (in_array($i, $used, true)) {
                continue;
            }
            $lines = array_map(fn ($text) => ['type' => 'del', 'text' => $text], self::lines($chapter['content']));
            $result[] = [
                'title' => $chapter['title'] !== '' ? $chapter['title'] : 'Giriş',
                'status' => 'silindi',
                'changed' => true,
                'added' => 0,
                'removed' => count($lines),
                'lines' => $lines,
            ];
        }

        return $result;
    }

    /**
     * Değişmeyen uzun kısımlar katlanır: yalnız değişikliğin önündeki/arkasındaki $around satır
     * kalır, arası tek bir "gap" satırı ("… N satır aynı").
     *
     * @param  list<array{type: string, text: string}>  $lines
     * @return list<array{type: string, text: string}>
     */
    public static function withContext(array $lines, int $around = 1): array
    {
        $keep = [];
        foreach ($lines as $i => $line) {
            if ($line['type'] !== 'same') {
                for ($j = max(0, $i - $around); $j <= min(count($lines) - 1, $i + $around); $j++) {
                    $keep[$j] = true;
                }
            }
        }

        $out = [];
        $skipped = 0;
        foreach ($lines as $i => $line) {
            if (isset($keep[$i])) {
                if ($skipped) {
                    $out[] = ['type' => 'gap', 'text' => "… {$skipped} satır aynı"];
                    $skipped = 0;
                }
                $out[] = $line;
            } else {
                $skipped++;
            }
        }
        if ($skipped && $out) {
            $out[] = ['type' => 'gap', 'text' => "… {$skipped} satır aynı"];
        }

        return $out;
    }

    /** HTML'yi okunur satırlara çevirir: her blok (paragraf, başlık, liste maddesi…) bir satır. */
    public static function lines(string $html): array
    {
        $text = preg_replace('/<(br)\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\/(p|h[1-6]|li|blockquote|div|tr|figcaption|pre)>/i', "\n", (string) $text);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return array_values(array_filter(
            array_map(fn ($line) => trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $line)), explode("\n", $text)),
            fn ($line) => $line !== '',
        ));
    }

    /**
     * Satır farkı (en uzun ortak alt dizi). Bölümler birkaç yüz satırı geçmez; çok büyükse
     * ortak baş/son kırpılıp kalan kısım karşılaştırılır.
     *
     * @return list<array{type: string, text: string}>
     */
    public static function diffLines(array $a, array $b): array
    {
        $head = [];
        while ($a && $b && $a[0] === $b[0]) {
            $head[] = ['type' => 'same', 'text' => array_shift($a)];
            array_shift($b);
        }
        $tail = [];
        while ($a && $b && end($a) === end($b)) {
            array_unshift($tail, ['type' => 'same', 'text' => array_pop($a)]);
            array_pop($b);
        }

        $n = count($a);
        $m = count($b);
        if ($n * $m > 4_000_000) {
            $middle = array_merge(
                array_map(fn ($t) => ['type' => 'del', 'text' => $t], $a),
                array_map(fn ($t) => ['type' => 'add', 'text' => $t], $b),
            );

            return array_merge($head, $middle, $tail);
        }

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $middle = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $middle[] = ['type' => 'same', 'text' => $a[$i]];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $middle[] = ['type' => 'del', 'text' => $a[$i++]];
            } else {
                $middle[] = ['type' => 'add', 'text' => $b[$j++]];
            }
        }
        while ($i < $n) {
            $middle[] = ['type' => 'del', 'text' => $a[$i++]];
        }
        while ($j < $m) {
            $middle[] = ['type' => 'add', 'text' => $b[$j++]];
        }

        return array_merge($head, $middle, $tail);
    }
}
