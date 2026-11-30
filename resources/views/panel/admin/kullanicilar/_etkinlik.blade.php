{{-- Kısa etkinlik satırı (Son Etkinlikler / Güvenlik kartları): ikon, başlık + tarih, sağda bağlam. --}}
@php
    [$icon, $iconClasses] = \App\Support\AccountHistory::icon($activity);
    [$ip, $device] = \App\Support\AccountHistory::device($activity);
    $context = $showDevice ?? false
        ? collect([$device, $ip ? 'IP: '.$ip : null])->filter()->implode(' · ')
        : ($activity->subject && ! $activity->subject instanceof \App\Models\User ? ($activity->subject->title ?? '') : '');
@endphp
<li class="flex items-start gap-3 py-2">
    <span class="flex items-center justify-center w-8 h-8 rounded-full shrink-0 {{ $iconClasses }}">
        <x-dynamic-component :component="'heroicon-o-'.$icon" class="w-4 h-4" />
    </span>
    <div class="min-w-0 flex-1">
        <div class="text-sm text-slate-800">{{ \App\Support\AccountHistory::title($activity) }}</div>
        <div class="text-xs text-slate-400">{{ $activity->created_at->translatedFormat('j M Y H:i') }}</div>
    </div>
    @if ($context)
        <div class="text-xs text-slate-400 text-right max-w-[45%] break-words">{{ $context }}</div>
    @endif
</li>
