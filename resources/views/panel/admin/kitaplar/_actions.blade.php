{{--
    Kitap satırının ⋮ menüsü (görsel 3.1: Kitap Bilgilerini Düzenle · Sorumlu Ata / Değiştir).
    Görselin iki seçeneğine ek olarak bu fazda çalışan karar adımları da burada (Yayın Planı,
    yayın onayı, geri gönderme, revizyon/ret, yayınla, mesajlar, sil) — yalnız o an yapılabilenler
    görünür (policy). Menü tablo kaydırma kutusunda kesilmesin diye `position: fixed` ile düğmenin
    yanında açılır; sayfa kayınca düğmeyi izler. 5 sekmeli "Kitap Bilgilerini Düzenle" Faz I3'te — şimdilik
    mevcut düzenleme sayfası.
--}}
@php
    $isFinal = $book->review_stage === \App\Enums\ReviewStage::NihaiOnayda;
    $item = 'flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-50';
@endphp
<div class="relative shrink-0"
    x-data="{
        open: false, top: 0, right: 0,
        place() {
            const r = this.$refs.btn.getBoundingClientRect(), h = this.$refs.menu.offsetHeight || 330;
            this.top = (r.bottom + h + 8 > window.innerHeight && r.top > h + 8) ? r.top - h - 4 : r.bottom + 4;
            this.right = Math.max(8, window.innerWidth - r.right);
        },
    }"
    @click.outside="open = false" @keydown.escape.window="open = false" @scroll.window="open && place()" @resize.window="open = false">
    <button type="button" x-ref="btn" class="flex items-center justify-center w-8 h-8 rounded-md border border-slate-200 bg-white text-slate-600 hover:bg-slate-50"
        aria-label="&quot;{{ $book->title }}&quot; işlemleri" :aria-expanded="open"
        @click="open = !open; $nextTick(() => place())">
        <x-heroicon-o-ellipsis-vertical class="w-5 h-5" />
    </button>
    <div x-show="open" x-ref="menu" x-cloak x-transition.opacity class="fixed z-40 w-64 max-w-[calc(100vw-16px)] card py-1 shadow-lg" :style="`top:${top}px; right:${right}px`" role="menu">
        @can('update', $book)
            <a href="{{ route('panel.adminpanel.kitaplar.duzenle', $book) }}" class="{{ $item }}" role="menuitem"><x-heroicon-o-pencil class="w-4 h-4 text-slate-400" /> Kitap Bilgilerini Düzenle</a>
        @endcan
        @can('assign', $book)
            <button type="button" class="{{ $item }}" role="menuitem" @click="open = false; show(@js($payload), 'sorumlu-ata')"><x-heroicon-o-user-plus class="w-4 h-4 text-slate-400" /> Sorumlu Ata / Değiştir</button>
            <button type="button" class="{{ $item }}" role="menuitem" @click="open = false; show(@js($payload), 'yayin-plani')"><x-heroicon-o-calendar-days class="w-4 h-4 text-slate-400" /> Yayın Planı (Tarihler)</button>
        @endcan

        @can('approve', $book)
            <a href="{{ route('panel.adminpanel.onaylar.kitap.onayla-form', $book) }}" class="{{ $item }} border-t border-slate-100 text-emerald-700" role="menuitem"><x-heroicon-o-check-badge class="w-4 h-4" /> {{ $isFinal ? 'Yayın Onayı Ver' : 'Doğrudan Onayla' }}</a>
        @endcan
        @can('returnToAssignee', $book)
            <button type="button" class="{{ $item }} text-orange-700" role="menuitem" @click="open = false; show(@js($payload), 'geri-gonder')"><x-heroicon-o-arrow-uturn-left class="w-4 h-4" /> Sorumluya Geri Gönder</button>
        @endcan
        @can('reject', $book)
            <a href="{{ route('panel.adminpanel.onaylar.kitap.reddet-form', $book) }}" class="{{ $item }}" role="menuitem"><x-heroicon-o-arrow-path class="w-4 h-4 text-slate-400" /> Revizyon İste / Reddet</a>
        @endcan
        @can('publish', $book)
            <form method="POST" action="{{ route('panel.adminpanel.onaylar.kitap.yayinla', $book) }}" data-turbo-confirm="&quot;{{ $book->title }}&quot; hemen yayına alınacak. Emin misiniz?">
                @csrf
                <button type="submit" class="{{ $item }} border-t border-slate-100" role="menuitem"><x-heroicon-o-globe-alt class="w-4 h-4 text-slate-400" /> Hemen Yayınla</button>
            </form>
        @endcan

        <div class="border-t border-slate-100 mt-1 pt-1">
            <a href="{{ route('kitaplar.show', $book) }}" class="{{ $item }}" role="menuitem"><x-heroicon-o-eye class="w-4 h-4 text-slate-400" /> Tanıtım Sayfası</a>
            <a href="{{ route('panel.mesajlar.kitap', $book) }}" class="{{ $item }}" role="menuitem"><x-heroicon-o-chat-bubble-oval-left class="w-4 h-4 text-slate-400" /> Mesajlar</a>
            @can('delete', $book)
                <form method="POST" action="{{ route('panel.adminpanel.kitaplar.sil', $book) }}" data-turbo-confirm="&quot;{{ $book->title }}&quot; kalıcı olarak silinecek. Emin misiniz?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="{{ $item }} text-red-600 hover:!bg-red-50" role="menuitem"><x-heroicon-o-trash class="w-4 h-4" /> Sil</button>
                </form>
            @endcan
        </div>
    </div>
</div>
