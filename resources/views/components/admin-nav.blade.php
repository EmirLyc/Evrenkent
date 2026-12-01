{{--
    Süper Admin sidebar'ı — 12.10.2026 yönetim revizesi (Faz I1), "Süper Admin'e Dair" Word
    menüsü + 2.0 görseli. Word listesi esas (görsellerde Yazışmalar / İletişim / Sistem Durumu
    bazen eksik çizilmiş). Her kalem ya çalışan bir sayfaya ya da dürüst "yakında" sayfasına
    gider (App\Support\SuperAdminNav::UPCOMING). Yeni menüde yeri olmayan eski sayfalar
    kaldırılmadı, üst kalemlerinin sekmelerinde duruyor (x-admin-subnav):
      Kitaplar → Onay Bekleyenler, Reddedilenler · Dergiler → Dergi Sayıları, Makaleler,
      Onay Bekleyenler, Reddedilenler · Platform Ayarları → Premium Sistemi, İndirimler ·
      Kullanıcılar → rol sekmeleri + Roller ve Yetkiler.
    Renkler bilerek eski paletle (koyu lacivert + turuncu etkin); yeni tema Faz I9.
--}}
@php
    $pending = [\App\Enums\ContentStatus::Gonderildi, \App\Enums\ContentStatus::Incelemede];
    // Kitapta Süper Admin'i bekleyen: ilk değerlendirme + nihai onay (Faz I2; editoryal süreç sorumluda).
    $pendingBooks = \App\Models\Book::where(fn ($q) => $q->where('status', \App\Enums\ContentStatus::Gonderildi)
        ->orWhere('review_stage', \App\Enums\ReviewStage::NihaiOnayda))->count();
    $pendingMagazine = \App\Models\Article::whereIn('status', $pending)->count()
        + \App\Models\MagazineIssue::whereIn('status', $pending)->count();

    // Faz I4: Süper Admin'in yazabildiği (iç yazışma / kendi sorumlu olduğu) yazışmalarda okunmamış.
    $unreadMessages = \App\Support\Conversations::totalUnread(auth()->user());

    $section = \App\Support\SuperAdminNav::section(request());
    $soon = fn (string $key) => route('panel.adminpanel.placeholder', $key);

    $groups = [
        '' => [
            ['genel-bakis', 'Genel Bakış', 'home', route('panel.adminpanel.index')],
        ],
        'Yayın İşleri Yönetimi' => [
            ['kitaplar', 'Kitaplar', 'book-open', route('panel.adminpanel.kitaplar.index'), $pendingBooks],
            ['dergiler', 'Dergiler', 'newspaper', route('panel.adminpanel.dergiler.index'), $pendingMagazine],
            ['sozlukler', 'Sözlükler', 'language', route('panel.adminpanel.kitaplar.index', ['tur' => 'sozluk'])],
            ['yayin-takvimi', 'Yayın Takvimi', 'calendar-days', route('panel.adminpanel.yayin-takvimi')],
            ['yazismalar', 'Yazışmalar', 'chat-bubble-left-right', route('panel.adminpanel.yazismalar'), $unreadMessages],
        ],
        'Finans Yönetimi' => [
            ['gelir-analizi', 'Gelir Analizi', 'chart-bar', $soon('gelir-analizi')],
            ['hak-edisler', 'Hak Edişler ve Ödemeler', 'receipt-percent', $soon('hak-edisler')],
            ['finansal-mutabakat', 'Finansal Mutabakat', 'scale', $soon('finansal-mutabakat')],
        ],
        'Kullanıcı Yönetimi' => [
            ['kullanicilar', 'Kullanıcılar', 'users', route('panel.adminpanel.kullanicilar.index')],
        ],
        'Platform Yönetimi' => [
            ['kategoriler', 'Kategoriler', 'adjustments-horizontal', route('panel.adminpanel.kategoriler.index')],
            ['platform-ayarlari', 'Platform Ayarları', 'cog-6-tooth', route('panel.adminpanel.platform-ayarlari')],
            ['sistem-durumu', 'Sistem Durumu', 'signal', $soon('sistem-durumu')],
            ['guvenlik-kayitlari', 'Güvenlik ve İşlem Kayıtları', 'shield-check', $soon('guvenlik-kayitlari')],
        ],
        'Hesap ve Destek' => [
            ['hesabim', 'Hesabım', 'user-circle', route('profile.edit')],
            ['yardim', 'Yardım Merkezi', 'question-mark-circle', route('panel.yardim')],
            ['iletisim', 'İletişim', 'envelope', route('panel.iletisim')],
        ],
    ];

    // Etkin kalem: sol turuncu çizgi + açık zemin (madde 36'daki tek etkin stil); çizgi sidebar'ın
    // gerçek kenarına yapışık, mr-5 sağda pay bırakıyor.
    $navLinkBase = 'flex items-center justify-between gap-2 pl-3 pr-3 py-1.5 mr-5 rounded-r-lg text-sm border-l-4 transition-colors';
    $navLinkActive = 'border-brand-500 bg-brand-50 text-brand-800 font-medium';
    $navLinkInactive = 'border-transparent text-slate-300 hover:bg-slate-800';
    $groupHeading = 'text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2.5 pl-4';
@endphp

<nav aria-label="Süper Admin menüsü" data-admin-nav>
    @foreach ($groups as $group => $links)
        <div class="{{ $group === '' ? 'mb-6' : 'mb-7' }}">
            @if ($group !== '')
                <div class="{{ $groupHeading }}">{{ $group }}</div>
            @endif
            <div class="space-y-0.5">
                @foreach ($links as $link)
                    @php([$key, $label, $icon, $href] = $link)
                    <a href="{{ $href }}" data-nav-key="{{ $key }}" @if ($section === $key) aria-current="page" @endif
                        class="{{ $navLinkBase }} {{ $section === $key ? $navLinkActive : $navLinkInactive }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            @svg('heroicon-o-' . $icon, 'w-4 h-4 shrink-0')
                            <span class="truncate">{{ $label }}</span>
                        </span>
                        @if (! empty($link[4]))
                            <span class="min-w-[1.25rem] h-5 px-1 rounded-full bg-brand-500 text-white text-[11px] leading-5 text-center shrink-0" title="{{ $key === 'yazismalar' ? 'Okunmamış mesaj' : 'Onay bekleyen' }}">{{ $link[4] }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="pt-3 mt-1 mr-5 border-t border-slate-800">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full flex items-center gap-2 pl-4 pr-3 py-1.5 rounded-lg text-sm text-red-400 hover:bg-red-950/50 transition-colors">
                <x-heroicon-o-arrow-right-on-rectangle class="w-4 h-4" />
                Çıkış Yap
            </button>
        </form>
    </div>

    <figure class="mt-8 mr-5 pl-4 text-slate-400">
        <blockquote class="font-serif italic text-sm leading-snug">“Okumanın yeni bir evreni var.”</blockquote>
        <figcaption class="mt-1.5 text-[10px] tracking-[0.25em] uppercase text-slate-500">— Evrenkent —</figcaption>
    </figure>
</nav>
