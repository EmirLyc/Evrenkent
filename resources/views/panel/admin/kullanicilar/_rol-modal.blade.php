{{--
    Rolü Düzenle pop-up'ı (mockup 10.4) — sayfada bir kez; `_rol-dugme` düğmeleri
    `rol-duzenle` olayıyla kullanıcı bilgisini gönderip açar. Tek rol (radyo); Süper Admin
    kilitli. Telefonda tam ekran, sm ve üstünde ortada pencere.
--}}
@php
    $roleIcons = [
        'okur' => 'book-open',
        'yazar' => 'pencil-square',
        'dergi_editoru' => 'shield-check',
        \App\Models\User::ROLE_EDITORIAL => 'user-group',
    ];
@endphp
<div x-data="{ open: false, u: {}, role: null, show(d) { this.u = d; this.role = d.role; this.open = true } }"
    @rol-duzenle.window="show($event.detail)"
    @keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex sm:items-center sm:justify-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="rol-modal-baslik">
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-slate-900/60" @click="open = false"></div>

        <form method="POST" :action="u.action" x-show="open" x-transition
            class="relative bg-white w-full h-full sm:h-auto sm:max-w-xl sm:rounded-xl shadow-xl flex flex-col sm:max-h-[90vh]">
            @csrf
            @method('PUT')

            <div class="flex items-start justify-between gap-4 px-5 sm:px-6 pt-5 pb-3">
                <div>
                    <h2 id="rol-modal-baslik" class="font-serif text-xl font-semibold text-slate-900">Rolü Düzenle</h2>
                    <p class="text-sm text-slate-500 mt-1">Kullanıcının platformdaki rolünü değiştirin. Her kullanıcı yalnızca bir role sahip olabilir.</p>
                </div>
                <button type="button" @click="open = false" class="shrink-0 -mr-1 p-1 text-slate-400 hover:text-slate-700" title="Kapat">
                    <x-heroicon-o-x-mark class="w-6 h-6" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-5 sm:px-6 pb-4">
                <div class="flex items-center gap-3 rounded-lg border border-slate-200 p-3 mb-4">
                    <span class="flex items-center justify-center w-11 h-11 rounded-full bg-navy text-white text-sm font-semibold shrink-0" x-text="u.initials"></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-medium text-slate-900 truncate" x-text="u.name"></div>
                        <div class="text-sm text-slate-500 truncate" x-text="u.email"></div>
                        <div class="text-xs text-slate-400 mt-0.5" x-text="u.meta"></div>
                    </div>
                    <span class="shrink-0 inline-flex items-center rounded-md px-2.5 py-0.5 text-xs font-medium"
                        :class="u.suspended ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700'"
                        x-text="u.suspended ? 'Askıda' : 'Aktif'"></span>
                </div>

                <template x-if="u.multiple && !u.locked">
                    <p class="text-xs text-amber-800 bg-amber-50 rounded-md px-3 py-2 mb-3">Bu hesapta birden çok rol var (tek rol kuralından önce atanmış). Kaydedince yalnız seçtiğiniz rol kalır.</p>
                </template>
                <template x-if="u.locked">
                    <p class="text-xs text-slate-600 bg-slate-100 rounded-md px-3 py-2 mb-3">Süper Admin'in rolü bu pencereden değiştirilemez.</p>
                </template>

                <fieldset>
                    <legend class="text-sm font-medium text-slate-700 mb-2">Kullanıcı Rolü</legend>
                    <div class="space-y-2">
                        @foreach (\App\Models\User::ASSIGNABLE_ROLES as $roleName)
                            <label class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer transition-colors"
                                :class="role === '{{ $roleName }}' ? 'border-sky-500 bg-sky-50' : 'border-slate-200 hover:border-slate-300'">
                                <input type="radio" name="role" value="{{ $roleName }}" x-model="role" :disabled="u.locked" class="mt-1 border-slate-300 text-sky-600 focus:ring-sky-500">
                                <x-dynamic-component :component="'heroicon-o-'.$roleIcons[$roleName]" class="w-5 h-5 mt-0.5 text-slate-500 shrink-0" />
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-slate-900">{{ \App\Models\User::roleLabel($roleName) }}</span>
                                    <span class="block text-sm text-slate-500">{{ \App\Models\User::ROLE_DESCRIPTIONS[$roleName] }}</span>
                                </span>
                            </label>
                        @endforeach
                        <div class="flex items-start gap-3 rounded-lg border p-3 bg-slate-50 text-slate-400"
                            :class="u.locked ? 'border-slate-400' : 'border-slate-200'">
                            <x-heroicon-o-lock-closed class="w-5 h-5 mt-0.5 shrink-0" />
                            <span>
                                <span class="block text-sm font-semibold">Süper Admin</span>
                                <span class="block text-sm">{{ \App\Models\User::ROLE_DESCRIPTIONS['super_admin'] }}</span>
                            </span>
                        </div>
                    </div>
                </fieldset>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-slate-100 px-5 sm:px-6 py-4">
                <button type="button" @click="open = false" class="btn-outline btn-sm">Vazgeç</button>
                <button type="submit" class="btn-dark btn-sm" :disabled="u.locked || !role" :class="(u.locked || !role) && 'opacity-50 cursor-not-allowed'">Değişiklikleri Kaydet</button>
            </div>
        </form>
    </div>
</div>
