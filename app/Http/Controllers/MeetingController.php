<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingScheduled;
use App\Support\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Görüşmeler (Faz I4; Yazışmalar'daki "Görüşme Planla" ve eser sayfası). Kitabın sorumlusu
 * planlar: başlık, tarih/saat, süre, toplantı (Zoom) bağlantısı, katılımcılar (yazar, Süper
 * Admin'ler), gündem. Katılımcılara zil bildirimi; görüşmeden sonra not + "Yapıldı" / "İptal".
 * Görüşmeler eserin sayfasında, yazışmanın zaman çizelgesinde ve takvimde görünür.
 */
class MeetingController extends Controller
{
    public function store(Request $request, Book $book): RedirectResponse
    {
        $this->authorize('scheduleMeeting', $book);

        $data = $this->validated($request, $book);

        $meeting = $book->meetings()->create([
            'organizer_id' => $request->user()->id,
            'title' => $data['title'],
            'starts_at' => $data['starts_at'],
            'duration_minutes' => $data['duration_minutes'],
            'join_url' => $data['join_url'] ?? null,
            'agenda' => $data['agenda'] ?? null,
        ]);
        $meeting->participants()->sync($data['participants']);

        AuditLog::editorial($book, 'gorusme_planlandi', 'Görüşme planlandı', $request->user(), [
            'baslik' => $meeting->title,
            'tarih' => $meeting->starts_at->toDateTimeString(),
        ]);

        $this->notifyParticipants($meeting->load('participants', 'organizer'), $book, 'planlandi');

        return redirect()->to($this->back($request, $book))->with('status', 'Görüşme planlandı; katılımcılara bildirim gönderildi.');
    }

    /** Düzenleme, görüşme notu, durum (yapıldı / iptal). */
    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $book = $meeting->meetable;
        abort_unless($book instanceof Book, 404);
        abort_unless($meeting->organizer_id === $request->user()->id || $request->user()->can('scheduleMeeting', $book), 403);

        if ($request->has('title')) {
            $data = $this->validated($request, $book);
            $timeChanged = ! $meeting->starts_at->equalTo($data['starts_at']);
            $meeting->update([
                'title' => $data['title'],
                'starts_at' => $data['starts_at'],
                'duration_minutes' => $data['duration_minutes'],
                'join_url' => $data['join_url'] ?? null,
                'agenda' => $data['agenda'] ?? null,
            ]);
            $meeting->participants()->sync($data['participants']);
            if ($timeChanged) {
                $this->notifyParticipants($meeting->load('participants', 'organizer'), $book, 'guncellendi');
            }

            return redirect()->to($this->back($request, $book))->with('status', 'Görüşme güncellendi.');
        }

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in([Meeting::STATUS_PLANNED, Meeting::STATUS_DONE, Meeting::STATUS_CANCELLED])],
        ]);

        $wasCancelled = $meeting->status === Meeting::STATUS_CANCELLED;
        $meeting->update(['notes' => $data['notes'] ?? null, 'status' => $data['status']]);

        if ($data['status'] === Meeting::STATUS_CANCELLED && ! $wasCancelled) {
            $this->notifyParticipants($meeting->load('participants', 'organizer'), $book, 'iptal');
        }

        return redirect()->to($this->back($request, $book))->with('status', 'Görüşme kaydedildi.');
    }

    /** @return array{title: string, starts_at: Carbon, duration_minutes: int, join_url: ?string, agenda: ?string, participants: list<int>} */
    private function validated(Request $request, Book $book): array
    {
        $allowed = collect([$book->author_id])->merge(User::role('super_admin')->pluck('id'))->unique()->reject(fn ($id) => $id === $request->user()->id)->values()->all();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:240'],
            'join_url' => ['nullable', 'url:https,http', 'max:500'],
            'agenda' => ['nullable', 'string', 'max:2000'],
            'participants' => ['required', 'array', 'min:1'],
            'participants.*' => ['integer', Rule::in($allowed)],
        ], [
            'participants.required' => 'En az bir katılımcı seçin.',
            'join_url.url' => 'Toplantı bağlantısı geçerli bir adres olmalı (https://…).',
        ]);

        $data['starts_at'] = Carbon::createFromFormat('Y-m-d H:i', $data['date'].' '.$data['time']);
        $data['participants'] = array_map('intval', $data['participants']);

        return $data;
    }

    private function notifyParticipants(Meeting $meeting, Book $book, string $event): void
    {
        foreach ($meeting->participants as $participant) {
            $url = match (true) {
                $participant->id === $book->author_id => route('panel.yayinlarim.kitap.detay', $book).'#gorusmeler',
                $participant->hasRole('super_admin') => route('panel.adminpanel.yayin-takvimi', ['eser' => $book->id]),
                default => route('panel.yayinisleri.eser', $book),
            };
            $participant->notify(new MeetingScheduled($meeting, $url, $event));
        }
    }

    private function back(Request $request, Book $book): string
    {
        $back = (string) $request->input('donus', '');

        return $back !== '' && str_starts_with($back, url('/')) ? $back : route('panel.yayinisleri.eser', $book).'#gorusmeler';
    }
}
