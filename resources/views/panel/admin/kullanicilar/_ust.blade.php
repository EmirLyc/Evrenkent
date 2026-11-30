{{-- Kullanıcı sayfalarının üstü: geri düğmesi + breadcrumb ($crumb: son öğe, null = kullanıcının adı). --}}
<div class="flex items-center gap-3 mb-4">
    <a href="{{ $back }}" title="Geri" class="inline-flex items-center justify-center w-10 h-10 rounded-lg border border-slate-200 bg-white text-slate-600 hover:text-slate-900 shrink-0">
        <x-heroicon-o-chevron-left class="w-5 h-5" />
    </a>
    <nav aria-label="Konum" class="flex items-center gap-1.5 text-sm min-w-0">
        <a href="{{ route('panel.adminpanel.kullanicilar.index') }}" class="text-slate-500 hover:text-slate-900 shrink-0">Kullanıcılar</a>
        <x-heroicon-o-chevron-right class="w-3.5 h-3.5 text-slate-400 shrink-0" />
        @if ($crumb)
            <a href="{{ route('panel.adminpanel.kullanicilar.goster', $user) }}" class="text-slate-500 hover:text-slate-900 truncate">{{ $user->name }}</a>
            <x-heroicon-o-chevron-right class="w-3.5 h-3.5 text-slate-400 shrink-0" />
            <span class="font-medium text-slate-900 shrink-0">{{ $crumb }}</span>
        @else
            <span class="font-medium text-slate-900 truncate">{{ $user->name }}</span>
        @endif
    </nav>
</div>
