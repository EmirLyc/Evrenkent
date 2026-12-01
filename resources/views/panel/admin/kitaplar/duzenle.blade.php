@extends('layouts.admin-panel')

{{--
    Kitap Bilgilerini Düzenle (12.10.2026 revizesi, Faz I3 — görsel 3.1.1–3.1.5). Tek form, beş sekme;
    sekme ?sekme= ile URL'de (kaydedince aynı sekmeye dönülür, doğrulama hatası olan sekme açılır).
    Masaüstünde solda dikey sekme listesi, telefonda üstte yatay kayan sekme çipleri; form tek sütun.
    Eski düzenleme formundaki her alan bir sekmede: Değerlendirme ve İçerik İstatistikleri "Tanıtım
    Bilgileri"nde, kampanya indirimi "Fiyatlandırma"da, gerçekleşen yayın tarihi "Yayın Bilgileri"nde.
--}}

@section('title', 'Kitap Bilgilerini Düzenle')

@use('App\Support\BookDetails')
@use('App\Enums\ContentStatus')

@php
    // Doğrulama hatası olan sekme açılsın (kaydet → hata → aynı sayfa).
    $tab = BookDetails::tabForErrors($errors->keys()) ?? $tab;
    $input ='w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500 disabled:bg-slate-100 disabled:text-slate-500';
    $label = 'block text-sm font-medium text-slate-700 mb-1';
    $hint = 'text-xs text-slate-400 mt-1';
    $err = fn (string $field) => $errors->first($field) ? '<p class="text-sm text-red-600 mt-1">'.e($errors->first($field)).'</p>' : '';
    $tabKeys = array_keys(BookDetails::TABS);
    $kindLabel = $book->isDictionary() ? 'Sözlük' : 'Kitap';
    $selectedCategories = collect(old('categories', $book->categories->pluck('id')->all()))->map(fn ($id) => (int) $id)->all();
    $byLevel = $categoryTree->groupBy('level');
    $isFree = (bool) old('is_free', (float) $book->price === 0.0);
    $coverUrl = $book->cover_image ? \Illuminate\Support\Facades\Storage::disk(config('filesystems.covers_disk'))->url($book->cover_image) : null;
    $date = fn ($value) => $value?->format('Y-m-d');

    // Yayın Durumu kontrol listesi (görsel 3.1.4) — gerçek veriden.
    $editorialDone = in_array($book->status, [ContentStatus::Onaylandi, ContentStatus::Yayinda], true)
        || $book->review_stage === \App\Enums\ReviewStage::NihaiOnayda;
    $checklist = [
        ['Editoryal inceleme', $editorialDone, $editorialDone ? 'Tamamlandı' : 'Devam ediyor'],
        ['ISBN', filled($book->isbn), filled($book->isbn) ? 'Girildi' : 'Bekleniyor'],
        ['Kitap kapağı', filled($book->cover_image), filled($book->cover_image) ? 'Hazır' : 'Bekleniyor'],
        ['Ön okuma', $book->preview_enabled, $book->preview_enabled ? 'Hazır ('.$book->preview_page_count.' sayfa)' : 'Kapalı'],
        ['Fiyatlandırma', (float) $book->price > 0 || ($book->price !== null && (float) $book->price === 0.0 && in_array($book->status, [ContentStatus::Onaylandi, ContentStatus::Yayinda], true)), (float) $book->price > 0 ? 'Tamamlandı' : 'Bekleniyor'],
        ['Nihai yayın onayı', in_array($book->status, [ContentStatus::Onaylandi, ContentStatus::Yayinda], true), match ($book->status) { ContentStatus::Yayinda => 'Yayında', ContentStatus::Onaylandi => 'Verildi', default => 'Bekleniyor' }],
    ];
@endphp

@section('content')
<div x-data="{
        tab: @js($tab),
        tabs: @js($tabKeys),
        go(t) {
            this.tab = t;
            const url = new URL(window.location.href);
            url.searchParams.set('sekme', t);
            history.replaceState(history.state, '', url);
            this.$nextTick(() => document.getElementById('tab-' + t)?.scrollIntoView({ block: 'nearest', inline: 'center' }));
        },
        get prev() { const i = this.tabs.indexOf(this.tab); return i > 0 ? this.tabs[i - 1] : null; },
    }" data-book-details>

    {{-- Breadcrumb (görsel: Kitaplar › Hazırlık Aşamasındaki Kitaplar › Kitap › Sekme) --}}
    <nav aria-label="Konum" class="flex items-center gap-1.5 text-sm text-slate-500 mb-4 min-w-0 whitespace-nowrap">
        <a href="{{ $book->isDictionary() ? $listTab[1] : route('panel.adminpanel.kitaplar.index') }}" class="hover:text-slate-900">{{ $book->isDictionary() ? 'Sözlükler' : 'Kitaplar' }}</a>
        @unless ($book->isDictionary())
            <x-heroicon-o-chevron-right class="hidden sm:block w-3.5 h-3.5 shrink-0" />
            <a href="{{ $listTab[1] }}" class="hidden sm:inline hover:text-slate-900">{{ $listTab[0] }}</a>
        @endunless
        <x-heroicon-o-chevron-right class="w-3.5 h-3.5 shrink-0" />
        <span class="truncate min-w-0 max-w-[12rem]">{{ $book->title }}</span>
        <x-heroicon-o-chevron-right class="w-3.5 h-3.5 shrink-0" />
        <span class="font-medium text-slate-900" x-text="@js(collect(BookDetails::TABS)->map(fn ($t) => $t[0])->all())[tab]">{{ BookDetails::TABS[$tab][0] }}</span>
    </nav>

    {{-- Başlık kartı --}}
    <div class="card p-4 sm:p-5 mb-5 flex flex-col lg:flex-row lg:items-center gap-4 lg:gap-6">
        <div class="flex items-start gap-4 min-w-0">
            <x-book-cover :book="$book" class="w-16 sm:w-20 aspect-[3/4] rounded-md shrink-0 shadow" icon-class="w-6 h-6" />
            <div class="min-w-0">
                <h1 class="font-serif text-xl sm:text-2xl font-semibold text-slate-900 leading-tight">{{ $book->title }}</h1>
                <div class="text-sm text-slate-600 mt-1">{{ $book->author?->name }}</div>
                @if ($book->categories->isNotEmpty())
                    <div class="text-sm text-slate-500">{{ $book->categories->pluck('name')->take(3)->implode(', ') }}</div>
                @endif
                <div class="flex flex-wrap items-center gap-1.5 mt-2">
                    @if ($book->editorialLabel())
                        <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $book->editorialBadgeClasses() }}">{{ $book->editorialLabel() }}</span>
                    @else
                        <x-status-badge :status="$book->status" />
                    @endif
                    @if ($book->isOffSale())
                        <span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset bg-red-50 text-red-700 ring-red-200">Pasif · Satışta değil</span>
                    @endif
                </div>
            </div>
        </div>
        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-x-4 gap-y-3 rounded-lg bg-slate-50 p-3 sm:p-4 text-sm lg:flex-1 lg:ml-auto">
            <div class="min-w-0">
                <dt class="text-xs text-slate-400">Mevcut Sorumlu</dt>
                <dd class="mt-1 flex items-center gap-2 min-w-0">
                    @if ($book->assignee)
                        <x-avatar :name="$book->assignee->name" :id="$book->assignee->id" class="!w-6 !h-6 !text-[10px]" />
                        <span class="truncate text-slate-700">{{ $book->assignee->name }}</span>
                    @else
                        <span class="text-slate-400">Atanmadı</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-slate-400">Oluşturma Tarihi</dt>
                <dd class="mt-1 text-slate-700">{{ $book->created_at?->translatedFormat('j F Y') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-400">Son Güncelleme</dt>
                <dd class="mt-1 text-slate-700">{{ $book->updated_at?->translatedFormat('j F Y') }}</dd>
            </div>
            <div class="min-w-0">
                <dt class="text-xs text-slate-400">ISBN</dt>
                <dd class="mt-1 text-slate-700 truncate">{{ $book->isbn ?: 'Bekleniyor' }}</dd>
            </div>
        </dl>
    </div>

    @if ($errors->any())
        <div class="mb-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
            <p class="font-medium">Kaydedilmedi — lütfen işaretli alanları düzeltin.</p>
            <ul class="mt-1 list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('panel.adminpanel.kitaplar.guncelle', $book) }}" enctype="multipart/form-data" class="lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-5 lg:items-start">
        @csrf
        @method('PUT')
        <input type="hidden" name="sekme" :value="tab" value="{{ $tab }}">

        {{-- Sekmeler: telefonda yatay kayan çipler, masaüstünde dikey liste (görsel). --}}
        <div class="-mx-4 px-4 sm:mx-0 sm:px-0 mb-4 lg:mb-0 lg:sticky lg:top-20">
            <div role="tablist" aria-label="Kitap bilgileri sekmeleri" class="flex lg:flex-col gap-2 overflow-x-auto lg:overflow-visible pb-1 lg:pb-0 lg:bg-white lg:rounded-lg lg:border lg:border-slate-200 lg:shadow-sm lg:p-2 snap-x" data-tabs>
                @foreach (BookDetails::TABS as $key => [$title, $desc, $icon])
                    @php $tabErrors = collect($errors->keys())->contains(fn ($k) => (BookDetails::FIELD_TABS[explode('.', $k)[0]] ?? null) === $key); @endphp
                    <button type="button" role="tab" id="tab-{{ $key }}" data-tab="{{ $key }}"
                        :aria-selected="tab === @js($key)" @click="go(@js($key))"
                        :class="tab === @js($key) ? 'bg-amber-50 ring-amber-300 text-slate-900' : 'bg-white ring-slate-200 text-slate-600 hover:bg-slate-50'"
                        class="snap-start shrink-0 flex items-center gap-3 rounded-lg ring-1 ring-inset px-3 py-2 lg:py-3 text-left transition-colors">
                        <span class="hidden lg:flex w-9 h-9 items-center justify-center rounded-md bg-slate-50 ring-1 ring-inset ring-slate-200 shrink-0">
                            <x-dynamic-component :component="'heroicon-o-'.$icon" class="w-5 h-5 text-slate-600" />
                        </span>
                        <span class="min-w-0">
                            <span class="flex items-center gap-1.5 text-sm font-medium whitespace-nowrap">
                                {{ $title }}
                                @if ($tabErrors)
                                    <span class="w-2 h-2 rounded-full bg-red-500" aria-label="Bu sekmede hata var"></span>
                                @endif
                            </span>
                            <span class="hidden lg:block text-xs text-slate-400 mt-0.5">{{ $desc }}</span>
                        </span>
                    </button>
                @endforeach
            </div>
        </div>

        <div class="min-w-0">
            {{-- ============ 1. Temel Bilgiler (3.1.1) ============ --}}
            <section x-show="tab === 'temel'" @if ($tab !== 'temel') x-cloak @endif role="tabpanel" aria-labelledby="tab-temel" class="card p-4 sm:p-6" data-panel="temel">
                <h2 class="font-serif text-xl font-semibold text-slate-900">Temel Bilgiler</h2>
                <p class="text-sm text-slate-500 mt-1 mb-5">Kitabın temel kimlik bilgilerini düzenleyin.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-5 gap-y-4">
                    <div>
                        <label for="title" class="{{ $label }}">Kitap Adı <span class="text-red-500">*</span></label>
                        <input id="title" name="title" type="text" required value="{{ old('title', $book->title) }}" class="{{ $input }}">
                        {!! $err('title') !!}
                    </div>
                    <div>
                        <label for="language" class="{{ $label }}">Dil</label>
                        <select id="language" name="language" class="{{ $input }}">
                            <option value="">Seçiniz</option>
                            @foreach (BookDetails::LANGUAGES as $code => $name)
                                <option value="{{ $code }}" @selected(old('language', $book->language ?? 'tr') === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                        {!! $err('language') !!}
                    </div>
                    <div>
                        <label for="subtitle" class="{{ $label }}">Alt Başlık</label>
                        <input id="subtitle" name="subtitle" type="text" value="{{ old('subtitle', $book->subtitle) }}" class="{{ $input }}">
                        {!! $err('subtitle') !!}
                    </div>
                    <div>
                        <label for="series" class="{{ $label }}">Seri</label>
                        <input id="series" name="series" type="text" value="{{ old('series', $book->series) }}" placeholder="Varsa, ait olduğu seri" class="{{ $input }}">
                        {!! $err('series') !!}
                    </div>
                    <div>
                        <label for="author_id" class="{{ $label }}">Yazar <span class="text-red-500">*</span></label>
                        <select id="author_id" name="author_id" class="{{ $input }}">
                            @foreach ($authors as $author)
                                <option value="{{ $author->id }}" @selected((int) old('author_id', $book->author_id) === $author->id)>{{ $author->name }}</option>
                            @endforeach
                        </select>
                        {!! $err('author_id') !!}
                    </div>
                    <div>
                        <label for="co_authors" class="{{ $label }}">Ortak Yazarlar</label>
                        @include('panel.admin.kitaplar._chips', ['name' => 'co_authors', 'id' => 'co_authors', 'items' => array_filter(old('co_authors', $book->co_authors ?? [])), 'placeholder' => 'Varsa, diğer yazarları ekleyin…'])
                        <p class="{{ $hint }}">Enter ya da virgülle ekleyin.</p>
                        {!! $err('co_authors') !!}
                    </div>
                    <div>
                        <label for="kind" class="{{ $label }}">Tür</label>
                        <select id="kind" name="kind" class="{{ $input }}">
                            <option value="{{ \App\Models\Book::KIND_KITAP }}" @selected(old('kind', $book->kind) !== \App\Models\Book::KIND_SOZLUK)>Kitap</option>
                            <option value="{{ \App\Models\Book::KIND_SOZLUK }}" @selected(old('kind', $book->kind) === \App\Models\Book::KIND_SOZLUK)>Sözlük</option>
                        </select>
                        {!! $err('kind') !!}
                    </div>
                    <div>
                        <label for="slug" class="{{ $label }}">Bağlantı adı (slug) <span class="text-red-500">*</span></label>
                        <input id="slug" name="slug" type="text" required value="{{ old('slug', $book->slug) }}" class="{{ $input }}">
                        <p class="{{ $hint }}">Tanıtım sayfasının adresinde kullanılır, benzersiz olmalı.</p>
                        {!! $err('slug') !!}
                    </div>

                    {{-- Kategoriler: Platform Yönetimi › Kategoriler'deki 3 seviyeli ağaçtan, birden çok seçilebilir. --}}
                    <div class="md:col-span-2" x-data="{ level: 1, picked: @js($selectedCategories) }" data-category-picker>
                        <input type="hidden" name="categories_present" value="1">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="{{ $label }} !mb-0">Kategoriler</span>
                            <a href="{{ route('panel.adminpanel.kategoriler.index') }}" class="text-xs text-brand-700 hover:text-brand-800">Kategorileri yönet →</a>
                        </div>
                        <div class="rounded-lg border border-slate-200">
                            <div class="flex overflow-x-auto border-b border-slate-200 text-sm" role="tablist" aria-label="Kategori seviyeleri">
                                @foreach (\App\Models\Category::LEVEL_LABELS as $lvl => $lvlLabel)
                                    <button type="button" @click="level = {{ $lvl }}" :class="level === {{ $lvl }} ? 'border-slate-900 text-slate-900 font-medium' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                        class="shrink-0 px-3 sm:px-4 py-2.5 border-b-2 -mb-px whitespace-nowrap">
                                        {{ $lvl === 1 ? 'Temel Kategoriler' : $lvlLabel }}
                                        <span class="ml-1 text-xs text-slate-400 tabular-nums">({{ $byLevel->get($lvl, collect())->count() }})</span>
                                    </button>
                                @endforeach
                            </div>
                            @foreach (\App\Models\Category::LEVEL_LABELS as $lvl => $lvlLabel)
                                <div x-show="level === {{ $lvl }}" @if ($lvl !== 1) x-cloak @endif class="p-3 max-h-72 overflow-y-auto">
                                    @php $nodes = $byLevel->get($lvl, collect()); @endphp
                                    @if ($nodes->isEmpty())
                                        <p class="text-sm text-slate-400 py-2">Bu seviyede kategori yok.</p>
                                    @else
                                        @foreach ($nodes->groupBy(fn ($c) => $lvl === 1 ? '' : $c->parent?->path()) as $group => $groupNodes)
                                            @if ($group !== '')
                                                <div class="text-xs font-medium text-slate-400 uppercase tracking-wide mt-2 first:mt-0 mb-1">{{ $group }}</div>
                                            @endif
                                            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-x-4 gap-y-1">
                                                @foreach ($groupNodes as $category)
                                                    <label class="flex items-center gap-2 text-sm text-slate-700 py-1">
                                                        <input type="checkbox" name="categories[]" value="{{ $category->id }}" x-model.number="picked"
                                                            @checked(in_array($category->id, $selectedCategories, true))
                                                            class="rounded border-slate-300 text-slate-900 focus:ring-slate-500">
                                                        <span class="min-w-0 truncate">{{ $category->name }}</span>
                                                        @unless ($category->is_active)
                                                            <span class="text-[10px] rounded bg-slate-100 px-1 text-slate-500">pasif</span>
                                                        @endunless
                                                    </label>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        <p class="{{ $hint }}"><span x-text="picked.length">{{ count($selectedCategories) }}</span> kategori seçili. Üst kategori seçmek, katalogda alt kategorileri de kapsar; pasif kategoriler yalnız zaten bağlıysa görünür.</p>
                        {!! $err('categories') !!}
                    </div>

                    <div class="md:col-span-2" x-data="{ n: @js(mb_strlen((string) old('short_summary', $book->short_summary))) }">
                        <label for="short_summary" class="{{ $label }}">Kısa Özet</label>
                        <textarea id="short_summary" name="short_summary" rows="4" maxlength="500" @input="n = $event.target.value.length" class="{{ $input }}">{{ old('short_summary', $book->short_summary) }}</textarea>
                        <p class="{{ $hint }} text-right"><span x-text="n"></span>/500 karakter</p>
                        {!! $err('short_summary') !!}
                    </div>

                    <p class="md:col-span-2 text-xs text-slate-500">Etiketler (anahtar kelimeler) <button type="button" class="underline hover:text-slate-800" @click="go('tanitim')">Tanıtım Bilgileri</button> sekmesinde.</p>
                </div>
            </section>

            {{-- ============ 2. Tanıtım Bilgileri (3.1.2) ============ --}}
            <section x-show="tab === 'tanitim'" @if ($tab !== 'tanitim') x-cloak @endif role="tabpanel" aria-labelledby="tab-tanitim" class="card p-4 sm:p-6" data-panel="tanitim">
                <h2 class="font-serif text-xl font-semibold text-slate-900">Tanıtım Bilgileri</h2>
                <p class="text-sm text-slate-500 mt-1 mb-5">Kitabın satış sayfasında yer alacak tanıtım metinlerini ve anahtar kelimelerini düzenleyin.</p>

                <div class="space-y-4">
                    <div x-data="{ n: @js(mb_strlen((string) old('description', $book->description))) }">
                        <label for="description" class="{{ $label }}">Tanıtım Yazısı (Uzun Açıklama)</label>
                        <textarea id="description" name="description" rows="8" @input="n = $event.target.value.length" class="{{ $input }}">{{ old('description', $book->description) }}</textarea>
                        <p class="{{ $hint }} flex justify-between gap-3"><span>Tanıtım sayfasındaki "Kitap Hakkında" metni.</span><span :class="n > 3000 && 'text-red-600'"><span x-text="n"></span>/3000 karakter</span></p>
                        {!! $err('description') !!}
                    </div>
                    <div x-data="{ n: @js(mb_strlen((string) old('back_cover_text', $book->back_cover_text))) }">
                        <label for="back_cover_text" class="{{ $label }}">Kısa Tanıtım (Arka Kapak Metni)</label>
                        <textarea id="back_cover_text" name="back_cover_text" rows="3" maxlength="500" @input="n = $event.target.value.length" class="{{ $input }}">{{ old('back_cover_text', $book->back_cover_text) }}</textarea>
                        <p class="{{ $hint }} text-right"><span x-text="n"></span>/500 karakter</p>
                        {!! $err('back_cover_text') !!}
                    </div>
                    <div>
                        <label for="keywords" class="{{ $label }}">Anahtar Kelimeler (Etiketler)</label>
                        @include('panel.admin.kitaplar._chips', ['name' => 'keywords', 'id' => 'keywords', 'items' => array_filter(old('keywords', $book->keywords ?? [])), 'placeholder' => 'Anahtar kelime ekleyin…'])
                        <p class="{{ $hint }}">Her anahtar kelimeyi Enter ile ekleyebilirsiniz.</p>
                        {!! $err('keywords') !!}
                    </div>
                    <div>
                        <span class="{{ $label }}">Hedef Okur Kitlesi</span>
                        <input type="hidden" name="target_audiences[]" value="">
                        <div class="flex flex-wrap gap-2">
                            @foreach (BookDetails::AUDIENCES as $audience)
                                <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-1.5 text-sm text-slate-700 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white cursor-pointer">
                                    <input type="checkbox" name="target_audiences[]" value="{{ $audience }}" class="sr-only" @checked(in_array($audience, old('target_audiences', $book->target_audiences ?? []), true))>
                                    {{ $audience }}
                                </label>
                            @endforeach
                        </div>
                        {!! $err('target_audiences') !!}
                    </div>
                    <div>
                        <label for="promo_video_url" class="{{ $label }}">Tanıtım Videosu (İsteğe Bağlı)</label>
                        <input id="promo_video_url" name="promo_video_url" type="url" value="{{ old('promo_video_url', $book->promo_video_url) }}" placeholder="https://www.youtube.com/watch?v=…" class="{{ $input }}">
                        <p class="{{ $hint }}">YouTube ya da Vimeo bağlantısı. Dosya yükleme (200 MB'a kadar MP4) ve ek tanıtım materyalleri sonraki aşamada.</p>
                        {!! $err('promo_video_url') !!}
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <input type="hidden" name="is_editors_pick" value="0">
                        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="is_editors_pick" value="1" @checked(old('is_editors_pick', $book->is_editors_pick)) class="rounded border-slate-300 text-slate-900 focus:ring-slate-500">
                            Editörün Seçkisi rafında göster
                        </label>
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <div class="text-sm font-medium text-slate-700">Değerlendirme</div>
                        <p class="text-xs text-slate-400 mb-3">Gerçek bir yorum/puanlama sistemi kurulana kadar özet değerler burada elle girilir.</p>
                        <div class="grid grid-cols-2 gap-4 max-w-md">
                            <div>
                                <label for="average_rating" class="block text-xs text-slate-500 mb-1">Ortalama Puan</label>
                                <input id="average_rating" name="average_rating" type="number" step="0.1" min="0" max="5" value="{{ old('average_rating', $book->average_rating) }}" class="{{ $input }}">
                                {!! $err('average_rating') !!}
                            </div>
                            <div>
                                <label for="review_count" class="block text-xs text-slate-500 mb-1">Değerlendirme Sayısı</label>
                                <input id="review_count" name="review_count" type="number" min="0" value="{{ old('review_count', $book->review_count) }}" class="{{ $input }}">
                                {!! $err('review_count') !!}
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <div class="text-sm font-medium text-slate-700">İçerik İstatistikleri</div>
                        <p class="text-xs text-slate-400 mb-3">Tanıtım sayfasında yalnız doldurulanlar gösterilir. Sayfa sayısı Yayın Bilgileri'nde; belge ve video sayısı metinden otomatik{{ $book->document_count || $book->video_count ? ' ('.collect([$book->document_count ? $book->document_count.' belge' : null, $book->video_count ? $book->video_count.' video' : null])->filter()->implode(', ').')' : '' }}.</p>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                            @foreach (['map_count' => 'Harita', 'author_note_count' => 'Yazar Notu', 'source_count' => 'Kaynak'] as $field => $fieldLabel)
                                <div>
                                    <label for="{{ $field }}" class="block text-xs text-slate-500 mb-1">{{ $fieldLabel }}</label>
                                    <input id="{{ $field }}" name="{{ $field }}" type="number" min="0" value="{{ old($field, $book->$field) }}" class="{{ $input }}">
                                    {!! $err($field) !!}
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ 3. Kapak ve Ön Okuma (3.1.3) ============ --}}
            <section x-show="tab === 'kapak'" @if ($tab !== 'kapak') x-cloak @endif role="tabpanel" aria-labelledby="tab-kapak" class="card p-4 sm:p-6" data-panel="kapak"
                x-data="{ preview: @js($coverUrl), removed: false, pick(e) { const f = e.target.files[0]; if (f) { this.preview = URL.createObjectURL(f); this.removed = false; } } }">
                <h2 class="font-serif text-xl font-semibold text-slate-900">Kapak ve Ön Okuma</h2>
                <p class="text-sm text-slate-500 mt-1 mb-5">Kitabın kapağını yükleyin ve satış sayfasında ücretsiz gösterilecek ön okuma sayfalarını belirleyin.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <div class="text-sm font-medium text-slate-700 mb-2">Kitap Kapağı</div>
                        <div class="rounded-lg border-2 border-dashed border-slate-200 p-4 flex flex-col items-center gap-3">
                            <div class="w-36 aspect-[2/3] rounded-md overflow-hidden bg-slate-100 flex items-center justify-center">
                                <template x-if="preview && ! removed"><img :src="preview" alt="Kapak" class="w-full h-full object-cover"></template>
                                <template x-if="! preview || removed"><x-heroicon-o-photo class="w-10 h-10 text-slate-300" /></template>
                            </div>
                            <div class="flex flex-wrap items-center justify-center gap-2">
                                <label class="btn-outline btn-sm cursor-pointer">
                                    <x-heroicon-o-arrow-up-tray class="w-4 h-4" /> {{ $book->cover_image ? 'Kapağı Değiştir' : 'Kapak Yükle' }}
                                    <input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick($event)">
                                </label>
                                @if ($book->cover_image)
                                    <label class="btn-outline btn-sm cursor-pointer !text-red-600" :class="removed && '!bg-red-50'">
                                        <input type="checkbox" name="remove_cover" value="1" class="sr-only" x-model="removed">
                                        <x-heroicon-o-trash class="w-4 h-4" /> <span x-text="removed ? 'Kaldırılacak' : 'Kapağı Kaldır'">Kapağı Kaldır</span>
                                    </label>
                                @endif
                            </div>
                        </div>
                        {!! $err('cover_image') !!}
                        <div class="mt-3 rounded-md bg-sky-50 ring-1 ring-inset ring-sky-200 px-3 py-2 text-xs text-sky-800 space-y-0.5">
                            <p>Önerilen boyut: 1600 × 2400 piksel (2:3 oran)</p>
                            <p>Format: JPG, PNG ya da WEBP · En fazla 10 MB</p>
                            <p>Yüksek çözünürlüklü ve baskıya uygun görsel kullanın.</p>
                        </div>
                    </div>
                    <div>
                        <div class="text-sm font-medium text-slate-700">Kapak Önizleme</div>
                        <p class="text-xs text-slate-400 mb-3">Kapak, satış sayfasında aşağıdaki gibi görünür.</p>
                        <div class="rounded-lg bg-gradient-to-b from-slate-50 to-slate-100 p-6 flex justify-center [perspective:900px]">
                            <div class="w-32 aspect-[2/3] rounded-r-md overflow-hidden shadow-[8px_10px_20px_rgba(15,23,42,.35)] [transform:rotateY(-14deg)] bg-slate-200 ring-1 ring-black/5 flex items-center justify-center">
                                <template x-if="preview && ! removed"><img :src="preview" alt="" class="w-full h-full object-cover"></template>
                                <template x-if="! preview || removed"><span class="text-xs text-slate-400 px-2 text-center">{{ $book->title }}</span></template>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-100 mt-6 pt-5" x-data="{ on: @js((bool) old('preview_enabled', $book->preview_enabled)) }">
                    <h3 class="font-serif text-lg font-semibold text-slate-900">Ön Okuma Ayarları</h3>
                    <p class="text-sm text-slate-500 mb-4">Okurların satın almadan görüntüleyebileceği sayfaları belirleyin.</p>
                    <input type="hidden" name="preview_enabled" value="0">
                    <label class="inline-flex items-center gap-3 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="preview_enabled" value="1" x-model="on" class="sr-only peer">
                        <span class="relative w-10 h-6 rounded-full bg-slate-300 peer-checked:bg-blue-600 transition-colors after:absolute after:top-0.5 after:left-0.5 after:w-5 after:h-5 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>
                        Ön okuma açık
                    </label>
                    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-5" x-show="on" @if (! old('preview_enabled', $book->preview_enabled)) x-cloak @endif>
                        <div>
                            <label for="preview_page_count" class="{{ $label }}">Ücretsiz gösterilecek sayfa sayısı <span class="text-red-500">*</span></label>
                            <div class="flex items-center gap-2">
                                <input id="preview_page_count" name="preview_page_count" type="number" min="{{ BookDetails::PREVIEW_MIN }}" max="{{ BookDetails::PREVIEW_MAX }}" value="{{ old('preview_page_count', $book->preview_page_count ?? 10) }}" class="{{ $input }} max-w-[7rem]">
                                <span class="text-sm text-slate-500">sayfa</span>
                            </div>
                            <p class="{{ $hint }}">{{ $book->page_count ? 'Toplam sayfa sayısı: '.$book->page_count.'. ' : '' }}1 ile 50 arasında bir değer seçebilirsiniz.</p>
                            {!! $err('preview_page_count') !!}
                        </div>
                        <ul class="rounded-md bg-slate-50 ring-1 ring-inset ring-slate-200 px-4 py-3 text-xs text-slate-600 list-disc pl-8 space-y-1">
                            <li>Sayfalar kitabın başından başlayarak otomatik belirlenir.</li>
                            <li>Ayar yayından sonra da değiştirilebilir.</li>
                            <li>Şimdilik yalnız ayar olarak kaydedilir; tanıtım sayfasındaki "Ön Okuma" sekmesi sonraki aşamada açılacak.</li>
                        </ul>
                    </div>
                </div>
            </section>

            {{-- ============ 4. Yayın Bilgileri (3.1.4) ============ --}}
            <section x-show="tab === 'yayin'" @if ($tab !== 'yayin') x-cloak @endif role="tabpanel" aria-labelledby="tab-yayin" class="card p-4 sm:p-6" data-panel="yayin">
                <h2 class="font-serif text-xl font-semibold text-slate-900">Yayın Bilgileri</h2>
                <p class="text-sm text-slate-500 mt-1 mb-5">Kitabın resmî yayın bilgilerini, bibliyografik kayıtlarını ve yayın planını yönetin.</p>

                <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_18rem] gap-6">
                    <div class="space-y-6 min-w-0">
                        <div>
                            <h3 class="font-serif text-base font-semibold text-slate-900">1. Bibliyografik Bilgiler</h3>
                            <p class="text-xs text-slate-400 mb-3">Kitabın yayın kimliğine ait resmî bilgiler.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="isbn" class="{{ $label }}">ISBN</label>
                                    <input id="isbn" name="isbn" type="text" inputmode="numeric" value="{{ old('isbn', $book->isbn) }}" placeholder="978-625-…" class="{{ $input }}">
                                    {!! $err('isbn') !!}
                                </div>
                                <div>
                                    <label class="{{ $label }}">Yayınevi</label>
                                    <input type="text" value="Evrenkent" disabled class="{{ $input }}">
                                </div>
                                <div>
                                    <label for="publication_type" class="{{ $label }}">Yayın Türü</label>
                                    <select id="publication_type" name="publication_type" class="{{ $input }}">
                                        <option value="">Seçiniz</option>
                                        @foreach (BookDetails::PUBLICATION_TYPES as $key => $name)
                                            <option value="{{ $key }}" @selected(old('publication_type', $book->publication_type) === $key)>{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    {!! $err('publication_type') !!}
                                </div>
                                <div>
                                    <label for="edition_number" class="{{ $label }}">Edisyon Numarası</label>
                                    <input id="edition_number" name="edition_number" type="number" min="1" value="{{ old('edition_number', $book->edition_number) }}" class="{{ $input }}">
                                    {!! $err('edition_number') !!}
                                </div>
                                <div>
                                    <label for="publication_year" class="{{ $label }}">Yayın Yılı</label>
                                    <input id="publication_year" name="publication_year" type="number" min="1000" max="{{ now()->year + 5 }}" value="{{ old('publication_year', $book->publication_year) }}" placeholder="{{ now()->year }}" class="{{ $input }}">
                                    {!! $err('publication_year') !!}
                                </div>
                                <div>
                                    <label for="page_count" class="{{ $label }}">Toplam Sayfa Sayısı</label>
                                    <input id="page_count" name="page_count" type="number" min="0" value="{{ old('page_count', $book->page_count) }}" class="{{ $input }}">
                                    <p class="{{ $hint }}">Yazar editörü sayfa sayısını kaydettikçe güncellenir; gerekirse elle düzeltin.</p>
                                    {!! $err('page_count') !!}
                                </div>
                            </div>
                        </div>

                        <div>
                            <h3 class="font-serif text-base font-semibold text-slate-900">2. Ek Yayın Bilgileri</h3>
                            <p class="text-xs text-slate-400 mb-3">Gerektiğinde belirtilebilecek ek bilgiler.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach (['print_language' => 'Baskı Dili', 'original_language' => 'Orijinal Dil (varsa)'] as $field => $fieldLabel)
                                    <div>
                                        <label for="{{ $field }}" class="{{ $label }}">{{ $fieldLabel }}</label>
                                        <select id="{{ $field }}" name="{{ $field }}" class="{{ $input }}">
                                            <option value="">Seçiniz</option>
                                            @foreach (BookDetails::LANGUAGES as $code => $name)
                                                <option value="{{ $code }}" @selected(old($field, $book->$field) === $code)>{{ $name }}</option>
                                            @endforeach
                                        </select>
                                        {!! $err($field) !!}
                                    </div>
                                @endforeach
                                <div>
                                    <label for="format" class="{{ $label }}">Baskı Formatı</label>
                                    <select id="format" name="format" class="{{ $input }}">
                                        <option value="">Seçiniz</option>
                                        @foreach (BookDetails::FORMATS as $key => $name)
                                            <option value="{{ $key }}" @selected(old('format', $book->format) === $key)>{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    {!! $err('format') !!}
                                </div>
                                <div>
                                    <label for="dimensions" class="{{ $label }}">Boyut / Ebat (varsa)</label>
                                    <input id="dimensions" name="dimensions" type="text" value="{{ old('dimensions', $book->dimensions) }}" placeholder="Örn. 16 × 24 cm" class="{{ $input }}">
                                    {!! $err('dimensions') !!}
                                </div>
                                <div>
                                    <label for="translator" class="{{ $label }}">Çevirmen (varsa)</label>
                                    <input id="translator" name="translator" type="text" value="{{ old('translator', $book->translator) }}" class="{{ $input }}">
                                    {!! $err('translator') !!}
                                </div>
                                <div>
                                    <label for="published_at" class="{{ $label }}">Yayımlanma Anı</label>
                                    <input id="published_at" name="published_at" type="datetime-local" value="{{ old('published_at', $book->published_at?->format('Y-m-d\TH:i')) }}" class="{{ $input }}">
                                    <p class="{{ $hint }}">Gerçekleşen yayın; yayımlanınca otomatik dolar.</p>
                                    {!! $err('published_at') !!}
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="publication_notes" class="{{ $label }}">Notlar (isteğe bağlı)</label>
                                    <textarea id="publication_notes" name="publication_notes" rows="3" placeholder="Yayınla ilgili ek notlar…" class="{{ $input }}">{{ old('publication_notes', $book->publication_notes) }}</textarea>
                                    {!! $err('publication_notes') !!}
                                </div>
                            </div>
                        </div>

                        {{-- Yayın planı (Word: "üç tarih Yayın Bilgileri'nde belirlenir") — ⋮ › Yayın Planı ile aynı kurallar. --}}
                        <div data-plan>
                            <h3 class="font-serif text-base font-semibold text-slate-900">3. Yayın Planı</h3>
                            <p class="text-xs text-slate-400 mb-3">İlk Editoryal İnceleme Bitişi → Yayına Hazır → Yayın Tarihi. Sorumlunun takvimine aktarılır.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                @foreach (['editorial_review_due_at' => 'İlk Editoryal İnceleme Bitişi', 'ready_due_at' => 'Yayına Hazır', 'scheduled_publish_at' => 'Yayın Tarihi'] as $field => $fieldLabel)
                                    <div>
                                        <label for="{{ $field }}" class="{{ $label }}">{{ $fieldLabel }}</label>
                                        @if ($canPlan)
                                            <input id="{{ $field }}" name="{{ $field }}" type="date" value="{{ old($field, $date($book->$field)) }}" class="{{ $input }}">
                                            {!! $err($field) !!}
                                        @else
                                            <input id="{{ $field }}" type="date" value="{{ $date($book->$field) }}" disabled class="{{ $input }}">
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @unless ($canPlan)
                                <p class="{{ $hint }}">Yayın planı yalnız yayınevine gönderilmiş, henüz yayımlanmamış kitapta değiştirilebilir.</p>
                            @endunless
                        </div>
                    </div>

                    {{-- Yayın Durumu (görsel 3.1.4 sağ sütun) --}}
                    <aside class="space-y-4">
                        <div class="rounded-lg ring-1 ring-inset ring-slate-200 p-4">
                            <h3 class="font-serif text-base font-semibold text-slate-900">Yayın Durumu</h3>
                            <p class="text-xs text-slate-400 mb-3">Kitabın yayına hazır olup olmadığını kontrol edin.</p>
                            <ul class="space-y-2" data-checklist>
                                @foreach ($checklist as [$item, $ok, $state])
                                    <li class="flex items-center justify-between gap-2 text-sm">
                                        <span class="flex items-center gap-2 text-slate-700">
                                            @if ($ok)
                                                <x-heroicon-s-check-circle class="w-4 h-4 text-emerald-600 shrink-0" />
                                            @else
                                                <x-heroicon-o-clock class="w-4 h-4 text-amber-500 shrink-0" />
                                            @endif
                                            {{ $item }}
                                        </span>
                                        <span class="text-xs rounded px-1.5 py-0.5 {{ $ok ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $state }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            @can('approve', $book)
                                <div class="mt-4 rounded-md bg-amber-50 ring-1 ring-inset ring-amber-200 px-3 py-2 text-xs text-amber-800">Yayın için henüz nihai onay verilmedi.</div>
                                <a href="{{ route('panel.adminpanel.onaylar.kitap.onayla-form', $book) }}" class="btn-dark btn-sm w-full mt-3"><x-heroicon-o-check class="w-4 h-4" /> Yayına Onay Ver</a>
                            @endcan
                        </div>
                    </aside>
                </div>
            </section>

            {{-- ============ 5. Fiyatlandırma (3.1.5) ============ --}}
            @php
                $pctOld = old('premium_discount_percent', $book->premium_discount_percent ?? $globalPremiumPercent);
            @endphp
            <section x-show="tab === 'fiyat'" @if ($tab !== 'fiyat') x-cloak @endif role="tabpanel" aria-labelledby="tab-fiyat" class="card p-4 sm:p-6" data-panel="fiyat"
                x-data="{
                    price: @js((string) old('price', (float) $book->price > 0 ? $book->price : '')),
                    free: @js($isFree),
                    mode: @js(old('premium_discount_mode', $book->premium_discount_mode ?? 'global')),
                    pct: @js((int) $pctOld),
                    globalPct: @js($globalPremiumPercent),
                    onSale: @js((string) old('is_on_sale', $book->is_on_sale ? '1' : '0')),
                    get rate() { return this.mode === 'off' ? 0 : (this.mode === 'custom' ? Number(this.pct) : this.globalPct); },
                    get base() { return this.free ? 0 : (parseFloat(this.price) || 0); },
                    get premium() { return Math.round(this.base * (100 - this.rate)) / 100; },
                    tl(v) { return v.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' TL'; },
                }">
                <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_20rem] gap-6">
                    <div class="min-w-0 space-y-6">
                        <div>
                            <h2 class="font-serif text-xl font-semibold text-slate-900">Fiyatlandırma</h2>
                            <p class="text-sm text-slate-500 mt-1">Kitabın satış fiyatını ve indirim ayarlarını yönetin. Fiyatı yalnız Süper Admin belirler.</p>
                        </div>

                        <div>
                            <h3 class="font-serif text-base font-semibold text-slate-900">1. Temel Fiyat Bilgileri</h3>
                            <p class="text-xs text-slate-400 mb-3">Kitabın satış fiyatını belirleyin.</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="price" class="{{ $label }}">Satış Fiyatı (KDV dahil) <span class="text-red-500">*</span></label>
                                    <div class="relative">
                                        <input id="price" name="price" type="number" step="0.01" min="0" x-model="price" :disabled="free" value="{{ old('price', (float) $book->price > 0 ? $book->price : null) }}" class="{{ $input }} pr-10">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm text-slate-400">TL</span>
                                    </div>
                                    {!! $err('price') !!}
                                </div>
                                <div class="flex items-end pb-2">
                                    <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" name="is_free" value="1" x-model="free" @checked($isFree) class="rounded border-slate-300 text-slate-900 focus:ring-slate-500">
                                        Bu kitap ücretsiz
                                    </label>
                                </div>
                            </div>

                            <details class="mt-4 rounded-md ring-1 ring-inset ring-slate-200 px-3 py-2" @if ($book->discount_price || $errors->hasAny(['discount_price', 'discount_ends_at'])) open @endif>
                                <summary class="text-sm font-medium text-slate-700 cursor-pointer">Kampanya indirimi {{ $book->activeDiscountPrice() ? '· '.number_format($book->discount_price, 2, ',', '.').' TL' : '' }}</summary>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-3">
                                    <div>
                                        <label for="discount_price" class="{{ $label }}">İndirimli Fiyat (TL)</label>
                                        <input id="discount_price" name="discount_price" type="number" step="0.01" min="0" value="{{ old('discount_price', $book->discount_price) }}" :disabled="free" class="{{ $input }}">
                                        <p class="{{ $hint }}">Doluysa "Fırsatlar" rafında gösterilir. Toplu kampanyalar: Platform Ayarları › İndirimler.</p>
                                        {!! $err('discount_price') !!}
                                    </div>
                                    <div>
                                        <label for="discount_ends_at" class="{{ $label }}">İndirim Bitişi</label>
                                        <input id="discount_ends_at" name="discount_ends_at" type="datetime-local" value="{{ old('discount_ends_at', $book->discount_ends_at?->format('Y-m-d\TH:i')) }}" :disabled="free" class="{{ $input }}">
                                        <p class="{{ $hint }}">Boşsa süresiz.</p>
                                        {!! $err('discount_ends_at') !!}
                                    </div>
                                </div>
                            </details>
                        </div>

                        <div data-premium>
                            <h3 class="font-serif text-base font-semibold text-slate-900">2. Premium İndirimi</h3>
                            <p class="text-xs text-slate-400 mb-3">Premium aboneler için indirim. Varsayılan, Premium Sistemi'ndeki genel oran (%{{ $globalPremiumPercent }}).</p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 mb-4" role="radiogroup" aria-label="Premium indirimi">
                                @foreach ([BookDetails::PREMIUM_GLOBAL => 'Genel oranı kullan (%'.$globalPremiumPercent.')', BookDetails::PREMIUM_CUSTOM => 'Bu kitaba özel oran', BookDetails::PREMIUM_OFF => 'Premium indirimi yok'] as $value => $text)
                                    <label class="flex items-center gap-2 rounded-md ring-1 ring-inset px-3 py-2 text-sm cursor-pointer" :class="mode === @js($value) ? 'ring-blue-500 bg-blue-50 text-slate-900' : 'ring-slate-200 text-slate-600'">
                                        <input type="radio" name="premium_discount_mode" value="{{ $value }}" x-model="mode" @checked(old('premium_discount_mode', $book->premium_discount_mode ?? 'global') === $value) class="text-blue-600 focus:ring-blue-500">
                                        {{ $text }}
                                    </label>
                                @endforeach
                            </div>
                            {!! $err('premium_discount_mode') !!}
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="mode !== 'off'">
                                <div>
                                    <label for="premium_discount_percent" class="{{ $label }}">İndirim Oranı</label>
                                    <select id="premium_discount_percent" name="premium_discount_percent" x-model.number="pct" :disabled="mode !== 'custom'" class="{{ $input }}">
                                        @foreach (BookDetails::premiumPercentOptions() as $option)
                                            <option value="{{ $option }}" @selected((int) $pctOld === $option)>%{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    <p class="{{ $hint }}" x-show="mode === 'global'">Genel oran kullanılıyor; Premium Sistemi'nde değişirse bu kitap da değişir.</p>
                                    {!! $err('premium_discount_percent') !!}
                                </div>
                                <div>
                                    <span class="{{ $label }}">Premium Fiyatı (KDV dahil)</span>
                                    <div class="rounded-md bg-slate-100 px-3 py-2 text-sm text-slate-600 tabular-nums" x-text="tl(premium)" data-premium-price>—</div>
                                </div>
                            </div>
                            <p class="mt-3 rounded-md bg-amber-50 ring-1 ring-inset ring-amber-200 px-3 py-2 text-sm text-amber-900" x-show="base > 0">
                                <template x-if="rate > 0"><span>Premium aboneler bu kitabı <strong x-text="tl(premium)"></strong>'ye satın alabilecek.</span></template>
                                <template x-if="rate === 0"><span>Bu kitapta premium indirimi uygulanmaz.</span></template>
                            </p>
                        </div>

                        <div data-sales-status>
                            <h3 class="font-serif text-base font-semibold text-slate-900">3. Satış Durumu</h3>
                            <p class="text-xs text-slate-400 mb-3">Satışa kapatılsa bile daha önce satın alan okurların erişimi devam eder.</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <label class="flex items-start gap-3 rounded-lg ring-1 ring-inset p-4 cursor-pointer" :class="onSale === '1' ? 'ring-emerald-500 bg-emerald-50/50' : 'ring-slate-200'">
                                    <input type="radio" name="is_on_sale" value="1" x-model="onSale" @checked(old('is_on_sale', $book->is_on_sale ? '1' : '0') === '1') class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                                    <span><span class="block text-sm font-medium text-slate-900">Satışta</span><span class="block text-sm text-slate-500">Kitap mağazada görünür ve satın alınabilir.</span></span>
                                </label>
                                <label class="flex items-start gap-3 rounded-lg ring-1 ring-inset p-4 cursor-pointer" :class="onSale === '0' ? 'ring-red-400 bg-red-50/50' : 'ring-slate-200'">
                                    <input type="radio" name="is_on_sale" value="0" x-model="onSale" @checked(old('is_on_sale', $book->is_on_sale ? '1' : '0') === '0') class="mt-0.5 text-red-600 focus:ring-red-500">
                                    <span><span class="block text-sm font-medium text-slate-900">Pasif (Satıştan Kaldır)</span><span class="block text-sm text-slate-500">Mağazada görünmez, yeni satışa kapanır. Daha önce satın alan okurların erişimi devam eder.</span></span>
                                </label>
                            </div>
                            <div class="mt-3" x-show="onSale === '0'" @if (old('is_on_sale', $book->is_on_sale ? '1' : '0') !== '0') x-cloak @endif>
                                <label for="sales_closed_reason" class="{{ $label }}">Satıştan kaldırma sebebi <span class="text-red-500">*</span></label>
                                <textarea id="sales_closed_reason" name="sales_closed_reason" rows="2" maxlength="500" placeholder="Ör. yazar cayma hakkını kullandı" class="{{ $input }}">{{ old('sales_closed_reason', $book->sales_closed_reason) }}</textarea>
                                @if ($book->sales_closed_at)
                                    <p class="{{ $hint }}">{{ $book->sales_closed_at->translatedFormat('j F Y H:i') }} tarihinden beri satışta değil.</p>
                                @endif
                                {!! $err('sales_closed_reason') !!}
                            </div>
                        </div>
                    </div>

                    {{-- Fiyat Önizleme (görsel 3.1.5 sağ sütun) --}}
                    <aside class="space-y-4" data-price-preview>
                        <div>
                            <h3 class="font-serif text-base font-semibold text-slate-900">Fiyat Önizleme</h3>
                            <p class="text-xs text-slate-400 mb-3">Satın alma kartında görünecek fiyatlar.</p>
                            <div class="rounded-lg ring-1 ring-inset ring-slate-200 p-3 flex gap-3">
                                <x-book-cover :book="$book" class="w-16 aspect-[3/4] rounded shrink-0" icon-class="w-5 h-5" />
                                <div class="min-w-0 flex-1">
                                    <div class="font-serif font-semibold text-slate-900 leading-snug line-clamp-2">{{ $book->title }}</div>
                                    <div class="text-xs text-slate-500">{{ $book->author?->name }}</div>
                                    <div class="mt-2 flex items-center justify-between gap-2">
                                        <span class="font-semibold text-slate-900 tabular-nums" x-text="free ? 'Ücretsiz' : tl(base)"></span>
                                        <span class="rounded-md px-2 py-1 text-xs font-medium" :class="onSale === '1' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-400'" x-text="onSale === '1' ? (free ? 'Kitaplığıma Ekle' : 'Satın Al') : 'Satışta değil'"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-2 rounded-lg bg-emerald-50 ring-1 ring-inset ring-emerald-200 p-3" x-show="rate > 0 && base > 0 && onSale === '1'">
                                <div class="text-xs font-medium text-emerald-800">Premium abone indirimi</div>
                                <div class="text-lg font-semibold text-emerald-900 tabular-nums" x-text="tl(premium)"></div>
                            </div>
                        </div>
                        <div class="rounded-lg bg-amber-50 ring-1 ring-inset ring-amber-200 p-3 text-xs text-amber-900">
                            <div class="font-medium mb-1">Fiyatlandırma hakkında notlar</div>
                            <ul class="list-disc pl-4 space-y-0.5">
                                <li>Fiyatlar KDV dahil girilir.</li>
                                <li>Premium indirimi yalnız aktif abonelere uygulanır; kampanya indirimiyle toplanmaz, ucuz olan geçerlidir.</li>
                                <li>Satış kapalıyken kitap, daha önce satın alanların kitaplığında açık kalır.</li>
                            </ul>
                        </div>
                        <div>
                            <div class="text-sm font-semibold text-slate-900 mb-2">Fiyat Hesaplama Detayı</div>
                            <dl class="text-sm space-y-1">
                                <div class="flex justify-between gap-2"><dt class="text-slate-500">Satış Fiyatı (KDV dahil)</dt><dd class="tabular-nums" x-text="tl(base)"></dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-slate-500">Premium İndirim Oranı</dt><dd class="tabular-nums" x-text="'%' + rate"></dd></div>
                                <div class="flex justify-between gap-2 font-semibold"><dt>Premium Fiyatı (KDV dahil)</dt><dd class="tabular-nums" x-text="tl(premium)"></dd></div>
                            </dl>
                        </div>
                    </aside>
                </div>
            </section>

            {{-- Alt çubuk (görsel): sol geri / önceki sekme; sağda İptal + Kaydet. --}}
            <div class="sticky bottom-0 z-10 mt-5 -mx-4 sm:mx-0 border-t sm:border sm:rounded-lg border-slate-200 bg-white/95 backdrop-blur px-4 py-3 flex flex-col-reverse sm:flex-row sm:items-center gap-2 sm:gap-3">
                <a href="{{ $listTab[1] }}" x-show="! prev" class="hidden sm:inline-flex btn-outline btn-sm justify-center"><x-heroicon-o-arrow-left class="w-4 h-4" /> Kitaplar Listesine Dön</a>
                <button type="button" x-show="prev" x-cloak @click="go(prev)" class="hidden sm:inline-flex btn-outline btn-sm justify-center">
                    <x-heroicon-o-arrow-left class="w-4 h-4" /> Önceki: <span x-text="@js(collect(BookDetails::TABS)->map(fn ($t) => $t[0])->all())[prev] ?? ''"></span>
                </button>
                <div class="sm:ml-auto flex gap-2">
                    <a href="{{ route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => $tab]) }}" :href="@js(route('panel.adminpanel.kitaplar.duzenle', $book)) + '?sekme=' + tab" class="btn-outline btn-sm flex-1 sm:flex-none justify-center">Değişiklikleri İptal Et</a>
                    <button type="submit" class="btn-dark btn-sm flex-1 sm:flex-none justify-center" data-save>Değişiklikleri Kaydet</button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection
