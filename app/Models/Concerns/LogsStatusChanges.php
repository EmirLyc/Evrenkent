<?php

namespace App\Models\Concerns;

use App\Support\AuditLog;
use BackedEnum;

/**
 * `status` sütunu her değiştiğinde işlem kaydına (activity_log, log_name = yayin) yazar —
 * onay, revizyon, kalıcı ret, yayın, zamanlayıcı ya da başka bir yol fark etmez (Faz I1).
 * Model oluşturulurken değil, yalnız sonraki değişikliklerde.
 */
trait LogsStatusChanges
{
    public static function bootLogsStatusChanges(): void
    {
        static::updated(function ($model) {
            if (! $model->wasChanged('status')) {
                return;
            }

            AuditLog::statusChanged(
                $model,
                self::statusValue($model->getOriginal('status')),
                self::statusValue($model->status),
            );
        });
    }

    private static function statusValue(mixed $value): ?string
    {
        return $value instanceof BackedEnum ? (string) $value->value : ($value === null ? null : (string) $value);
    }
}
