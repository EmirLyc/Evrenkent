<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kullanıcının bir eser yazışmasını (kanalıyla) en son okuduğu an — okunmamış rozeti ve ✓✓ (Faz I4). */
class ConversationRead extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'readable_type', 'readable_id', 'channel', 'last_read_at'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
