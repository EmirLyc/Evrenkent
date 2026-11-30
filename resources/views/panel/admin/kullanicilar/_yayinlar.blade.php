{{-- İlgili Yayınlar listesi: kapak, başlık, tür · rol, durum rozeti + tarih. --}}
@forelse ($items as $item)
    <a href="{{ $item['url'] }}" class="flex items-center gap-3 py-2 border-b border-slate-50 last:border-0 group">
        @if ($item['book'])
            <x-book-cover :book="$item['book']" class="w-10 h-14 rounded shrink-0" iconClass="w-4 h-4" />
        @else
            <span class="flex items-center justify-center w-10 h-14 rounded bg-slate-100 text-slate-400 shrink-0"><x-heroicon-o-document-text class="w-5 h-5" /></span>
        @endif
        <span class="min-w-0 flex-1">
            <span class="block text-sm text-slate-800 group-hover:underline truncate">{{ $item['title'] }}</span>
            <span class="block text-xs text-slate-400">{{ $item['type'] }} · {{ $item['role'] }}</span>
        </span>
        <span class="text-right shrink-0">
            <x-status-badge :status="$item['status']" />
            <span class="block text-xs text-slate-400 mt-1">{{ $item['date']?->translatedFormat('j M Y') }}</span>
        </span>
    </a>
@empty
    <p class="text-sm text-slate-400 py-2">Bu kullanıcının eseri yok.</p>
@endforelse
