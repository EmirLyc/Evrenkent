{{-- Rolü Düzenle pop-up'ını (_rol-modal) bu kullanıcı için açan düğme. Parametreler: $user, $label, $class. --}}
@php
    $rolePayload = [
        'action' => route('panel.adminpanel.kullanicilar.rol', $user),
        'name' => $user->name,
        'email' => $user->email,
        'initials' => mb_strtoupper(collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('')),
        'meta' => 'ID: '.$user->id.' | Kayıt: '.$user->created_at?->translatedFormat('j M Y').' | Son giriş: '.($user->last_login_at?->translatedFormat('j M Y H:i') ?? '—'),
        'suspended' => $user->isSuspended(),
        'role' => $user->primaryRole(),
        'multiple' => $user->roles->count() > 1,
        'locked' => $user->hasRole('super_admin'),
    ];
@endphp
<button type="button" @click="$dispatch('rol-duzenle', @js($rolePayload))" class="{{ $class ?? '' }}">
    @if (! empty($icon))
        <x-heroicon-o-user-group class="w-4 h-4 shrink-0" />
    @endif
    <span>{{ $label ?? 'Rolü Düzenle' }}</span>
</button>
