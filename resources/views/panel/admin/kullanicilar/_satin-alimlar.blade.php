{{-- Satın Alımlar listesi (kitap / sözlük satın almaları; ücretsiz eklenenler ₺0). --}}
@forelse ($items as $purchase)
    <div class="flex items-center gap-3 py-2 border-b border-slate-50 last:border-0">
        @if ($purchase->book)
            <x-book-cover :book="$purchase->book" class="w-10 h-14 rounded shrink-0" iconClass="w-4 h-4" />
        @else
            <span class="flex items-center justify-center w-10 h-14 rounded bg-slate-100 text-slate-400 shrink-0"><x-heroicon-o-book-open class="w-5 h-5" /></span>
        @endif
        <span class="min-w-0 flex-1">
            <span class="block text-sm text-slate-800 truncate">{{ $purchase->book?->title ?? 'Silinmiş eser' }}</span>
            <span class="block text-xs text-slate-400">{{ $purchase->book?->isDictionary() ? 'Sözlük' : 'Kitap' }} · {{ $purchase->purchased_at?->translatedFormat('j M Y') }}</span>
        </span>
        <span class="text-sm text-slate-800 whitespace-nowrap">₺{{ number_format((float) $purchase->amount, 2, ',', '.') }}</span>
    </div>
@empty
    <p class="text-sm text-slate-400 py-2">Satın alımı yok.</p>
@endforelse
