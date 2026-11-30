{{--
    Hesabı Askıya Al / Askıyı Kaldır kartı (mockup 10.3, tehlike kartı). Sebep zorunlu, bitiş
    tarihi isteğe bağlı (boş = süresiz). Kendini ve Süper Admin'i askıya alamaz.
--}}
@php $suspendedNow = $user->isSuspended(); @endphp
@if ($suspendedNow)
    <section class="rounded-xl border border-red-200 bg-red-50/70 p-5">
        <div class="flex items-start gap-3">
            <x-heroicon-o-no-symbol class="w-6 h-6 text-red-600 shrink-0" />
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-red-700">Hesap askıda</h2>
                <dl class="mt-2 text-sm grid grid-cols-[6rem_minmax(0,1fr)] gap-x-2 gap-y-1 text-slate-700">
                    <dt class="text-slate-500">Sebep</dt><dd class="break-words">{{ $user->suspension_reason ?: '—' }}</dd>
                    <dt class="text-slate-500">Başlangıç</dt><dd>{{ $user->suspended_at?->translatedFormat('j M Y H:i') ?? '—' }}</dd>
                    <dt class="text-slate-500">Bitiş</dt><dd>{{ $user->suspended_until?->translatedFormat('j M Y') ?? 'Süresiz' }}</dd>
                    <dt class="text-slate-500">Askıya alan</dt><dd>{{ $user->suspendedBy?->name ?? '—' }}</dd>
                </dl>
                @can('suspend', $user)
                    <form method="POST" action="{{ route('panel.adminpanel.kullanicilar.askiyi-kaldir', $user) }}" class="mt-3"
                        data-turbo-confirm="&quot;{{ $user->name }}&quot; hesabının askısı kaldırılsın mı? Kullanıcı yeniden giriş yapabilir.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-outline btn-sm">Askıyı Kaldır</button>
                    </form>
                @endcan
            </div>
        </div>
    </section>
@elseif (auth()->user()->can('suspend', $user))
    <section class="rounded-xl border border-red-200 bg-red-50/70" x-data="{ open: {{ $errors->has('reason') || $errors->has('until') ? 'true' : 'false' }} }">
        <button type="button" @click="open = !open" class="w-full flex items-start gap-3 p-5 text-left">
            <x-heroicon-o-exclamation-triangle class="w-6 h-6 text-red-600 shrink-0" />
            <span class="min-w-0 flex-1">
                <span class="block font-semibold text-red-700">Hesabı Askıya Al</span>
                <span class="block text-sm text-slate-600 mt-0.5">Bu kullanıcıyı geçici olarak askıya alarak platforma erişimini kısıtlayabilirsiniz.</span>
            </span>
            <x-heroicon-o-chevron-right class="w-5 h-5 text-red-500 shrink-0 transition-transform" ::class="open && 'rotate-90'" />
        </button>
        <form x-show="open" x-cloak method="POST" action="{{ route('panel.adminpanel.kullanicilar.askiya-al', $user) }}" class="px-5 pb-5 space-y-3"
            data-turbo-confirm="&quot;{{ $user->name }}&quot; askıya alınsın mı? Açık oturumları kapanır, giriş yapamaz.">
            @csrf
            <div>
                <label for="askiya-sebep" class="block text-sm font-medium text-slate-700 mb-1">Sebep</label>
                <textarea id="askiya-sebep" name="reason" rows="3" maxlength="500" required class="w-full rounded-md border-slate-300 text-sm focus:border-red-400 focus:ring-red-300" placeholder="Örn. topluluk kurallarının ihlali">{{ old('reason') }}</textarea>
                @error('reason') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="askiya-bitis" class="block text-sm font-medium text-slate-700 mb-1">Bitiş tarihi <span class="font-normal text-slate-400">(isteğe bağlı — boş: süresiz)</span></label>
                <input id="askiya-bitis" type="date" name="until" value="{{ old('until') }}" min="{{ now()->addDay()->toDateString() }}" class="w-full sm:w-auto rounded-md border-slate-300 text-sm focus:border-red-400 focus:ring-red-300">
                @error('until') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <p class="text-xs text-slate-500">Askıdaki kullanıcı giriş yapamaz, açık oturumları kapanır. Eserleri ve satın alımları silinmez; hesap kalıcı olarak silinmez.</p>
            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">
                <x-heroicon-o-no-symbol class="w-4 h-4" /> Askıya Al
            </button>
        </form>
    </section>
@else
    <section class="rounded-xl border border-slate-200 bg-slate-50 p-5 text-sm text-slate-500">
        <div class="flex items-start gap-3">
            <x-heroicon-o-lock-closed class="w-5 h-5 text-slate-400 shrink-0" />
            <span>{{ auth()->user()->is($user) ? 'Kendi hesabınızı askıya alamazsınız.' : 'Süper Admin hesabı askıya alınamaz.' }}</span>
        </div>
    </section>
@endif
