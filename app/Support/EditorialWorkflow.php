<?php

namespace App\Support;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Book;
use App\Models\ReviewSuggestion;
use App\Models\User;
use App\Notifications\EditorialStepNotification;
use App\Notifications\EditorialWorkAssigned;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Yeni yayın akışının (12.10.2026 revizesi, Faz I2 — kitaplar) tek adresi:
 *
 *   Yazar "Yayınevine Gönder" → Süper Admin: Hazırlık Aşamasındaki Kitaplar (İlk Değerlendirme Bekliyor)
 *   → Süper Admin yayın planı (3 tarih) + Sorumlu Ata → sorumlunun İnceleme Kuyruğu
 *   → sorumlu okuma modunda inceler; yazardan revizyon isteyebilir (yazar düzeltip gönderince aynı
 *     sorumluya döner) → "Nihai Onaya Gönder" → Süper Admin: yayın onayı (yayın tarihine göre hemen
 *     ya da zamanlı — ContentReviewer/ContentPublisher) ya da "Geri gönder" (not ile sorumluya döner).
 *
 * Eski doğrudan onay yolu (Onay Bekleyenler → Onayla / Revizyon / Kalıcı ret) bozulmadı: Süper Admin
 * ilk değerlendirmede atama yapmadan da karar verebilir. Her adım content_reviews'a (eserin geçmişi,
 * "Son İşlem") ve işlem kaydına (AuditLog, log "yayin") yazılır.
 */
class EditorialWorkflow
{
    /** Yalnız Süper Admin'in iç notu — yazarın zaman çizelgesinde gösterilmez. */
    public const INTERNAL_ACTIONS = ['atandi', 'plan_guncellendi', 'geri_gonderildi'];

    /**
     * Sorumlu adayları: Yayın İşleri Sorumluları ve Süper Admin'ler (görsel 3.2), kitabın kendi
     * yazarı hariç. Her birinin aktif eser sayısıyla (yayımlanmamış, atanmış).
     *
     * @return Collection<int, User>
     */
    public static function candidates(?Book $book = null): Collection
    {
        return User::role([User::ROLE_EDITORIAL, 'super_admin'])
            ->when($book, fn ($q) => $q->whereKeyNot($book->author_id))
            ->withCount(['assignedBooks as active_works_count' => fn ($q) => $q->editoriallyActive()])
            ->orderBy('name')
            ->get();
    }

    public static function isCandidate(User $user, Book $book): bool
    {
        return $user->id !== $book->author_id
            && ($user->isEditorialManager() || $user->hasRole('super_admin'));
    }

    /** Atanabilir durumlar: gönderilmiş ve henüz yayımlanmamış / kapanmamış. */
    public static function canAssign(Book $book): bool
    {
        return in_array($book->status, [ContentStatus::Gonderildi, ContentStatus::Incelemede, ContentStatus::RevizyonIstendi, ContentStatus::Onaylandi], true);
    }

    /**
     * Sorumlu ata / değiştir. Önceki atama kapanır (geçmiş korunur). İlk değerlendirmedeki kitap
     * editoryal sürece girer (İncelemede); revizyondaki kitap yazarda kalır, yazar gönderince yeni
     * sorumluya gelir.
     */
    public static function assign(Book $book, User $assignee, User $by): void
    {
        if ($book->assignee_id === $assignee->id) {
            return;
        }

        $previous = $book->assignee;

        DB::transaction(function () use ($book, $assignee, $by) {
            $book->editorialAssignments()->whereNull('ended_at')->update(['ended_at' => now()]);
            $book->editorialAssignments()->create([
                'user_id' => $assignee->id,
                'assigned_by' => $by->id,
                'assigned_at' => now(),
            ]);

            $attributes = ['assignee_id' => $assignee->id, 'assigned_at' => now()];
            if ($book->status === ContentStatus::Gonderildi) {
                $attributes['status'] = ContentStatus::Incelemede;
                $attributes['review_stage'] = ReviewStage::EditoryalSurec;
            }
            $book->update($attributes);

            $book->reviews()->create([
                'reviewer_id' => $by->id,
                'action' => 'atandi',
                'note' => 'Sorumlu: '.$assignee->name,
            ]);
        });

        $book->setRelation('assignee', $assignee);

        AuditLog::editorial($book, 'sorumlu_atandi', $previous ? 'Sorumlu değiştirildi' : 'Sorumlu atandı', $by, [
            'eski' => $previous?->name,
            'yeni' => $assignee->name,
        ]);

        // Süper Admin kendini atarsa kendine bildirim gerekmez.
        if ($assignee->id !== $by->id) {
            $assignee->notify(new EditorialWorkAssigned($book));
        }
    }

    /**
     * Yayın planı: İlk Editoryal İnceleme Bitişi → Yayına Hazır → Yayın Tarihi (yalnız Süper Admin).
     * Yayın tarihi mevcut scheduled_publish_at'e yazılır (zamanlayıcı yalnız Onaylandı'da yayınladığı
     * için hazırlık aşamasında güvenli); plan girildikten sonra yazarın "önerilen yayın tarihi" onu ezmez.
     */
    public static function updatePlan(Book $book, ?Carbon $reviewDue, ?Carbon $readyDue, ?Carbon $publishAt, User $by): void
    {
        $book->update([
            'editorial_review_due_at' => $reviewDue,
            'ready_due_at' => $readyDue,
            'scheduled_publish_at' => $publishAt,
            'publication_planned_at' => $book->publication_planned_at ?? now(),
        ]);

        $fmt = fn (?Carbon $d) => $d?->translatedFormat('j F Y') ?? '—';
        $book->reviews()->create([
            'reviewer_id' => $by->id,
            'action' => 'plan_guncellendi',
            'note' => "İnceleme bitişi: {$fmt($reviewDue)} · Yayına hazır: {$fmt($readyDue)} · Yayın: {$fmt($publishAt)}",
        ]);

        AuditLog::editorial($book, 'yayin_plani', 'Yayın planı güncellendi', $by, [
            'inceleme_bitisi' => $reviewDue?->toDateString(),
            'yayina_hazir' => $readyDue?->toDateString(),
            'yayin_tarihi' => $publishAt?->toDateTimeString(),
        ]);
    }

    /**
     * Yazar "Yayınevine Gönder": sorumlusu olan kitap (revizyondan dönüş) doğrudan o sorumluya
     * "Yeniden inceleme" olarak döner; olmayan Süper Admin'in ilk değerlendirmesine düşer.
     */
    public static function submitByAuthor(Book $book, User $author): void
    {
        $resubmission = $book->assignee_id !== null && $book->status === ContentStatus::RevizyonIstendi;

        if ($resubmission) {
            $book->update(['status' => ContentStatus::Incelemede, 'review_stage' => ReviewStage::YenidenInceleme]);
            $note = 'Yazar düzeltip yeniden gönderdi; sorumluya döndü.';
        } else {
            $book->update(['status' => ContentStatus::Gonderildi]);
            $note = 'Yazar tarafından yayınevine gönderildi.';
        }

        $book->reviews()->create(['reviewer_id' => $author->id, 'action' => 'gonderildi', 'note' => $note]);
        AuditLog::editorial($book, 'yayinevine_gonderildi', $resubmission ? 'Yazar yeniden gönderdi' : 'Yazar yayınevine gönderdi', $author);

        // Faz I4: her gönderim bir sürüm — admin "Önceki sürümle karşılaştır" ile farkı görür.
        Revisions::snapshot($book, $author);

        if ($resubmission && $book->assignee && $book->assignee->id !== $author->id) {
            $book->assignee->notify(new EditorialStepNotification($book, 'yeniden'));
        }
    }

    /**
     * Sorumlu yazardan revizyon ister ("Revizyon Talebini Gönder"; not yazara gider, yazar
     * gönderince aynı sorumluya döner). Faz I4: taslak düzeltme önerileri / yorumlar aynı anda
     * toplu olarak yazara iletilir (açık olur); not boşsa öneri sayısından üretilir.
     */
    public static function requestRevision(Book $book, User $by, ?string $note = null): void
    {
        $sent = $book->suggestions()->where('status', ReviewSuggestion::STATUS_TASLAK)
            ->update(['status' => ReviewSuggestion::STATUS_ACIK, 'sent_at' => now()]);

        $summary = $sent > 0 ? "{$sent} düzeltme önerisi / yorum iletildi — eserin detay sayfasında görebilirsiniz." : null;
        $note = trim(implode("\n\n", array_filter([trim((string) $note), $summary])));

        ContentReviewer::requestRevision($book, $by, $note !== '' ? $note : 'Revizyon istendi.');
        AuditLog::editorial($book, 'revizyon_istendi', 'Sorumlu yazardan revizyon istedi', $by, ['oneri' => $sent]);
    }

    /** Taslak (henüz iletilmemiş) öneri sayısı — revizyon talebinde not zorunluluğunu belirler. */
    public static function draftSuggestionCount(Book $book): int
    {
        return $book->suggestions()->where('status', ReviewSuggestion::STATUS_TASLAK)->count();
    }

    public static function sendToFinalApproval(Book $book, User $by, ?string $note = null): void
    {
        $book->update(['review_stage' => ReviewStage::NihaiOnayda]);
        $book->reviews()->create(['reviewer_id' => $by->id, 'action' => 'nihai_onaya_gonderildi', 'note' => $note]);
        AuditLog::editorial($book, 'nihai_onaya_gonderildi', 'Nihai onaya gönderildi', $by);

        User::role('super_admin')->get()
            ->reject(fn (User $admin) => $admin->id === $by->id)
            ->each(fn (User $admin) => $admin->notify(new EditorialStepNotification($book, 'nihai_onay', $note)));
    }

    /** Süper Admin nihai onaydan geri gönderir — kitap sorumluya (editoryal sürece) döner. */
    public static function returnToAssignee(Book $book, User $by, string $note): void
    {
        $book->update(['review_stage' => ReviewStage::EditoryalSurec]);
        $book->reviews()->create(['reviewer_id' => $by->id, 'action' => 'geri_gonderildi', 'note' => $note]);
        AuditLog::editorial($book, 'geri_gonderildi', 'Nihai onaydan sorumluya geri gönderildi', $by, ['not' => $note]);

        if ($book->assignee && $book->assignee->id !== $by->id) {
            $book->assignee->notify(new EditorialStepNotification($book, 'geri_gonder', $note));
        }
    }
}
