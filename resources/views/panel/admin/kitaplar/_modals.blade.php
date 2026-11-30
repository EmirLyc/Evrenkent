{{--
    Kitaplar sayfasının pencereleri — tek kopya, hangi kitap için açıldığı üst x-data'daki `book`ta.
      · Sorumlu Ata / Değiştir (görsel 3.2): Yayın İşleri Sorumluları + Süper Admin'ler, aktif eser
        sayılarıyla; kitabın yazarı seçilemez.
      · Yayın Planı: Word'deki üç tarih (İlk Editoryal İnceleme Bitişi → Yayına Hazır → Yayın Tarihi).
        Görselde bu alanların yeri çizilmemiş (S3); Faz I3'te 5 sekmeli düzenlemeye de taşınacak.
      · Sorumluya Geri Gönder: nihai onaydan, not zorunlu.
--}}
@php
    $field = 'w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500';
@endphp

{{-- Ortak kitap kartı --}}
@php
    $bookCard = <<<'HTML'
    <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
        <div class="w-11 aspect-[3/4] rounded overflow-hidden shrink-0 bg-gradient-to-br from-slate-600 to-slate-900">
            <img x-show="book?.cover" :src="book?.cover" alt="" class="w-full h-full object-cover">
        </div>
        <div class="min-w-0">
            <div class="font-semibold text-slate-900 leading-snug" x-text="book?.title"></div>
            <div class="text-xs text-slate-500" x-text="[book?.author, book?.category].filter(Boolean).join(' · ')"></div>
        </div>
    </div>
    HTML;
@endphp

<x-modal name="sorumlu-ata" maxWidth="lg" focusable>
    <form method="POST" :action="book?.assignUrl" class="p-4 sm:p-6" data-modal="sorumlu-ata">
        @csrf
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="flex items-center gap-2 font-serif text-lg font-semibold text-slate-900"><x-heroicon-o-users class="w-5 h-5" /> Sorumlu Ata / Değiştir</h2>
                <p class="text-sm text-slate-500 mt-1">Bu kitabın editoryal incelemesini yürütecek kişiyi belirleyin.</p>
            </div>
            <button type="button" class="p-1 text-slate-400 hover:text-slate-700" x-on:click="$dispatch('close')" aria-label="Kapat"><x-heroicon-o-x-mark class="w-5 h-5" /></button>
        </div>

        <div class="mt-4 space-y-3">
            {!! $bookCard !!}

            <div class="flex items-center gap-3 rounded-lg border border-slate-200 px-3 py-2.5">
                <span class="text-sm font-medium text-slate-700 shrink-0">Mevcut Sorumlu</span>
                <template x-if="book?.assignee">
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold text-slate-900 truncate" x-text="book.assignee"></span>
                        <span class="block text-xs text-slate-500" x-text="book.assigneeRole"></span>
                    </span>
                </template>
                <template x-if="! book?.assignee"><span class="text-sm text-slate-400">Henüz atanmadı</span></template>
            </div>
        </div>

        <div class="mt-4">
            <div class="text-sm font-semibold text-slate-900 mb-2">Yeni Sorumlu Seçin</div>
            <label class="relative block mb-2">
                <span class="sr-only">Kullanıcı ara</span>
                <x-heroicon-o-magnifying-glass class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                <input type="search" x-model="search" placeholder="Kullanıcı adı ara…" class="{{ $field }} pl-9">
            </label>
            <div class="max-h-64 overflow-y-auto rounded-lg border border-slate-200 divide-y divide-slate-100">
                @forelse ($candidates as $candidate)
                    <label class="flex items-center gap-3 px-3 py-2.5 cursor-pointer hover:bg-slate-50 has-[:disabled]:opacity-50 has-[:disabled]:cursor-not-allowed"
                        x-show="@js(mb_strtolower($candidate->name)).includes(search.toLocaleLowerCase('tr'))">
                        <input type="radio" name="assignee_id" value="{{ $candidate->id }}" class="text-brand-600 focus:ring-brand-500"
                            :checked="book && book.assigneeId === {{ $candidate->id }}" :disabled="book && book.authorId === {{ $candidate->id }}">
                        <x-avatar :name="$candidate->name" :id="$candidate->id" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-slate-900 truncate">{{ $candidate->name }}</span>
                            <span class="block text-xs text-slate-500">{{ $candidate->primaryRoleLabel() }}<span x-show="book && book.authorId === {{ $candidate->id }}"> · kitabın yazarı</span></span>
                        </span>
                        <span class="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-600 tabular-nums">{{ $candidate->active_works_count }} aktif eser</span>
                    </label>
                @empty
                    <p class="px-3 py-4 text-sm text-slate-500">Henüz Yayın İşleri Sorumlusu yok. Kullanıcılar'dan bir hesaba bu rolü verebilirsiniz.</p>
                @endforelse
            </div>
        </div>

        <div class="mt-4 flex gap-3 rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs text-sky-900">
            <x-heroicon-o-information-circle class="w-5 h-5 shrink-0 text-sky-600" />
            <p><span class="block font-semibold text-sm mb-0.5">Bilgilendirme</span>
                Seçilen kişi kitabı kendi inceleme panelinde görecek. Önceki işlem geçmişi korunacak. Kitabın yayın tarihleri yeni sorumlunun takvimine aktarılacak.</p>
        </div>

        <div class="mt-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" class="btn-outline" x-on:click="$dispatch('close')">Vazgeç</button>
            <button type="submit" class="btn-dark">Atamayı Kaydet</button>
        </div>
    </form>
</x-modal>

<x-modal name="yayin-plani" maxWidth="md" focusable>
    <form method="POST" :action="book?.planUrl" class="p-4 sm:p-6" data-modal="yayin-plani">
        @csrf
        @method('PUT')
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="flex items-center gap-2 font-serif text-lg font-semibold text-slate-900"><x-heroicon-o-calendar-days class="w-5 h-5" /> Yayın Planı</h2>
                <p class="text-sm text-slate-500 mt-1">Üç tarih sorumlunun takvimine ve hatırlatmalarına işlenir. Tarihleri yalnız Süper Admin değiştirir.</p>
            </div>
            <button type="button" class="p-1 text-slate-400 hover:text-slate-700" x-on:click="$dispatch('close')" aria-label="Kapat"><x-heroicon-o-x-mark class="w-5 h-5" /></button>
        </div>

        <div class="mt-4">{!! $bookCard !!}</div>

        <div class="mt-4 space-y-3">
            <label class="block">
                <span class="flex items-center gap-1.5 text-sm font-medium text-slate-700 mb-1"><span class="w-2 h-2 rounded-full bg-sky-500"></span> İlk Editoryal İnceleme Bitişi</span>
                <input type="date" name="editorial_review_due_at" :value="book?.reviewDue" class="{{ $field }}">
            </label>
            <label class="block">
                <span class="flex items-center gap-1.5 text-sm font-medium text-slate-700 mb-1"><span class="w-2 h-2 rotate-45 bg-amber-400"></span> Yayına Hazır</span>
                <input type="date" name="ready_due_at" :value="book?.readyDue" class="{{ $field }}">
            </label>
            <label class="block">
                <span class="flex items-center gap-1.5 text-sm font-medium text-slate-700 mb-1"><x-heroicon-s-star class="w-3 h-3 text-slate-800" /> Yayın Tarihi</span>
                <input type="date" name="scheduled_publish_at" :value="book?.publishAt" class="{{ $field }}">
            </label>
            <p class="text-xs text-slate-500">Kitap en az 2 ay önce yayına hazır olmalı (emniyet payı). Yayın tarihi, yayın onayı verildiğinde zamanlamaya önerilir; gelmeden kitap kendiliğinden yayınlanmaz.</p>
        </div>

        <div class="mt-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" class="btn-outline" x-on:click="$dispatch('close')">Vazgeç</button>
            <button type="submit" class="btn-dark">Planı Kaydet</button>
        </div>
    </form>
</x-modal>

<x-modal name="geri-gonder" maxWidth="md" focusable>
    <form method="POST" :action="book?.returnUrl" class="p-4 sm:p-6" data-modal="geri-gonder">
        @csrf
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="flex items-center gap-2 font-serif text-lg font-semibold text-slate-900"><x-heroicon-o-arrow-uturn-left class="w-5 h-5" /> Sorumluya Geri Gönder</h2>
                <p class="text-sm text-slate-500 mt-1">Kitap nihai onaydan çıkar ve <span class="font-medium text-slate-700" x-text="book?.assignee ?? 'sorumlusu'"></span> tarafından yeniden incelenir. Not yalnız sorumluya gider.</p>
            </div>
            <button type="button" class="p-1 text-slate-400 hover:text-slate-700" x-on:click="$dispatch('close')" aria-label="Kapat"><x-heroicon-o-x-mark class="w-5 h-5" /></button>
        </div>
        <div class="mt-4">{!! $bookCard !!}</div>
        <label class="block mt-4">
            <span class="block text-sm font-medium text-slate-700 mb-1">Not</span>
            <textarea name="note" rows="4" required maxlength="2000" class="{{ $field }}" placeholder="Neyin eksik ya da düzeltilmesi gerektiğini yazın…"></textarea>
        </label>
        <div class="mt-5 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
            <button type="button" class="btn-outline" x-on:click="$dispatch('close')">Vazgeç</button>
            <button type="submit" class="btn-dark">Geri Gönder</button>
        </div>
    </form>
</x-modal>
