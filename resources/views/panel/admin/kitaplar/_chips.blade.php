{{--
    Çip girişi (Etiketler / Anahtar Kelimeler, Ortak Yazarlar — görsel 3.1.1/3.1.2): Enter ya da virgülle
    eklenir, ✕ ile silinir. Boş liste de gönderilsin (alan temizlenebilsin) diye her zaman bir boş öğe gider.
    Parametreler: $name, $items (list<string>), $placeholder, $id.
--}}
<div x-data="{
        items: @js(array_values($items ?? [])),
        draft: '',
        add() {
            const v = this.draft.trim().replace(/,+$/, '').trim();
            if (v && ! this.items.some(i => i.toLocaleLowerCase('tr') === v.toLocaleLowerCase('tr'))) this.items.push(v);
            this.draft = '';
        },
        remove(i) { this.items.splice(i, 1); },
    }"
    class="w-full min-h-[2.75rem] rounded-md border border-slate-300 bg-white px-2 py-1.5 flex flex-wrap items-center gap-1.5 focus-within:border-slate-500 focus-within:ring-1 focus-within:ring-slate-500"
    @click="$refs.input.focus()" data-chips="{{ $name }}">
    <input type="hidden" name="{{ $name }}[]" value="">
    <template x-for="(item, i) in items" :key="item">
        <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-1 text-xs text-slate-700">
            <input type="hidden" name="{{ $name }}[]" :value="item">
            <span x-text="item"></span>
            <button type="button" class="text-slate-400 hover:text-slate-700" @click.stop="remove(i)" :aria-label="`${item} kaldır`">
                <x-heroicon-o-x-mark class="w-3.5 h-3.5" />
            </button>
        </span>
    </template>
    <input x-ref="input" id="{{ $id ?? $name }}" type="text" x-model="draft" placeholder="{{ $placeholder ?? '' }}"
        @keydown.enter.prevent="add()" @keydown.comma.prevent="add()" @blur="add()"
        @keydown.backspace="draft === '' && items.length && items.pop()"
        class="flex-1 min-w-[8rem] border-0 p-1 text-sm focus:ring-0 placeholder:text-slate-400">
</div>
