<?php

namespace App\Enums;

/**
 * Editoryal aşama (12.10.2026 yönetim revizesi, Faz I2) — ContentStatus'un yanında ayrı bir sütun
 * (`books.review_stage`). ContentStatus yazara görünen ana durum olarak aynen kalıyor; bu sütun
 * yalnız "Süper Admin → Sorumlu (Admin) → Nihai onay" katmanını taşıyor:
 *
 *   Yazar "Yayınevine Gönder"   → Gönderildi   + ilk_degerlendirme  (Süper Admin: İlk Değerlendirme Bekliyor)
 *   Süper Admin sorumlu atar    → İncelemede   + editoryal_surec    (Admin: İnceleme bekliyor)
 *   Admin revizyon ister        → RevizyonIstendi + revizyonda      (Admin: Yazardan bekleniyor)
 *   Yazar yeniden gönderir      → İncelemede   + yeniden_inceleme   (aynı admine döner)
 *   Admin "Nihai Onaya Gönder"  → İncelemede   + nihai_onayda       (Süper Admin: Nihai Onayda)
 *   Süper Admin "Geri gönder"   → İncelemede   + editoryal_surec
 *   Süper Admin yayın onayı     → Onaylandı    + yayina_hazir       (tarih ileride: Planlandı)
 *   Yayınlandı / Reddedildi / Taslak → aşama yok (null)
 *
 * Durum hangi yoldan değişirse değişsin (eski onay ekranı, zamanlayıcı, factory) aşama Book'un
 * saving olayında forStatus() ile tutarlı tutulur.
 */
enum ReviewStage: string
{
    case IlkDegerlendirme = 'ilk_degerlendirme';
    case EditoryalSurec = 'editoryal_surec';
    case YenidenInceleme = 'yeniden_inceleme';
    case Revizyonda = 'revizyonda';
    case NihaiOnayda = 'nihai_onayda';
    case YayinaHazir = 'yayina_hazir';

    /** Süper Admin tarafındaki ad (Kitaplar listesi, görsel 3.0/3.1). */
    public function label(): string
    {
        return match ($this) {
            self::IlkDegerlendirme => 'İlk Değerlendirme Bekliyor',
            self::EditoryalSurec, self::YenidenInceleme => 'İncelemede',
            self::Revizyonda => 'Revizyonda',
            self::NihaiOnayda => 'Nihai Onayda',
            self::YayinaHazir => 'Yayına Hazır',
        };
    }

    /** Sorumlu (Admin) tarafındaki ad (İnceleme Kuyruğu / Sorumlu Olduğum Eserler, görsel 2.0/3.0). */
    public function reviewerLabel(): string
    {
        return match ($this) {
            self::IlkDegerlendirme => 'Atama bekliyor',
            self::EditoryalSurec => 'İnceleme bekliyor',
            self::YenidenInceleme => 'Yeniden inceleme',
            self::Revizyonda => 'Yazardan bekleniyor',
            self::NihaiOnayda => 'Nihai onayda',
            self::YayinaHazir => 'Yayına hazır',
        };
    }

    /** Rozet renkleri (görsel 3.1: İncelemede turuncu, Revizyonda mavi, Nihai Onayda mor, Yayına Hazır yeşil). */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::IlkDegerlendirme => 'bg-slate-100 text-slate-700 ring-slate-300',
            self::EditoryalSurec, self::YenidenInceleme => 'bg-orange-50 text-orange-700 ring-orange-200',
            self::Revizyonda => 'bg-sky-50 text-sky-700 ring-sky-200',
            self::NihaiOnayda => 'bg-violet-50 text-violet-700 ring-violet-200',
            self::YayinaHazir => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        };
    }

    /** Admin tarafı rozet renkleri (görsel 2.0: inceleme mavi, yeniden turuncu, yazardan mor, nihai yeşil). */
    public function reviewerBadgeClasses(): string
    {
        return match ($this) {
            self::IlkDegerlendirme => 'bg-slate-100 text-slate-700 ring-slate-300',
            self::EditoryalSurec => 'bg-sky-50 text-sky-700 ring-sky-200',
            self::YenidenInceleme => 'bg-orange-50 text-orange-700 ring-orange-200',
            self::Revizyonda => 'bg-violet-50 text-violet-700 ring-violet-200',
            self::NihaiOnayda, self::YayinaHazir => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        };
    }

    /** Admin'in üzerinde işlem yapabildiği aşamalar (revizyon iste / nihai onaya gönder). */
    public function isActionableByReviewer(): bool
    {
        return in_array($this, [self::EditoryalSurec, self::YenidenInceleme], true);
    }

    /**
     * Bir duruma uyan aşama — mevcut aşama o durumla uyumluysa korunur (ör. İncelemede'yken
     * nihai_onayda), değilse durumun varsayılan aşamasına çekilir.
     */
    public static function forStatus(?ContentStatus $status, ?self $current): ?self
    {
        return match ($status) {
            ContentStatus::Gonderildi => self::IlkDegerlendirme,
            ContentStatus::Incelemede => in_array($current, [self::EditoryalSurec, self::YenidenInceleme, self::NihaiOnayda], true)
                ? $current
                : self::EditoryalSurec,
            ContentStatus::RevizyonIstendi => self::Revizyonda,
            ContentStatus::Onaylandi => self::YayinaHazir,
            default => null,
        };
    }
}
