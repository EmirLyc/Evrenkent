{{-- Hesap durumu rozeti: Aktif (yeşil) / Askıda (kırmızı). --}}
@if ($user->isSuspended())
    <span class="inline-flex items-center rounded-md bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700 whitespace-nowrap"
        @if ($user->suspended_until) title="{{ $user->suspended_until->translatedFormat('j M Y') }} tarihine kadar" @endif>Askıda</span>
@else
    <span class="inline-flex items-center rounded-md bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 whitespace-nowrap">Aktif</span>
@endif
