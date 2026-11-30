{{-- Rol rozetleri (mockup 10.1 renkleri): tek rollü hesapta rol + kapsadığı alt rol (soluk). --}}
@php
    $roleColors = [
        'super_admin' => 'bg-navy text-white',
        \App\Models\User::ROLE_EDITORIAL => 'bg-orange-100 text-orange-800',
        'dergi_editoru' => 'bg-violet-100 text-violet-800',
        'yazar' => 'bg-sky-100 text-sky-800',
        'okur' => 'bg-slate-100 text-slate-600',
    ];
    $badges = $user->roleBadges();
    if (! empty($only)) {
        $badges = array_values(array_filter($badges, fn ($b) => $b['role'] === $only));
    }
@endphp
@forelse ($badges as $badge)
    <span @class([
        'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
        $roleColors[$badge['role']] ?? 'bg-slate-100 text-slate-600',
        'opacity-70' => $badge['implied'],
    ]) @if ($badge['implied']) title="Kapsanan yetki" @endif>{{ $badge['label'] }}</span>
@empty
    <span class="text-xs text-slate-400">Rol yok</span>
@endforelse
