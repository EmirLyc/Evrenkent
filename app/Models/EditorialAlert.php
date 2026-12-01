<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kaçırılan hedef tarih için gönderilmiş "Riskli" bildirimi — aynı tarih için bir kez (Faz I4). */
class EditorialAlert extends Model
{
    protected $fillable = ['alertable_type', 'alertable_id', 'milestone', 'due_on'];

    protected function casts(): array
    {
        return ['due_on' => 'date'];
    }
}
