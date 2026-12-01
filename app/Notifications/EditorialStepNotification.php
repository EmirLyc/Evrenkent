<?php

namespace App\Notifications;

use App\Models\Book;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Faz I2 editoryal akışının diğer zil bildirimleri — tek sınıf, olay anahtarıyla:
 *  - nihai_onay:  sorumlu "Nihai Onaya Gönder" dedi → Süper Admin'ler
 *  - geri_gonder: Süper Admin nihai onaydan geri gönderdi → sorumlu
 *  - yeniden:     yazar revize edip yeniden gönderdi → sorumlu
 */
class EditorialStepNotification extends Notification
{
    use Queueable;

    public function __construct(protected Book $book, protected string $step, protected ?string $note = null) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $title = $this->book->title;

        return match ($this->step) {
            'nihai_onay' => [
                'title' => 'Nihai onay bekleyen kitap',
                'body' => "\"{$title}\" sorumlusu tarafından nihai onayınıza gönderildi.".($this->note ? " Not: {$this->note}" : ''),
                'url' => route('panel.adminpanel.kitaplar.index', ['durum' => 'nihai_onayda']),
            ],
            // Faz I4: hedef tarih kaçtı (günlük editorial:check-deadlines) → Süper Admin'ler.
            'riskli' => [
                'title' => 'Riskli eser: hedef tarih aşıldı',
                'body' => "\"{$title}\" — {$this->note}",
                'url' => route('panel.adminpanel.yayin-takvimi', ['eser' => $this->book->id]),
            ],
            'geri_gonder' => [
                'title' => 'Kitap size geri gönderildi',
                'body' => "\"{$title}\" nihai onaydan geri gönderildi: {$this->note}",
                'url' => route('panel.yayinisleri.eser', $this->book),
            ],
            default => [
                'title' => 'Revize edilen kitap yeniden geldi',
                'body' => "\"{$title}\" yazarı tarafından düzeltilip yeniden gönderildi.",
                'url' => route('panel.yayinisleri.eser', $this->book),
            ],
        };
    }
}
