{{--
    Düzeltme önerileri / yorumlar — inceleme tarafı (mockup 2.1 sağ panel "Notlar (4)", Faz I4).
    Kart: nokta (turuncu düzeltme / mavi yorum), tür, sayfa · bölüm, "seçilen" → "önerilen", açıklama,
    yazan · tarih, durum hapı (Taslak / Açık / Çözüldü), yazarın yanıtı, "Metinde göster".
    Taslaklar "Revizyon Talebini Gönder" ile yazara toplu iletilir; taslak silinebilir.
--}}
@php
    $counts = [
        'tumu' => $suggestions->count(),
        'taslak' => $suggestions->where('status', 'taslak')->count(),
        'acik' => $suggestions->where('status', 'acik')->count(),
        'cozuldu' => $suggestions->where('status', 'cozuldu')->count(),
    ];
@endphp
<section class="card p-4 sm:p-6" x-data="{ filter: 'tumu' }" data-suggestions>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <h2 class="font-serif text-lg font-semibold text-slate-900">Düzeltme Önerileri ve Notlar <span class="text-slate-400 font-sans text-sm font-normal">({{ $counts['tumu'] }})</span></h2>
        <a href="{{ route('kitaplar.oku', $book) }}" class="text-sm font-medium text-navy hover:underline inline-flex items-center gap-1"><x-heroicon-o-pencil-square class="w-4 h-4" /> Okuma modunda öneri ekle</a>
    </div>

    @if ($suggestions->isEmpty())
        <p class="text-sm text-slate-500">Henüz not yok. Okuma modunda metin seçip <strong>Düzeltme Öner</strong> ya da <strong>Yorum Ekle</strong> deyin; öneriler kaydedilir ve "Revizyon Talebini Gönder" ile yazara toplu iletilir. Eserdeki metni yalnız yazar değiştirir.</p>
    @else
        <div class="flex flex-wrap gap-1.5 mb-4 text-xs" role="tablist">
            @foreach (['tumu' => 'Tümü', 'taslak' => 'Taslak', 'acik' => 'Açık', 'cozuldu' => 'Çözüldü'] as $key => $label)
                <button type="button" class="rounded-full px-3 py-1 ring-1 ring-inset" :class="filter === '{{ $key }}' ? 'bg-navy text-white ring-navy' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50'" @click="filter = '{{ $key }}'">{{ $label }} ({{ $counts[$key] }})</button>
            @endforeach
        </div>
        <ul class="space-y-3">
            @foreach ($suggestions as $s)
                <li class="rounded-lg border border-slate-200 p-3 sm:p-4" x-show="filter === 'tumu' || filter === '{{ $s->status }}'" data-suggestion="{{ $s->id }}" data-status="{{ $s->status }}">
                    <div class="flex items-start gap-2.5">
                        <span class="w-2.5 h-2.5 rounded-full mt-1.5 shrink-0 {{ $s->isCorrection() ? 'bg-orange-400' : 'bg-sky-500' }}"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="rounded px-1.5 py-0.5 font-medium {{ $s->isCorrection() ? 'bg-orange-50 text-orange-800' : 'bg-sky-50 text-sky-800' }}">{{ $s->kindLabel() }}</span>
                                <span class="text-slate-500">{{ $s->page ? 'Sayfa '.$s->page : '' }}{{ $s->page && $s->chapter_title ? ' · ' : '' }}{{ $s->chapter_title }}</span>
                                <span class="ml-auto inline-flex items-center rounded-full px-2 py-0.5 font-medium ring-1 ring-inset {{ $s->statusClasses() }}">{{ $s->statusLabel() }}</span>
                            </div>
                            @if ($s->isCorrection())
                                <p class="text-sm text-slate-800 mt-1.5 break-words">
                                    <span class="line-through decoration-red-400 text-red-700">“{{ \Illuminate\Support\Str::limit($s->quote, 160) }}”</span>
                                    <span class="text-slate-400">→</span>
                                    <span class="bg-emerald-50 text-emerald-800 rounded px-1">“{{ $s->suggested_text }}”</span>
                                </p>
                            @else
                                <p class="text-sm text-slate-600 italic mt-1.5 break-words">“{{ \Illuminate\Support\Str::limit($s->quote, 200) }}”</p>
                            @endif
                            @if ($s->explanation)
                                <p class="text-sm text-slate-700 mt-1 whitespace-pre-line break-words">{{ $s->explanation }}</p>
                            @endif
                            <p class="text-xs text-slate-400 mt-1.5">{{ $s->user?->name }} · {{ $s->created_at->translatedFormat('j M Y, H:i') }}@if ($s->resolved_at) · çözüldü {{ $s->resolved_at->translatedFormat('j M') }}@endif</p>
                            @if ($s->author_reply)
                                <div class="mt-2 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700"><span class="text-xs font-medium text-slate-500">Yazarın yanıtı:</span> {{ $s->author_reply }}</div>
                            @endif
                            <div class="mt-2 flex flex-wrap items-center gap-3 text-sm">
                                @if ($s->readUrl())
                                    <a href="{{ $s->readUrl() }}" class="text-navy hover:underline inline-flex items-center gap-1"><x-heroicon-o-arrow-top-right-on-square class="w-4 h-4" /> Metinde göster</a>
                                @endif
                                @if ($canEdit && $s->status === 'taslak')
                                    <form method="POST" action="{{ route('panel.oneriler.destroy', $s) }}" onsubmit="return confirm('Bu taslak öneri silinsin mi?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline">Sil</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
