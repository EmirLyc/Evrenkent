<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Metne bağlı inceleme notu (Faz I4, mockup 2.1 / 2.2): sorumlu okuma modunda metin seçip
 * "Düzeltme Öner" (seçilen → önerilen metin + açıklama) ya da "Yorum Ekle" der. Metindeki yer
 * okurun işaretleriyle (madde 60, reading-marks.js) aynı kalıpta: bölüm sırası + başlangıç/bitiş
 * + seçilen metin + çevresi; yazar metni düzeltse de çevresiyle yeniden bulunur.
 *
 * Durum: taslak ("Öneriyi Kaydet" — yalnız inceleme tarafı görür) → acik ("Revizyon Talebini
 * Gönder" ile yazara toplu iletildi) → cozuldu (yazar elle düzeltip işaretledi). Admin metni
 * değiştiremez; metin yalnız yazarın elinden değişir.
 */
class ReviewSuggestion extends Model
{
    public const KIND_DUZELTME = 'duzeltme';

    public const KIND_YORUM = 'yorum';

    public const STATUS_TASLAK = 'taslak';

    public const STATUS_ACIK = 'acik';

    public const STATUS_COZULDU = 'cozuldu';

    public const MAX_TEXT = 500;

    protected $fillable = [
        'user_id', 'kind', 'status', 'quote', 'anchor', 'chapter_order', 'chapter_title', 'page',
        'suggested_text', 'explanation', 'sent_at', 'author_reply', 'replied_at', 'resolved_at', 'resolved_by',
    ];

    protected function casts(): array
    {
        return [
            'anchor' => 'array',
            'chapter_order' => 'integer',
            'sent_at' => 'datetime',
            'replied_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function suggestable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Yazarın gördükleri: iletilmiş (açık ya da çözülmüş) öneriler — taslaklar inceleme tarafında kalır. */
    public function scopeSent(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_ACIK, self::STATUS_COZULDU]);
    }

    public function isCorrection(): bool
    {
        return $this->kind === self::KIND_DUZELTME;
    }

    public function kindLabel(): string
    {
        return $this->isCorrection() ? 'Düzeltme' : 'Yorum';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_TASLAK => 'Taslak',
            self::STATUS_ACIK => 'Açık',
            self::STATUS_COZULDU => 'Çözüldü',
            default => (string) $this->status,
        };
    }

    public function statusClasses(): string
    {
        return match ($this->status) {
            self::STATUS_ACIK => 'bg-amber-50 text-amber-800 ring-amber-200',
            self::STATUS_COZULDU => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
            default => 'bg-slate-100 text-slate-600 ring-slate-300',
        };
    }

    /** Okuma sayfasındaki çapası (reading-marks.js işaret kimliği "o{id}"). */
    public function markId(): string
    {
        return 'o'.$this->id;
    }

    /** Metindeki yeri: /kitaplar/{kitap}/oku/{bölüm}#isaret-o{id}. */
    public function readUrl(): ?string
    {
        $item = $this->suggestable;

        if (! $item instanceof Book) {
            return null;
        }

        $params = $this->chapter_order !== null ? [$item, $this->chapter_order] : [$item];

        return route('kitaplar.oku', $params).'#isaret-'.$this->markId();
    }

    /** reading-marks.js'in beklediği biçim (okuma sayfasında metne işlenir). */
    public function toMark(): array
    {
        return [
            'id' => $this->markId(),
            'type' => $this->kind,
            'quote' => $this->quote,
            'anchor' => $this->anchor ?: ['chapter' => $this->chapter_order, 'start' => 0, 'end' => 0],
            'content' => $this->explanation,
            'suggestion' => [
                'id' => $this->id,
                'kind' => $this->kind,
                'kindLabel' => $this->kindLabel(),
                'status' => $this->status,
                'statusLabel' => $this->statusLabel(),
                'suggested' => $this->suggested_text,
                'explanation' => $this->explanation,
                'page' => $this->page,
                'chapterTitle' => $this->chapter_title,
                'by' => $this->user?->name,
                'at' => $this->created_at?->translatedFormat('j M Y, H:i'),
                'reply' => $this->author_reply,
            ],
        ];
    }
}
