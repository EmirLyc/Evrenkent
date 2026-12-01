<?php

namespace App\Notifications;

use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Görüşme daveti / değişikliği (Faz I4) — zile düşer. Varsayılan karar: e-posta ve takvim dosyası
 * yok, platform bildirimi; bağlantı görüşmenin göründüğü yere (yazara eser detayı, yayın tarafına
 * eser sayfası) gider.
 */
class MeetingScheduled extends Notification
{
    use Queueable;

    public function __construct(protected Meeting $meeting, protected string $url, protected string $event = 'planlandi') {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $when = $this->meeting->starts_at->translatedFormat('j F Y, H:i');
        $work = $this->meeting->meetable?->title;

        return [
            'title' => match ($this->event) {
                'iptal' => 'Görüşme iptal edildi',
                'guncellendi' => 'Görüşme güncellendi',
                default => 'Görüşmeye davet edildiniz',
            },
            'body' => "\"{$this->meeting->title}\" — {$when}".($work ? " · {$work}" : '').' ('.$this->meeting->organizer?->name.')',
            'url' => $this->url,
        ];
    }
}
