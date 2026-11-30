<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Atama geçmişi (Faz I2): bir eserin hangi tarihte kime atandığı, kimin atadığı, ne zaman
 * sorumluluğun bittiği. Polimorfik — bugün yalnız kitap/sözlük, I5'te makale ve dergi sayısı.
 * Eserin o anki sorumlusu ayrıca eserin kendi tablosunda (books.assignee_id) hızlı sorgu için.
 */
class EditorialAssignment extends Model
{
    protected $fillable = ['assignable_type', 'assignable_id', 'user_id', 'assigned_by', 'assigned_at', 'ended_at'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function assignable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
