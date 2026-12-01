@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

{{--
    Atanmış eserin inceleme sayfası (Faz I2; İnceleme Kuyruğu "İncele" / Sorumlu Olduğum Eserler
    "Görüntüle"). Mockup 2.1'deki okuma modu BookController::read'de (satın almadan, kayıt tutmadan,
    "İnceleme Modu" şeridiyle); buradan açılır, "İncelemeyi Bitir" buraya döner. Alt bardaki iki karar
    (Revizyon Talebini Gönder / Nihai Onaya Gönder) burada. Metne bağlı düzeltme önerileri Faz I4.
--}}

@section('title', $book->title)

@php
    $S = \App\Enums\ContentStatus::class;
    $stage = $book->review_stage;
    $published = $book->status === $S::Yayinda;
    $badgeLabel = $published ? 'Yayınlandı' : ($stage?->reviewerLabel() ?? $book->status->label());
    $badgeClasses = $published ? 'bg-slate-100 text-slate-700 ring-slate-300' : ($stage?->reviewerBadgeClasses() ?? $book->status->badgeClasses());
    $milestones = [
        ['İlk Editoryal İnceleme Bitişi', $book->editorial_review_due_at, 'bg-sky-500 rounded-full'],
        ['Yayına Hazır', $book->ready_due_at, 'bg-amber-400 rotate-45'],
        ['Yayın Tarihi', $book->scheduled_publish_at, 'bg-slate-800 rounded-sm'],
    ];
    $field = 'w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500';
    // Faz I4: düzeltme önerileri, sürümler, görüşmeler, emniyet payı.
    $suggestions = $book->suggestions;
    $draftCount = $suggestions->where('status', \App\Models\ReviewSuggestion::STATUS_TASLAK)->count();
    $H = \App\Support\EditorialCalendar::HEALTH;
@endphp

@section('content')
    <a href="{{ route('panel.yayinisleri.inceleme-kuyrugu') }}" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900 mb-4">
        <x-heroicon-o-arrow-left class="w-4 h-4" /> İnceleme Kuyruğu
    </a>

    @if ($errors->any())
        <div class="mb-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_20rem] gap-5 items-start">
        <div class="space-y-5 min-w-0">
            <section class="card p-4 sm:p-6">
                <div class="flex gap-4 min-w-0">
                    <x-book-cover :book="$book" class="w-20 sm:w-24 aspect-[3/4] rounded-md shadow-sm shrink-0" />
                    <div class="min-w-0">
                        <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $badgeClasses }}" data-stage-badge>{{ $badgeLabel }}</span>
                        <h1 class="font-serif text-xl sm:text-2xl font-semibold text-slate-900 leading-tight mt-2">{{ $book->title }}</h1>
                        @if ($book->subtitle) <p class="text-sm text-slate-500 mt-0.5">{{ $book->subtitle }}</p> @endif
                        <p class="text-sm text-slate-700 mt-2">{{ $book->author?->name }}</p>
                        <p class="text-xs text-slate-500 mt-1">
                            {{ $book->isDictionary() ? 'Sözlük' : 'Kitap' }} · {{ $chapterCount }} bölüm
                            @if ($book->categories->isNotEmpty()) · {{ $book->categories->pluck('name')->implode(', ') }} @endif
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 mt-5">
                    <a href="{{ route('kitaplar.oku', $book) }}" class="btn-dark btn-sm" data-read-link>
                        <x-heroicon-o-book-open class="w-4 h-4" /> Okuma Modunda İncele
                    </a>
                    <a href="{{ route('kitaplar.show', $book) }}" class="btn-outline btn-sm"><x-heroicon-o-eye class="w-4 h-4" /> Tanıtım Sayfası</a>
                    <a href="{{ route('panel.yayinisleri.yazismalar', ['yazisma' => \App\Support\Conversations::key($book, 'yazar')]) }}" class="btn-outline btn-sm"><x-heroicon-o-chat-bubble-left-right class="w-4 h-4" /> Yazarla Yazış</a>
                </div>
                <p class="text-xs text-slate-500 mt-3">Okuma modunda tüm bölümleri, videoları, dipnotları ve gömülü belgeleri satın almadan açabilirsiniz; bu okuma okur kaydı (Kitaplığım, okuma ilerlemesi) oluşturmaz.</p>
            </section>

            {{-- Sorumlunun kararları (mockup 2.1 alt bar). --}}
            <section class="card p-4 sm:p-6" data-reviewer-actions>
                <h2 class="font-serif text-lg font-semibold text-slate-900 mb-1">İnceleme Kararı</h2>
                @can('reviewerAct', $book)
                    <p class="text-sm text-slate-500 mb-4">İncelemeniz bitince eseri Süper Admin'in nihai onayına gönderin; düzeltme gerekiyorsa yazardan revizyon isteyin — yazar düzeltip gönderdiğinde eser size geri gelir.</p>
                    <div x-data="{ mode: @js(old('note') !== null && $errors->has('note') ? 'revizyon' : null) }" class="space-y-3">
                        <div class="flex flex-col sm:flex-row gap-2">
                            <button type="button" class="btn-outline justify-center" :class="mode === 'revizyon' && 'ring-2 ring-orange-300'" @click="mode = mode === 'revizyon' ? null : 'revizyon'">
                                <x-heroicon-o-paper-airplane class="w-4 h-4 text-orange-600" /> Revizyon Talebini Gönder
                            </button>
                            <button type="button" class="btn-dark justify-center" @click="mode = mode === 'nihai' ? null : 'nihai'">
                                <x-heroicon-o-check-circle class="w-4 h-4" /> Nihai Onaya Gönder
                            </button>
                        </div>

                        <form x-show="mode === 'revizyon'" x-cloak method="POST" action="{{ route('panel.yayinisleri.eser.revizyon', $book) }}" class="rounded-lg border border-orange-200 bg-orange-50/50 p-4 space-y-3">
                            @csrf
                            @if ($draftCount > 0)
                                <p class="text-sm text-orange-900 bg-white/70 rounded-md px-3 py-2" data-draft-info><strong>{{ $draftCount }}</strong> taslak düzeltme önerisi / yorum yazara toplu olarak iletilecek.</p>
                            @endif
                            <label class="block">
                                <span class="block text-sm font-medium text-slate-700 mb-1">Yazara not @if ($draftCount === 0)<span class="text-red-500">*</span>@else<span class="font-normal text-slate-400">(isteğe bağlı)</span>@endif</span>
                                <textarea name="note" rows="4" maxlength="2000" @required($draftCount === 0) class="{{ $field }}" placeholder="Neyin düzeltilmesi gerektiğini yazın…">{{ old('note') }}</textarea>
                            </label>
                            <p class="text-xs text-slate-500">Eser yazara "Düzeltme İstendi" olarak döner; metni yalnız yazar değiştirebilir. Okuma modunda metin seçerek düzeltme önerisi ekleyebilirsiniz.</p>
                            <button type="submit" class="btn-dark btn-sm">Revizyon Talebini Gönder</button>
                        </form>

                        <form x-show="mode === 'nihai'" x-cloak method="POST" action="{{ route('panel.yayinisleri.eser.nihai-onay', $book) }}" class="rounded-lg border border-emerald-200 bg-emerald-50/50 p-4 space-y-3">
                            @csrf
                            <label class="block">
                                <span class="block text-sm font-medium text-slate-700 mb-1">Süper Admin'e not <span class="font-normal text-slate-400">(isteğe bağlı)</span></span>
                                <textarea name="note" rows="3" maxlength="2000" class="{{ $field }}" placeholder="Ör. tüm düzeltmeler yapıldı, gömülü belgeler test edildi."></textarea>
                            </label>
                            <button type="submit" class="btn-dark btn-sm">Nihai Onaya Gönder</button>
                        </form>
                    </div>
                @else
                    <p class="text-sm text-slate-600" data-stage-info>
                        @switch(true)
                            @case($stage === \App\Enums\ReviewStage::Revizyonda)
                                Yazardan revizyon bekleniyor. Yazar düzeltip yeniden gönderdiğinde eser "Yeniden inceleme" olarak kuyruğunuza düşer.
                                @break
                            @case($stage === \App\Enums\ReviewStage::NihaiOnayda)
                                Eser Süper Admin'in nihai onayında. Geri gönderilirse kuyruğunuza döner.
                                @break
                            @case($book->status === $S::Onaylandi)
                                Yayın onayı verildi{{ $book->isPlanned() ? ' — '.$book->scheduled_publish_at->translatedFormat('j F Y').' tarihinde yayına girecek' : '' }}.
                                @break
                            @case($published)
                                Eser {{ $book->published_at?->translatedFormat('j F Y') }} tarihinde yayımlandı.
                                @break
                            @default
                                Bu aşamada sizden beklenen bir işlem yok.
                        @endswitch
                    </p>
                @endcan
            </section>

            {{-- Faz I4 — mockup 2.1 sağ panel "Notlar": metne bağlı düzeltme önerileri / yorumlar (gerçek veri). --}}
            @include('panel.yayin-isleri._oneriler', ['book' => $book, 'suggestions' => $suggestions, 'canEdit' => auth()->user()->can('suggest', $book)])

            {{-- Görüşmeler --}}
            <section id="gorusmeler" class="card p-4 sm:p-6 scroll-mt-24" data-meetings>
                <div class="flex items-center justify-between gap-3 mb-4">
                    <h2 class="font-serif text-lg font-semibold text-slate-900">Görüşmeler</h2>
                    @can('scheduleMeeting', $book)
                        <button type="button" class="btn-outline btn-sm" x-data @click="$dispatch('open-meeting')"><x-heroicon-o-calendar-days class="w-4 h-4" /> Görüşme Planla</button>
                    @endcan
                </div>
                @forelse ($book->meetings as $meeting)
                    <div class="rounded-lg border border-slate-200 p-3 sm:p-4 mb-3 last:mb-0" x-data="{ notes: false }" data-meeting="{{ $meeting->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold text-slate-900">{{ $meeting->title }}</div>
                                <div class="text-xs text-slate-500 mt-0.5">{{ $meeting->starts_at->translatedFormat('j F Y, l H:i') }} · {{ $meeting->duration_minutes }} dk · Katılımcılar: {{ $meeting->participants->pluck('name')->implode(', ') }}</div>
                            </div>
                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $meeting->statusClasses() }}">{{ $meeting->statusLabel() }}</span>
                        </div>
                        @if ($meeting->agenda)
                            <p class="text-sm text-slate-600 mt-2 whitespace-pre-line"><span class="text-slate-400">Gündem:</span> {{ $meeting->agenda }}</p>
                        @endif
                        @if ($meeting->notes)
                            <p class="text-sm text-slate-700 mt-2 whitespace-pre-line rounded-md bg-slate-50 px-3 py-2"><span class="text-slate-400">Görüşme notu:</span> {{ $meeting->notes }}</p>
                        @endif
                        <div class="flex flex-wrap items-center gap-3 mt-3 text-sm">
                            @if ($meeting->join_url && $meeting->status === \App\Models\Meeting::STATUS_PLANNED)
                                <a href="{{ $meeting->join_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-violet-700 hover:underline"><x-heroicon-o-video-camera class="w-4 h-4" /> Toplantıya katıl</a>
                            @endif
                            @can('scheduleMeeting', $book)
                                <button type="button" class="text-navy hover:underline" @click="notes = !notes">Not / durum</button>
                                <button type="button" class="text-slate-600 hover:underline" @click="$dispatch('open-meeting-{{ $meeting->id }}')">Düzenle</button>
                            @endcan
                        </div>
                        @can('scheduleMeeting', $book)
                            <form x-show="notes" x-cloak method="POST" action="{{ route('panel.gorusmeler.update', $meeting) }}" class="mt-3 space-y-2">
                                @csrf @method('PUT')
                                <input type="hidden" name="donus" value="{{ route('panel.yayinisleri.eser', $book) }}#gorusmeler">
                                <textarea name="notes" rows="3" maxlength="5000" class="{{ $field }}" placeholder="Görüşmede konuşulanlar, alınan kararlar…">{{ $meeting->notes }}</textarea>
                                <div class="flex flex-wrap items-center gap-2">
                                    <select name="status" class="rounded-md border-slate-300 text-sm">
                                        <option value="planlandi" @selected($meeting->status === 'planlandi')>Planlandı</option>
                                        <option value="yapildi" @selected($meeting->status === 'yapildi')>Yapıldı</option>
                                        <option value="iptal" @selected($meeting->status === 'iptal')>İptal edildi</option>
                                    </select>
                                    <button type="submit" class="btn-dark btn-sm">Kaydet</button>
                                    <span class="text-xs text-slate-400">Görüşme notunu yalnız siz ve Süper Admin görür.</span>
                                </div>
                            </form>
                            @include('panel.gorusmeler._modal', ['book' => $book, 'meeting' => $meeting, 'candidates' => $meetingCandidates, 'donus' => route('panel.yayinisleri.eser', $book).'#gorusmeler'])
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Henüz görüşme planlanmadı. Yazarla Zoom görüşmesi planlayıp bağlantısını paylaşabilirsiniz.</p>
                @endforelse
                @can('scheduleMeeting', $book)
                    @include('panel.gorusmeler._modal', ['book' => $book, 'candidates' => $meetingCandidates, 'donus' => route('panel.yayinisleri.eser', $book).'#gorusmeler'])
                @endcan
            </section>

            <section class="card p-4 sm:p-6">
                <h2 class="font-serif text-lg font-semibold text-slate-900 mb-4">İşlem Geçmişi</h2>
                @if ($reviews->isEmpty())
                    <p class="text-sm text-slate-500">Henüz kayıt yok.</p>
                @else
                    <ol class="space-y-4">
                        @foreach ($reviews as $review)
                            @php($step = $review->step())
                            @php($tone = ['sky' => 'bg-sky-100 text-sky-700', 'emerald' => 'bg-emerald-100 text-emerald-700', 'orange' => 'bg-orange-100 text-orange-700', 'red' => 'bg-red-100 text-red-700'][$step['tone']] ?? 'bg-slate-100 text-slate-600')
                            <li class="flex gap-3 min-w-0">
                                <span class="flex items-center justify-center w-7 h-7 rounded-full shrink-0 {{ $tone }}">@svg('heroicon-o-'.$step['icon'], 'w-4 h-4')</span>
                                <div class="min-w-0">
                                    <div class="text-sm text-slate-900">{{ $review->lastActionLabel() }}</div>
                                    <div class="text-xs text-slate-500">{{ $review->reviewer?->name ?? 'Sistem' }} · {{ $review->created_at->translatedFormat('j F Y H:i') }}</div>
                                    @if ($review->note)
                                        <p class="text-sm text-slate-600 mt-1 whitespace-pre-line break-words">{{ $review->note }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        <aside class="space-y-5 min-w-0">
            <section class="card p-4 sm:p-5" data-plan>
                <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Yayın Planı</h2>
                <ul class="space-y-3">
                    @foreach ($milestones as [$label, $date, $shape])
                        @php($days = $date ? (int) now()->startOfDay()->diffInDays($date->copy()->startOfDay(), false) : null)
                        <li class="flex items-start gap-2.5">
                            <span class="w-2.5 h-2.5 mt-1.5 shrink-0 {{ $shape }}"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs text-slate-500">{{ $label }}</span>
                                <span class="block text-sm font-medium text-slate-900">{{ $date?->translatedFormat('j F Y') ?? 'Belirlenmedi' }}</span>
                            </span>
                            @if ($days !== null && ! $published)
                                <span @class(['shrink-0 text-xs mt-1', 'text-red-600' => $days < 0, 'text-slate-500' => $days >= 0])>
                                    {{ $days < 0 ? abs($days).' gün geçti' : ($days === 0 ? 'Bugün' : $days.' gün kaldı') }}
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @unless ($published)
                    <div class="mt-4 flex items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2" data-health="{{ $calendar['health'] }}">
                        <span class="text-xs text-slate-500">Emniyet payı{{ $calendar['buffer'] !== null ? ': '.$calendar['buffer'].' gün' : '' }}</span>
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $H[$calendar['health']][3] }}">{{ $H[$calendar['health']][0] }}</span>
                    </div>
                @endunless
                <p class="text-xs text-slate-400 mt-3">Tarihleri Süper Admin belirler. <a href="{{ route('panel.yayinisleri.takvim', ['eser' => $book->id]) }}" class="underline">Takvimde gör</a></p>
            </section>

            <section class="card p-4 sm:p-5" data-revisions>
                <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Sürümler</h2>
                @if ($book->revisions->isEmpty())
                    <p class="text-sm text-slate-500">Henüz sürüm yok — yazarın her gönderimi bir sürüm olarak saklanır.</p>
                @else
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($book->revisions->take(5) as $revision)
                            <li class="flex justify-between gap-2"><span class="text-slate-800">{{ $revision->number }}. sürüm</span><span class="text-xs text-slate-500">{{ $revision->created_at->translatedFormat('j M Y H:i') }}</span></li>
                        @endforeach
                    </ul>
                    @if ($book->revisions->count() > 1)
                        <a href="{{ route('panel.surumler.kitap', $book) }}" class="btn-outline btn-sm w-full justify-center mt-3" data-compare-link><x-heroicon-o-document-duplicate class="w-4 h-4" /> Önceki sürümle karşılaştır</a>
                    @endif
                @endif
            </section>

            <section class="card p-4 sm:p-5">
                <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Atama</h2>
                <ul class="space-y-2.5 text-sm">
                    @foreach ($book->editorialAssignments as $assignment)
                        <li class="min-w-0">
                            <span class="font-medium text-slate-900">{{ $assignment->user?->name }}</span>
                            @if (! $assignment->ended_at) <span class="text-xs text-emerald-700">· şu anki sorumlu</span> @endif
                            <span class="block text-xs text-slate-500">
                                {{ $assignment->assigned_at->translatedFormat('j M Y') }}@if ($assignment->ended_at) – {{ $assignment->ended_at->translatedFormat('j M Y') }}@endif
                                @if ($assignment->assigner) · atayan: {{ $assignment->assigner->name }} @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>
@endsection
