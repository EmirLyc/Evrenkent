<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Sürüm (Faz I4): yazar eseri her gönderdiğinde ("Yayınevine Gönder") bölümlerin o anki hâli.
 * snapshot = [{order, title, content}] — admin "Önceki sürümle karşılaştır" ile iki gönderim
 * arasındaki farkı bölüm bazında görür (App\Support\RevisionDiff).
 */
class ContentRevision extends Model
{
    protected $fillable = ['number', 'submitted_by', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'number' => 'integer'];
    }

    public function revisable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return list<array{order: int, title: string, content: string}> */
    public function chapters(): array
    {
        return array_values($this->snapshot ?? []);
    }
}
