<?php

namespace App\Console\Commands;

use App\Models\EditorialAlert;
use App\Models\User;
use App\Notifications\EditorialStepNotification;
use App\Support\EditorialCalendar;
use Illuminate\Console\Command;

/**
 * Faz I4 — "Tarih kaçarsa eser Riskli olur, Süper Admin'e bildirim" (plan varsayılanı). Günde bir
 * kez: yayın sürecindeki eserlerde tarihi geçmiş ama tamamlanmamış her hedef için Süper Admin'lere
 * zil bildirimi. Aynı eser + hedef + tarih için yalnız bir kez (editorial_alerts); Süper Admin
 * tarihi değiştirirse yeni tarih kaçtığında yeniden bildirilir.
 */
class CheckEditorialDeadlines extends Command
{
    protected $signature = 'editorial:check-deadlines';

    protected $description = 'Hedef tarihi aşılan (Riskli) eserleri Süper Admin\'e bildirir.';

    public function handle(): int
    {
        $admins = User::role('super_admin')->get();
        $sent = 0;

        foreach (EditorialCalendar::books() as $book) {
            $row = EditorialCalendar::row($book);

            foreach ($row['milestones'] as $milestone) {
                if (! $milestone['overdue']) {
                    continue;
                }

                $keys = [
                    'alertable_type' => $book->getMorphClass(),
                    'alertable_id' => $book->id,
                    'milestone' => $milestone['key'],
                ];

                if (EditorialAlert::query()->where($keys)->whereDate('due_on', $milestone['date'])->exists()) {
                    continue;
                }

                EditorialAlert::query()->create($keys + ['due_on' => $milestone['date']]);

                $note = $milestone['label'].' hedefi ('.$milestone['date']->translatedFormat('j F Y').') '.abs($milestone['days']).' gün geçti'
                    .($book->assignee ? '; sorumlu: '.$book->assignee->name : '; sorumlu atanmamış').'.';
                $admins->each(fn (User $admin) => $admin->notify(new EditorialStepNotification($book, 'riskli', $note)));
                $sent++;
            }
        }

        $this->info("{$sent} riskli hedef bildirildi.");

        return self::SUCCESS;
    }
}
