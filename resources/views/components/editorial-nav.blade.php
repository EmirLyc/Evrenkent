{{--
    Yayın İşleri Sorumlusu ("Admin") sidebar'ı — 12.10.2026 revizesi, "Admine Dair" Word'ü
    (5 sekme) + 2.0 / 5.0 görselleri. Kullanıcı kartı 2.0'daki gibi sidebar'ın tepesinde.
    Renkler bilerek Süper Admin'le aynı eski palet (koyu lacivert + turuncu etkin) — 5.0
    Takvim görseli de koyu lacivert; yeni tema Faz I9.
--}}
@php
    $user = auth()->user();
    // Faz I2: kuyrukta işlem bekleyen (İnceleme bekliyor + Yeniden inceleme) eser sayısı.
    $queueCount = \App\Models\Book::query()->assignedTo($user)
        ->where('status', \App\Enums\ContentStatus::Incelemede)
        ->whereIn('review_stage', [\App\Enums\ReviewStage::EditoryalSurec, \App\Enums\ReviewStage::YenidenInceleme])
        ->count();

    $groups = [
        'Yayın İşleri' => [
            ['Ana Sayfa', 'home', route('panel.yayinisleri.index'), 'panel.yayinisleri.index'],
            ['İnceleme Kuyruğu', 'clipboard-document-list', route('panel.yayinisleri.inceleme-kuyrugu'), 'panel.yayinisleri.inceleme-kuyrugu', $queueCount],
            ['Sorumlu Olduğum Eserler', 'document-text', route('panel.yayinisleri.eserlerim'), 'panel.yayinisleri.eserlerim|panel.yayinisleri.eser'],
            ['Yazışmalar', 'chat-bubble-left-right', route('panel.yayinisleri.yazismalar'), 'panel.yayinisleri.yazismalar|panel.mesajlar.*', \App\Support\Conversations::totalUnread($user)],
            ['Takvim', 'calendar-days', route('panel.yayinisleri.takvim'), 'panel.yayinisleri.takvim'],
        ],
        'Hesap ve Destek' => [
            ['Hesabım', 'user-circle', route('profile.edit'), 'profile.edit'],
            ['Ayarlar', 'cog-6-tooth', route('panel.yayinisleri.ayarlar'), 'panel.yayinisleri.ayarlar'],
            ['Yardım Merkezi', 'question-mark-circle', route('panel.yardim'), 'panel.yardim'],
        ],
    ];

    $navLinkBase = 'flex items-center gap-2.5 pl-3 pr-3 py-1.5 mr-5 rounded-r-lg text-sm border-l-4 transition-colors';
    $navLinkActive = 'border-brand-500 bg-brand-50 text-brand-800 font-medium';
    $navLinkInactive = 'border-transparent text-slate-300 hover:bg-slate-800';
    $groupHeading = 'text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2.5 pl-4';
@endphp

<nav aria-label="Yayın İşleri menüsü" data-editorial-nav>
    <div class="flex items-center gap-3 mr-5 pl-4 mb-7">
        <span class="flex items-center justify-center w-10 h-10 rounded-full bg-brand-600 text-white text-sm font-medium shrink-0">
            {{ mb_strtoupper(collect(explode(' ', $user->name))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('')) }}
        </span>
        <span class="min-w-0 leading-tight">
            <span class="block text-sm font-medium text-white truncate">{{ $user->name }}</span>
            <span class="block text-xs text-slate-400 truncate">{{ \App\Models\User::roleLabel(\App\Models\User::ROLE_EDITORIAL) }}</span>
        </span>
    </div>

    @foreach ($groups as $group => $links)
        <div class="mb-7">
            <div class="{{ $groupHeading }}">{{ $group }}</div>
            <div class="space-y-0.5">
                @foreach ($links as $link)
                    @php([$label, $icon, $href, $routeName] = $link)
                    @php($active = request()->routeIs(...explode('|', $routeName)))
                    <a href="{{ $href }}" @if ($active) aria-current="page" @endif class="{{ $navLinkBase }} {{ $active ? $navLinkActive : $navLinkInactive }}">
                        @svg('heroicon-o-' . $icon, 'w-4 h-4 shrink-0')
                        <span class="truncate flex-1">{{ $label }}</span>
                        @if (! empty($link[4]))
                            <span class="min-w-[1.25rem] h-5 px-1 rounded-full bg-red-500 text-white text-[11px] leading-5 text-center shrink-0" title="İşlem bekleyen">{{ $link[4] }}</span>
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
        <blockquote class="font-serif italic text-sm leading-snug">“İyi metinler, daha iyi insanlar.”</blockquote>
        <figcaption class="mt-1.5 text-[10px] tracking-[0.25em] uppercase text-slate-500">— Evrenkent —</figcaption>
    </figure>
</nav>
