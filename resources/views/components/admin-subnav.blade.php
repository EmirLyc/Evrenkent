{{--
    Süper Admin: bir sidebar kaleminin altındaki sekmeler (Faz I1). Yeni menüde kendi kalemi
    olmayan eski sayfalara (Onay Bekleyenler, Reddedilenler, Dergi Sayıları, Makaleler,
    Premium Sistemi, İndirimler) buradan ulaşılır — bkz. App\Support\SuperAdminNav::tabs().
    Telefonda sekmeler tek satırda yatay kayar (sayfa taşmaz).
--}}
@props(['group'])

@php($tabs = \App\Support\SuperAdminNav::tabs($group, request()))

@if ($tabs)
    <nav aria-label="Alt bölümler" class="-mx-4 sm:mx-0 mb-6 border-b border-slate-200">
        <div class="flex gap-1 overflow-x-auto px-4 sm:px-0 sidebar-scroll">
            @foreach ($tabs as $tab)
                <a href="{{ $tab['href'] }}"
                    @class([
                        'shrink-0 whitespace-nowrap px-3 py-2 text-sm border-b-2 -mb-px transition-colors',
                        'border-brand-500 text-brand-800 font-medium' => $tab['active'],
                        'border-transparent text-slate-500 hover:text-slate-900' => ! $tab['active'],
                    ])
                    @if ($tab['active']) aria-current="page" @endif>
                    {{ $tab['label'] }}
                </a>
            @endforeach
        </div>
    </nav>
@endif
