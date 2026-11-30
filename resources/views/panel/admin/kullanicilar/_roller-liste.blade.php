{{-- Roller kartı (mockup 10.3): rozet + açıklama + atanma (son rol değişikliği kaydından). --}}
@php $assignedAt = $roleAssignedAt ? \Illuminate\Support\Carbon::parse($roleAssignedAt) : null; @endphp
<ul class="divide-y divide-slate-100">
    @forelse ($user->roleBadges() as $badge)
        <li class="flex items-start gap-3 py-2.5">
            <span class="w-28 shrink-0">@include('panel.admin.kullanicilar._rozetler', ['user' => $user, 'only' => $badge['role']])</span>
            <span class="min-w-0 text-sm">
                <span class="block text-slate-700">{{ \App\Models\User::ROLE_DESCRIPTIONS[$badge['role']] ?? '' }}</span>
                <span class="block text-xs text-slate-400 mt-0.5">
                    @if ($badge['implied'])
                        Üst rolün kapsadığı yetki
                    @else
                        Atanma: {{ $assignedAt?->translatedFormat('j M Y') ?? 'kayıt yok' }}
                    @endif
                </span>
            </span>
        </li>
    @empty
        <li class="py-2 text-sm text-slate-400">Bu hesaba rol atanmamış.</li>
    @endforelse
</ul>
