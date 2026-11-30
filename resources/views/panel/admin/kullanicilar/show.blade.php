@extends('layouts.admin-panel')

@section('title', $user->name)

{{--
    Kullanıcıyı Görüntüle (yönetim revizesi Faz I6 — mockup 10.3). Sekmeler ?sekme= ile;
    verisi olanlar dolu, olmayanlar (Notlar) dürüst boş durum. Askıya alma kartı altta.
--}}
@php
    $canSuspend = auth()->user()->can('suspend', $user);
    $canChangeRole = auth()->user()->can('changeRole', $user);
    $suspended = $user->isSuspended();
    $tabUrl = fn (string $key) => route('panel.adminpanel.kullanicilar.goster', $key === 'genel' ? $user : [$user, 'sekme' => $key]);
    $field = fn ($value) => filled($value) ? $value : '—';
    $optIn = function (?bool $value) {
        return match ($value) {
            true => '<span class="inline-flex rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">Evet</span>',
            false => '<span class="inline-flex rounded-md bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">Hayır</span>',
            default => '<span class="text-slate-400">Belirtilmemiş</span>',
        };
    };
@endphp

@section('content')
    @include('panel.admin.kullanicilar._ust', ['back' => route('panel.adminpanel.kullanicilar.index'), 'crumb' => null])

    {{-- Profil başlığı --}}
    <div class="flex flex-col sm:flex-row sm:items-start gap-4 mb-6">
        <x-avatar :name="$user->name" :id="$user->id" size="w-20 h-20 text-2xl" />
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-serif text-2xl sm:text-3xl font-semibold text-slate-900 break-words">{{ $user->name }}</h1>
                @include('panel.admin.kullanicilar._durum')
            </div>
            <div class="text-sm text-slate-500 mt-1 flex flex-wrap gap-x-4 gap-y-0.5">
                <span>ID: {{ $user->id }}</span>
                <span>Kayıt: {{ $user->created_at?->translatedFormat('j M Y') }}</span>
                <span>Son giriş: {{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? '—' }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2 mt-3">
                @include('panel.admin.kullanicilar._rozetler')
                @if ($canChangeRole)
                    @include('panel.admin.kullanicilar._rol-dugme', ['user' => $user, 'label' => 'Rolü Düzenle', 'icon' => true, 'class' => 'inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:border-slate-300'])
                @endif
            </div>
        </div>
        <div class="flex items-center gap-2 sm:shrink-0">
            <a href="{{ route('panel.adminpanel.kullanicilar.duzenle', $user) }}" class="btn-outline btn-sm">
                <x-heroicon-o-pencil-square class="w-4 h-4" /> Bilgileri Düzenle
            </a>
            <a href="{{ route('panel.adminpanel.kullanicilar.gecmis', $user) }}" class="btn-outline btn-sm" title="Hesap Geçmişi">
                <x-heroicon-o-clock class="w-4 h-4" /> <span class="hidden sm:inline">Hesap Geçmişi</span>
            </a>
        </div>
    </div>

    {{-- Sekmeler (telefonda yatay kayar) --}}
    <nav aria-label="Kullanıcı sekmeleri" class="-mx-4 sm:mx-0 mb-6 border-b border-slate-200">
        <div class="flex gap-1 overflow-x-auto px-4 sm:px-0 scrollbar-none">
            @foreach ($tabs as $key => $label)
                <a href="{{ $tabUrl($key) }}" @class([
                    'shrink-0 whitespace-nowrap px-3 sm:px-4 py-2.5 text-sm border-b-2 -mb-px transition-colors',
                    'border-sky-700 text-sky-800 font-medium' => $tab === $key,
                    'border-transparent text-slate-500 hover:text-slate-900' => $tab !== $key,
                ]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
    </nav>

    @if ($tab === 'genel')
        {{-- Durum kartları --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
            <div class="card p-4 flex items-start gap-3">
                <span @class(['hidden sm:flex items-center justify-center w-11 h-11 rounded-xl shrink-0', 'bg-red-50 text-red-600' => $suspended, 'bg-emerald-50 text-emerald-600' => ! $suspended])>
                    <x-heroicon-o-user class="w-6 h-6" />
                </span>
                <div class="min-w-0">
                    <div class="text-xs text-slate-500">Hesap Durumu</div>
                    <div @class(['font-serif text-lg font-semibold', 'text-red-700' => $suspended, 'text-emerald-700' => ! $suspended])>{{ $suspended ? 'Askıda' : 'Aktif' }}</div>
                    <div class="text-xs text-slate-400">{{ $suspended ? ($user->suspended_until ? $user->suspended_until->translatedFormat('j M Y').' tarihine kadar' : 'Süresiz') : 'Sorunsuz' }}</div>
                </div>
            </div>
            <div class="card p-4 flex items-start gap-3">
                <span class="hidden sm:flex items-center justify-center w-11 h-11 rounded-xl shrink-0 bg-sky-50 text-sky-600"><x-heroicon-o-calendar class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <div class="text-xs text-slate-500">Kayıt Tarihi</div>
                    <div class="font-serif text-lg font-semibold text-slate-900">{{ $user->created_at?->translatedFormat('j M Y') }}</div>
                    <div class="text-xs text-slate-400">{{ $user->created_at?->diffForHumans() }}</div>
                </div>
            </div>
            <div class="card p-4 flex items-start gap-3">
                <span class="hidden sm:flex items-center justify-center w-11 h-11 rounded-xl shrink-0 bg-emerald-50 text-emerald-600"><x-heroicon-o-arrow-right-end-on-rectangle class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <div class="text-xs text-slate-500">Son Giriş</div>
                    <div class="font-serif text-lg font-semibold text-slate-900">{{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? 'Kayıt yok' }}</div>
                    @if ($online)
                        <div class="text-xs text-emerald-600 inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500"></span> Çevrimiçi</div>
                    @else
                        <div class="text-xs text-slate-400">{{ $user->last_login_at ? $user->last_login_at->diffForHumans() : 'Giriş kaydı bu sürümle tutulmaya başlandı' }}</div>
                    @endif
                </div>
            </div>
            <div class="card p-4 flex items-start gap-3">
                <span class="hidden sm:flex items-center justify-center w-11 h-11 rounded-xl shrink-0 bg-amber-50 text-amber-500"><x-heroicon-o-sparkles class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <div class="text-xs text-slate-500">Premium Durumu</div>
                    <div @class(['font-serif text-lg font-semibold', 'text-slate-900' => $premium['state'] === 'aktif', 'text-red-700' => $premium['state'] === 'bitti', 'text-slate-500' => $premium['state'] === 'yok'])>{{ $premium['label'] }}</div>
                    <div class="text-xs text-slate-400">{{ $premium['detail'] }}</div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4 sm:gap-6 items-start">
            <div class="space-y-4 sm:space-y-6 min-w-0">
                <section class="card p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="font-serif text-lg font-semibold text-slate-900">Kullanıcı Bilgileri</h2>
                        <a href="{{ route('panel.adminpanel.kullanicilar.duzenle', $user) }}" class="inline-flex items-center gap-1 rounded-md border border-slate-200 px-2.5 py-1 text-xs text-slate-700 hover:border-slate-300">
                            <x-heroicon-o-pencil class="w-3.5 h-3.5" /> Düzenle
                        </a>
                    </div>
                    <dl class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-x-3 gap-y-2 text-sm">
                        <dt class="text-slate-400">Ad Soyad</dt><dd class="text-slate-800">{{ $user->name }}</dd>
                        <dt class="text-slate-400">E-posta</dt><dd class="text-slate-800 break-all">{{ $user->email }}</dd>
                        <dt class="text-slate-400">Telefon</dt><dd class="text-slate-800">{{ $field($user->phone) }}</dd>
                        <dt class="text-slate-400">Doğum Tarihi</dt><dd class="text-slate-800">{{ $user->birth_date?->translatedFormat('j M Y') ?? '—' }}</dd>
                        <dt class="text-slate-400">Ülke</dt><dd class="text-slate-800">{{ $field($user->country) }}</dd>
                        <dt class="text-slate-400">Şehir</dt><dd class="text-slate-800">{{ $field($user->city) }}</dd>
                        <dt class="text-slate-400">Kayıt Tarihi</dt><dd class="text-slate-800">{{ $user->created_at?->translatedFormat('j M Y H:i') }}</dd>
                        <dt class="text-slate-400">Son Giriş</dt><dd class="text-slate-800">{{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? '—' }}</dd>
                        <dt class="text-slate-400">E-posta Doğrulama</dt><dd class="text-slate-800">{{ $user->email_verified_at ? 'Doğrulandı' : 'Doğrulanmadı' }}</dd>
                        <dt class="text-slate-400">Dil Tercihi</dt><dd class="text-slate-800">{{ \App\Support\AccountHistory::LOCALES[$user->locale] ?? '—' }}</dd>
                        <dt class="text-slate-400">Bülten Aboneliği</dt><dd>{!! $optIn($user->newsletter_opt_in) !!}</dd>
                        <dt class="text-slate-400">Pazarlama İletişimi</dt><dd>{!! $optIn($user->marketing_opt_in) !!}</dd>
                    </dl>
                </section>

                <section class="card p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="font-serif text-lg font-semibold text-slate-900">Roller</h2>
                        @if ($canChangeRole)
                            @include('panel.admin.kullanicilar._rol-dugme', ['user' => $user, 'label' => 'Rol Düzenle', 'class' => 'rounded-md border border-slate-200 px-2.5 py-1 text-xs text-slate-700 hover:border-slate-300'])
                        @endif
                    </div>
                    @include('panel.admin.kullanicilar._roller-liste')
                </section>
            </div>

            <div class="space-y-4 sm:space-y-6 min-w-0">
                <section class="card p-5">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="font-serif text-lg font-semibold text-slate-900">İlgili Yayınlar</h2>
                        @if ($publications->count() > 3)
                            <a href="{{ $tabUrl('yayinlar') }}" class="text-sm text-sky-700 hover:text-sky-900">Tümünü Gör →</a>
                        @endif
                    </div>
                    @include('panel.admin.kullanicilar._yayinlar', ['items' => $publications->take(3)])
                </section>

                <section class="card p-5">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="font-serif text-lg font-semibold text-slate-900">Satın Alımlar</h2>
                        @if ($purchases->count() > 3)
                            <a href="{{ $tabUrl('satin-alimlar') }}" class="text-sm text-sky-700 hover:text-sky-900">Tümünü Gör →</a>
                        @endif
                    </div>
                    @include('panel.admin.kullanicilar._satin-alimlar', ['items' => $purchases->take(3)])
                </section>
            </div>

            <div class="space-y-4 sm:space-y-6 min-w-0 lg:col-span-2 xl:col-span-1">
                <section class="card p-5">
                    <div class="flex items-center justify-between mb-1">
                        <h2 class="font-serif text-lg font-semibold text-slate-900">Son Etkinlikler</h2>
                        <a href="{{ $tabUrl('etkinlik') }}" class="text-sm text-sky-700 hover:text-sky-900">Tümünü Gör →</a>
                    </div>
                    @if ($activities->isEmpty())
                        <p class="text-sm text-slate-400 py-2">Kayıtlı etkinlik yok.</p>
                    @else
                        <ul class="divide-y divide-slate-50">
                            @foreach ($activities as $activity)
                                @include('panel.admin.kullanicilar._etkinlik')
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="card p-5">
                    <div class="flex items-center justify-between mb-1">
                        <h2 class="font-serif text-lg font-semibold text-slate-900">Güvenlik ve İşlem Kayıtları</h2>
                        <a href="{{ $tabUrl('guvenlik') }}" class="text-sm text-sky-700 hover:text-sky-900">Tümünü Gör →</a>
                    </div>
                    @if ($securityLogs->isEmpty())
                        <p class="text-sm text-slate-400 py-2">Kayıtlı güvenlik olayı yok.</p>
                    @else
                        <ul class="divide-y divide-slate-50">
                            @foreach ($securityLogs as $activity)
                                @include('panel.admin.kullanicilar._etkinlik', ['showDevice' => true])
                            @endforeach
                        </ul>
                    @endif
                </section>

                @include('panel.admin.kullanicilar._askiya-al')
            </div>
        </div>
    @elseif ($tab === 'roller')
        <section class="card p-5 max-w-3xl">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-serif text-lg font-semibold text-slate-900">Roller ve Yetkiler</h2>
                @if ($canChangeRole)
                    @include('panel.admin.kullanicilar._rol-dugme', ['user' => $user, 'label' => 'Rolü Düzenle', 'class' => 'btn-outline btn-sm'])
                @endif
            </div>
            @include('panel.admin.kullanicilar._roller-liste')
            <p class="text-sm text-slate-500 mt-4">Her kullanıcı yalnızca bir role sahip olabilir; üst roller alttakilerin yetkilerini kapsar (Dergi Editörü ⊃ Yazar ⊃ Okur, Yayın İşleri Sorumlusu ⊃ Okur). Rollerin ayrıntısı: <a href="{{ route('panel.adminpanel.kullanicilar.roller') }}" class="text-sky-700 hover:underline">Roller ve Yetkiler</a>.</p>
        </section>
    @elseif ($tab === 'yayinlar')
        <section class="card p-5">
            <h2 class="font-serif text-lg font-semibold text-slate-900 mb-2">İlgili Yayınlar <span class="text-sm font-sans font-normal text-slate-400">({{ $publications->count() }})</span></h2>
            @include('panel.admin.kullanicilar._yayinlar', ['items' => $publications])
        </section>
    @elseif ($tab === 'satin-alimlar')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 items-start">
            <section class="card p-5">
                <h2 class="font-serif text-lg font-semibold text-slate-900 mb-2">Satın Alımlar <span class="text-sm font-sans font-normal text-slate-400">({{ $purchases->count() }})</span></h2>
                @include('panel.admin.kullanicilar._satin-alimlar', ['items' => $purchases])
            </section>
            <section class="card p-5">
                <h2 class="font-serif text-lg font-semibold text-slate-900 mb-2">Premium Abonelikler</h2>
                @forelse ($subscriptions as $subscription)
                    <div class="flex items-center justify-between gap-3 py-2 border-b border-slate-50 last:border-0 text-sm">
                        <div>
                            <div class="text-slate-800">{{ $subscription->plan->label() }} Premium</div>
                            <div class="text-xs text-slate-400">{{ $subscription->starts_at?->translatedFormat('j M Y') }} – {{ $subscription->ends_at?->translatedFormat('j M Y') }}</div>
                        </div>
                        <div class="text-slate-800 whitespace-nowrap">₺{{ number_format((float) $subscription->amount, 2, ',', '.') }}</div>
                    </div>
                @empty
                    <p class="text-sm text-slate-400 py-2">Premium abonelik satın alımı yok.{{ $user->isPremium() ? ' (Premium Süper Admin tarafından verilmiş.)' : '' }}</p>
                @endforelse
            </section>
        </div>
    @elseif ($tab === 'etkinlik')
        <section class="card p-5">
            <div class="flex items-center justify-between mb-1">
                <h2 class="font-serif text-lg font-semibold text-slate-900">Etkinlik Geçmişi</h2>
                <a href="{{ route('panel.adminpanel.kullanicilar.gecmis', $user) }}" class="text-sm text-sky-700 hover:text-sky-900">Filtreli hesap geçmişi →</a>
            </div>
            @if ($activities->isEmpty())
                <p class="text-sm text-slate-400 py-2">Kayıtlı etkinlik yok.</p>
            @else
                <ul class="divide-y divide-slate-50">
                    @foreach ($activities as $activity)
                        @include('panel.admin.kullanicilar._etkinlik')
                    @endforeach
                </ul>
            @endif
        </section>
    @elseif ($tab === 'guvenlik')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 items-start">
            <section class="card p-5">
                <h2 class="font-serif text-lg font-semibold text-slate-900 mb-1">Güvenlik Olayları</h2>
                @if ($securityLogs->isEmpty())
                    <p class="text-sm text-slate-400 py-2">Kayıtlı güvenlik olayı yok.</p>
                @else
                    <ul class="divide-y divide-slate-50">
                        @foreach ($securityLogs as $activity)
                            @include('panel.admin.kullanicilar._etkinlik', ['showDevice' => true])
                        @endforeach
                    </ul>
                @endif
            </section>
            <div class="space-y-4 sm:space-y-6">
                <section class="card p-5">
                    <h2 class="font-serif text-lg font-semibold text-slate-900 mb-2">Açık Oturumlar</h2>
                    @forelse ($sessions as $session)
                        <div class="flex items-center justify-between gap-3 py-2 border-b border-slate-50 last:border-0 text-sm">
                            <div>
                                <div class="text-slate-800">{{ $session['device'] ?? 'Bilinmeyen cihaz' }}</div>
                                <div class="text-xs text-slate-400">IP: {{ $session['ip'] ?? '—' }}</div>
                            </div>
                            <div class="text-xs text-slate-500 text-right">Son etkinlik<br>{{ $session['last']->translatedFormat('j M Y H:i') }}</div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400 py-1">Açık oturum yok.</p>
                    @endforelse
                </section>
                <section class="card p-5 text-sm">
                    <h2 class="font-serif text-lg font-semibold text-slate-900 mb-2">Son Giriş</h2>
                    <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2">
                        <dt class="text-slate-400">Zaman</dt><dd class="text-slate-800">{{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? '—' }}</dd>
                        <dt class="text-slate-400">IP</dt><dd class="text-slate-800">{{ $user->last_login_ip ?? '—' }}</dd>
                        <dt class="text-slate-400">İki aşamalı doğrulama</dt><dd class="text-slate-500">Platformda yok</dd>
                    </dl>
                </section>
                @include('panel.admin.kullanicilar._askiya-al')
            </div>
        </div>
    @else
        <section class="card p-8 text-center max-w-xl mx-auto">
            <x-heroicon-o-chat-bubble-bottom-center-text class="w-10 h-10 text-slate-300 mx-auto" />
            <h2 class="font-serif text-lg font-semibold text-slate-900 mt-3">Yönetici notu yok</h2>
            <p class="text-sm text-slate-500 mt-1">Kullanıcıya özel yönetici notları henüz tutulmuyor. Notların içeriği ve kimlerin göreceği netleşince bu sekme açılacak.</p>
        </section>
    @endif

    @include('panel.admin.kullanicilar._rol-modal')
@endsection
