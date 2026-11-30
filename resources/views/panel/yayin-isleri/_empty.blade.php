{{-- Dürüst boş durum: atama akışı (Faz I2) gelene kadar bu role atanmış kayıt yok. --}}
<div class="card px-5 py-12 sm:py-16 text-center" data-empty-state>
    <div class="mx-auto w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mb-4">
        @svg('heroicon-o-' . ($icon ?? 'inbox'), 'w-6 h-6')
    </div>
    <h2 class="font-medium text-slate-900">{{ $title }}</h2>
    <p class="text-sm text-slate-500 mt-1.5 max-w-md mx-auto">{{ $text }}</p>
</div>
