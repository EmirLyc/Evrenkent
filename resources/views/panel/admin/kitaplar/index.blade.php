@extends('layouts.admin-panel')

{{--
    Kitaplar (12.10.2026 revizesi, Faz I2 — görsel 3.0 / 3.1 / 3.2): üç üst başlık, seçili başlığın
    alt aşama kartları, filtreler, tablo (telefonda kart listesi), ⋮ menü, Sorumlu Ata / Değiştir ve
    Yayın Planı pencereleri. Görseldeki "sayfa boyutu" seçicisi yok (sayfa 20 kayıt). Sözlükler kendi
    tasarımına (Faz I5) kadar sozlukler.blade.php'de.
--}}

@section('title', 'Kitaplar')

@php
    $tabStyles = [
        'hazirlik' => ['icon' => 'clipboard-document-list', 'text' => 'İnceleme ve revizyon sürecindeki kitaplar', 'badge' => 'bg-orange-100 text-orange-800'],
        'yayina-hazir' => ['icon' => 'check-badge', 'text' => 'Onaylanmış, yayın tarihini bekleyen kitaplar', 'badge' => 'bg-emerald-100 text-emerald-800'],
        'yayinlanmis' => ['icon' => 'globe-alt', 'text' => 'Okurların erişimine açık olan kitaplar', 'badge' => 'bg-slate-200 text-slate-700'],
    ];
    $stageOptions = match ($sekme) {
        'hazirlik' => ['ilk_degerlendirme' => 'İlk Değerlendirme Bekliyor', 'incelemede' => 'İncelemede', 'revizyonda' => 'Revizyonda', 'nihai_onayda' => 'Nihai Onayda'],
        'yayina-hazir' => ['yayina_hazir' => 'Yayına Hazır', 'planlandi' => 'Planlandı'],
        default => [],
    };
    $fmt = fn ($date) => $date ? $date->translatedFormat('j M Y') : null;
    $filterUrl = fn (array $params) => route('panel.adminpanel.kitaplar.index', array_filter([
        'sekme' => $sekme, 'q' => $q, 'durum' => $durum, 'sorumlu' => $sorumlu, 'kategori' => $kategori ?: null, 'sirala' => $sirala, ...$params,
    ], fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <x-admin-subnav group="kitaplar" />

    <div x-data="{
            book: null,
            search: '',
            show(book, modal) { this.book = book; this.search = ''; this.$dispatch('open-modal', modal); },
        }">

        <div class="flex items-start justify-between gap-3 flex-wrap mb-6">
            <div class="min-w-0">
                <h1 class="font-serif text-2xl font-semibold text-slate-900">Kitaplar</h1>
                <p class="text-sm text-slate-500 mt-1">Evrenkent'teki tüm kitapları yönetin, yayın süreçlerini takip edin.</p>
            </div>
            <a href="{{ route('panel.adminpanel.kitaplar.yeni') }}" class="btn-dark btn-sm">
                <x-heroicon-o-plus class="w-4 h-4" /> Yeni Kitap Ekle
            </a>
        </div>

        @if ($errors->any())
            <div class="mb-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
            </div>
        @endif

        {{-- Üç üst başlık (görsel 3.0: ikon + başlık + sayaç + açıklama). Telefonda alt alta. --}}
        <nav aria-label="Kitap başlıkları" class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4" data-book-tabs>
            @foreach ($tabStyles as $key => $style)
                @php($active = $sekme === $key)
                <a href="{{ route('panel.adminpanel.kitaplar.index', $key === 'hazirlik' ? [] : ['sekme' => $key]) }}"
                    @if ($active) aria-current="page" @endif
                    @class([
                        'flex items-start gap-3 rounded-xl border p-3 sm:p-4 transition-colors min-w-0',
                        'border-orange-300 bg-orange-50/70' => $active,
                        'border-slate-200 bg-white hover:border-slate-300' => ! $active,
                    ])>
                    <span @class(['flex items-center justify-center w-9 h-9 rounded-lg shrink-0', 'bg-orange-100 text-orange-700' => $active, 'bg-slate-100 text-slate-500' => ! $active])>
                        @svg('heroicon-o-'.$style['icon'], 'w-5 h-5')
                    </span>
                    <span class="min-w-0">
                        <span class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-slate-900">{{ $tabs[$key] }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums {{ $style['badge'] }}">{{ $counts[$key] }}</span>
                        </span>
                        <span class="block text-xs text-slate-500 mt-0.5">{{ $style['text'] }}</span>
                    </span>
                </a>
            @endforeach
        </nav>

        @if (in_array($sekme, ['taslak', 'tum'], true))
            <p class="mb-4 text-sm text-slate-600 bg-slate-50 border border-slate-200 rounded-md px-3 py-2">
                @if ($sekme === 'taslak')
                    Yazarların henüz yayınevine göndermediği taslaklar ({{ $counts['taslak'] }}).
                @else
                    Bütün kitaplarda arama sonuçları. <a href="{{ route('panel.adminpanel.kitaplar.index') }}" class="text-brand-700 hover:underline">Aramayı temizle</a>
                @endif
            </p>
        @endif

        {{-- Seçili başlığın alt aşamaları (görsel 3.1: İncelemede, Revizyonda, Nihai Onayda…) — tıklayınca filtre. --}}
        @if ($stageCards)
            <div class="grid grid-cols-2 {{ count($stageCards) > 2 ? 'lg:grid-cols-4' : 'sm:grid-cols-2 lg:grid-cols-4' }} gap-3 mb-5" data-stage-cards>
                @foreach ($stageCards as $card)
                    @php($selected = $durum === $card['key'])
                    <a href="{{ $filterUrl(['durum' => $selected ? null : $card['key'], 'page' => null]) }}"
                        @class(['card flex items-center gap-3 px-3 py-3 sm:px-4 min-w-0 transition-colors', 'ring-2 ring-brand-400' => $selected, 'hover:bg-slate-50' => ! $selected])>
                        <span class="flex items-center justify-center w-9 h-9 sm:w-10 sm:h-10 rounded-lg shrink-0 {{ $card['tone'] }}">
                            @svg('heroicon-o-'.$card['icon'], 'w-5 h-5')
                        </span>
                        <span class="min-w-0">
                            <span class="block text-xs sm:text-sm text-slate-500 truncate">{{ $card['label'] }}</span>
                            <span class="block text-xl font-semibold text-slate-900 tabular-nums leading-tight">{{ $card['count'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="card overflow-hidden">
            {{-- Filtre satırı (görsel 3.1): arama · Tüm Durumlar · Tüm Sorumlular · Tüm Kategoriler · Sırala --}}
            <form method="GET" class="flex flex-wrap items-center gap-2 p-3 sm:p-4 border-b border-slate-100">
                @if (! in_array($sekme, ['hazirlik', 'tum'], true)) <input type="hidden" name="sekme" value="{{ $sekme }}"> @endif
                <label class="relative w-full lg:w-72">
                    <span class="sr-only">Ara</span>
                    <x-heroicon-o-magnifying-glass class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input type="search" name="q" value="{{ $q }}" placeholder="Kitap adı veya yazar ara…" class="w-full pl-9 rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </label>
                @if ($stageOptions)
                    <select name="durum" aria-label="Durum" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        <option value="">Tüm Durumlar</option>
                        @foreach ($stageOptions as $value => $label)
                            <option value="{{ $value }}" @selected($durum === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                <select name="sorumlu" aria-label="Sorumlu" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                    <option value="">Tüm Sorumlular</option>
                    <option value="yok" @selected($sorumlu === 'yok')>Atanmamış</option>
                    @foreach ($candidates as $candidate)
                        <option value="{{ $candidate->id }}" @selected($sorumlu === (string) $candidate->id)>{{ $candidate->name }}</option>
                    @endforeach
                </select>
                <select name="kategori" aria-label="Kategori" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                    <option value="">Tüm Kategoriler</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($kategori === $category->id)>{{ str_repeat('— ', $category->level - 1) }}{{ $category->name }}</option>
                    @endforeach
                </select>
                <select name="sirala" aria-label="Sırala" class="flex-1 min-w-[9rem] sm:flex-none rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                    <option value="">Sırala: Son güncelleme</option>
                    <option value="inceleme" @selected($sirala === 'inceleme')>İnceleme bitişi</option>
                    <option value="yayin" @selected($sirala === 'yayin')>Yayın tarihi</option>
                    <option value="baslik" @selected($sirala === 'baslik')>Kitap adı</option>
                </select>
                <button type="submit" class="btn-outline btn-sm">Filtrele</button>
                @if ($q !== '' || $durum !== '' || $sorumlu !== '' || $kategori || $sirala !== '')
                    <a href="{{ route('panel.adminpanel.kitaplar.index', in_array($sekme, ['hazirlik', 'tum'], true) ? [] : ['sekme' => $sekme]) }}" class="text-sm text-slate-500 hover:text-slate-900 transition-colors">Temizle</a>
                @endif
            </form>

            {{-- Masaüstü: tablo (görsel 3.1 sütunları). --}}
            <div class="hidden lg:block overflow-x-auto">
                <table class="w-full text-sm" data-books-table>
                    <thead>
                        <tr class="text-left text-[11px] text-slate-400 uppercase tracking-wide">
                            <th rowspan="2" class="px-4 py-2 font-medium align-bottom">Kitap</th>
                            <th rowspan="2" class="px-3 py-2 font-medium align-bottom">Yazar</th>
                            <th rowspan="2" class="hidden 2xl:table-cell px-3 py-2 font-medium align-bottom">Kategori</th>
                            <th rowspan="2" class="px-3 py-2 font-medium align-bottom">Durum</th>
                            <th rowspan="2" class="px-3 py-2 font-medium align-bottom">Sorumlu</th>
                            <th colspan="3" class="px-3 pt-2 pb-1 font-medium text-center border-x border-slate-100">Hatırlatma Tarihleri</th>
                            <th rowspan="2" class="hidden 2xl:table-cell px-3 py-2 font-medium align-bottom">Son Güncelleme</th>
                            <th rowspan="2" class="px-4 py-2 font-medium align-bottom text-right">İşlemler</th>
                        </tr>
                        <tr class="text-left text-[11px] text-slate-400 border-b border-slate-100">
                            <th class="px-2.5 pb-2 font-normal border-l border-slate-100">İnceleme Bitişi</th>
                            <th class="px-2.5 pb-2 font-normal">Yayına Hazır</th>
                            <th class="px-2.5 pb-2 font-normal border-r border-slate-100">Yayın Tarihi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($books as $book)
                            @include('panel.admin.kitaplar._row', ['book' => $book, 'layout' => 'table'])
                        @empty
                            <tr><td colspan="10" class="px-5 py-10 text-center text-sm text-slate-400">Bu başlıkta kitap yok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Telefon / tablet: kart listesi (yatay kaydırma yok). --}}
            <ul class="lg:hidden divide-y divide-slate-100" data-books-cards>
                @forelse ($books as $book)
                    @include('panel.admin.kitaplar._row', ['book' => $book, 'layout' => 'card'])
                @empty
                    <li class="px-5 py-10 text-center text-sm text-slate-400">Bu başlıkta kitap yok.</li>
                @endforelse
            </ul>

            <div class="flex items-center justify-between gap-3 flex-wrap px-4 py-3 border-t border-slate-100 text-sm text-slate-500">
                <span>{{ $books->total() }} kitap gösteriliyor.</span>
                {{ $books->onEachSide(1)->links() }}
            </div>
        </div>

        @include('panel.admin.kitaplar._modals', ['candidates' => $candidates])
    </div>
@endsection
