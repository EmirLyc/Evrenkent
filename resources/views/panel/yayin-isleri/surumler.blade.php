@extends('layouts.admin-panel', $panel ? ['panel' => $panel] : [])

{{--
    "Önceki sürümle karşılaştır" (Faz I4): yazarın iki gönderimi arasındaki sade fark — bölüm
    bazında eklenen (yeşil) ve silinen (kırmızı, üstü çizili) satırlar; değişmeyen bölümler kapalı.
--}}

@section('title', 'Sürümler — '.$book->title)

@section('content')
    <a href="{{ $backUrl }}" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900 mb-4">
        <x-heroicon-o-arrow-left class="w-4 h-4" /> {{ $book->title }}
    </a>

    @include('panel.yayin-isleri._header', [
        'icon' => 'document-duplicate',
        'title' => 'Sürüm Karşılaştırma',
        'subtitle' => $book->title.' — yazarın gönderimleri arasındaki değişiklikler (metni yalnız yazar değiştirir).',
    ])

    @if ($revisions->count() < 2)
        <div class="card p-8 text-center" data-no-diff>
            <x-heroicon-o-document-duplicate class="w-10 h-10 text-slate-300 mx-auto" />
            <h2 class="font-serif text-lg font-semibold text-slate-900 mt-3">Karşılaştırılacak önceki sürüm yok</h2>
            <p class="text-sm text-slate-500 mt-1">Yazar her "Yayınevine Gönder"de bir sürüm oluşur. {{ $revisions->count() === 1 ? 'Şu an yalnız 1. sürüm var; yazar revizyondan sonra yeniden gönderdiğinde fark burada görünür.' : '' }}</p>
        </div>
    @else
        <form method="GET" class="card p-4 mb-4 flex flex-wrap items-end gap-3">
            <label class="block">
                <span class="block text-xs text-slate-500 mb-1">Önceki sürüm</span>
                <select name="eski" class="rounded-md border-slate-300 text-sm">
                    @foreach ($revisions as $r)
                        <option value="{{ $r->number }}" @selected($old?->number === $r->number)>{{ $r->number }}. sürüm · {{ $r->created_at->translatedFormat('j M Y H:i') }}</option>
                    @endforeach
                </select>
            </label>
            <x-heroicon-o-arrow-right class="w-4 h-4 text-slate-400 mb-2.5" />
            <label class="block">
                <span class="block text-xs text-slate-500 mb-1">Yeni sürüm</span>
                <select name="yeni" class="rounded-md border-slate-300 text-sm">
                    @foreach ($revisions as $r)
                        <option value="{{ $r->number }}" @selected($new?->number === $r->number)>{{ $r->number }}. sürüm · {{ $r->created_at->translatedFormat('j M Y H:i') }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn-outline btn-sm">Karşılaştır</button>
        </form>

        @if ($diff !== null)
            @php
                $changed = collect($diff)->where('changed', true);
            @endphp
            <p class="text-sm text-slate-600 mb-3" data-diff-summary>
                {{ $old->number }}. sürüm → {{ $new->number }}. sürüm:
                <span class="text-emerald-700 font-medium">+{{ collect($diff)->sum('added') }} satır</span> ·
                <span class="text-red-700 font-medium">−{{ collect($diff)->sum('removed') }} satır</span> ·
                {{ $changed->count() }} bölümde değişiklik
            </p>
            <div class="space-y-3">
                @foreach ($diff as $chapter)
                    <details class="card overflow-hidden" @if ($chapter['changed']) open @endif data-diff-chapter>
                        <summary class="flex items-center justify-between gap-3 px-4 py-3 cursor-pointer">
                            <span class="font-medium text-slate-900 min-w-0 truncate">{{ $chapter['title'] }}</span>
                            <span class="text-xs shrink-0">
                                @switch($chapter['status'])
                                    @case('yeni') <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-700">Yeni bölüm</span> @break
                                    @case('silindi') <span class="rounded bg-red-50 px-1.5 py-0.5 text-red-700">Bölüm silindi</span> @break
                                    @case('ayni') <span class="text-slate-400">Değişiklik yok</span> @break
                                    @default <span class="text-emerald-700">+{{ $chapter['added'] }}</span> <span class="text-red-700">−{{ $chapter['removed'] }}</span>
                                @endswitch
                            </span>
                        </summary>
                        @if ($chapter['changed'])
                            <div class="border-t border-slate-100 font-reading text-[15px] leading-relaxed">
                                @foreach ($chapter['lines'] as $line)
                                    @if ($line['type'] === 'add')
                                        <div class="flex gap-2 px-4 py-1 bg-emerald-50 text-emerald-900" data-line="add"><span class="select-none text-emerald-600 font-sans">+</span><span class="min-w-0 break-words">{{ $line['text'] }}</span></div>
                                    @elseif ($line['type'] === 'del')
                                        <div class="flex gap-2 px-4 py-1 bg-red-50 text-red-900" data-line="del"><span class="select-none text-red-600 font-sans">−</span><span class="min-w-0 break-words line-through decoration-red-300">{{ $line['text'] }}</span></div>
                                    @elseif ($line['type'] === 'gap')
                                        <div class="px-4 py-1 text-xs font-sans text-slate-400 bg-slate-50">{{ $line['text'] }}</div>
                                    @else
                                        <div class="flex gap-2 px-4 py-1 text-slate-500"><span class="select-none font-sans">&nbsp;</span><span class="min-w-0 break-words line-clamp-2">{{ $line['text'] }}</span></div>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </details>
                @endforeach
            </div>
        @endif
    @endif
@endsection
