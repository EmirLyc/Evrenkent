{{--
    Yazar tarafı (Faz I4): eserin sorumlusunun "Revizyon Talebini Gönder" ile ilettiği düzeltme
    önerileri / yorumlar ve planlanan görüşmeler. Varsayılan karar: yazar metni editörde kendisi
    düzeltir (öneri metne otomatik uygulanmaz), sonra öneriyi "Çözüldü" işaretler; isterse yanıt
    yazar. "Metinde göster" okuma modunda ilgili yeri açar.
--}}
@php
    $isAuthor = auth()->id() === $book->author_id;
    $sent = $book->suggestions()->sent()->with('user')->get();
    $meetings = $book->meetings()->with(['participants', 'organizer'])->get()
        ->filter(fn ($m) => $m->involves(auth()->user()) || ! $isAuthor);
    $open = $sent->where('status', \App\Models\ReviewSuggestion::STATUS_ACIK)->count();
@endphp

@if ($sent->isNotEmpty())
    <section id="oneriler" class="card p-4 sm:p-6 mt-5 scroll-mt-24" data-author-suggestions>
        <div class="flex flex-wrap items-center justify-between gap-3 mb-1">
            <h2 class="font-serif text-lg font-semibold text-slate-900">Düzeltme Önerileri</h2>
            <span class="text-sm text-slate-500">{{ $open }} açık · {{ $sent->count() - $open }} çözüldü</span>
        </div>
        <p class="text-sm text-slate-500 mb-4">Sorumlunuzun önerileri. Metni editörde kendiniz düzeltin, ardından öneriyi "Çözüldü" olarak işaretleyin. Tüm öneriler bitince eseri yeniden gönderin.</p>
        <ul class="space-y-3">
            @foreach ($sent as $s)
                <li class="rounded-lg border p-3 sm:p-4 {{ $s->status === 'cozuldu' ? 'border-emerald-200 bg-emerald-50/30' : 'border-slate-200' }}" x-data="{ reply: false }" data-suggestion="{{ $s->id }}">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="rounded px-1.5 py-0.5 font-medium {{ $s->isCorrection() ? 'bg-orange-50 text-orange-800' : 'bg-sky-50 text-sky-800' }}">{{ $s->kindLabel() }}</span>
                        <span class="text-slate-500">{{ $s->page ? 'Sayfa '.$s->page : '' }}{{ $s->page && $s->chapter_title ? ' · ' : '' }}{{ $s->chapter_title }}</span>
                        <span class="ml-auto inline-flex items-center rounded-full px-2 py-0.5 font-medium ring-1 ring-inset {{ $s->statusClasses() }}">{{ $s->statusLabel() }}</span>
                    </div>
                    @if ($s->isCorrection())
                        <div class="mt-2 grid gap-1.5 text-sm">
                            <p class="break-words"><span class="text-xs text-slate-400 block">Seçilen metin</span><span class="line-through decoration-red-400 text-red-700">{{ $s->quote }}</span></p>
                            <p class="break-words"><span class="text-xs text-slate-400 block">Önerilen</span><span class="bg-emerald-50 text-emerald-800 rounded px-1">{{ $s->suggested_text }}</span></p>
                        </div>
                    @else
                        <p class="text-sm text-slate-600 italic mt-2 break-words">“{{ $s->quote }}”</p>
                    @endif
                    @if ($s->explanation)
                        <p class="text-sm text-slate-800 mt-1.5 whitespace-pre-line break-words">{{ $s->explanation }}</p>
                    @endif
                    <p class="text-xs text-slate-400 mt-1.5">{{ $s->user?->name }} · {{ $s->sent_at?->translatedFormat('j M Y') ?? $s->created_at->translatedFormat('j M Y') }}</p>
                    @if ($s->author_reply)
                        <div class="mt-2 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700"><span class="text-xs font-medium text-slate-500">Yanıtınız:</span> {{ $s->author_reply }}</div>
                    @endif

                    @if ($isAuthor)
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            @if ($s->readUrl())
                                <a href="{{ $s->readUrl() }}" class="btn-outline btn-sm"><x-heroicon-o-map-pin class="w-4 h-4" /> Metinde göster</a>
                            @endif
                            <form method="POST" action="{{ route('panel.oneriler.cozuldu', $s) }}">
                                @csrf
                                @if ($s->status === 'cozuldu')
                                    <button type="submit" class="btn-outline btn-sm">Yeniden aç</button>
                                @else
                                    <button type="submit" class="btn-dark btn-sm" data-resolve><x-heroicon-o-check class="w-4 h-4" /> Çözüldü</button>
                                @endif
                            </form>
                            <button type="button" class="text-sm text-navy hover:underline" @click="reply = !reply">{{ $s->author_reply ? 'Yanıtı düzenle' : 'Yanıt yaz' }}</button>
                        </div>
                        <form x-show="reply" x-cloak method="POST" action="{{ route('panel.oneriler.yanit', $s) }}" class="mt-2 space-y-2">
                            @csrf
                            <textarea name="author_reply" rows="2" maxlength="1000" class="w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500" placeholder="Ör. düzelttim / bu ifadeyi bilerek kullandım çünkü…">{{ $s->author_reply }}</textarea>
                            <button type="submit" class="btn-dark btn-sm">Yanıtı Kaydet</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if ($meetings->isNotEmpty())
    <section id="gorusmeler" class="card p-4 sm:p-6 mt-5 scroll-mt-24" data-author-meetings>
        <h2 class="font-serif text-lg font-semibold text-slate-900 mb-3">Görüşmeler</h2>
        <ul class="space-y-3">
            @foreach ($meetings as $meeting)
                <li class="rounded-lg border border-violet-100 bg-violet-50/40 p-3 sm:p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-slate-900">{{ $meeting->title }}</div>
                            <div class="text-xs text-slate-600 mt-0.5">{{ $meeting->starts_at->translatedFormat('j F Y, l H:i') }} · {{ $meeting->duration_minutes }} dk · {{ $meeting->organizer?->name }}</div>
                        </div>
                        <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $meeting->statusClasses() }}">{{ $meeting->statusLabel() }}</span>
                    </div>
                    @if ($meeting->agenda)
                        <p class="text-sm text-slate-700 mt-2 whitespace-pre-line"><span class="text-slate-400">Gündem:</span> {{ $meeting->agenda }}</p>
                    @endif
                    @if ($meeting->join_url && $meeting->status === \App\Models\Meeting::STATUS_PLANNED)
                        <a href="{{ $meeting->join_url }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-violet-700 hover:underline"><x-heroicon-o-video-camera class="w-4 h-4" /> Toplantıya katıl</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
