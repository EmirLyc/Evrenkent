@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

{{--
    Sorumlu Olduğum Eserler (görsel 3.0, Faz I2): Aktif / Yayınlanmış sekmeleri, 4 özet kartı,
    arama + Süreç + Yazar + Sıralama, tablo (telefonda kart listesi). Görseldeki ızgara görünümü
    ve toplu seçim yok (liste yeterli; toplu işlem tanımlı değil).
--}}

@section('title', 'Sorumlu Olduğum Eserler')

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'document-text',
        'title' => 'Sorumlu Olduğum Eserler',
        'subtitle' => 'Size atanmış tüm eserleri ve yayın süreçlerini buradan takip edebilirsiniz.',
    ])

    {{-- Word: "iki üst başlık: Aktif eserler ve Yayınlanmış eserler". --}}
    <nav aria-label="Eser durumu" class="-mx-4 sm:mx-0 mb-6 border-b border-slate-200">
        <div class="flex gap-1 overflow-x-auto px-4 sm:px-0">
            @foreach (['aktif' => 'Aktif Eserler', 'yayinlanmis' => 'Yayınlanmış Eserler'] as $key => $label)
                <a href="{{ route('panel.yayinisleri.eserlerim', $key === 'aktif' ? [] : ['sekme' => $key]) }}"
                    @if ($tab === $key) aria-current="page" @endif
                    @class([
                        'shrink-0 whitespace-nowrap inline-flex items-center gap-2 px-3 py-2 text-sm border-b-2 -mb-px transition-colors',
                        'border-brand-500 text-brand-800 font-medium' => $tab === $key,
                        'border-transparent text-slate-500 hover:text-slate-900' => $tab !== $key,
                    ])>{{ $label }} <span @class(['rounded px-1.5 text-xs tabular-nums', 'bg-sky-100 text-sky-800' => $key === 'aktif', 'bg-slate-100 text-slate-600' => $key !== 'aktif'])>{{ $counts[$key] }}</span></a>
            @endforeach
        </div>
    </nav>

    @if ($counts['aktif'] + $counts['yayinlanmis'] === 0)
        @include('panel.yayin-isleri._empty', [
            'icon' => 'document-text',
            'title' => $tab === 'aktif' ? 'Size atanmış aktif eser yok' : 'Sorumlu olduğunuz yayınlanmış eser yok',
            'text' => $tab === 'aktif'
                ? 'Bir eser size atandığında burada görünür; nihai onaya gönderdiğiniz eserler de yayımlanana kadar burada kalır.'
                : 'Sorumlusu olduğunuz eserler yayımlandığında burada listelenir.',
        ])
    @else
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 mb-6" data-works-cards>
            @foreach ($cards as [$label, $count, $text, $icon, $tone])
                <div class="card flex items-start gap-3 p-3 sm:p-4 min-w-0">
                    <span class="hidden sm:flex items-center justify-center w-11 h-11 rounded-xl shrink-0 {{ $tone }}">@svg('heroicon-o-'.$icon, 'w-6 h-6')</span>
                    <span class="min-w-0">
                        <span class="block text-2xl font-semibold text-slate-900 tabular-nums leading-tight">{{ $count }}</span>
                        <span class="block text-sm font-medium text-slate-800">{{ $label }}</span>
                        <span class="block text-xs text-slate-500">{{ $text }}</span>
                    </span>
                </div>
            @endforeach
        </div>

        <div class="card overflow-hidden">
            <form method="GET" class="flex flex-wrap items-center gap-2 p-3 sm:p-4 border-b border-slate-100">
                @if ($tab !== 'aktif') <input type="hidden" name="sekme" value="{{ $tab }}"> @endif
                <label class="relative w-full lg:w-72">
                    <span class="sr-only">Ara</span>
                    <x-heroicon-o-magnifying-glass class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input type="search" name="q" value="{{ $q }}" placeholder="Eser adı veya yazar ara…" class="w-full pl-9 rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </label>
                @if ($tab === 'aktif')
                    <select name="surec" aria-label="Süreç" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        <option value="">Süreç (Tümü)</option>
                        @foreach ($stages as $value => $label)
                            <option value="{{ $value }}" @selected($surec === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="yazar" aria-label="Yazar" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                    <option value="">Yazar (Tümü)</option>
                    @foreach ($authors as $author)
                        <option value="{{ $author->id }}" @selected($authorId === $author->id)>{{ $author->name }}</option>
                    @endforeach
                </select>
                <select name="sirala" aria-label="Sıralama" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                    <option value="son-islem" @selected($sort === 'son-islem')>Son işlem tarihi (yeni)</option>
                    <option value="son-tarih" @selected($sort === 'son-tarih')>Son tarih (yakın)</option>
                    <option value="atanma" @selected($sort === 'atanma')>Atanma tarihi (yeni)</option>
                </select>
                <button type="submit" class="btn-outline btn-sm">Filtrele</button>
            </form>

            @if ($books->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">
                    {{ $tab === 'aktif' ? 'Bu görünümde aktif eser yok.' : 'Sorumlu olduğunuz yayınlanmış eser yok.' }}
                </p>
            @else
                <div class="hidden lg:block overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 text-left text-xs text-slate-400">
                                <th class="px-4 py-2.5 font-medium">Eser</th>
                                <th class="px-3 py-2.5 font-medium">Tür</th>
                                <th class="px-3 py-2.5 font-medium">Yazar</th>
                                <th class="px-3 py-2.5 font-medium">Süreç</th>
                                <th class="px-3 py-2.5 font-medium">Son İşlem</th>
                                <th class="px-3 py-2.5 font-medium">Atanma Tarihi</th>
                                <th class="px-4 py-2.5 font-medium text-right">İşlemler</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($books as $book)
                                @include('panel.yayin-isleri._eser-row', ['book' => $book, 'mode' => 'eserlerim', 'layout' => 'table'])
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <ul class="lg:hidden divide-y divide-slate-100">
                    @foreach ($books as $book)
                        @include('panel.yayin-isleri._eser-row', ['book' => $book, 'mode' => 'eserlerim', 'layout' => 'card'])
                    @endforeach
                </ul>
            @endif

            <div class="flex items-center justify-between gap-3 flex-wrap px-4 py-3 border-t border-slate-100 text-sm text-slate-500">
                <span>{{ $books->total() }} eserden {{ $books->firstItem() ?? 0 }}–{{ $books->lastItem() ?? 0 }} arası gösteriliyor.</span>
                {{ $books->links() }}
            </div>
        </div>
    @endif
@endsection
