<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Görüşme (Faz I4; "Admine Dair": Zoom toplantısı planlamak, davet göndermek, görüşme notu
 * tutmak). Varsayılan karar: gerçek Zoom API değil — admin toplantı bağlantısını yapıştırır;
 * davet platform bildirimi (zil). Görüşme notu yalnız yayın tarafında (düzenleyen + Süper Admin).
 */
class Meeting extends Model
{
    public const STATUS_PLANNED = 'planlandi';

    public const STATUS_DONE = 'yapildi';

    public const STATUS_CANCELLED = 'iptal';

    protected $fillable = ['organizer_id', 'title', 'starts_at', 'duration_minutes', 'join_url', 'agenda', 'notes', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'duration_minutes' => 'integer'];
    }

    public function meetable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'meeting_participants');
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PLANNED)->where('starts_at', '>=', now()->subHours(2));
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    public function isPast(): bool
    {
        return $this->endsAt()->isPast();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DONE => 'Yapıldı',
            self::STATUS_CANCELLED => 'İptal edildi',
            default => $this->isPast() ? 'Not bekliyor' : 'Planlandı',
        };
    }

    public function statusClasses(): string
    {
        return match ($this->status) {
            self::STATUS_DONE => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
            self::STATUS_CANCELLED => 'bg-slate-100 text-slate-500 ring-slate-300',
            default => $this->isPast() ? 'bg-amber-50 text-amber-800 ring-amber-200' : 'bg-violet-50 text-violet-700 ring-violet-200',
        };
    }

    /** Katılımcı mı (düzenleyen dahil)? */
    public function involves(User $user): bool
    {
        return $this->organizer_id === $user->id || $this->participants->contains('id', $user->id);
    }
}
