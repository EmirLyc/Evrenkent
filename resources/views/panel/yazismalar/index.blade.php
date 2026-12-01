@extends($layout, $layoutData)

{{--
    Yazışmalar — mockup 4.0 (Faz I4). Solda eser bazlı yazışma listesi (kapak, karşı taraf, eser,
    son mesaj, zaman, okunmamış rozeti), sağda seçili yazışma. Aynı görünüm Yayın İşleri, Süper
    Admin ve yazar / dergi editörü panelinde kendi düzeniyle açılır (ContentMessageController).
    Telefonda (md altı) önce liste; bir yazışma seçilince yalnız o yazışma ve "← Yazışmalar".
--}}

@section('title', $thread ? 'Yazışmalar — '.$thread['item']->title : 'Yazışmalar')

@section('content')
    @php
        $subtitle = $isEditorialSide
            ? (auth()->user()->hasRole('super_admin')
                ? 'Yazar yazışmalarını salt-okur izleyin; eserlerin sorumlularıyla buradan yazışın.'
                : 'Yazarlarla ve eserlerle ilgili iletişimlerinizi buradan yönetebilirsiniz.')
            : 'Eserlerinizin sorumlusuyla ve makale gönderdiğiniz derginin editörüyle yazışmalarınız.';
        // Telefonda: açıkça seçilmiş bir yazışma varsa liste gizli, yoksa yazışma gizli.
        $listHiddenOnPhone = $thread && $explicit;
    @endphp

    <div class="flex items-start justify-between gap-3 mb-5 {{ $listHiddenOnPhone ? 'hidden md:flex' : 'flex' }}">
        <div class="min-w-0">
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-slate-900 leading-tight">Yazışmalar</h1>
            <p class="text-sm text-slate-500 mt-1">{{ $subtitle }}</p>
        </div>
        @if ($startable->isNotEmpty())
            <div x-data="{ open: false }" class="relative shrink-0" @keydown.escape.window="open = false">
                <button type="button" class="btn-dark btn-sm" @click="open = true" data-new-thread>
                    <x-heroicon-o-plus class="w-4 h-4" /> <span class="hidden sm:inline">Yeni Yazışma</span><span class="sm:hidden">Yeni</span>
                </button>
                <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 p-0 sm:p-4" @click.self="open = false">
                    <div class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-xl shadow-xl p-5 max-h-[85vh] flex flex-col" role="dialog" aria-label="Yeni yazışma">
                        <div class="flex items-center justify-between mb-1">
                            <h2 class="font-serif text-lg font-semibold text-slate-900">Yeni Yazışma</h2>
                            <button type="button" class="p-1 text-slate-400 hover:text-slate-700" @click="open = false" aria-label="Kapat"><x-heroicon-o-x-mark class="w-5 h-5" /></button>
                        </div>
                        <p class="text-xs text-slate-500 mb-3">Yalnız yazışma izniniz olan eserler listelenir.</p>
                        <ul class="overflow-y-auto -mx-2 divide-y divide-slate-100">
                            @foreach ($startable as $option)
                                <li>
                                    <a href="{{ $inboxUrl }}?yazisma={{ $option['key'] }}" class="flex items-center gap-3 px-2 py-2.5 rounded-md hover:bg-slate-50">
                                        @if ($option['item'] instanceof \App\Models\Book)
                                            <x-book-cover :book="$option['item']" class="w-8 h-10 rounded shrink-0" icon-class="w-4 h-4" />
                                        @else
                                            <span class="w-8 h-10 rounded bg-sky-100 text-sky-700 grid place-items-center shrink-0"><x-heroicon-o-newspaper class="w-4 h-4" /></span>
                                        @endif
                                        <span class="text-sm text-slate-800 min-w-0">{{ $option['label'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @if (! $hasThreads && ! $thread)
        <div class="card p-8 text-center">
            <x-heroicon-o-chat-bubble-left-right class="w-10 h-10 text-slate-300 mx-auto" />
            <h2 class="font-serif text-lg font-semibold text-slate-900 mt-3">Henüz yazışma yok</h2>
            <p class="text-sm text-slate-500 mt-1 max-w-md mx-auto">
                @if ($startable->isNotEmpty())
                    Yazışma başlatmak için <strong>Yeni Yazışma</strong>'dan bir eser seçin.
                @elseif (auth()->user()->isEditorialManager())
                    Yazarlarla yalnız size atanmış eserler üzerinden yazışabilirsiniz. Bir eser size atandığında yazışması burada açılır.
                @else
                    Yazışmalar eser bazlıdır: kitabınız bir Yayın İşleri Sorumlusu'na atandığında ya da makaleniz bir dergiye gönderildiğinde burada açılır.
                @endif
            </p>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-[18rem_minmax(0,1fr)] xl:grid-cols-[22rem_minmax(0,1fr)] gap-4 items-start">
            {{-- Liste --}}
            <section class="card p-3 min-w-0 {{ $listHiddenOnPhone ? 'hidden md:block' : '' }}" aria-label="Yazışma listesi" data-thread-list>
                <form method="GET" action="{{ $inboxUrl }}" class="flex gap-2 mb-2">
                    <label class="relative flex-1 min-w-0">
                        <span class="sr-only">Yazışmalarda ara</span>
                        <x-heroicon-o-magnifying-glass class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input type="search" name="q" value="{{ $q }}" placeholder="Yazışmalarda ara…" class="w-full rounded-md border-slate-300 pl-8 text-sm focus:border-slate-500 focus:ring-slate-500">
                    </label>
                    <select name="filtre" onchange="this.form.requestSubmit()" class="rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500 w-28 shrink-0" aria-label="Filtre">
                        <option value="tumu" @selected($filter === 'tumu')>Tümü</option>
                        <option value="okunmamis" @selected($filter === 'okunmamis')>Okunmamış</option>
                        @if ($isEditorialSide)
                            <option value="yazar" @selected($filter === 'yazar')>Yazarlarla</option>
                            <option value="ic" @selected($filter === 'ic')>{{ auth()->user()->hasRole('super_admin') ? 'Sorumlularla' : 'Süper Admin ile' }}</option>
                        @endif
                    </select>
                </form>

                @if ($threads->isEmpty())
                    <p class="text-sm text-slate-500 text-center py-6">Aramanıza uyan yazışma yok.</p>
                @else
                    <ul class="divide-y divide-slate-100 -mx-1 md:max-h-[calc(100vh-16rem)] md:overflow-y-auto">
                        @foreach ($threads as $t)
                            @php
                                $active = $thread && \App\Support\Conversations::key($thread['item'], $thread['channel']) === $t['key'];
                                $last = $t['last'];
                                $when = $last?->created_at;
                                $whenLabel = ! $when ? '' : ($when->isToday() ? $when->format('H:i') : ($when->isYesterday() ? 'Dün' : $when->translatedFormat('j M')));
                                $preview = $last ? ($last->body !== '' ? $last->body : '📎 '.$last->attachment_name) : 'Henüz mesaj yok';
                            @endphp
                            <li>
                                <a href="{{ $inboxUrl }}?{{ http_build_query(array_filter(['yazisma' => $t['key'], 'q' => $q ?: null, 'filtre' => $filter !== 'tumu' ? $filter : null])) }}"
                                   @class(['flex gap-3 px-2 py-3 rounded-md border-l-4 transition-colors', 'border-sky-500 bg-sky-50' => $active, 'border-transparent hover:bg-slate-50' => ! $active])
                                   @if ($active) aria-current="true" @endif data-thread="{{ $t['key'] }}">
                                    @if ($t['item'] instanceof \App\Models\Book)
                                        <x-book-cover :book="$t['item']" class="w-11 h-14 rounded shrink-0" icon-class="w-4 h-4" />
                                    @else
                                        <span class="w-11 h-14 rounded bg-sky-100 text-sky-700 grid place-items-center shrink-0"><x-heroicon-o-newspaper class="w-5 h-5" /></span>
                                    @endif
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center gap-1.5">
                                            <span class="font-semibold text-navy text-sm truncate">{{ \App\Support\Conversations::counterpartName(auth()->user(), $t['item'], $t['channel']) }}</span>
                                            @if ($t['unread'] > 0)
                                                <span class="min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-red-500 text-white text-[10px] leading-[1.1rem] text-center shrink-0" data-unread>{{ $t['unread'] }}</span>
                                            @endif
                                            <span class="ml-auto text-xs text-slate-400 shrink-0">{{ $whenLabel }}</span>
                                        </span>
                                        <span class="block text-[13px] font-semibold text-slate-800 truncate">{{ $t['item']->title }}</span>
                                        <span class="flex items-center gap-1.5">
                                            @if ($t['channel'] === \App\Models\ContentMessage::CHANNEL_INTERNAL)
                                                <span class="text-[10px] font-medium uppercase tracking-wide text-violet-700 bg-violet-50 rounded px-1 shrink-0">İç</span>
                                            @elseif (! $t['writable'] && auth()->user()->hasRole('super_admin'))
                                                <span class="text-[10px] font-medium uppercase tracking-wide text-slate-500 bg-slate-100 rounded px-1 shrink-0">Salt-okur</span>
                                            @endif
                                            <span class="text-xs text-slate-500 truncate">{{ \Illuminate\Support\Str::limit($preview, 60) }}</span>
                                        </span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Seçili yazışma --}}
            @if ($thread)
                <div class="min-w-0 {{ $listHiddenOnPhone ? '' : 'hidden md:block' }}">
                    @include('panel.yazismalar._thread', ['thread' => $thread, 'inboxUrl' => $inboxUrl])
                </div>
            @endif
        </div>
    @endif
@endsection
