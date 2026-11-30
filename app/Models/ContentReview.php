<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ContentReview extends Model
{
    protected $fillable = ['reviewable_type', 'reviewable_id', 'reviewer_id', 'action', 'note'];

    public function reviewable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * Yazarın gördüğü adım adı (Taslaklarım detayı ve yazışma zaman çizelgesi, Faz G1).
     *
     * @return array{label: string, icon: string, tone: string}
     */
    public function step(): array
    {
        return match ($this->action) {
            'gonderildi' => ['label' => 'Gönderildi', 'icon' => 'paper-airplane', 'tone' => 'sky'],
            'incelemede' => ['label' => 'Dergi editörü inceledi, Süper Admin onayına iletildi', 'icon' => 'magnifying-glass', 'tone' => 'sky'],
            'onaylandi' => ['label' => 'Kabul edildi', 'icon' => 'check-circle', 'tone' => 'emerald'],
            'revizyon_istendi' => ['label' => 'Düzeltme istendi', 'icon' => 'arrow-uturn-left', 'tone' => 'orange'],
            'reddedildi' => ['label' => 'Kalıcı olarak reddedildi', 'icon' => 'no-symbol', 'tone' => 'red'],
            'yayinda' => ['label' => 'Yayınlandı', 'icon' => 'globe-alt', 'tone' => 'slate'],
            // Faz I2 — editoryal akış.
            'atandi' => ['label' => 'Sorumlu atandı', 'icon' => 'user-plus', 'tone' => 'sky'],
            'plan_guncellendi' => ['label' => 'Yayın planı güncellendi', 'icon' => 'calendar-days', 'tone' => 'slate'],
            'nihai_onaya_gonderildi' => ['label' => 'Editoryal inceleme tamamlandı, nihai onaya gönderildi', 'icon' => 'check-badge', 'tone' => 'emerald'],
            'geri_gonderildi' => ['label' => 'Nihai onaydan sorumluya geri gönderildi', 'icon' => 'arrow-uturn-left', 'tone' => 'orange'],
            default => ['label' => $this->action, 'icon' => 'information-circle', 'tone' => 'slate'],
        };
    }

    /**
     * Yönetim listelerindeki "Son İşlem" adı (görsel 2.0/3.0: Yeni atandı, Revize dosya yüklendi,
     * Revizyon istendi, Nihai onaya gönderildi…).
     */
    public function lastActionLabel(): string
    {
        return match ($this->action) {
            'gonderildi' => str_contains((string) $this->note, 'yeniden') ? 'Yazar yeniden gönderdi' : 'Yazar gönderdi',
            'atandi' => 'Yeni atandı',
            'plan_guncellendi' => 'Yayın planı güncellendi',
            'revizyon_istendi' => 'Revizyon istendi',
            'nihai_onaya_gonderildi' => 'Nihai onaya gönderildi',
            'geri_gonderildi' => 'Süper Admin geri gönderdi',
            'onaylandi' => 'Yayın onayı verildi',
            'yayinda' => 'Yayınlandı',
            'reddedildi' => 'Kalıcı olarak reddedildi',
            default => $this->step()['label'],
        };
    }
}
