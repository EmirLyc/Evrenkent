{{--
    Satır sonundaki "⋯" menüsü (mockup 10.2): Kullanıcıyı Görüntüle · Rolü Düzenle · Hesap Geçmişini Gör.
    Menü `fixed` konumlanır — tablo kabının overflow'u menüyü kesmesin.
--}}
<div class="inline-block" x-data="{ open: false, top: 0, left: 0, place() { const r = this.$refs.trigger.getBoundingClientRect(); this.top = r.bottom + 156 > window.innerHeight ? Math.max(8, r.top - 156) : r.bottom + 6; this.left = Math.max(8, r.right - 224) } }"
    @click.outside="open = false" @scroll.window="open && place()" @resize.window="open = false">
    <button type="button" title="İşlemler" aria-haspopup="menu" :aria-expanded="open" x-ref="trigger"
        @click.stop="place(); open = !open"
        class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 bg-white text-slate-600 hover:border-sky-400 hover:text-slate-900 transition-colors"
        :class="open && 'border-sky-500 ring-2 ring-sky-100'">
        <x-heroicon-o-ellipsis-horizontal class="w-5 h-5" />
    </button>
    <div x-show="open" x-cloak x-transition.origin.top.right role="menu" @click="open = false"
        class="fixed z-40 w-56 rounded-lg border border-slate-100 bg-white py-1.5 shadow-lg text-left"
        :style="`top:${top}px;left:${left}px`">
        <a href="{{ route('panel.adminpanel.kullanicilar.goster', $user) }}" role="menuitem" class="flex items-center gap-2.5 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
            <x-heroicon-o-magnifying-glass class="w-4 h-4 text-slate-400" /> Kullanıcıyı Görüntüle
        </a>
        @include('panel.admin.kullanicilar._rol-dugme', [
            'user' => $user,
            'label' => 'Rolü Düzenle',
            'icon' => true,
            'class' => 'w-full flex items-center gap-2.5 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 [&>svg]:text-slate-400',
        ])
        <a href="{{ route('panel.adminpanel.kullanicilar.gecmis', $user) }}" role="menuitem" class="flex items-center gap-2.5 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
            <x-heroicon-o-shield-check class="w-4 h-4 text-slate-400" /> Hesap Geçmişini Gör
        </a>
    </div>
</div>
