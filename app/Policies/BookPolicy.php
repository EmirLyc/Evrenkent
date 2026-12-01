<?php

namespace App\Policies;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Book;
use App\Models\User;
use App\Support\Conversations;
use App\Support\EditorialWorkflow;

class BookPolicy
{
    /**
     * Kitap onay akışında Dergi Editörü adımı yoktur. Faz I2 (12.10.2026): Yazar → Süper Admin
     * (ilk değerlendirme, yayın planı, sorumlu ataması) → Yayın İşleri Sorumlusu (editoryal süreç,
     * nihai onaya gönderme) → Süper Admin (yayın onayı). Bkz. App\Support\EditorialWorkflow.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole('super_admin') || $user->canAuthor();
    }

    public function view(User $user, Book $book): bool
    {
        return $book->author_id === $user->id || $book->isReviewableBy($user);
    }

    /**
     * Sorumlunun inceleme sayfası (Yayın İşleri paneli): yalnız kitabın o anki sorumlusu —
     * başkasına atanmış kitabı açamaz.
     */
    public function review(User $user, Book $book): bool
    {
        return $user->isEditorialManager() && $book->assignee_id === $user->id;
    }

    /** Sorumlu: yazardan revizyon iste / Nihai Onaya Gönder — editoryal süreçteyken. */
    public function reviewerAct(User $user, Book $book): bool
    {
        return $this->review($user, $book)
            && $book->status === ContentStatus::Incelemede
            && (bool) $book->review_stage?->isActionableByReviewer();
    }

    /** Sorumlu Ata / Değiştir ve Yayın Planı — yalnız Süper Admin, yayımlanmamış kitapta. */
    public function assign(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin') && EditorialWorkflow::canAssign($book);
    }

    /** Nihai onaydaki kitabı sorumluya geri gönder. */
    public function returnToAssignee(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin')
            && $book->status === ContentStatus::Incelemede
            && $book->review_stage === ReviewStage::NihaiOnayda;
    }

    public function create(User $user): bool
    {
        // Dergi Editörü de yazar yetkilerine sahip (User::AUTHOR_ROLES).
        return $user->hasRole('super_admin') || $user->canAuthor();
    }

    public function update(User $user, Book $book): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $book->author_id === $user->id
            && in_array($book->status, [ContentStatus::Taslak, ContentStatus::RevizyonIstendi], true);
    }

    public function delete(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin')
            // Kalıcı reddedilen (2026-09-27) kitabını da silebilir — düzenleyip tekrar gönderemez.
            || ($book->author_id === $user->id && in_array($book->status, [ContentStatus::Taslak, ContentStatus::Reddedildi], true));
    }

    /** Çöp kutusundan geri alma / kalıcı silme (Faz G1): yazar kendi çöpündekini. */
    public function restore(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin') || ($book->trashed() && $book->author_id === $user->id);
    }

    public function forceDelete(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin') || ($book->trashed() && $book->author_id === $user->id);
    }

    /** Esere bağlı yazışma (Sohbet / Mesajlar): yazar ve Süper Admin. */
    public function converse(User $user, Book $book): bool
    {
        // Faz I4 izin matrisi (App\Support\Conversations): yazar ↔ sorumlu yazışır; Süper Admin
        // salt-okur görür (kendini sorumlu atadıysa yazar).
        return Conversations::canView($user, $book);
    }

    /** Yazar kanalına mesaj yazma: yazar ↔ kitabın sorumlusu. */
    public function message(User $user, Book $book): bool
    {
        return Conversations::canWrite($user, $book);
    }

    /**
     * Faz I4 — metne bağlı düzeltme önerisi / yorum ekleme: kitabın sorumlusu (Yayın İşleri
     * Sorumlusu ya da kendini atamış Süper Admin), editoryal süreçteyken. Metni değiştiremez.
     */
    public function suggest(User $user, Book $book): bool
    {
        return $book->assignee_id === $user->id
            && ($user->isEditorialManager() || $user->hasRole('super_admin'))
            && $book->status === ContentStatus::Incelemede
            && $book->review_stage !== ReviewStage::NihaiOnayda;
    }

    /** Önerileri / sürümleri görme: sorumlu ya da Süper Admin. */
    public function viewSuggestions(User $user, Book $book): bool
    {
        return $book->isReviewableBy($user);
    }

    /** Görüşme planlama: kitabın sorumlusu (yayımlanmamış kitapta da, yayımlanmışta da). */
    public function scheduleMeeting(User $user, Book $book): bool
    {
        return $book->assignee_id === $user->id && ($user->isEditorialManager() || $user->hasRole('super_admin'));
    }

    /**
     * Yazar taslağı (veya revizyon istenen kitabı yeniden) Süper Admin onayına gönderir.
     */
    public function submit(User $user, Book $book): bool
    {
        return $book->author_id === $user->id
            && in_array($book->status, [ContentStatus::Taslak, ContentStatus::RevizyonIstendi], true);
    }

    /**
     * Onaylama/reddetme/yayınlama sadece Süper Admin yetkisindedir: ilk değerlendirmede
     * (doğrudan karar, eski yol) ya da sorumlunun nihai onaya gönderdiği kitapta. Süper Admin
     * kitabı kendine atadıysa editoryal süreci kendisi yürütür, nihai onaya göndermeden karar verir.
     */
    public function approve(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin') && $this->awaitsSuperAdminDecision($user, $book);
    }

    public function reject(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin') && $this->awaitsSuperAdminDecision($user, $book);
    }

    private function awaitsSuperAdminDecision(User $user, Book $book): bool
    {
        return $book->status === ContentStatus::Gonderildi
            || ($book->status === ContentStatus::Incelemede
                && ($book->review_stage === ReviewStage::NihaiOnayda || $book->assignee_id === $user->id));
    }

    public function publish(User $user, Book $book): bool
    {
        return $user->hasRole('super_admin') && $book->status === ContentStatus::Onaylandi;
    }
}
