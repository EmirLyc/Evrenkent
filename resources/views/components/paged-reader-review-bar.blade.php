{{--
    İnceleme araç çubuğu (Faz I4, mockup 2.1 alt bar): Notlar (N) · Revizyon Talebini Gönder ·
    Nihai Onaya Gönder. Kararlar yalnız sorumluya ve editoryal süreçteyken (BookPolicy::reviewerAct);
    gönderince okuma sayfasına geri dönülür. paged-reader içinde @include — Alpine durumu oradan.
--}}
<div class="mx-auto mb-4 flex w-full max-w-[46rem] flex-wrap items-center justify-center gap-2 px-1 font-sans" data-review-bar
     x-data="{ action: null }" @keydown.escape.window="action = null">
    <button type="button" class="reader-btn" @click="notesOpen = true" data-notes-toggle>
        <x-heroicon-o-chat-bubble-bottom-center-text class="w-4 h-4" />
        <span>Notlar (<span x-text="suggestionCount()">{{ count($config['suggestions']) }}</span>)</span>
    </button>
    @if ($review['canAct'] ?? false)
        <button type="button" class="inline-flex items-center gap-1.5 rounded-md bg-orange-100 px-3 py-2 text-sm font-medium text-orange-900 hover:bg-orange-200" @click="action = 'revizyon'">
            <x-heroicon-o-paper-airplane class="w-4 h-4" /> Revizyon Talebini Gönder
        </button>
        <button type="button" class="reader-btn-primary" @click="action = 'nihai'">
            <x-heroicon-o-check class="w-4 h-4" /> Nihai Onaya Gönder
        </button>

        <div x-show="action" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/45 sm:p-4" @click.self="action = null">
            <form method="POST" :action="action === 'nihai' ? @js($review['finalUrl']) : @js($review['revisionUrl'])"
                  class="w-full sm:max-w-md rounded-t-2xl sm:rounded-xl bg-white p-5 text-slate-800 shadow-xl" role="dialog">
                @csrf
                <input type="hidden" name="donus" value="{{ $review['returnUrl'] }}">
                <h2 class="font-serif text-xl font-semibold text-slate-900" x-text="action === 'nihai' ? 'Nihai Onaya Gönder' : 'Revizyon Talebini Gönder'"></h2>
                <p x-show="action === 'revizyon'" class="mt-1 text-sm text-slate-600">
                    <span x-text="suggestionCount('taslak')"></span> taslak öneri / yorum yazara toplu iletilir; eser yazara "Düzeltme İstendi" olarak döner.
                </p>
                <p x-show="action === 'nihai'" class="mt-1 text-sm text-slate-600">Eser Süper Admin'in yayın onayına gider.</p>
                <label class="mt-3 block">
                    <span class="mb-1 block text-sm font-medium text-slate-700">
                        <span x-text="action === 'nihai' ? 'Süper Admin\'e not' : 'Yazara not'"></span>
                        <span class="font-normal text-slate-400" x-text="action === 'revizyon' && suggestionCount('taslak') === 0 ? '(zorunlu)' : '(isteğe bağlı)'"></span>
                    </span>
                    <textarea name="note" rows="4" maxlength="2000" class="w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500"
                              :required="action === 'revizyon' && suggestionCount('taslak') === 0"></textarea>
                </label>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="btn-outline" @click="action = null">İptal</button>
                    <button type="submit" class="btn-dark" x-text="action === 'nihai' ? 'Nihai Onaya Gönder' : 'Revizyon Talebini Gönder'"></button>
                </div>
            </form>
        </div>
    @endif
</div>
