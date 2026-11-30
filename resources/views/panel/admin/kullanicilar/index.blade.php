@extends('layouts.admin-panel')

@section('title', 'Kullanıcılar')

{{--
    Kullanıcılar (yönetim revizesi Faz I6 — mockup 10.1 / 10.2): rol sekmeleri, KPI kartları,
    filtre şeridi, tablo (telefonda kart listesi), sağda seçili kullanıcının önizlemesi
    (xl ve üstü, Turbo Frame), "⋯" menüsü ve Rolü Düzenle pop-up'ı.
--}}
@php
    $listRoute = 'panel.adminpanel.kullanicilar.index';
    $query = array_filter([...$filters, 'sirala' => $sort !== 'ad' ? $sort : null, 'adet' => $perPage !== 20 ? $perPage : null]);
    $sortLink = fn (string $key, string $alt) => route($listRoute, [...$query, 'sirala' => $sort === $key ? $alt : $key, 'page' => null]);
    $tabIcons = ['' => 'user-group', 'okur' => 'user', 'yazar' => 'pencil', 'dergi_editoru' => 'shield-check', \App\Models\User::ROLE_EDITORIAL => 'sparkles', 'super_admin' => 'star'];
    $toneClasses = ['sky' => 'bg-sky-50 text-sky-600', 'emerald' => 'bg-emerald-50 text-emerald-600', 'amber' => 'bg-amber-50 text-amber-500'];
    $first = $users->first();
@endphp

@section('content')
    <div class="flex items-start gap-4 mb-6">
        <span class="hidden sm:flex items-center justify-center w-14 h-14 rounded-xl bg-amber-50 text-amber-700 shrink-0">
            <x-heroicon-o-user class="w-7 h-7" />
        </span>
        <div class="min-w-0">
            <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-slate-900">Kullanıcılar</h1>
            <p class="text-sm text-slate-500 mt-1">Platformdaki tüm kullanıcıları görüntüleyin, rollerini yönetin ve hesap durumlarını izleyin.</p>
        </div>
    </div>

    {{-- Rol sekmeleri (sayılarla). Telefonda tek satırda yatay kayar. --}}
    <nav aria-label="Rol sekmeleri" class="-mx-4 sm:mx-0 mb-5">
        <div class="flex gap-2 overflow-x-auto px-4 sm:px-0 pb-1 scrollbar-none">
            @foreach (['' => 'Tümü'] + \App\Http\Controllers\AdminUserController::ROLE_TABS as $key => $label)
                @php
                    $count = $key === '' ? $totalUsers : $roleCounts->get($key, 0);
                    $active = $filters['rol'] === $key;
                @endphp
                <a href="{{ route($listRoute, array_filter([...$query, 'rol' => $key ?: null, 'page' => null])) }}"
                    @class([
                        'shrink-0 flex items-center gap-3 rounded-xl border px-4 py-3 transition-colors min-w-[8.5rem]',
                        'bg-[#956A3E] border-[#956A3E] text-white' => $active,
                        'bg-white border-slate-200 text-slate-700 hover:border-slate-300' => ! $active,
                    ])
                    @if ($active) aria-current="page" @endif>
                    <x-dynamic-component :component="'heroicon-o-'.$tabIcons[$key]" @class(['w-6 h-6 shrink-0', 'text-white' => $active, 'text-slate-500' => ! $active]) />
                    <span class="leading-tight">
                        <span class="block text-sm font-medium whitespace-nowrap">{{ $label }}</span>
                        <span @class(['block text-sm', 'text-white/80' => $active, 'text-slate-400' => ! $active])>({{ number_format($count, 0, ',', '.') }})</span>
                    </span>
                </a>
            @endforeach
        </div>
    </nav>

    {{-- KPI kartları — yalnız gerçek veriden hesaplananlar. --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
        @foreach ($kpis as $kpi)
            <div class="card p-4 sm:p-5 flex items-start gap-3 sm:gap-4 min-w-0">
                <span class="hidden sm:flex items-center justify-center w-12 h-12 rounded-xl shrink-0 {{ $toneClasses[$kpi['tone']] }}">
                    <x-dynamic-component :component="'heroicon-o-'.$kpi['icon']" class="w-6 h-6" />
                </span>
                <div class="min-w-0">
                    <div class="text-xs sm:text-sm text-slate-500">{{ $kpi['label'] }}</div>
                    <div class="font-serif text-2xl sm:text-3xl font-semibold text-slate-900 mt-0.5">{{ number_format($kpi['value'], 0, ',', '.') }}</div>
                    <div class="text-xs text-slate-400 mt-1 flex flex-wrap items-center gap-x-1.5">
                        @if ($kpi['trend'] !== null)
                            <span @class(['font-medium', 'text-emerald-600' => $kpi['trend'] >= 0, 'text-red-600' => $kpi['trend'] < 0])>
                                {{ $kpi['trend'] >= 0 ? '↑' : '↓' }} %{{ number_format(abs($kpi['trend']), 1, ',', '.') }}
                            </span>
                        @endif
                        <span>{{ $kpi['trend'] === null && $kpi['hint'] === 'Önceki aya göre' ? 'Önceki ay verisi yok' : $kpi['hint'] }}</span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="xl:grid xl:grid-cols-[minmax(0,1fr)_18rem] xl:gap-6 xl:items-start"
        x-data="{ selected: {{ $first?->id ?? 'null' }},
            select(id, preview, show) {
                if (window.innerWidth < 1280) { window.Turbo ? Turbo.visit(show) : (location.href = show); return; }
                this.selected = id;
                const frame = document.getElementById('kullanici-onizleme');
                if (frame) frame.src = preview;
            } }">
        <div class="card min-w-0">
            {{-- Filtre şeridi --}}
            <form method="GET" action="{{ route($listRoute) }}" class="p-4 border-b border-slate-100">
                @foreach (['rol' => $filters['rol'], 'sirala' => $query['sirala'] ?? null, 'adet' => $query['adet'] ?? null] as $name => $value)
                    @if ($value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endforeach
                <div class="grid grid-cols-2 lg:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))_auto] gap-3 items-end">
                    <div class="col-span-2 lg:col-span-1">
                        <label for="kullanici-ara" class="sr-only">Ara</label>
                        <div class="relative">
                            <x-heroicon-o-magnifying-glass class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input id="kullanici-ara" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Kullanıcı adı, e-posta ara…"
                                class="w-full rounded-lg border-slate-200 pl-9 text-sm focus:border-slate-400 focus:ring-slate-400">
                        </div>
                    </div>
                    <div>
                        <label for="f-durum" class="block text-xs font-medium text-slate-500 mb-1">Hesap Durumu</label>
                        <select id="f-durum" name="durum" onchange="this.form.requestSubmit()" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                            <option value="">Tümü</option>
                            <option value="aktif" @selected($filters['durum'] === 'aktif')>Aktif</option>
                            <option value="askida" @selected($filters['durum'] === 'askida')>Askıda</option>
                        </select>
                    </div>
                    <div>
                        <label for="f-premium" class="block text-xs font-medium text-slate-500 mb-1">Premium Durumu</label>
                        <select id="f-premium" name="premium" onchange="this.form.requestSubmit()" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                            <option value="">Tümü</option>
                            <option value="aktif" @selected($filters['premium'] === 'aktif')>Aktif</option>
                            <option value="pasif" @selected($filters['premium'] === 'pasif')>Pasif</option>
                        </select>
                    </div>
                    <div>
                        <label for="f-kayit" class="block text-xs font-medium text-slate-500 mb-1">Kayıt Tarihi</label>
                        <select id="f-kayit" name="kayit" onchange="this.form.requestSubmit()" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                            <option value="">Tümü</option>
                            @foreach (\App\Http\Controllers\AdminUserController::REGISTERED_FILTERS as $value => $label)
                                <option value="{{ $value }}" @selected($filters['kayit'] === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="submit" class="btn-outline btn-sm">Filtrele</button>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
                    <div class="text-sm">
                        @if ($hasFilters)
                            <a href="{{ route($listRoute) }}" class="text-sky-700 hover:text-sky-900">Filtreleri Temizle</a>
                        @endif
                        <a href="{{ route('panel.adminpanel.kullanicilar.roller') }}" class="ml-0 {{ $hasFilters ? 'sm:ml-4 ml-3' : '' }} text-slate-500 hover:text-slate-900 inline-flex items-center gap-1">
                            <x-heroicon-o-shield-check class="w-4 h-4" /> Roller ve Yetkiler
                        </a>
                    </div>
                    <a href="{{ route('panel.adminpanel.kullanicilar.yeni') }}" class="btn-dark btn-sm">
                        <x-heroicon-o-plus class="w-4 h-4" /> Yeni Kullanıcı Ekle
                    </a>
                </div>
            </form>

            {{-- Masaüstü / tablet: tablo --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 text-left text-xs text-slate-500">
                            <th class="px-3 py-3 font-medium">
                                <a href="{{ $sortLink('ad', '-ad') }}" class="inline-flex items-center gap-1 hover:text-slate-900">
                                    Kullanıcı <x-heroicon-o-chevron-up-down class="w-3.5 h-3.5" />
                                </a>
                            </th>
                            <th class="hidden 2xl:table-cell px-3 py-3 font-medium">E-posta</th>
                            <th class="px-3 py-3 font-medium">Roller</th>
                            <th class="px-3 py-3 font-medium">Premium</th>
                            <th class="px-3 py-3 font-medium">
                                <a href="{{ $sortLink('kayit', '-kayit') }}" class="inline-flex items-center gap-1 hover:text-slate-900">
                                    Kayıt Tarihi <x-heroicon-o-chevron-up-down class="w-3.5 h-3.5" />
                                </a>
                            </th>
                            <th class="px-3 py-3 font-medium">
                                <a href="{{ $sortLink('giris', 'giris') }}" class="inline-flex items-center gap-1 hover:text-slate-900">
                                    Son Giriş <x-heroicon-o-chevron-down class="w-3.5 h-3.5" />
                                </a>
                            </th>
                            <th class="px-3 py-3 font-medium">Durum</th>
                            <th class="px-3 py-3 font-medium text-right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($users as $user)
                            <tr class="cursor-pointer transition-colors"
                                :class="selected === {{ $user->id }} ? 'xl:bg-sky-50/70' : 'hover:bg-slate-50/70'"
                                @click="if (! $event.target.closest('a, button, form, [role=menu]')) select({{ $user->id }}, @js(route('panel.adminpanel.kullanicilar.onizleme', $user)), @js(route('panel.adminpanel.kullanicilar.goster', $user)))">
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <x-avatar :name="$user->name" :id="$user->id" />
                                        <span class="min-w-0">
                                            <a href="{{ route('panel.adminpanel.kullanicilar.goster', $user) }}" class="block font-medium text-slate-900 hover:underline whitespace-nowrap">{{ $user->name }}</a>
                                            {{-- Önizleme paneli açıkken (xl) tablo sığsın diye e-posta adın altında; 2xl'de kendi sütununda. --}}
                                            <span class="block text-xs text-slate-400 2xl:hidden">{{ $user->email }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td class="hidden 2xl:table-cell px-3 py-3 text-slate-500 whitespace-nowrap">{{ $user->email }}</td>
                                <td class="px-3 py-3"><div class="flex flex-wrap gap-1">@include('panel.admin.kullanicilar._rozetler')</div></td>
                                <td class="px-3 py-3">@include('panel.admin.kullanicilar._premium')</td>
                                <td class="px-3 py-3 text-slate-500 whitespace-nowrap">{{ $user->created_at?->translatedFormat('j M Y') }}</td>
                                <td class="px-3 py-3 text-slate-500 whitespace-nowrap leading-tight">
                                    @if ($user->last_login_at)
                                        {{ $user->last_login_at->translatedFormat('j M Y') }}<br><span class="text-xs text-slate-400">{{ $user->last_login_at->format('H:i') }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-3 py-3">@include('panel.admin.kullanicilar._durum')</td>
                                <td class="px-3 py-3 text-right">@include('panel.admin.kullanicilar._menu')</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-10 text-center text-sm text-slate-400">Bu filtrelere uyan kullanıcı yok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Telefon: kart listesi --}}
            <ul class="md:hidden divide-y divide-slate-100">
                @forelse ($users as $user)
                    <li class="p-4">
                        <div class="flex items-start gap-3">
                            <x-avatar :name="$user->name" :id="$user->id" size="w-10 h-10 text-sm" />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('panel.adminpanel.kullanicilar.goster', $user) }}" class="min-w-0">
                                        <span class="block font-medium text-slate-900 truncate">{{ $user->name }}</span>
                                        <span class="block text-sm text-slate-500 truncate">{{ $user->email }}</span>
                                    </a>
                                    @include('panel.admin.kullanicilar._menu')
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                    @include('panel.admin.kullanicilar._rozetler')
                                    @include('panel.admin.kullanicilar._durum')
                                    @include('panel.admin.kullanicilar._premium')
                                </div>
                                <dl class="grid grid-cols-2 gap-2 mt-2 text-xs">
                                    <div><dt class="text-slate-400">Kayıt</dt><dd class="text-slate-600">{{ $user->created_at?->translatedFormat('j M Y') }}</dd></div>
                                    <div><dt class="text-slate-400">Son giriş</dt><dd class="text-slate-600">{{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? '—' }}</dd></div>
                                </dl>
                            </div>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-sm text-slate-400">Bu filtrelere uyan kullanıcı yok.</li>
                @endforelse
            </ul>

            {{-- Alt: toplam, sayfa başına, sayfalama --}}
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 border-t border-slate-100">
                <div class="text-sm text-slate-500">Toplam {{ number_format($users->total(), 0, ',', '.') }} kayıt</div>
                <form method="GET" action="{{ route($listRoute) }}" class="flex items-center gap-2 text-sm text-slate-500">
                    @foreach (array_diff_key($query, ['adet' => 1]) as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <label for="adet">Sayfa başına</label>
                    <select id="adet" name="adet" onchange="this.form.requestSubmit()" class="rounded-lg border-slate-200 py-1 text-sm focus:border-slate-400 focus:ring-slate-400">
                        @foreach (\App\Http\Controllers\AdminUserController::PER_PAGE as $size)
                            <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            @if ($users->hasPages())
                <div class="px-4 pb-4">{{ $users->links() }}</div>
            @endif
        </div>

        {{-- Sağ önizleme paneli (yalnız xl ve üstü; telefonda satır doğrudan profile gider). --}}
        <aside class="hidden xl:block sticky top-20">
            @if ($first)
                <turbo-frame id="kullanici-onizleme" target="_top" loading="lazy" src="{{ route('panel.adminpanel.kullanicilar.onizleme', $first) }}">
                    <div class="card p-6 text-sm text-slate-400">Yükleniyor…</div>
                </turbo-frame>
            @else
                <div class="card p-6 text-sm text-slate-400">Önizlenecek kullanıcı yok.</div>
            @endif
        </aside>
    </div>

    @include('panel.admin.kullanicilar._rol-modal')
@endsection
