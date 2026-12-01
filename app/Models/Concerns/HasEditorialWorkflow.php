<?php

namespace App\Models\Concerns;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\ContentReview;
use App\Models\ContentRevision;
use App\Models\EditorialAssignment;
use App\Models\Meeting;
use App\Models\ReviewSuggestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;

/**
 * Editoryal akış alanları (12.10.2026 revizesi, Faz I2): sorumlu (assignee), atama geçmişi,
 * editoryal aşama (ReviewStage) ve Süper Admin'in yayın planındaki tarihler. Bugün Book'ta
 * (kitap + sözlük); I5'te makale / dergi sayısına da aynı trait takılacak — tablo sütunları
 * aynı adlarla eklenmeli. Akışın kuralları App\Support\EditorialWorkflow'da.
 */
trait HasEditorialWorkflow
{
    /** "Son tarihi yaklaşan" eşiği (gün) — İnceleme Kuyruğu sekmesi ve rozeti. */
    public const DEADLINE_WARNING_DAYS = 7;

    public function initializeHasEditorialWorkflow(): void
    {
        $this->mergeFillable([
            'assignee_id', 'assigned_at', 'review_stage',
            'editorial_review_due_at', 'ready_due_at', 'publication_planned_at',
        ]);

        $this->mergeCasts([
            'assigned_at' => 'datetime',
            'review_stage' => ReviewStage::class,
            'editorial_review_due_at' => 'date',
            'ready_due_at' => 'date',
            'publication_planned_at' => 'datetime',
        ]);
    }

    public static function bootHasEditorialWorkflow(): void
    {
        // Aşama durumla tutarlı kalsın — durum hangi yoldan değişirse değişsin (eski onay ekranı,
        // zamanlayıcı, factory). İncelemede'yken açıkça verilen alt aşama (nihai_onayda…) korunur.
        static::saving(function ($model) {
            $status = $model->status instanceof ContentStatus ? $model->status : ContentStatus::tryFrom((string) $model->status);
            $model->review_stage = ReviewStage::forStatus($status, $model->review_stage);
        });
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function editorialAssignments(): MorphMany
    {
        return $this->morphMany(EditorialAssignment::class, 'assignable')->latest('assigned_at')->latest('id');
    }

    /** Faz I4: metne bağlı düzeltme önerileri / yorumlar. */
    public function suggestions(): MorphMany
    {
        return $this->morphMany(ReviewSuggestion::class, 'suggestable')->orderBy('chapter_order')->orderBy('id');
    }

    /** Faz I4: yazarın gönderimlerindeki anlık görüntüler (sürümler), en yenisi önce. */
    public function revisions(): MorphMany
    {
        return $this->morphMany(ContentRevision::class, 'revisable')->orderByDesc('number');
    }

    /** Faz I4: esere bağlı görüşmeler. */
    public function meetings(): MorphMany
    {
        return $this->morphMany(Meeting::class, 'meetable')->orderBy('starts_at');
    }

    /** "Son İşlem" sütunu: eserin en son geçmiş kaydı. */
    public function latestReview(): MorphOne
    {
        return $this->morphOne(ContentReview::class, 'reviewable')->latestOfMany();
    }

    /**
     * Yayımlanmamış eseri satın almadan inceleyebilir mi: Süper Admin her zaman; Yayın İşleri
     * Sorumlusu yalnız kendisine atanmışsa (başkasına atanmış esere erişemez).
     */
    public function isReviewableBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole('super_admin')
            || ($this->assignee_id === $user->id && $user->isEditorialManager());
    }

    public function scopeAssignedTo(Builder $query, User $user): Builder
    {
        return $query->where('assignee_id', $user->id);
    }

    /** Hazırlık aşaması: gönderilmiş, nihai yayın onayı henüz verilmemiş. */
    public function scopeInPreparation(Builder $query): Builder
    {
        return $query->whereIn('status', [ContentStatus::Gonderildi, ContentStatus::Incelemede, ContentStatus::RevizyonIstendi]);
    }

    /** Sorumlunun "aktif eser"i: atanmış ve henüz yayımlanmamış/kapanmamış. */
    public function scopeEditoriallyActive(Builder $query): Builder
    {
        return $query->whereIn('status', [ContentStatus::Gonderildi, ContentStatus::Incelemede, ContentStatus::RevizyonIstendi, ContentStatus::Onaylandi]);
    }

    /** Onaylanmış ve yayın tarihi ileride: "Planlandı" (yoksa "Yayına Hazır"). */
    public function isPlanned(): bool
    {
        return $this->status === ContentStatus::Onaylandi
            && $this->scheduled_publish_at !== null
            && $this->scheduled_publish_at->isFuture();
    }

    /** Süper Admin listesindeki durum adı ve rengi (aşama + Planlandı). */
    public function editorialLabel(): string
    {
        if ($this->isPlanned()) {
            return 'Planlandı';
        }

        return $this->review_stage?->label() ?? $this->status->label();
    }

    public function editorialBadgeClasses(): string
    {
        if ($this->isPlanned()) {
            return 'bg-blue-50 text-blue-700 ring-blue-200';
        }

        return $this->review_stage?->badgeClasses() ?? $this->status->badgeClasses();
    }

    /**
     * Sorumlunun önündeki son tarih: geçmemiş ilk hedef (İlk Editoryal İnceleme Bitişi, sonra
     * Yayına Hazır); ikisi de geçtiyse Yayına Hazır (gecikmiş). Tarih girilmediyse null.
     */
    public function editorialDeadline(): ?Carbon
    {
        $dates = array_values(array_filter([$this->editorial_review_due_at, $this->ready_due_at]));

        foreach ($dates as $date) {
            if (! $date->copy()->endOfDay()->isPast()) {
                return $date;
            }
        }

        return $dates ? end($dates) : null;
    }

    /** Son tarih yaklaştı ya da geçti (yalnız admin'in işlem yapacağı aşamalarda anlamlı). */
    public function isDeadlineNear(): bool
    {
        $deadline = $this->editorialDeadline();

        return $deadline !== null
            && $this->review_stage?->isActionableByReviewer()
            && $deadline->copy()->startOfDay()->lte(now()->startOfDay()->addDays(self::DEADLINE_WARNING_DAYS));
    }

    public function isDeadlineOverdue(): bool
    {
        $deadline = $this->editorialDeadline();

        return $deadline !== null && $deadline->copy()->endOfDay()->isPast();
    }
}
