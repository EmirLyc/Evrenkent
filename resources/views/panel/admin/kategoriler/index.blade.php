@extends('layouts.admin-panel')

{{--
    Platform Yönetimi › Kategoriler (12.10.2026 revizesi, Faz I3 — görsel 11.1): üç sütun (1. Temel →
    2. Seviye → 3. Seviye) + seçili kategorinin detay kartı. Seçim URL'de (?l1=&l2=&l3=). Telefonda adım
    adım: yalnız sıradaki seviyenin sütunu görünür, üstte geri bağlantısı. Silme yerine Pasife Al.
--}}

@section('title', 'Kategoriler')

@php
    $palette = ['bg-sky-50 text-sky-700', 'bg-amber-50 text-amber-700', 'bg-rose-50 text-rose-700', 'bg-emerald-50 text-emerald-700', 'bg-indigo-50 text-indigo-700', 'bg-orange-50 text-orange-700', 'bg-violet-50 text-violet-700', 'bg-teal-50 text-teal-700'];
    $icons = [1 => 'squares-2x2', 2 => 'folder', 3 => 'document-text'];
    $selectedIds = array_filter([1 => $l1?->id, 2 => $l2?->id, 3 => $l3?->id]);
    $urlFor = function (\App\Models\Category $c) use ($l1, $l2) {
        return route('panel.adminpanel.kategoriler.index', match ($c->level) {
            1 => ['l1' => $c->id],
            2 => ['l1' => $l1?->id, 'l2' => $c->id],
            default => ['l1' => $l1?->id, 'l2' => $l2?->id, 'l3' => $c->id],
        });
    };
    $parents = [1 => null, 2 => $l1, 3 => $l2];
    $subtitles = [
        1 => $rootCount.' kategori',
        2 => $l1 ? $l1->name.' ('.$columns[2]->count().' kategori)' : 'Önce bir temel kategori seçin',
        3 => $l2 ? $l2->name.' ('.$columns[3]->count().' kategori)' : 'Önce bir 2. seviye kategori seçin',
    ];
    $back = match ($step) {
        2 => [route('panel.adminpanel.kategoriler.index'), 'Temel Kategoriler'],
        3 => [route('panel.adminpanel.kategoriler.index', ['l1' => $l1?->id]), $l1?->name],
        default => null,
    };
@endphp

@section('content')
    <nav aria-label="Konum" class="flex items-center gap-1.5 text-sm text-slate-500 mb-4">
        <span>Platform Yönetimi</span>
        <x-heroicon-o-chevron-right class="w-3.5 h-3.5" />
        <span class="font-medium text-slate-900">Kategoriler</span>
    </nav>

    <div class="flex items-start justify-between gap-3 flex-wrap mb-5">
        <div class="flex items-start gap-3 min-w-0">
            <span class="hidden sm:flex w-12 h-12 items-center justify-center rounded-lg bg-amber-50 text-amber-700 shrink-0">
                <x-heroicon-o-rectangle-group class="w-6 h-6" />
            </span>
            <div class="min-w-0">
                <h1 class="font-serif text-2xl font-semibold text-slate-900">Kategoriler</h1>
                <p class="text-sm text-slate-500 mt-1">Kitap, dergi ve sözlükler için kategori hiyerarşisini yönetin.</p>
            </div>
        </div>
        <a href="{{ route('panel.adminpanel.kategoriler.yeni') }}" class="btn-dark btn-sm">
            <x-heroicon-o-plus class="w-4 h-4" /> Yeni Temel Kategori
        </a>
    </div>

    @if ($errors->any())
        <div class="mb-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
        </div>
    @endif

    @if ($back)
        <a href="{{ $back[0] }}" class="lg:hidden inline-flex items-center gap-1.5 text-sm text-slate-600 mb-3" data-step-back>
            <x-heroicon-o-arrow-left class="w-4 h-4" /> {{ $back[1] }}
        </a>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start" data-category-columns>
        @foreach ([1, 2, 3] as $level)
            <div @class(['space-y-4', 'hidden lg:block' => $level !== $step]) data-column="{{ $level }}">
                <section class="card">
                    <header class="flex items-start justify-between gap-3 px-4 pt-4 pb-3 border-b border-slate-100">
                        <div class="min-w-0">
                            <h2 class="font-serif text-lg font-semibold text-slate-900">{{ $level }}. {{ $level === 1 ? 'Temel Kategoriler' : 'Seviye Kategoriler' }}</h2>
                            <p class="text-sm text-slate-500 truncate">{{ $subtitles[$level] }}</p>
                        </div>
                        @if ($level === 1 || $parents[$level])
                            <a href="{{ route('panel.adminpanel.kategoriler.yeni', $parents[$level] ? ['parent' => $parents[$level]->id] : []) }}"
                                class="flex w-9 h-9 items-center justify-center rounded-md border border-slate-200 text-slate-700 hover:bg-slate-50 shrink-0"
                                aria-label="{{ $level === 1 ? 'Yeni temel kategori' : $parents[$level]->name.' altına kategori ekle' }}">
                                <x-heroicon-o-plus class="w-4 h-4" />
                            </a>
                        @endif
                    </header>
                    <ul class="p-2 space-y-1">
                        @forelse ($columns[$level] as $category)
                            @php
                                $active = ($selectedIds[$level] ?? null) === $category->id;
                                $count = $level < 3 ? $category->children_count : $category->books_count + $category->articles_count;
                                $countLabel = $level < 3 ? 'alt kategori' : 'yayın';
                            @endphp
                            <li @class(['flex items-center gap-2 rounded-lg pr-1', 'bg-sky-50 ring-1 ring-inset ring-sky-200' => $active, 'hover:bg-slate-50' => ! $active]) data-category="{{ $category->id }}">
                                <a href="{{ $urlFor($category) }}" class="flex flex-1 min-w-0 items-center gap-3 px-2 py-2" @if ($active) aria-current="true" @endif>
                                    <span class="flex w-9 h-9 items-center justify-center rounded-md shrink-0 {{ $level === 1 ? $palette[$category->id % count($palette)] : 'bg-slate-50 text-slate-500' }}">
                                        <x-dynamic-component :component="'heroicon-o-'.$icons[$level]" class="w-5 h-5" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span @class(['block truncate text-sm', 'font-semibold text-slate-900' => $category->is_active, 'text-slate-400 line-through decoration-slate-300' => ! $category->is_active])>{{ $category->name }}</span>
                                        @unless ($category->is_active)
                                            <span class="text-[11px] text-slate-400">Pasif</span>
                                        @endunless
                                    </span>
                                    <span class="text-sm text-slate-500 tabular-nums" title="{{ $count }} {{ $countLabel }}">{{ $count }}</span>
                                    <x-heroicon-o-chevron-right class="w-4 h-4 text-slate-400 shrink-0" />
                                </a>
                                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                                    <button type="button" @click="open = !open" class="flex w-8 h-8 items-center justify-center rounded-md text-slate-500 hover:bg-white" aria-label="&quot;{{ $category->name }}&quot; işlemleri" :aria-expanded="open">
                                        <x-heroicon-o-ellipsis-vertical class="w-5 h-5" />
                                    </button>
                                    <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-30 mt-1 w-52 card py-1 shadow-lg text-sm">
                                        <a href="{{ route('panel.adminpanel.kategoriler.duzenle', $category) }}" class="flex items-center gap-2 px-3 py-2 text-slate-700 hover:bg-slate-50"><x-heroicon-o-pencil class="w-4 h-4 text-slate-400" /> Düzenle</a>
                                        @if ($category->canHaveChildren())
                                            <a href="{{ route('panel.adminpanel.kategoriler.yeni', ['parent' => $category->id]) }}" class="flex items-center gap-2 px-3 py-2 text-slate-700 hover:bg-slate-50"><x-heroicon-o-plus class="w-4 h-4 text-slate-400" /> Alt Kategori Ekle</a>
                                        @endif
                                        <form method="POST" action="{{ route('panel.adminpanel.kategoriler.durum', $category) }}">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-left {{ $category->is_active ? 'text-red-600 hover:bg-red-50' : 'text-emerald-700 hover:bg-emerald-50' }}">
                                                <x-heroicon-o-power class="w-4 h-4" /> {{ $category->is_active ? 'Pasife Al' : 'Aktif Et' }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </li>
                        @empty
                            <li class="px-3 py-6 text-center text-sm text-slate-400">
                                {{ $level === 1 || $parents[$level] ? 'Bu seviyede kategori yok.' : 'Soldan bir kategori seçin.' }}
                            </li>
                        @endforelse
                    </ul>
                </section>

                {{-- Detay kartı 3. sütunun altında (görsel 11.1); telefonda seçili adımın altında. --}}
                @if ($selected && ($level === 3 || $level === $step))
                    <section @class(['card p-4', 'lg:hidden' => $level !== 3, 'hidden lg:block' => $level === 3 && $step !== 3]) x-data="{ tab: @js($tab) }" data-category-detail>
                        <div class="flex items-start gap-3">
                            <span class="flex w-10 h-10 items-center justify-center rounded-md bg-amber-50 text-amber-700 shrink-0"><x-heroicon-o-folder class="w-5 h-5" /></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-serif text-lg font-semibold text-slate-900">{{ $selected->name }}</h3>
                                    <span class="rounded px-1.5 py-0.5 text-xs font-medium {{ $selected->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $selected->is_active ? 'Aktif' : 'Pasif' }}</span>
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5">{{ $selected->path(' > ') }}</p>
                            </div>
                            <a href="{{ route('panel.adminpanel.kategoriler.duzenle', $selected) }}" class="btn-outline btn-sm shrink-0"><x-heroicon-o-pencil class="w-4 h-4" /> Düzenle</a>
                        </div>

                        <div class="flex gap-4 border-b border-slate-200 mt-4 text-sm">
                            <button type="button" @click="tab = 'genel'" :class="tab === 'genel' ? 'border-slate-900 text-slate-900 font-medium' : 'border-transparent text-slate-500'" class="pb-2 border-b-2 -mb-px">Genel Bilgiler</button>
                            <button type="button" @click="tab = 'yayinlar'" :class="tab === 'yayinlar' ? 'border-slate-900 text-slate-900 font-medium' : 'border-transparent text-slate-500'" class="pb-2 border-b-2 -mb-px">İlişkili Yayınlar</button>
                        </div>

                        <dl x-show="tab === 'genel'" class="mt-3 grid grid-cols-[7.5rem_minmax(0,1fr)] gap-x-3 gap-y-3 text-sm">
                            <dt class="text-slate-500">Açıklama</dt>
                            <dd class="text-slate-700">{{ $selected->description ?: '—' }}</dd>
                            <dt class="text-slate-500">Toplam Yayın</dt>
                            <dd class="text-slate-700" data-total>{{ $detail['books'] + $detail['dictionaries'] + $detail['articles'] }} ({{ $detail['books'] }} kitap · {{ $detail['articles'] }} makale · {{ $detail['dictionaries'] }} sözlük)</dd>
                            <dt class="text-slate-500">Durum</dt>
                            <dd><span class="rounded px-1.5 py-0.5 text-xs font-medium {{ $selected->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $selected->is_active ? 'Aktif' : 'Pasif' }}</span></dd>
                            <dt class="text-slate-500">Sıra Numarası</dt>
                            <dd class="flex items-center gap-2">
                                @php $position = \App\Models\Category::where('parent_id', $selected->parent_id)->ordered()->pluck('id')->search($selected->id) + 1; @endphp
                                <span class="tabular-nums w-6">{{ $position }}</span>
                                @foreach (['yukari' => 'chevron-up', 'asagi' => 'chevron-down'] as $dir => $icon)
                                    <form method="POST" action="{{ route('panel.adminpanel.kategoriler.sira', $selected) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="yon" value="{{ $dir }}">
                                        <button type="submit" class="flex w-7 h-7 items-center justify-center rounded border border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-40"
                                            @disabled(($dir === 'yukari' && $position === 1) || ($dir === 'asagi' && $position === $detail['siblingCount']))
                                            aria-label="{{ $dir === 'yukari' ? 'Yukarı taşı' : 'Aşağı taşı' }}">
                                            <x-dynamic-component :component="'heroicon-o-'.$icon" class="w-4 h-4" />
                                        </button>
                                    </form>
                                @endforeach
                            </dd>
                            <dt class="text-slate-500">Oluşturulma</dt>
                            <dd class="text-slate-700">{{ $selected->created_at?->translatedFormat('j M Y H:i') }}</dd>
                            <dt class="text-slate-500">Son Güncelleme</dt>
                            <dd class="text-slate-700">{{ $selected->updated_at?->translatedFormat('j M Y H:i') }}{{ $selected->editor ? ' ('.$selected->editor->name.')' : '' }}</dd>
                        </dl>

                        <ul x-show="tab === 'yayinlar'" x-cloak class="mt-3 divide-y divide-slate-100 text-sm">
                            @forelse ($detail['recent'] as $book)
                                <li class="py-2 flex items-center justify-between gap-2">
                                    <a href="{{ route('panel.adminpanel.kitaplar.duzenle', $book) }}" class="min-w-0 truncate text-slate-800 hover:underline">{{ $book->title }}</a>
                                    <span class="text-xs text-slate-400 shrink-0">{{ $book->author?->name }}</span>
                                </li>
                            @empty
                                <li class="py-4 text-center text-slate-400">Bu kategoride (alt kategoriler dahil) kitap ya da sözlük yok.</li>
                            @endforelse
                        </ul>

                        <div class="mt-4 rounded-lg bg-slate-50 p-3 flex flex-col sm:flex-row sm:items-center gap-3">
                            <form method="POST" action="{{ route('panel.adminpanel.kategoriler.durum', $selected) }}">
                                @csrf @method('PATCH')
                                @if ($selected->is_active)
                                    <button type="submit" class="btn-sm whitespace-nowrap inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-white px-3 text-red-600 hover:bg-red-50" data-deactivate><x-heroicon-o-power class="w-4 h-4" /> Pasife Al</button>
                                @else
                                    <button type="submit" class="btn-sm whitespace-nowrap inline-flex items-center gap-1.5 rounded-md border border-emerald-200 bg-white px-3 text-emerald-700 hover:bg-emerald-50"><x-heroicon-o-power class="w-4 h-4" /> Aktif Et</button>
                                @endif
                            </form>
                            <p class="text-xs text-slate-500">{{ $selected->is_active ? 'Bu kategori yeni yayın seçimlerinde gösterilmez, mevcut yayınlarla ilişkisi korunur.' : 'Pasif: yeni seçimlerde görünmüyor; mevcut bağlar duruyor.' }}</p>
                        </div>
                    </section>
                @endif
            </div>
        @endforeach
    </div>
@endsection
