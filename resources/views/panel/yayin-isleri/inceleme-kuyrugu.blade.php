@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

{{--
    İnceleme Kuyruğu (görsel 2.0, Faz I2): 4 özet kartı, sekmeler (Tümü / Yeni Atananlar / Revize
    Dosyalar / Son Tarihi Yaklaşanlar), sıralama, tablo (telefonda kart listesi) ve sağda Filtreler
    paneli (telefonda katlanır). Görseldeki toplu seçim kutuları ve ⋯ menüsü yok: toplu işlem
    tanımlı değil (sahte düğme koymuyoruz). Tür filtresinde bugün Kitap/Sözlük; makale ve dergi
    sayısı Faz I5'te.
--}}

@section('title', 'İnceleme Kuyruğu')

@php
    $hasFilters = $selectedStatuses || $selectedTypes || $q !== '' || $from || $to;
    $baseQuery = array_filter(['sirala' => $sort === 'son-islem' ? null : $sort]);
@endphp

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'clipboard-document-list',
        'title' => 'İnceleme Kuyruğu',
        'subtitle' => 'Şu anda işlem yapmanız gereken eserler. Yeni atananlar ve revize dosyalar önceliklidir.',
    ])

    @if (! $hasAny)
        @include('panel.yayin-isleri._empty', [
            'icon' => 'clipboard-document-list',
            'title' => 'Size atanmış eser yok',
            'text' => 'Süper Admin bir kitabı, makaleyi ya da dergi sayısını size atadığında incelemeniz gereken eserler burada listelenir.',
        ])
    @else
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 mb-6" data-queue-cards>
            @foreach ($cards as [$key, $label, $count, $icon, $tone, $params, $link])
                <a href="{{ route('panel.yayinisleri.inceleme-kuyrugu', $params) }}" class="card card-hover flex items-start gap-3 p-3 sm:p-4 min-w-0">
                    <span class="hidden sm:flex items-center justify-center w-11 h-11 rounded-xl shrink-0 {{ $tone }}">@svg('heroicon-o-'.$icon, 'w-6 h-6')</span>
                    <span class="min-w-0">
                        <span class="block text-2xl font-semibold text-slate-900 tabular-nums leading-tight">{{ $count }}</span>
                        <span class="block text-sm text-slate-700 leading-snug">{{ $label }}</span>
                        <span class="block text-xs text-brand-700 mt-1">{{ $link }} →</span>
                    </span>
                </a>
            @endforeach
        </div>

        <div class="grid grid-cols-1 2xl:grid-cols-[minmax(0,1fr)_18rem] gap-5 items-start">
            {{-- Filtreler (görsel 2.0 sağ panel) — telefonda listenin üstünde katlanır. --}}
            <details class="card 2xl:order-2 group" @if ($hasFilters) open @endif x-data x-init="if (window.matchMedia('(min-width: 1536px)').matches) $el.open = true" data-queue-filters>
                <summary class="flex items-center justify-between gap-2 px-4 py-3 cursor-pointer list-none 2xl:pointer-events-none">
                    <span class="font-serif text-base font-semibold text-slate-900">Filtreler</span>
                    <span class="flex items-center gap-3">
                        @if ($hasFilters)
                            <a href="{{ route('panel.yayinisleri.inceleme-kuyrugu') }}" class="pointer-events-auto inline-flex items-center gap-1 text-xs text-slate-500 hover:text-slate-900"><x-heroicon-o-arrow-path class="w-3.5 h-3.5" /> Filtreleri Temizle</a>
                        @endif
                        <x-heroicon-o-chevron-down class="w-4 h-4 text-slate-400 transition-transform group-open:rotate-180 2xl:hidden" />
                    </span>
                </summary>
                <form method="GET" class="px-4 pb-4 space-y-4 border-t border-slate-100 pt-4">
                    @if ($sort !== 'son-islem') <input type="hidden" name="sirala" value="{{ $sort }}"> @endif
                    <label class="block">
                        <span class="block text-sm font-medium text-slate-700 mb-1">Arama</span>
                        <input type="search" name="q" value="{{ $q }}" placeholder="Eser adı, yazar…" class="w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                    </label>
                    <fieldset>
                        <legend class="text-sm font-medium text-slate-700 mb-1.5">Durum</legend>
                        @foreach ($statusFilters as $key => $filter)
                            <label class="flex items-center justify-between gap-2 py-1 text-sm text-slate-700">
                                <span class="flex items-center gap-2"><input type="checkbox" name="durum[]" value="{{ $key }}" @checked(in_array($key, $selectedStatuses, true)) class="rounded border-slate-300 text-slate-900 focus:ring-slate-500"> {{ $filter['label'] }}</span>
                                <span class="text-xs text-slate-400 tabular-nums">({{ $filter['count'] }})</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-medium text-slate-700 mb-1.5">Tür</legend>
                        @foreach ($typeFilters as $key => $filter)
                            <label class="flex items-center justify-between gap-2 py-1 text-sm text-slate-700">
                                <span class="flex items-center gap-2"><input type="checkbox" name="tur[]" value="{{ $key }}" @checked(in_array($key, $selectedTypes, true)) class="rounded border-slate-300 text-slate-900 focus:ring-slate-500"> {{ $filter['label'] }}</span>
                                <span class="text-xs text-slate-400 tabular-nums">({{ $filter['count'] }})</span>
                            </label>
                        @endforeach
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-medium text-slate-700 mb-1.5">Son tarih aralığı</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="date" name="baslangic" value="{{ $from }}" aria-label="Başlangıç tarihi" class="w-full min-w-0 rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                            <input type="date" name="bitis" value="{{ $to }}" aria-label="Bitiş tarihi" class="w-full min-w-0 rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                    </fieldset>
                    <button type="submit" class="btn-dark w-full justify-center">Filtrele</button>
                </form>
                <div class="mx-4 mb-4 rounded-lg bg-amber-50 border border-amber-100 px-3 py-2.5 text-xs text-amber-900 flex gap-2">
                    <x-heroicon-o-light-bulb class="w-4 h-4 shrink-0 text-amber-600" />
                    <p><span class="font-semibold">İpucu:</span> Önce son tarihi yaklaşan eserleri tamamlamaya odaklanın.</p>
                </div>
            </details>

            <div class="card overflow-hidden 2xl:order-1 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-2 sm:px-4">
                    <nav aria-label="Kuyruk sekmeleri" class="flex gap-1 overflow-x-auto -mb-px max-w-full">
                        @foreach ($tabs as $key => $t)
                            <a href="{{ route('panel.yayinisleri.inceleme-kuyrugu', array_filter(['sekme' => $key === 'tumu' ? null : $key, ...$baseQuery])) }}"
                                @class(['shrink-0 whitespace-nowrap px-2.5 py-3 text-sm border-b-2 transition-colors',
                                    'border-slate-900 text-slate-900 font-medium' => $tab === $key,
                                    'border-transparent text-slate-500 hover:text-slate-900' => $tab !== $key])
                                @if ($tab === $key) aria-current="page" @endif>{{ $t['label'] }} ({{ $t['count'] }})</a>
                        @endforeach
                    </nav>
                    <form method="GET" class="py-2">
                        @if ($tab && $tab !== 'tumu') <input type="hidden" name="sekme" value="{{ $tab }}"> @endif
                        @foreach ($selectedStatuses as $s) <input type="hidden" name="durum[]" value="{{ $s }}"> @endforeach
                        @foreach ($selectedTypes as $s) <input type="hidden" name="tur[]" value="{{ $s }}"> @endforeach
                        @if ($q !== '') <input type="hidden" name="q" value="{{ $q }}"> @endif
                        <select name="sirala" aria-label="Sıralama" onchange="this.form.requestSubmit()" class="rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                            <option value="son-islem" @selected($sort === 'son-islem')>Son işlem tarihi (en yeni)</option>
                            <option value="son-tarih" @selected($sort === 'son-tarih')>Son tarih (en yakın)</option>
                            <option value="atanma" @selected($sort === 'atanma')>Atanma tarihi (en yeni)</option>
                        </select>
                    </form>
                </div>

                @if ($books->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-500">Bu görünümde eser yok.</p>
                @else
                    <div class="hidden lg:block overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-slate-100 text-left text-xs text-slate-400">
                                    <th class="px-4 py-2.5 font-medium">Eser</th>
                                    <th class="px-3 py-2.5 font-medium">Tür</th>
                                    <th class="px-3 py-2.5 font-medium">Yazar</th>
                                    <th class="px-3 py-2.5 font-medium">Son İşlem</th>
                                    <th class="px-3 py-2.5 font-medium">Son Tarih</th>
                                    <th class="px-3 py-2.5 font-medium">Durum</th>
                                    <th class="px-4 py-2.5 font-medium text-right">İşlemler</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($books as $book)
                                    @include('panel.yayin-isleri._eser-row', ['book' => $book, 'mode' => 'kuyruk', 'layout' => 'table'])
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <ul class="lg:hidden divide-y divide-slate-100">
                        @foreach ($books as $book)
                            @include('panel.yayin-isleri._eser-row', ['book' => $book, 'mode' => 'kuyruk', 'layout' => 'card'])
                        @endforeach
                    </ul>
                @endif

                <div class="flex items-center justify-between gap-3 flex-wrap px-4 py-3 border-t border-slate-100 text-sm text-slate-500">
                    <span>{{ $books->total() }} eserden {{ $books->firstItem() ?? 0 }}–{{ $books->lastItem() ?? 0 }} arası gösteriliyor.</span>
                    {{ $books->links() }}
                </div>
            </div>
        </div>
    @endif
@endsection
