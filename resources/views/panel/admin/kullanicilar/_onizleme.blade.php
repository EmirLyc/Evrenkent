{{-- Kullanıcılar listesindeki sağ önizleme paneli (mockup 10.1) — Turbo Frame yanıtı. --}}
<turbo-frame id="kullanici-onizleme" target="_top">
    <div class="card overflow-hidden">
        <div class="p-5 border-b border-slate-100">
            <div class="flex items-start gap-3">
                <x-avatar :name="$user->name" :id="$user->id" size="w-14 h-14 text-lg" />
                <div class="min-w-0 flex-1">
                    <div class="flex items-start justify-between gap-2">
                        <a href="{{ route('panel.adminpanel.kullanicilar.goster', $user) }}" class="font-serif text-lg font-semibold text-slate-900 hover:underline leading-tight">{{ $user->name }}</a>
                        @include('panel.admin.kullanicilar._durum')
                    </div>
                    <div class="text-sm text-slate-500 truncate mt-1">{{ $user->email }}</div>
                    <div class="text-xs text-slate-400 mt-0.5">ID: {{ $user->id }}</div>
                    <div class="text-xs text-slate-400">Son giriş: {{ $user->last_login_at?->translatedFormat('j M Y H:i') ?? '—' }}</div>
                </div>
            </div>
        </div>

        <dl class="p-5 grid grid-cols-[7rem_minmax(0,1fr)] gap-x-3 gap-y-2.5 text-sm border-b border-slate-100">
            <dt class="text-slate-400">Ad Soyad</dt><dd class="text-slate-800">{{ $user->name }}</dd>
            <dt class="text-slate-400">E-posta</dt><dd class="text-slate-800 break-all">{{ $user->email }}</dd>
            <dt class="text-slate-400">Telefon</dt><dd class="text-slate-800">{{ $user->phone ?: '—' }}</dd>
            <dt class="text-slate-400">Kayıt Tarihi</dt><dd class="text-slate-800">{{ $user->created_at?->translatedFormat('j M Y H:i') }}</dd>
            <dt class="text-slate-400">Hesap Durumu</dt><dd>@include('panel.admin.kullanicilar._durum')</dd>
            <dt class="text-slate-400">Premium</dt>
            <dd @class(['text-emerald-700' => $premium['state'] === 'aktif', 'text-red-700' => $premium['state'] === 'bitti', 'text-slate-500' => $premium['state'] === 'yok'])>{{ $premium['label'] }}</dd>
        </dl>

        <div class="p-5 border-b border-slate-100">
            <div class="flex items-center justify-between mb-2">
                <h3 class="font-serif font-semibold text-slate-900">Roller</h3>
                @can('changeRole', $user)
                    @include('panel.admin.kullanicilar._rol-dugme', ['user' => $user, 'label' => 'Rolü Düzenle', 'class' => 'text-sm text-sky-700 hover:text-sky-900'])
                @endcan
            </div>
            <div class="flex flex-wrap gap-1.5">@include('panel.admin.kullanicilar._rozetler')</div>
        </div>

        <div class="p-5 border-b border-slate-100">
            <div class="flex items-center justify-between mb-2">
                <h3 class="font-serif font-semibold text-slate-900">İlişkili Yayınlar</h3>
                @if ($publications->isNotEmpty())
                    <a href="{{ route('panel.adminpanel.kullanicilar.goster', [$user, 'sekme' => 'yayinlar']) }}" class="text-sm text-sky-700 hover:text-sky-900">Tümünü Gör →</a>
                @endif
            </div>
            @forelse ($publications as $item)
                <a href="{{ $item['url'] }}" class="flex items-center gap-3 py-1.5 group">
                    @if ($item['book'])
                        <x-book-cover :book="$item['book']" class="w-8 h-11 rounded shrink-0" iconClass="w-4 h-4" />
                    @else
                        <span class="flex items-center justify-center w-8 h-11 rounded bg-slate-100 text-slate-400 shrink-0"><x-heroicon-o-document-text class="w-4 h-4" /></span>
                    @endif
                    <span class="min-w-0">
                        <span class="block text-sm text-slate-800 group-hover:underline truncate">{{ $item['title'] }}</span>
                        <span class="block text-xs text-slate-400">{{ $item['type'] }} · {{ $item['role'] }}</span>
                    </span>
                </a>
            @empty
                <p class="text-sm text-slate-400">Eseri yok.</p>
            @endforelse
        </div>

        <div class="p-5">
            <div class="flex items-center justify-between mb-2">
                <h3 class="font-serif font-semibold text-slate-900">Son İşlemler</h3>
                <a href="{{ route('panel.adminpanel.kullanicilar.gecmis', $user) }}" class="text-sm text-sky-700 hover:text-sky-900">Tümünü Gör →</a>
            </div>
            @forelse ($activities as $activity)
                <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-2 py-1 text-xs">
                    <span class="text-slate-500">{{ $activity->created_at->translatedFormat('j M Y H:i') }}</span>
                    <span class="text-slate-700">{{ \App\Support\AccountHistory::title($activity) }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-400">Kayıtlı işlem yok.</p>
            @endforelse
        </div>
    </div>
</turbo-frame>
