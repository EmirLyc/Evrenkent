{{--
    Seçili yazışma (mockup 4.0 sağ panel): başlık (kapak, eser, yazar · tür, aşama rozeti, Eseri
    Görüntüle), kanal sekmeleri (Yazarla / Süper Admin ile), gün ayraçlı zaman çizelgesi (mesajlar,
    ek dosya kartı, ✓✓ okundu; inceleme kayıtları; görüşmeler), yazma alanı (📎, Görüşme Planla,
    Gönder) ya da salt-okur notu.
--}}
@php
    $item = $thread['item'];
    $me = auth()->user();
    $isBook = $thread['isBook'];
    $channel = $thread['channel'];
    $stage = $isBook ? $item->review_stage : null;
    $currentUrl = $inboxUrl.'?yazisma='.\App\Support\Conversations::key($item, $channel);
    $roleOf = function ($user) use ($item) {
        return match (true) {
            $user->id === $item->author_id => 'Yazar',
            $user->hasRole('super_admin') => 'Süper Admin',
            $user->isEditorialManager() => 'Yayın İşleri Sorumlusu',
            $user->hasRole('dergi_editoru') => 'Dergi Editörü',
            default => '',
        };
    };
    $lastDay = null;
@endphp

<section class="card flex flex-col min-w-0" data-thread-view="{{ \App\Support\Conversations::key($item, $channel) }}">
    <header class="p-4 sm:p-5 border-b border-slate-100">
        <a href="{{ $inboxUrl }}" class="md:hidden inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900 mb-3">
            <x-heroicon-o-arrow-left class="w-4 h-4" /> Yazışmalar
        </a>
        <div class="flex gap-3 sm:gap-4 min-w-0">
            @if ($isBook)
                <x-book-cover :book="$item" class="w-12 h-16 sm:w-16 sm:h-20 rounded-md shrink-0 shadow-sm" />
            @else
                <span class="w-12 h-16 sm:w-16 sm:h-20 rounded-md bg-sky-100 text-sky-700 grid place-items-center shrink-0"><x-heroicon-o-newspaper class="w-6 h-6" /></span>
            @endif
            <div class="min-w-0 flex-1">
                <h2 class="font-serif text-lg sm:text-xl font-semibold text-slate-900 leading-tight break-words">{{ $item->title }}</h2>
                <p class="text-sm text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span>{{ $item->author?->name }}</span><span aria-hidden="true">•</span><span>{{ $item->kindLabel() }}</span>
                    @if ($stage)
                        <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $stage->reviewerBadgeClasses() }}">{{ $stage->reviewerLabel() }}</span>
                    @else
                        <x-author-status-badge :item="$item" />
                    @endif
                </p>
                @if ($item->subtitle)
                    <p class="text-xs text-slate-500 mt-1 truncate">{{ $item->subtitle }}</p>
                @endif
            </div>
            @if ($thread['workUrl'])
                <a href="{{ $thread['workUrl'] }}" class="btn-outline btn-sm self-start shrink-0 hidden sm:inline-flex"><x-heroicon-o-document-text class="w-4 h-4" /> Eseri Görüntüle</a>
            @endif
        </div>

        @if (count($thread['channels']) > 1)
            <nav class="flex gap-1 mt-4 -mb-1 text-sm" aria-label="Kanal">
                @foreach ($thread['channels'] as $ch)
                    <a href="{{ $inboxUrl }}?yazisma={{ \App\Support\Conversations::key($item, $ch) }}"
                       @class(['px-3 py-1.5 rounded-md', 'bg-navy text-white' => $ch === $channel, 'text-slate-600 hover:bg-slate-100' => $ch !== $channel])>
                        {{ $ch === 'ic' ? ($me->hasRole('super_admin') ? 'Sorumluyla (iç)' : 'Süper Admin ile (iç)') : 'Yazarla' }}
                    </a>
                @endforeach
            </nav>
        @endif
        @if ($thread['workUrl'])
            <a href="{{ $thread['workUrl'] }}" class="sm:hidden mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-navy"><x-heroicon-o-document-text class="w-4 h-4" /> Eseri Görüntüle</a>
        @endif
    </header>

    <div class="px-3 sm:px-5 py-4 space-y-4 md:max-h-[calc(100vh-24rem)] md:min-h-[18rem] overflow-y-auto" x-data x-init="$el.scrollTop = $el.scrollHeight" data-timeline>
        @forelse ($thread['timeline'] as $entry)
            @php $day = $entry['at']->toDateString(); @endphp
            @if ($day !== $lastDay)
                @php $lastDay = $day; @endphp
                <div class="flex items-center gap-3 text-xs text-slate-500" role="separator">
                    <span class="flex-1 border-t border-slate-100"></span>
                    <span class="rounded-full bg-slate-100 px-3 py-0.5">{{ $entry['at']->translatedFormat('j F Y') }}</span>
                    <span class="flex-1 border-t border-slate-100"></span>
                </div>
            @endif

            @if ($entry['type'] === 'review')
                @php $step = $entry['model']->step(); @endphp
                <div class="flex justify-center">
                    <div class="max-w-md w-full rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-center">
                        <div class="text-xs font-medium text-slate-700 inline-flex flex-wrap items-center justify-center gap-1.5">
                            @svg('heroicon-o-'.$step['icon'], 'w-3.5 h-3.5')
                            {{ $step['label'] }}
                            <span class="font-normal text-slate-400">· {{ $entry['model']->reviewer?->name ?? 'Sistem' }} · {{ $entry['at']->format('H:i') }}</span>
                        </div>
                        @if ($entry['model']->note && in_array($entry['model']->action, ['revizyon_istendi', 'reddedildi'], true))
                            <p class="text-sm text-slate-700 mt-1 whitespace-pre-line text-left">{{ $entry['model']->note }}</p>
                        @endif
                    </div>
                </div>
            @elseif ($entry['type'] === 'meeting')
                @php $meeting = $entry['model']; @endphp
                <div class="flex justify-center" data-meeting-entry>
                    <div class="max-w-md w-full rounded-lg border border-violet-200 bg-violet-50/60 px-4 py-3">
                        <div class="flex items-start gap-2.5">
                            <x-heroicon-o-video-camera class="w-5 h-5 text-violet-600 shrink-0 mt-0.5" />
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-medium text-slate-900">Görüşme: {{ $meeting->title }}</div>
                                <div class="text-xs text-slate-600 mt-0.5">{{ $meeting->starts_at->translatedFormat('j F Y, l H:i') }} · {{ $meeting->duration_minutes }} dk · {{ $meeting->organizer?->name }}</div>
                                @if ($meeting->agenda)
                                    <p class="text-xs text-slate-600 mt-1 whitespace-pre-line">{{ $meeting->agenda }}</p>
                                @endif
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset {{ $meeting->statusClasses() }}">{{ $meeting->statusLabel() }}</span>
                                    @if ($meeting->join_url && $meeting->status === \App\Models\Meeting::STATUS_PLANNED)
                                        <a href="{{ $meeting->join_url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-medium text-violet-700 hover:underline">Toplantıya katıl <x-heroicon-o-arrow-top-right-on-square class="w-3.5 h-3.5" /></a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                @php $msg = $entry['model']; $mine = $msg->user_id === $me->id; @endphp
                <div class="flex items-end gap-2 {{ $mine ? 'flex-row-reverse' : '' }}" data-message>
                    <x-avatar :name="$msg->user->name" :id="$msg->user->id" size="w-8 h-8 text-xs" class="hidden sm:inline-flex" />
                    <div class="max-w-[88%] sm:max-w-[75%] min-w-0">
                        <div class="text-xs text-slate-500 mb-1 {{ $mine ? 'text-right' : '' }}">
                            <span class="font-medium text-slate-700">{{ $mine ? 'Siz' : $msg->user->name }}</span>
                            @unless ($mine)
                                <span class="text-slate-400">· {{ $roleOf($msg->user) }}</span>
                            @endunless
                            · {{ $msg->created_at->format('H:i') }}
                        </div>
                        <div class="rounded-xl px-3.5 py-2.5 text-sm break-words {{ $mine ? 'bg-sky-100 text-slate-800 rounded-br-sm' : 'bg-slate-100 text-slate-800 rounded-bl-sm' }}">
                            @if ($msg->body !== '')
                                <div class="whitespace-pre-line">{{ $msg->body }}</div>
                            @endif
                            @if ($msg->hasAttachment())
                                <a href="{{ route('panel.mesajlar.ek', $msg) }}" class="mt-2 flex items-center gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2 hover:border-slate-300" data-attachment>
                                    <span @class(['grid place-items-center w-9 h-9 rounded text-[10px] font-bold text-white shrink-0', 'bg-red-500' => $msg->attachmentKind() === 'PDF', 'bg-sky-600' => $msg->attachmentKind() === 'DOCX', 'bg-emerald-600' => $msg->attachmentKind() === 'GÖRSEL'])>
                                        {{ $msg->attachmentKind() === 'GÖRSEL' ? 'IMG' : $msg->attachmentKind() }}
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-medium text-slate-800 truncate">{{ $msg->attachment_name }}</span>
                                        <span class="block text-xs text-slate-500">{{ $msg->attachmentSizeLabel() }}</span>
                                    </span>
                                    <x-heroicon-o-arrow-down-tray class="w-4 h-4 text-slate-500 shrink-0" />
                                </a>
                            @endif
                            @if ($mine)
                                <div class="flex justify-end mt-1 -mb-1" title="{{ $entry['read'] ? 'Okundu' : 'Gönderildi' }}" data-read="{{ $entry['read'] ? '1' : '0' }}">
                                    @if ($entry['read'])
                                        <span class="text-sky-600 text-xs font-semibold tracking-tighter">✓✓</span>
                                    @else
                                        <span class="text-slate-400 text-xs">✓</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        @empty
            <p class="text-sm text-slate-500 text-center py-8">Henüz mesaj yok. {{ $thread['writable'] ? 'Eserle ilgili ilk mesajı siz yazın.' : '' }}</p>
        @endforelse
        <div id="son" class="scroll-mt-24"></div>
    </div>

    <footer class="border-t border-slate-100 p-3 sm:p-4">
        @if ($thread['writable'])
            <form method="POST" action="{{ $thread['postUrl'] }}" enctype="multipart/form-data" x-data="{ file: '' }" class="space-y-2" data-composer>
                @csrf
                <input type="hidden" name="kanal" value="{{ $channel }}">
                <input type="hidden" name="donus" value="{{ $currentUrl }}">
                @error('body') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                @error('ek') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <div x-show="file" x-cloak class="flex items-center gap-2 text-xs text-slate-600">
                    <x-heroicon-o-paper-clip class="w-4 h-4" /> <span x-text="file" class="truncate"></span>
                    <button type="button" class="text-red-600 hover:underline" @click="file = ''; $refs.ek.value = ''">Kaldır</button>
                </div>
                <div class="flex items-end gap-2">
                    <label class="grid place-items-center w-10 h-10 rounded-md border border-slate-300 text-slate-500 hover:bg-slate-50 cursor-pointer shrink-0" title="Dosya ekle (PDF, DOCX, görsel · en çok 10 MB)">
                        <x-heroicon-o-paper-clip class="w-5 h-5" />
                        <span class="sr-only">Dosya ekle</span>
                        <input type="file" name="ek" x-ref="ek" class="sr-only" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp,.gif" @change="file = $event.target.files[0]?.name || ''">
                    </label>
                    <label class="flex-1 min-w-0">
                        <span class="sr-only">Mesajınız</span>
                        <textarea name="body" rows="1" maxlength="5000" placeholder="Mesajınızı yazın…"
                                  class="w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500 resize-none max-h-40"
                                  x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                                  @keydown.ctrl.enter="$el.form.requestSubmit()">{{ old('body') }}</textarea>
                    </label>
                    @if ($thread['canSchedule'])
                        <button type="button" class="btn-outline h-10 shrink-0 hidden sm:inline-flex" @click="$dispatch('open-meeting')"><x-heroicon-o-calendar-days class="w-4 h-4" /> Görüşme Planla</button>
                    @endif
                    <button type="submit" class="btn-dark h-10 shrink-0"><x-heroicon-o-paper-airplane class="w-4 h-4" /> <span class="hidden sm:inline">Gönder</span></button>
                </div>
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <p class="text-xs text-slate-400">
                        {{ $channel === 'ic' ? 'Yalnız eserin sorumlusu ve Süper Admin görür; yazar görmez.' : 'Görenler: '.$thread['participants']->pluck('name')->implode(', ').' · Süper Admin salt-okur izleyebilir.' }}
                    </p>
                    @if ($thread['canSchedule'])
                        <button type="button" class="sm:hidden inline-flex items-center gap-1.5 text-sm font-medium text-navy" @click="$dispatch('open-meeting')"><x-heroicon-o-calendar-days class="w-4 h-4" /> Görüşme Planla</button>
                    @endif
                </div>
            </form>
        @else
            <p class="text-sm text-slate-500 flex items-start gap-2" data-readonly>
                <x-heroicon-o-lock-closed class="w-4 h-4 shrink-0 mt-0.5" /> {{ $thread['readOnlyReason'] }}
            </p>
        @endif
    </footer>
</section>

@if ($thread['canSchedule'])
    @include('panel.gorusmeler._modal', ['book' => $item, 'candidates' => $thread['meetingCandidates'], 'donus' => $currentUrl])
@endif
