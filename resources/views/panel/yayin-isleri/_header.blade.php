{{-- Yayın İşleri sayfa başlığı: ikon kutusu + serif başlık + açıklama (mockup 2.0 / 5.0 deseni, eski paletle). --}}
<div class="flex items-start gap-3 sm:gap-4 mb-6 min-w-0">
    <span class="flex items-center justify-center w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-brand-50 text-brand-600 shrink-0">
        @svg('heroicon-o-' . $icon, 'w-5 h-5 sm:w-6 sm:h-6')
    </span>
    <div class="min-w-0">
        <h1 class="font-serif text-xl sm:text-2xl font-semibold text-slate-900 leading-tight">{{ $title }}</h1>
        @isset($subtitle)
            <p class="text-sm text-slate-500 mt-1">{{ $subtitle }}</p>
        @endisset
    </div>
</div>
