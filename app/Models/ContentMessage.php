<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Number;

/**
 * Esere bağlı yazışma (Faz G1; Faz I4'te genişletildi). Kanal:
 *  - "yazar": yazar ↔ eserin sorumlusu (makalede derginin editörü). Eski (G1) mesajların hepsi
 *    bu kanalda; Süper Admin burayı salt-okur görür.
 *  - "ic": eserin sorumlusu ↔ Süper Admin (yazar görmez).
 * Kurallar App\Support\Conversations'da. Ek dosya documents diskinde, yalnız katılımcılar indirir.
 */
class ContentMessage extends Model
{
    public const CHANNEL_AUTHOR = 'yazar';

    public const CHANNEL_INTERNAL = 'ic';

    protected $fillable = ['user_id', 'body', 'channel', 'attachment_path', 'attachment_name', 'attachment_size', 'attachment_mime'];

    protected $attributes = ['channel' => self::CHANNEL_AUTHOR];

    public function messageable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null;
    }

    public function attachmentSizeLabel(): string
    {
        return Number::fileSize((int) $this->attachment_size, precision: 1);
    }

    /** Ek türü simgesi için kısa ad: PDF / DOCX / görsel. */
    public function attachmentKind(): string
    {
        $ext = strtolower(pathinfo((string) $this->attachment_name, PATHINFO_EXTENSION));

        return match (true) {
            $ext === 'pdf' => 'PDF',
            in_array($ext, ['doc', 'docx'], true) => 'DOCX',
            default => 'GÖRSEL',
        };
    }

    public function isImageAttachment(): bool
    {
        return str_starts_with((string) $this->attachment_mime, 'image/');
    }
}
