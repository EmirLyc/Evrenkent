{{--
    İnceleme notları — okuma sayfası (Faz I4, mockup 2.1 / 2.2). paged-reader içinde @include.
     - Seçim menüsü: "Düzeltme Öner" | "Yorum Ekle" (yalnız öneri ekleyebilen sorumluda).
     - "Düzeltme Öner" pop-up'ı: bağlam şeridi (kapak yerine eser · bölüm · sayfa), 1. Seçilen metin
       (değiştirilemez), 2. Önerilen yeni metin * (500), 3. Açıklama (500), Değişiklik önizlemesi
       (kelime farkı), bilgi kutusu, İptal / Yorum Ekle / Öneriyi Kaydet.
     - Metindeki öneriye tıklayınca kart; Notlar paneli (sağdan) filtreli liste, "metinde göster".
--}}
@php
    $field = 'w-full rounded-md border-slate-300 text-sm text-slate-800 focus:border-slate-500 focus:ring-slate-500';
@endphp

@if ($canSuggest)
    <div x-show="selBar" x-cloak class="reader-panel fixed z-40 flex items-stretch rounded-xl p-1 font-sans text-sm shadow-xl"
         :class="selBar?.above && '-translate-y-full'" :style="selBar && { left: selBar.x + 'px', top: selBar.y + 'px' }"
         @mousedown.prevent role="toolbar" aria-label="Seçilen metin" data-review-selbar>
        <button type="button" class="reader-mark-btn" @click="startSuggest('duzeltme')" :disabled="markBusy">
            <x-heroicon-o-pencil-square class="w-5 h-5" /> Düzeltme Öner
        </button>
        <span class="reader-rule my-2 border-l" aria-hidden="true"></span>
        <button type="button" class="reader-mark-btn" @click="startSuggest('yorum')" :disabled="markBusy">
            <x-heroicon-o-chat-bubble-left-ellipsis class="w-5 h-5" /> Yorum Ekle
        </button>
    </div>

    {{-- Düzeltme Öner / Yorum Ekle pop-up'ı (2.2) --}}
    <div x-show="suggestForm" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/45 font-sans sm:p-4" @keydown.escape.window="suggestForm && cancelSuggest()">
        <div class="absolute inset-0" @click="cancelSuggest()"></div>
        <template x-if="suggestForm">
        <form class="relative w-full sm:max-w-3xl max-h-[94vh] overflow-y-auto rounded-t-2xl sm:rounded-xl bg-white text-slate-800 shadow-2xl"
              @submit.prevent="saveSuggest()" role="dialog" aria-label="Düzeltme öner" data-suggest-form>
            <div class="flex items-start justify-between gap-3 p-5 pb-3">
                <div>
                    <h2 class="font-serif text-2xl font-semibold text-slate-900 inline-flex items-center gap-2">
                        <x-heroicon-o-pencil class="w-6 h-6 text-navy" />
                        <span x-text="suggestForm?.kind === 'yorum' ? 'Yorum Ekle' : 'Düzeltme Öner'"></span>
                    </h2>
                    <p class="text-sm text-slate-600 mt-0.5" x-text="suggestForm?.kind === 'yorum' ? 'Seçtiğiniz metin için bir yorum ekleyin.' : 'Seçtiğiniz metin için bir düzeltme önerisi oluşturun.'"></p>
                </div>
                <button type="button" class="p-1 text-slate-400 hover:text-slate-700" @click="cancelSuggest()" aria-label="Kapat"><x-heroicon-o-x-mark class="w-6 h-6" /></button>
            </div>

            <div class="mx-5 grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 sm:gap-0 rounded-lg border border-slate-200 text-sm sm:divide-x divide-slate-200">
                <div class="px-3 py-2 min-w-0">
                    <div class="font-serif font-semibold text-slate-900 truncate">{{ $review['bookTitle'] ?? '' }}</div>
                    <div class="text-slate-500 truncate">{{ $review['authorName'] ?? '' }}</div>
                </div>
                <div class="px-3 py-2 min-w-0">
                    <div class="text-slate-500">Bölüm</div>
                    <div class="font-medium text-slate-900 truncate" x-text="suggestForm?.chapterTitle || '—'"></div>
                </div>
                <div class="px-3 py-2 sm:text-center">
                    <span class="text-slate-500 sm:block">Sayfa</span> <span class="font-medium text-slate-900" x-text="suggestForm?.page"></span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_17rem] gap-5 p-5">
                <div class="space-y-4 min-w-0">
                    <div>
                        <div class="text-sm font-semibold text-slate-800 mb-1">1. Seçilen metin <span class="font-normal text-slate-500">(değiştirilemez)</span></div>
                        <div class="rounded-md bg-slate-100 px-3 py-2.5 text-sm text-slate-700 font-reading leading-relaxed max-h-32 overflow-y-auto whitespace-pre-line" x-text="suggestForm?.quote"></div>
                    </div>
                    <template x-if="suggestForm && suggestForm.kind === 'duzeltme'">
                        <label class="block">
                            <span class="block text-sm font-semibold text-slate-800 mb-1">2. Önerilen yeni metin <span class="text-red-500">*</span></span>
                            <textarea x-ref="suggestText" rows="3" maxlength="500" class="{{ $field }} font-reading" x-model="suggestForm.suggested"></textarea>
                            <span class="block text-right text-xs text-slate-400" x-text="(suggestForm.suggested || '').length + '/500'"></span>
                        </label>
                    </template>
                    <label class="block">
                        <span class="block text-sm font-semibold text-slate-800 mb-1">
                            <span x-text="suggestForm?.kind === 'duzeltme' ? '3. Açıklama' : '2. Yorumunuz'"></span>
                            <span class="font-normal text-slate-500" x-show="suggestForm?.kind === 'duzeltme'">(isteğe bağlı)</span>
                            <span class="text-red-500" x-show="suggestForm?.kind === 'yorum'">*</span>
                        </span>
                        <textarea rows="3" maxlength="500" class="{{ $field }}" x-model="suggestForm.explanation"
                                  x-init="if (suggestForm.kind === 'yorum') $nextTick(() => $el.focus())"></textarea>
                        <span class="block text-right text-xs text-slate-400" x-text="(suggestForm?.explanation || '').length + '/500'"></span>
                    </label>
                    <p x-show="suggestForm?.error" x-text="suggestForm?.error" class="text-sm text-red-600" role="alert"></p>
                </div>

                <div class="space-y-3">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3" x-show="suggestForm?.kind === 'duzeltme'">
                        <div class="text-sm font-semibold text-slate-800 mb-2">Değişiklik önizlemesi</div>
                        <div class="rounded bg-white px-3 py-2 text-sm font-reading leading-relaxed break-words" data-diff-preview>
                            <template x-for="(part, i) in suggestDiff()" :key="i">
                                <span :class="{ 'line-through text-red-600 decoration-red-400 mr-1': part.type === 'del', 'bg-emerald-100 text-emerald-800 rounded px-0.5': part.type === 'add' }" x-text="part.text"></span>
                            </template>
                        </div>
                    </div>
                    <div class="flex gap-2 rounded-lg bg-orange-50 p-3 text-xs text-orange-900">
                        <x-heroicon-s-information-circle class="w-4 h-4 shrink-0 text-orange-700" />
                        <span>Bu öneri yazara inceleme notlarınızla birlikte iletilecektir. Eserdeki metin, yazar tarafından onaylanmadan değiştirilmeyecektir.</span>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 p-4 sm:px-5">
                <button type="button" class="btn-outline" @click="cancelSuggest()">İptal</button>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn-outline" x-show="suggestForm?.kind === 'duzeltme'" @click="saveSuggest('yorum')" :disabled="markBusy">
                        <x-heroicon-o-chat-bubble-left-ellipsis class="w-4 h-4" /> Yorum Ekle
                    </button>
                    <button type="submit" class="btn-dark" :disabled="markBusy">
                        <x-heroicon-o-bookmark class="w-4 h-4" /> <span x-text="suggestForm?.kind === 'yorum' ? 'Yorumu Kaydet' : 'Öneriyi Kaydet'"></span>
                    </button>
                </div>
            </div>
        </form>
        </template>
    </div>
@endif

{{-- Metindeki öneriye tıklayınca: kart --}}
<div x-show="suggestView" x-cloak class="fixed inset-0 z-40 font-sans" @keydown.escape.window="suggestView = null">
    <div class="absolute inset-0" @click="suggestView = null"></div>
    <div class="reader-panel absolute w-[24rem] max-w-[calc(100vw-1rem)] p-4" :class="suggestView?.above && '-translate-y-full'"
         :style="suggestView && { left: suggestView.x + 'px', top: suggestView.y + 'px' }" role="dialog" aria-label="İnceleme notu" data-suggest-view>
        <div class="flex items-center gap-2 text-xs">
            <span class="w-2.5 h-2.5 rounded-full" :class="suggestView?.kind === 'duzeltme' ? 'bg-orange-400' : 'bg-sky-500'"></span>
            <span class="font-semibold" x-text="suggestView?.kindLabel"></span>
            <span class="reader-muted" x-text="suggestView?.page ? 'Sayfa ' + suggestView.page : ''"></span>
            <span class="ml-auto rounded-full bg-black/5 px-2 py-0.5" x-text="suggestView?.statusLabel"></span>
        </div>
        <p class="mt-2 text-sm leading-snug" x-show="suggestView?.kind === 'duzeltme'">
            <span class="line-through decoration-red-400 text-red-700" x-text="'“' + (suggestView?.quote || '') + '”'"></span>
            <span class="reader-muted">→</span>
            <span class="rounded bg-emerald-100 px-1 text-emerald-800" x-text="'“' + (suggestView?.suggested || '') + '”'"></span>
        </p>
        <p class="mt-2 text-sm italic reader-muted" x-show="suggestView?.kind === 'yorum'" x-text="'“' + (suggestView?.quote || '') + '”'"></p>
        <p class="mt-1.5 text-sm whitespace-pre-line" x-show="suggestView?.explanation" x-text="suggestView?.explanation"></p>
        <p class="mt-1.5 text-xs reader-muted" x-text="(suggestView?.by || '') + ' · ' + (suggestView?.at || '')"></p>
        <p class="mt-2 rounded bg-black/5 px-2 py-1.5 text-xs" x-show="suggestView?.reply" x-text="'Yazarın yanıtı: ' + (suggestView?.reply || '')"></p>
        @if ($canSuggest)
            <div class="mt-3 flex justify-end" x-show="suggestView?.status === 'taslak'">
                <button type="button" class="text-sm text-red-600 hover:underline" @click="deleteSuggestion(suggestView.markId)" :disabled="markBusy">Taslağı sil</button>
            </div>
        @endif
    </div>
</div>

{{-- Notlar paneli (2.1 sağ panel) — sağdan açılır. --}}
<div x-show="notesOpen" x-cloak class="fixed inset-0 z-40 font-sans" @keydown.escape.window="notesOpen = false">
    <div class="absolute inset-0 bg-slate-950/45" x-show="notesOpen" x-transition.opacity @click="notesOpen = false"></div>
    <aside class="reader-panel absolute inset-y-0 right-0 flex w-[26rem] max-w-[92vw] flex-col rounded-none border-y-0 border-r-0" x-show="notesOpen"
           x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:leave="transition duration-150" x-transition:leave-end="translate-x-full"
           aria-label="Notlar" data-notes-panel>
        <div class="flex items-center justify-between px-5 pb-3 pt-5">
            <span class="reader-heading font-reading text-[1.5rem] font-semibold">Notlar (<span x-text="suggestionCount()"></span>)</span>
            <button type="button" class="reader-icon-btn" @click="notesOpen = false" aria-label="Kapat"><x-heroicon-o-x-mark class="w-6 h-6" /></button>
        </div>
        <div class="flex flex-wrap gap-1.5 px-5 pb-3 text-xs">
            <template x-for="[key, label] in [['tumu', 'Tümü'], ['taslak', 'Taslak'], ['acik', 'Açık'], ['cozuldu', 'Çözüldü']]" :key="key">
                <button type="button" class="rounded-full px-3 py-1 ring-1 ring-inset" :class="notesFilter === key ? 'bg-navy text-white ring-navy' : 'ring-black/10 hover:bg-black/5'"
                        @click="notesFilter = key" x-text="label + ' (' + (key === 'tumu' ? suggestionCount() : suggestionCount(key)) + ')'"></button>
            </template>
        </div>
        <ol class="flex-1 overflow-y-auto overscroll-contain px-4 pb-4 space-y-2.5">
            <template x-for="mark in visibleSuggestions()" :key="mark.id">
                <li class="reader-rule rounded-lg border p-3">
                    <a :href="suggestionHref(mark)" class="block" @click="notesOpen = false">
                        <div class="flex items-center gap-2 text-xs">
                            <span class="w-2.5 h-2.5 rounded-full" :class="mark.suggestion.kind === 'duzeltme' ? 'bg-orange-400' : 'bg-sky-500'"></span>
                            <span class="font-semibold" x-text="mark.suggestion.kindLabel"></span>
                            <span class="reader-muted" x-text="mark.suggestion.page ? 'Sayfa ' + mark.suggestion.page : ''"></span>
                            <span class="ml-auto rounded-full bg-black/5 px-2 py-0.5" x-text="mark.suggestion.statusLabel"></span>
                        </div>
                        <p class="mt-1.5 text-sm leading-snug" x-show="mark.suggestion.kind === 'duzeltme'">
                            <span x-text="'“' + mark.quote.slice(0, 90) + (mark.quote.length > 90 ? '…' : '') + '”'"></span>
                            <span class="reader-muted">→</span>
                            <span class="text-emerald-700" x-text="'“' + (mark.suggestion.suggested || '') + '”'"></span>
                        </p>
                        <p class="mt-1.5 text-sm italic reader-muted" x-show="mark.suggestion.kind === 'yorum'" x-text="'“' + mark.quote.slice(0, 90) + (mark.quote.length > 90 ? '…' : '') + '”'"></p>
                        <p class="mt-1 text-sm" x-show="mark.suggestion.explanation" x-text="mark.suggestion.explanation"></p>
                        <p class="mt-1 text-xs reader-muted" x-text="(mark.suggestion.by || '') + ' · ' + (mark.suggestion.at || '')"></p>
                        <p class="mt-1 text-xs text-amber-700" x-show="!mark.located">Bu yer metinde bulunamadı (metin değişmiş olabilir).</p>
                    </a>
                </li>
            </template>
            <li x-show="!visibleSuggestions().length" class="reader-muted px-2 py-8 text-center text-sm">
                @if ($canSuggest)
                    Not yok. Metinde bir yer seçip "Düzeltme Öner" ya da "Yorum Ekle" deyin.
                @else
                    Not yok.
                @endif
            </li>
        </ol>
        @if (! empty($review['eserUrl']))
            <div class="reader-rule border-t px-5 py-3 text-sm">
                <a href="{{ $review['eserUrl'] }}" class="font-medium underline">Eser sayfasında tüm notlar →</a>
            </div>
        @endif
    </aside>
</div>
