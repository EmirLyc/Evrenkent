<?php

namespace App\Notifications;

use App\Models\Book;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Faz I2: Süper Admin bir eseri Yayın İşleri Sorumlusu'na atadı — sorumlunun zili. */
class EditorialWorkAssigned extends Notification
{
    use Queueable;

    public function __construct(protected Book $book) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Size yeni bir eser atandı',
            'body' => "\"{$this->book->title}\" ({$this->book->author?->name}) inceleme kuyruğunuza eklendi.",
            'url' => route('panel.yayinisleri.eser', $this->book),
        ];
    }
}
