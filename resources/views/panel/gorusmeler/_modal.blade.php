{{--
    "Görüşme Planla" pop-up'ı (Faz I4; mockup 4.0'daki düğme, sonraki ekran çizilmemiş). Varsayılan
    karar: Zoom API yok — bağlantı yapıştırılır; davet zil bildirimi. Açmak: $dispatch('open-meeting').
    $meeting verilirse düzenleme.
--}}
@php
    $meeting ??= null;
    $field = 'w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500';
    $selected = old('participants', $meeting ? $meeting->participants->pluck('id')->all() : $candidates->pluck('id')->take(1)->all());
    $start = $meeting?->starts_at ?? now()->addDay()->setTime(14, 0);
    $eventName = $meeting ? 'open-meeting-'.$meeting->id : 'open-meeting';
@endphp
<div x-data="{ open: @js($errors->hasAny(['title', 'date', 'time', 'participants', 'join_url']) && ! $meeting) }" x-on:{{ $eventName }}.window="open = true" @keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/40 sm:p-4" @click.self="open = false">
        <form method="POST" action="{{ $meeting ? route('panel.gorusmeler.update', $meeting) : route('panel.gorusmeler.store', $book) }}"
              class="w-full sm:max-w-lg bg-white rounded-t-2xl sm:rounded-xl shadow-xl max-h-[92vh] overflow-y-auto" role="dialog" aria-label="Görüşme planla" data-meeting-form>
            @csrf
            @if ($meeting) @method('PUT') @endif
            <input type="hidden" name="donus" value="{{ $donus }}">
            <div class="p-5 border-b border-slate-100 flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-serif text-xl font-semibold text-slate-900 inline-flex items-center gap-2"><x-heroicon-o-calendar-days class="w-6 h-6 text-navy" /> {{ $meeting ? 'Görüşmeyi Düzenle' : 'Görüşme Planla' }}</h2>
                    <p class="text-sm text-slate-500 mt-0.5">"{{ $book->title }}" için toplantı. Katılımcılara bildirim gider.</p>
                </div>
                <button type="button" class="p-1 text-slate-400 hover:text-slate-700" @click="open = false" aria-label="Kapat"><x-heroicon-o-x-mark class="w-5 h-5" /></button>
            </div>
            <div class="p-5 space-y-4">
                <label class="block">
                    <span class="block text-sm font-medium text-slate-700 mb-1">Başlık <span class="text-red-500">*</span></span>
                    <input type="text" name="title" required maxlength="160" value="{{ old('title', $meeting?->title ?? 'Editoryal görüşme') }}" class="{{ $field }}">
                    @error('title') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <label class="block">
                        <span class="block text-sm font-medium text-slate-700 mb-1">Tarih <span class="text-red-500">*</span></span>
                        <input type="date" name="date" required value="{{ old('date', $start->format('Y-m-d')) }}" class="{{ $field }}">
                    </label>
                    <label class="block">
                        <span class="block text-sm font-medium text-slate-700 mb-1">Saat <span class="text-red-500">*</span></span>
                        <input type="time" name="time" required value="{{ old('time', $start->format('H:i')) }}" class="{{ $field }}">
                    </label>
                    <label class="block col-span-2 sm:col-span-1">
                        <span class="block text-sm font-medium text-slate-700 mb-1">Süre</span>
                        <select name="duration_minutes" class="{{ $field }}">
                            @foreach ([15, 30, 45, 60, 90, 120] as $minutes)
                                <option value="{{ $minutes }}" @selected((int) old('duration_minutes', $meeting?->duration_minutes ?? 30) === $minutes)>{{ $minutes }} dakika</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                @error('date') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                <label class="block">
                    <span class="block text-sm font-medium text-slate-700 mb-1">Zoom bağlantısı</span>
                    <input type="url" name="join_url" maxlength="500" placeholder="https://zoom.us/j/…" value="{{ old('join_url', $meeting?->join_url) }}" class="{{ $field }}">
                    <span class="block text-xs text-slate-400 mt-1">Toplantıyı Zoom'da oluşturup bağlantısını yapıştırın.</span>
                    @error('join_url') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
                <fieldset>
                    <legend class="block text-sm font-medium text-slate-700 mb-1">Katılımcılar <span class="text-red-500">*</span></legend>
                    <div class="space-y-1.5">
                        @foreach ($candidates as $candidate)
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="participants[]" value="{{ $candidate->id }}" @checked(in_array($candidate->id, array_map('intval', (array) $selected), true)) class="rounded border-slate-300 text-navy focus:ring-navy">
                                {{ $candidate->name }}
                                <span class="text-xs text-slate-400">· {{ $candidate->id === $book->author_id ? 'Yazar' : 'Süper Admin' }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('participants') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </fieldset>
                <label class="block">
                    <span class="block text-sm font-medium text-slate-700 mb-1">Gündem</span>
                    <textarea name="agenda" rows="3" maxlength="2000" class="{{ $field }}" placeholder="Görüşülecek konular…">{{ old('agenda', $meeting?->agenda) }}</textarea>
                </label>
            </div>
            <div class="p-5 pt-0 flex justify-end gap-2">
                <button type="button" class="btn-outline" @click="open = false">İptal</button>
                <button type="submit" class="btn-dark"><x-heroicon-o-check class="w-4 h-4" /> {{ $meeting ? 'Kaydet' : 'Planla ve Davet Gönder' }}</button>
            </div>
        </form>
    </div>
</div>
