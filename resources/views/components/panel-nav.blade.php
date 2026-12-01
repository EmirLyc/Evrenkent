{{--
    Panel menüsü — hem panel sayfalarının sol sütununda (layouts/panel.blade.php)
    hem de public sayfalardaki hamburger drawer'ında (layouts/public.blade.php)
    kullanılır. Tek yerden değişir, ikisi de aynı kalır.
--}}
@php
    $navGroups = [
        'Kişisel Kütüphanem' => [
            'panel.index' => ['Kitaplığım', route('panel.index'), 'book-open'],
            'panel.favorilerim' => ['Favorilerim', route('panel.favorilerim'), 'heart'],
            'panel.okuma-listem' => ['Okuma Listem', route('panel.okuma-listem'), 'bookmark'],
            'panel.okuduklarim' => ['Okuduklarım', route('panel.okuduklarim'), 'check-circle'],
        ],
        'Çalışma Alanım' => [
            'panel.defterim' => ['Defterim', route('panel.defterim'), 'pencil'],
            'panel.notlarim' => ['Notlarım', route('panel.notlarim'), 'pencil-square'],
            'panel.alintilarim' => ['Alıntılarım', route('panel.alintilarim'), 'chat-bubble-left-right'],
        ],
        'Alışveriş ve Abonelik' => [
            'panel.sepetim' => ['Sepetim', route('panel.sepetim'), 'shopping-bag'],
            'panel.satin-aldiklarim' => ['Satın Aldıklarım', route('panel.satin-aldiklarim'), 'shopping-cart'],
            'panel.aboneligim' => ['Aboneliğim', route('panel.aboneligim'), 'sparkles'],
        ],
        'Hesap ve Destek' => [
            'profile.edit' => ['Ayarlar', route('profile.edit'), 'cog-6-tooth'],
            'panel.yardim' => ['Yardım Merkezi', route('panel.yardim'), 'question-mark-circle'],
            'panel.iletisim' => ['İletişim', route('panel.iletisim'), 'envelope'],
        ],
    ];
@endphp

@php
    // Aktif öğenin sol vurgu çizgisi sidebar'ın gerçek (padding'siz) kenarına yapışsın diye
    // dıştaki sarmalayıcı artık yatayda boşluksuz (bkz. layouts/public.blade.php) — boşluk
    // ve sağ kenar payı (mr-5) her linkin kendi içinde. border-l-4 aktif olmayan öğelerde de
    // (border-transparent) yer kapladığı için satırlar arası hiza kaymıyor.
    $navLinkBase = 'flex items-center pl-4 pr-3 py-1.5 mr-5 rounded-r-lg text-sm border-l-4 transition-colors';
    $navLinkInactive = 'border-transparent text-slate-600 hover:bg-slate-100';
    // Tüm gruplarda (Yayın Yönetimi / Dergi Yönetimi / diğerleri) aktif öğe aynı stil:
    // düşük opaklıklı turuncu zemin + turuncu metin + sol turuncu çizgi. Ayrı bir "koyu"
    // aktif stil yok, panel genelinde tek bir vurgu rengi var.
    $navLinkActive = 'border-brand-500 bg-brand-50 text-brand-800 font-medium';
    $groupHeading = 'text-xs font-semibold uppercase tracking-wider mb-2.5 pl-4';
@endphp

{{-- Ziyaretçide (auth()->user() null) rol grupları hiç görünmez, sadece okur grupları görünür —
     linkleri auth korumalı olduğu için tıklanınca giriş ekranına yönlenir. --}}
{{-- Süper Admin paneli ayrı düzende (layouts/admin-panel); girişte artık herkes anasayfaya geldiği
     için (bkz. User::redirectPath()) oraya buradan geçiliyor. --}}
@if (auth()->user()?->hasRole('super_admin'))
    <div class="mb-7">
        <div class="{{ $groupHeading }} text-brand-700">Süper Admin</div>
        <div class="space-y-0.5">
            <a href="{{ route('panel.adminpanel.index') }}" class="{{ $navLinkBase }} {{ $navLinkInactive }}">
                @svg('heroicon-o-shield-check', 'w-4 h-4 shrink-0')
                <span class="ml-2.5 truncate">Yönetim Paneli</span>
            </a>
        </div>
    </div>
@endif

{{-- Yayın İşleri Sorumlusu ("Admin", 12.10.2026 revizesi) kendi paneline buradan geçer. --}}
@if (auth()->user()?->isEditorialManager())
    <div class="mb-7">
        <div class="{{ $groupHeading }} text-brand-700">Yayın İşleri</div>
        <div class="space-y-0.5">
            <a href="{{ route('panel.yayinisleri.index') }}" class="{{ $navLinkBase }} {{ $navLinkInactive }}">
                @svg('heroicon-o-clipboard-document-list', 'w-4 h-4 shrink-0')
                <span class="ml-2.5 truncate">Yayın İşleri Paneli</span>
            </a>
        </div>
    </div>
@endif

{{-- Dergi Editörü de Yayın Yönetimi'ni görür (rol PDF'i: "Yazar'ın paneline ek olarak" Dergi Yönetimi). --}}
@if (auth()->user()?->canAuthor())
    <div class="mb-7">
        <div class="{{ $groupHeading }} text-brand-700">Yayın Yönetimi</div>
        <div class="space-y-0.5">
            {{-- "Yazarın Gözünden" (2026-09-28): 3 başlık. Yayınlarım kalktı (Yayınlananlar'la çakışıyordu);
                 Gönderilenler / Geri Dönenler Taslaklarım'da durum sekmesi. Taslaklarım, eserin
                 düzenleme / detay / mesaj / çöp kutusu sayfalarında da etkin görünür. --}}
            @foreach ([
                'Taslaklarım' => [route('panel.yayinlarim.taslaklarim'), 'document-text', ['panel.yayinlarim.taslaklarim*', 'panel.yayinlarim.cop-kutusu', 'panel.yayinlarim.kitap.*', 'panel.yayinlarim.makale.*']],
                'Yayınlananlar' => [route('panel.yayinlarim.yayinlananlar'), 'book-open', ['panel.yayinlarim.yayinlananlar']],
                'İstatistiklerim' => [route('panel.yayinlarim.istatistiklerim'), 'chart-bar', ['panel.yayinlarim.istatistiklerim']],
                // Faz I4: eserlerin sorumlusu / derginin editörüyle yazışmalar (okunmamış rozeti).
                'Yazışmalar' => [route('panel.yazismalar'), 'chat-bubble-left-right', ['panel.yazismalar', 'panel.mesajlar.*']],
            ] as $label => [$href, $icon, $patterns])
                <a href="{{ $href }}" class="{{ $navLinkBase }} {{ request()->routeIs(...$patterns) ? $navLinkActive : $navLinkInactive }}">
                    @svg('heroicon-o-' . $icon, 'w-4 h-4 shrink-0')
                    <span class="ml-2.5 truncate flex-1">{{ $label }}</span>
                    @if ($label === 'Yazışmalar' && ($authorUnread = \App\Support\Conversations::totalUnread(auth()->user())) > 0)
                        <span class="ml-2 min-w-[1.25rem] h-5 px-1 rounded-full bg-red-500 text-white text-[11px] leading-5 text-center shrink-0" title="Okunmamış mesaj">{{ $authorUnread }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
@endif

@if (auth()->user()?->hasRole('dergi_editoru'))
    <div class="mb-7">
        <div class="{{ $groupHeading }} text-brand-700">Dergi Yönetimi</div>
        <div class="space-y-0.5">
            @foreach ([
                'panel.dergi.index' => ['Ana Sayfa', route('panel.dergi.index'), 'home'],
                'panel.dergi.sayilarim' => ['Sayılarım', route('panel.dergi.sayilarim'), 'newspaper'],
                'panel.dergi.makale-havuzu' => ['Makale Havuzu', route('panel.dergi.makale-havuzu'), 'rectangle-stack'],
                'panel.dergi.yayin-takvimi' => ['Yayın Takvimi', route('panel.dergi.yayin-takvimi'), 'calendar'],
            ] as $routeName => [$label, $href, $icon])
                <a href="{{ $href }}" class="{{ $navLinkBase }} {{ request()->routeIs($routeName) ? $navLinkActive : $navLinkInactive }}">
                    @svg('heroicon-o-' . $icon, 'w-4 h-4 shrink-0')
                    <span class="ml-2.5 truncate">{{ $label }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif

@foreach ($navGroups as $group => $links)
    <div class="mb-7">
        <div class="{{ $groupHeading }} text-slate-400">{{ $group }}</div>
        <div class="space-y-0.5">
            @foreach ($links as $routeName => [$label, $href, $icon])
                <a href="{{ $href }}" class="{{ $navLinkBase }} {{ request()->routeIs($routeName) ? $navLinkActive : $navLinkInactive }}">
                    @svg('heroicon-o-' . $icon, 'w-4 h-4 shrink-0')
                    <span class="ml-2.5 truncate">{{ $label }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endforeach

{{-- Çıkış Yap — bilerek diğer linklerden ayrı ve kırmızı: hem header'ı
     kalabalıklaştırmasın (mobilde daha da sıkışıktı) hem de yanlışlıkla
     tıklanmasın diye görsel olarak ayrışıyor. Ziyaretçide aynı yerde Giriş Yap /
     Kayıt Ol var (header'da da var ama mobilde sidebar açıkken el altında olsun). --}}
<div class="pt-3 mt-1 mr-5 border-t border-slate-200">
    @auth
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full flex items-center gap-2 pl-4 pr-3 py-1.5 rounded-lg text-sm text-red-600 hover:bg-red-50 transition-colors">
                <x-heroicon-o-arrow-right-on-rectangle class="w-4 h-4" />
                Çıkış Yap
            </button>
        </form>
    @else
        <div class="flex gap-2 pl-4">
            <a href="{{ route('login') }}" class="btn-dark btn-sm flex-1">Giriş Yap</a>
            <a href="{{ route('register') }}" class="btn-outline btn-sm flex-1">Kayıt Ol</a>
        </div>
    @endauth
</div>
