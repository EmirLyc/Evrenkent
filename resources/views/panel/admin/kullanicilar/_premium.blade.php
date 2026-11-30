{{-- Premium rozeti (liste): Aktif / Sona erdi (kırmızı — mockup'taki kırmızı "Pasif") / Pasif (gri, hiç olmadı). --}}
@if ($user->isPremium())
    <span class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 whitespace-nowrap">
        <x-heroicon-s-sparkles class="w-3 h-3" /> Aktif
    </span>
@elseif ($user->is_premium || $user->premium_until)
    <span class="inline-flex items-center rounded-md bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 whitespace-nowrap"
        @if ($user->premium_until) title="Bitiş: {{ $user->premium_until->translatedFormat('j M Y') }}" @endif>Sona erdi</span>
@else
    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500 whitespace-nowrap">Pasif</span>
@endif
