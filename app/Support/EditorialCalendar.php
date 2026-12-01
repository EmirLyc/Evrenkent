<?php

namespace App\Support;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Book;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Takvim (admin, mockup 5.0) ve Yayın Takvimi (Süper Admin, mockup 6.0) — Faz I4. Süper Admin'in
 * yayın planındaki 3 tarihten otomatik oluşur (İlk Editoryal İncelemenin Bitişi → Yayına Hazır →
 * Yayın Tarihi; Faz I2'de books.editorial_review_due_at / ready_due_at / scheduled_publish_at).
 *
 * Emniyet payı (Admine Dair: "kitaplar en az 2 ay önceden yayına hazır olmalı") = Yayın Tarihi −
 * Yayına Hazır. Varsayılan eşikler: ≥ 61 gün Sağlıklı (yeşil), 15–60 Dikkat (sarı), ≤ 14 Riskli
 * (kırmızı). Bir hedef tarih geçtiği hâlde o adım tamamlanmadıysa eser her durumda Riskli olur
 * (günlük `editorial:check-deadlines` Süper Admin'e bildirir). Tarih girilmemişse "Plansız".
 * Dergi (10 iş günü) Faz I5'te; şimdilik kitap ve sözlük.
 */
class EditorialCalendar
{
    public const HEALTHY_MIN = 61;

    public const RISKY_MAX = 14;

    public const HEALTH = [
        'saglikli' => ['Zamanında', 'Emniyet payı 61 gün ve üzeri', 'bg-emerald-500', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'dikkat' => ['Dikkat', 'Emniyet payı 15–60 gün', 'bg-amber-400', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'riskli' => ['Riskli', 'Emniyet payı 14 gün ve altı ya da hedef tarih aşıldı', 'bg-red-500', 'bg-red-50 text-red-700 ring-red-200'],
        'plansiz' => ['Plansız', 'Yayın planı (tarih) girilmemiş', 'bg-slate-300', 'bg-slate-100 text-slate-600 ring-slate-300'],
    ];

    public const MILESTONES = [
        'inceleme' => 'İlk Editoryal İncelemenin Bitişi',
        'hazir' => 'Yayına Hazır',
        'yayin' => 'Yayın Tarihi',
    ];

    /**
     * Takvimdeki eserler: sorumluda kendisine atanmış, Süper Admin'de bütün eserler — yayın
     * süreci sürenler (Gönderildi → Onaylandı). Yayımlanan eser takvimden düşer (süreci bitti).
     *
     * @return Collection<int, Book>
     */
    public static function books(?User $assignee = null): Collection
    {
        return Book::query()
            ->when($assignee, fn ($q) => $q->where('assignee_id', $assignee->id))
            ->whereIn('status', [ContentStatus::Gonderildi, ContentStatus::Incelemede, ContentStatus::RevizyonIstendi, ContentStatus::Onaylandi])
            ->with(['author', 'assignee', 'latestReview'])
            ->get();
    }

    /** Bir eserin takvim satırı: kilometre taşları, emniyet payı, sağlık. */
    public static function row(Book $book): array
    {
        $today = now()->startOfDay();
        $milestones = [];

        foreach (self::MILESTONES as $key => $label) {
            $date = match ($key) {
                'inceleme' => $book->editorial_review_due_at,
                'hazir' => $book->ready_due_at,
                'yayin' => $book->scheduled_publish_at,
            };
            $date = $date?->copy()->startOfDay();
            $done = self::isDone($book, $key);
            $days = $date ? (int) $today->diffInDays($date, false) : null;

            $milestones[$key] = [
                'key' => $key,
                'label' => $label,
                'date' => $date,
                'done' => $done,
                'days' => $days,
                'overdue' => $date !== null && ! $done && $days < 0,
            ];
        }

        $buffer = $milestones['hazir']['date'] && $milestones['yayin']['date']
            ? (int) $milestones['hazir']['date']->diffInDays($milestones['yayin']['date'], false)
            : null;

        $overdue = collect($milestones)->firstWhere('overdue', true);
        $health = match (true) {
            $book->status === ContentStatus::Yayinda => 'saglikli',
            $overdue !== null => 'riskli',
            $buffer === null => 'plansiz',
            $buffer >= self::HEALTHY_MIN => 'saglikli',
            $buffer > self::RISKY_MAX => 'dikkat',
            default => 'riskli',
        };

        return [
            'book' => $book,
            'milestones' => $milestones,
            'buffer' => $buffer,
            'health' => $health,
            'overdue' => $overdue,
            'delay' => $overdue ? abs($overdue['days']) : null,
            'stage' => self::stageLabel($book),
            'kind' => $book->isDictionary() ? 'Sözlük' : 'Kitap',
        ];
    }

    /** Hedefe ulaşıldı mı: inceleme bitişi = sorumlu ilk kararını verdi; hazır = yayın onayı; yayın = yayımlandı. */
    public static function isDone(Book $book, string $milestone): bool
    {
        $status = $book->status;

        return match ($milestone) {
            'inceleme' => in_array($status, [ContentStatus::Onaylandi, ContentStatus::Yayinda, ContentStatus::RevizyonIstendi], true)
                || in_array($book->review_stage, [ReviewStage::YenidenInceleme, ReviewStage::Revizyonda, ReviewStage::NihaiOnayda, ReviewStage::YayinaHazir], true),
            'hazir' => in_array($status, [ContentStatus::Onaylandi, ContentStatus::Yayinda], true),
            'yayin' => $status === ContentStatus::Yayinda,
            default => false,
        };
    }

    public static function stageLabel(Book $book): string
    {
        if ($book->status === ContentStatus::Yayinda) {
            return 'Yayınlandı';
        }

        return $book->editorialLabel();
    }

    /**
     * Görünüm aralığı: "ay" bir ay, "3ay" üç ay, "liste" üç ay. Başlangıç ?baslangic=2026-10 ya da bu ay.
     *
     * @return array{0: Carbon, 1: Carbon, 2: int}
     */
    public static function range(string $view, ?string $start): array
    {
        try {
            $from = $start && preg_match('/^\d{4}-\d{2}$/', $start) ? Carbon::createFromFormat('Y-m-d', $start.'-01')->startOfDay() : now()->startOfMonth();
        } catch (\Throwable) {
            $from = now()->startOfMonth();
        }
        $months = $view === 'ay' ? 1 : 3;

        return [$from->copy()->startOfMonth(), $from->copy()->startOfMonth()->addMonths($months)->subDay()->endOfDay(), $months];
    }

    /** Aralıktaki konum (yüzde, 0–100 arasına kırpılmış; aralık dışıysa null). */
    public static function position(?Carbon $date, Carbon $from, Carbon $to): ?float
    {
        if (! $date || $date->lt($from->copy()->startOfDay()) || $date->gt($to)) {
            return null;
        }

        $span = $from->diffInSeconds($to);

        return round($from->diffInSeconds($date->copy()->setTime(12, 0)) / $span * 100, 3);
    }

    public static function clamp(?Carbon $date, Carbon $from, Carbon $to): ?float
    {
        if (! $date) {
            return null;
        }

        $span = $from->diffInSeconds($to);
        $pos = $from->diffInSeconds($date->copy()->setTime(12, 0), false) / $span * 100;

        return round(max(0, min(100, $pos)), 3);
    }

    /**
     * Gantt başlığı: aylar ve hafta işaretleri (her ayın 1, 7, 14, 21, 28'i — mockup).
     *
     * @return array{months: list<array{label: string, left: float, width: float}>, ticks: list<array{label: string, left: float}>}
     */
    public static function header(Carbon $from, Carbon $to): array
    {
        $months = [];
        $ticks = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $start = self::clamp($m->copy()->startOfMonth(), $from, $to);
            $end = self::clamp($m->copy()->endOfMonth(), $from, $to);
            $months[] = ['label' => $m->translatedFormat('F Y'), 'left' => $start, 'width' => max(0, $end - $start)];
            foreach ([1, 7, 14, 21, 28] as $day) {
                $ticks[] = ['label' => (string) $day, 'left' => self::position($m->copy()->day($day), $from, $to) ?? 0];
            }
        }

        return ['months' => $months, 'ticks' => $ticks];
    }

    /**
     * KPI'lar: aktif eser + sağlık dağılımı.
     *
     * @param  Collection<int, array>  $rows
     */
    public static function kpis(Collection $rows): array
    {
        return [
            'aktif' => $rows->count(),
            'saglikli' => $rows->where('health', 'saglikli')->count(),
            'dikkat' => $rows->where('health', 'dikkat')->count(),
            'riskli' => $rows->where('health', 'riskli')->count(),
            'plansiz' => $rows->where('health', 'plansiz')->count(),
        ];
    }

    /**
     * Yaklaşan Tarihler: önümüzdeki 30 günde tamamlanmamış kilometre taşları.
     *
     * @param  Collection<int, array>  $rows
     */
    public static function upcoming(Collection $rows, int $limit = 5): Collection
    {
        return $rows->flatMap(fn (array $row) => collect($row['milestones'])
            ->filter(fn ($m) => $m['date'] && ! $m['done'] && $m['days'] >= 0 && $m['days'] <= 30)
            ->map(fn ($m) => $m + ['row' => $row]))
            ->sortBy(fn ($m) => $m['date']->timestamp)
            ->take($limit)
            ->values();
    }

    /**
     * Dikkat Gerektirenler: gecikmiş kilometre taşları ve Dikkat / Riskli eserlerin sıradaki hedefi.
     *
     * @param  Collection<int, array>  $rows
     */
    public static function attention(Collection $rows, int $limit = 5): Collection
    {
        return $rows->filter(fn (array $row) => in_array($row['health'], ['dikkat', 'riskli'], true))
            ->map(function (array $row) {
                $next = $row['overdue'] ?? collect($row['milestones'])->first(fn ($m) => $m['date'] && ! $m['done']);

                return $next ? $next + ['row' => $row] : null;
            })
            ->filter()
            ->sortBy(fn ($m) => [$m['row']['health'] === 'riskli' ? 0 : 1, $m['date']->timestamp])
            ->take($limit)
            ->values();
    }

    /** "12 gün kaldı" / "Bugün" / "3 gün geçti" / "Tamamlandı". */
    public static function daysLabel(array $milestone): string
    {
        if ($milestone['done']) {
            return 'Tamamlandı';
        }
        if ($milestone['days'] === null) {
            return '—';
        }

        return match (true) {
            $milestone['days'] === 0 => 'Bugün',
            $milestone['days'] > 0 => $milestone['days'].' gün kaldı',
            default => abs($milestone['days']).' gün geçti',
        };
    }

    /**
     * Aralıktaki görüşmeler (takvim satırında mor nokta + liste kartı).
     *
     * @param  Collection<int, Book>  $books
     * @return Collection<int, Meeting>
     */
    public static function meetings(Collection $books, Carbon $from, Carbon $to): Collection
    {
        if ($books->isEmpty()) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return Meeting::query()
            ->where('meetable_type', (new Book)->getMorphClass())
            ->whereIn('meetable_id', $books->pluck('id'))
            ->where('status', '!=', Meeting::STATUS_CANCELLED)
            ->whereBetween('starts_at', [$from, $to])
            ->orderBy('starts_at')
            ->get();
    }
}
