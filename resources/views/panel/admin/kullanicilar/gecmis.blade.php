@extends('layouts.admin-panel')

@section('title', 'Hesap Geçmişi — '.$user->name)

{{--
    Hesap Geçmişi (yönetim revizesi Faz I6 — mockup 10.5): kullanıcının konusu ya da yapanı
    olduğu işlem kayıtları (activity_log), kategori / dönem / tarih aralığı filtreleri.
    Telefonda tablo yerine zaman çizelgesi kartları.
--}}
@php
    $history = \App\Support\AccountHistory::class;
@endphp

@section('content')
    @include('panel.admin.kullanicilar._ust', ['back' => route('panel.adminpanel.kullanicilar.goster', $user), 'crumb' => 'Hesap Geçmişi'])

    <div class="card p-4 sm:p-5 mb-4 flex flex-col sm:flex-row sm:items-center gap-4">
        <x-avatar :name="$user->name" :id="$user->id" size="w-16 h-16 text-xl" />
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-serif text-2xl font-semibold text-slate-900">{{ $user->name }}</h1>
                @include('panel.admin.kullanicilar._durum')
            </div>
            <div class="text-sm text-slate-500 mt-1 flex flex-wrap gap-x-3 gap-y-0.5">
                <span>ID: {{ $user->id }}</span><span class="break-all">{{ $user->email }}</span>
            </div>
            <div class="text-sm text-slate-500 flex flex-wrap gap-x-3">
                <span>Kayıt: {{ $user->created_at?->translatedFormat('j M Y') }}</span>
                <span>Son giriş: {{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? '—' }}</span>
            </div>
        </div>
        <a href="{{ route('panel.adminpanel.kullanicilar.goster', $user) }}" class="btn-outline btn-sm self-start sm:self-center">
            <x-heroicon-o-user class="w-4 h-4" /> Kullanıcıya Git
        </a>
    </div>

    <div class="card">
        <div class="p-4 sm:p-5 border-b border-slate-100">
            <h2 class="font-serif text-2xl font-semibold text-slate-900">Hesap Geçmişi</h2>
            <p class="text-sm text-slate-500 mt-1">Kullanıcının hesap, yetki ve güvenlik işlemlerini kronolojik olarak inceleyin.</p>

            <form method="GET" action="{{ route('panel.adminpanel.kullanicilar.gecmis', $user) }}" class="grid grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto_auto] gap-3 mt-4 items-end">
                <div>
                    <label for="g-islem" class="sr-only">İşlem türü</label>
                    <select id="g-islem" name="islem" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                        <option value="">Tüm İşlemler</option>
                        @foreach ($history::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected($filters['islem'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="g-donem" class="sr-only">Dönem</label>
                    <select id="g-donem" name="donem" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                        <option value="">Tüm Zamanlar</option>
                        @foreach ($history::PERIODS as $key => $label)
                            <option value="{{ $key }}" @selected($filters['donem'] === (string) $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="g-baslangic" class="block text-xs text-slate-500 mb-1">Başlangıç tarihi</label>
                    <input id="g-baslangic" type="date" name="baslangic" value="{{ $filters['baslangic'] }}" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                </div>
                <div>
                    <label for="g-bitis" class="block text-xs text-slate-500 mb-1">Bitiş tarihi</label>
                    <input id="g-bitis" type="date" name="bitis" value="{{ $filters['bitis'] }}" class="w-full rounded-lg border-slate-200 text-sm focus:border-slate-400 focus:ring-slate-400">
                </div>
                <button type="submit" class="btn-outline btn-sm justify-center">
                    <x-heroicon-o-funnel class="w-4 h-4" /> Filtrele
                </button>
                <a href="{{ route('panel.adminpanel.kullanicilar.gecmis', $user) }}" class="inline-flex items-center justify-center rounded-lg bg-sky-50 px-4 py-2 text-sm text-sky-800 hover:bg-sky-100">Temizle</a>
            </form>
        </div>

        @if ($activities->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-slate-400">
                {{ array_filter($filters) ? 'Bu filtrelere uyan kayıt yok.' : 'Bu kullanıcı için kayıtlı işlem yok.' }}
            </p>
        @else
            {{-- Masaüstü: tablo --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 text-left text-xs text-slate-500">
                            <th class="pl-5 pr-2 py-3 w-12"><span class="sr-only">Tür</span></th>
                            <th class="px-3 py-3 font-medium whitespace-nowrap">Tarih ve Saat ↓</th>
                            <th class="px-3 py-3 font-medium">İşlem</th>
                            <th class="px-3 py-3 font-medium">Açıklama</th>
                            <th class="px-3 py-3 font-medium whitespace-nowrap">İlgili Bilgi</th>
                            <th class="px-3 py-3 font-medium whitespace-nowrap">İşlemi Yapan</th>
                            <th class="px-3 pr-5 py-3 font-medium whitespace-nowrap">IP / Cihaz</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($activities as $activity)
                            @php
                                [$icon, $iconClasses] = $history::icon($activity);
                                [$ip, $device] = $history::device($activity);
                                $category = $history::category($activity);
                            @endphp
                            <tr>
                                <td class="pl-5 pr-2 py-3">
                                    <span class="flex items-center justify-center w-9 h-9 rounded-full {{ $iconClasses }}">
                                        <x-dynamic-component :component="'heroicon-o-'.$icon" class="w-4 h-4" />
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-slate-500 whitespace-nowrap leading-tight">{{ $activity->created_at->translatedFormat('j M Y') }}<br>{{ $activity->created_at->format('H:i') }}</td>
                                <td class="px-3 py-3 font-serif font-semibold text-slate-900">{{ $history::title($activity) }}</td>
                                <td class="px-3 py-3 text-slate-500 max-w-xs">{{ $history::detail($activity) }}</td>
                                <td class="px-3 py-3"><span class="inline-flex rounded-md px-2 py-0.5 text-xs font-medium {{ $history::categoryClasses($category) }}">{{ $history::CATEGORIES[$category] }}</span></td>
                                <td class="px-3 py-3 text-slate-700">{{ $history::actor($activity, $user) }}</td>
                                <td class="px-3 pr-5 py-3 text-slate-500 leading-tight">{{ $ip ?? '—' }}@if ($device)<br><span class="text-xs">{{ $device }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Telefon: zaman çizelgesi --}}
            <ol class="md:hidden divide-y divide-slate-100">
                @foreach ($activities as $activity)
                    @php
                        [$icon, $iconClasses] = $history::icon($activity);
                        [$ip, $device] = $history::device($activity);
                        $category = $history::category($activity);
                    @endphp
                    <li class="flex gap-3 p-4">
                        <span class="flex items-center justify-center w-9 h-9 rounded-full shrink-0 {{ $iconClasses }}">
                            <x-dynamic-component :component="'heroicon-o-'.$icon" class="w-4 h-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-serif font-semibold text-slate-900">{{ $history::title($activity) }}</span>
                                <span class="inline-flex shrink-0 rounded-md px-2 py-0.5 text-xs font-medium {{ $history::categoryClasses($category) }}">{{ $history::CATEGORIES[$category] }}</span>
                            </div>
                            <p class="text-sm text-slate-500 mt-0.5 break-words">{{ $history::detail($activity) }}</p>
                            <p class="text-xs text-slate-400 mt-1">
                                {{ $activity->created_at->translatedFormat('j M Y H:i') }} · {{ $history::actor($activity, $user) }}
                                @if ($ip || $device)
                                    <br>{{ collect([$ip, $device])->filter()->implode(' · ') }}
                                @endif
                            </p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-5 py-4 border-t border-slate-100">
            <div class="text-sm text-slate-500">Toplam {{ number_format($activities->total(), 0, ',', '.') }} kayıt</div>
            @if ($activities->hasPages())
                <div>{{ $activities->links() }}</div>
            @endif
        </div>
    </div>
@endsection
