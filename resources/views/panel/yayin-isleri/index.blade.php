@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'Ana Sayfa')

@section('content')
    {{-- Admin Ana Sayfa'sı için mockup yok (02 analizi §5.13); Word'deki "İş takibi" (görevler, son
         tarihler, tamamlanan incelemeler) atama akışıyla birlikte (Faz I2) dolacak. Şimdilik bölümlere
         giriş + yetki özeti — sahte sayı yok. --}}
    @include('panel.yayin-isleri._header', [
        'icon' => 'home',
        'title' => 'Hoş geldiniz, '.$user->name,
        'subtitle' => 'Size atanan eserleri inceler, yazarlarla yazışır ve hazır olanları Süper Admin\'in nihai onayına gönderirsiniz.',
    ])

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
        @foreach ([
            ['İnceleme Kuyruğu', 'clipboard-document-list', route('panel.yayinisleri.inceleme-kuyrugu'), 'İşlem yapmanız gereken eserler.'],
            ['Sorumlu Olduğum Eserler', 'document-text', route('panel.yayinisleri.eserlerim'), 'Aktif ve yayınlanmış eserleriniz.'],
            ['Yazışmalar', 'chat-bubble-left-right', route('panel.yayinisleri.yazismalar'), 'Yazarlarla eser yazışmaları.'],
            ['Takvim', 'calendar-days', route('panel.yayinisleri.takvim'), 'Eserlerinizin hedef tarihleri.'],
        ] as [$label, $icon, $href, $text])
            <a href="{{ $href }}" class="card card-hover p-5 block min-w-0">
                <div class="flex items-center gap-3 mb-2 min-w-0">
                    <span class="flex items-center justify-center w-9 h-9 rounded-lg bg-brand-50 text-brand-600 shrink-0">
                        @svg('heroicon-o-' . $icon, 'w-5 h-5')
                    </span>
                    <h2 class="font-medium text-slate-900 leading-snug min-w-0">{{ $label }}</h2>
                </div>
                <p class="text-sm text-slate-500">{{ $text }}</p>
                <p class="text-xs text-slate-400 mt-3">Henüz size atanmış eser yok.</p>
            </a>
        @endforeach
    </div>

    {{-- Yetkiler / yasaklar — "Admine Dair" ve "Admin-Süper Admin farkı" belgeleri. --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="card p-5 min-w-0">
            <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Neler yapabilirsiniz</h2>
            <ul class="space-y-2 text-sm text-slate-600">
                @foreach ([
                    'Size atanan kitap, makale ve dergi sayılarını okuyup değerlendirmek',
                    'Not bırakmak, düzeltme istemek, yeni sürümü incelemek',
                    'Eseri Süper Admin\'in nihai onayına göndermek',
                    'İlgili yazar ve dergi editörleriyle platform içinden yazışmak',
                    'Görüşme planlamak ve görüşme notu tutmak',
                    'Kendi görevlerinizi, son tarihleri ve tamamlanan incelemelerinizi görmek',
                ] as $item)
                    <li class="flex items-start gap-2"><x-heroicon-o-check-circle class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" /><span>{{ $item }}</span></li>
                @endforeach
            </ul>
        </div>
        <div class="card p-5 min-w-0">
            <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Süper Admin'de kalanlar</h2>
            <ul class="space-y-2 text-sm text-slate-600">
                @foreach ([
                    'Gelir, satış, abonelik, telif ve ödeme kayıtları',
                    'Eseri yayımlamak veya yayından kaldırmak',
                    'Rol atamak, kullanıcıların rolünü değiştirmek',
                    'Fiyat, telif oranı ve sözleşme koşulları',
                    'Teknik altyapı ve platform ayarları',
                    'Hesap silme ve platform genelinde erişim engeli',
                ] as $item)
                    <li class="flex items-start gap-2"><x-heroicon-o-lock-closed class="w-4 h-4 text-slate-400 shrink-0 mt-0.5" /><span>{{ $item }}</span></li>
                @endforeach
            </ul>
        </div>
    </div>
@endsection
