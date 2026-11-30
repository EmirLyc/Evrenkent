@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'Ana Sayfa')

@section('content')
    {{-- Admin Ana Sayfa'sı için mockup yok (02 analizi §5.13); Word'deki "İş takibi": görevler, son
         tarihler, tamamlanan incelemeler. Faz I2'den beri sayılar gerçek (kendisine atanan eserler). --}}
    @include('panel.yayin-isleri._header', [
        'icon' => 'home',
        'title' => 'Hoş geldiniz, '.$user->name,
        'subtitle' => 'Size atanan eserleri inceler, yazarlarla yazışır ve hazır olanları Süper Admin\'in nihai onayına gönderirsiniz.',
    ])

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8" data-home-cards>
        @foreach ([
            ['İnceleme Kuyruğu', 'clipboard-document-list', route('panel.yayinisleri.inceleme-kuyrugu'), 'İşlem yapmanız gereken eserler.',
                $stats['queue'] ? $stats['queue'].' eser incelemenizi bekliyor'.($stats['near'] ? ' · '.$stats['near'].' eserin son tarihi yaklaşıyor' : '').'.' : 'Şu an incelemenizi bekleyen eser yok.'],
            ['Sorumlu Olduğum Eserler', 'document-text', route('panel.yayinisleri.eserlerim'), 'Aktif ve yayınlanmış eserleriniz.',
                $stats['active'] || $stats['published'] ? $stats['active'].' aktif · '.$stats['published'].' yayınlanmış eser.' : 'Henüz size atanmış eser yok.'],
            ['Yazışmalar', 'chat-bubble-left-right', route('panel.yayinisleri.yazismalar'), 'Yazarlarla eser yazışmaları.', 'Yazışma kutusu Faz I4\'te geliyor.'],
            ['Takvim', 'calendar-days', route('panel.yayinisleri.takvim'), 'Eserlerinizin hedef tarihleri.',
                $milestones->isNotEmpty() ? $milestones->count().' yakın hedef tarih var.' : 'Yakın bir hedef tarih yok.'],
        ] as [$label, $icon, $href, $text, $status])
            <a href="{{ $href }}" class="card card-hover p-5 block min-w-0">
                <div class="flex items-center gap-3 mb-2 min-w-0">
                    <span class="flex items-center justify-center w-9 h-9 rounded-lg bg-brand-50 text-brand-600 shrink-0">
                        @svg('heroicon-o-' . $icon, 'w-5 h-5')
                    </span>
                    <h2 class="font-medium text-slate-900 leading-snug min-w-0">{{ $label }}</h2>
                </div>
                <p class="text-sm text-slate-500">{{ $text }}</p>
                <p class="text-xs text-slate-600 mt-3 font-medium">{{ $status }}</p>
            </a>
        @endforeach
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-8" data-home-stats>
        @foreach ([
            ['İnceleme bekleyen', $stats['queue'], 'text-sky-700'],
            ['Yazardan bekleniyor', $stats['waiting'], 'text-violet-700'],
            ['Nihai onayda', $stats['final'], 'text-emerald-700'],
            ['Son tarihi yaklaşan', $stats['near'], 'text-red-600'],
        ] as [$label, $count, $tone])
            <div class="card px-4 py-3 min-w-0">
                <div class="text-2xl font-semibold tabular-nums {{ $tone }}">{{ $count }}</div>
                <div class="text-xs text-slate-500 truncate">{{ $label }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="card p-5 min-w-0 lg:col-span-2" data-milestones>
            <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Yaklaşan Tarihler</h2>
            @if ($milestones->isEmpty())
                <p class="text-sm text-slate-500">Önümüzdeki 30 günde size atanmış eserlerde bir hedef tarih yok.</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($milestones as $m)
                        @php($days = (int) now()->startOfDay()->diffInDays($m['date']->copy()->startOfDay(), false))
                        <li class="flex items-center gap-3 py-2.5 min-w-0">
                            <span class="w-12 shrink-0 rounded-md bg-slate-50 py-1 text-center leading-tight">
                                <span class="block text-sm font-semibold text-slate-900 tabular-nums">{{ $m['date']->format('j') }}</span>
                                <span class="block text-[10px] uppercase text-slate-500">{{ $m['date']->translatedFormat('M') }}</span>
                            </span>
                            <a href="{{ route('panel.yayinisleri.eser', $m['book']) }}" class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-slate-900 truncate">{{ $m['book']->title }}</span>
                                <span class="block text-xs text-slate-500 truncate">{{ $m['label'] }}</span>
                            </a>
                            <span @class(['shrink-0 text-xs font-medium', 'text-red-600' => $days < 0 || $days <= 3, 'text-amber-700' => $days > 3 && $days <= 7, 'text-emerald-700' => $days > 7])>
                                {{ $days < 0 ? abs($days).' gün geçti' : ($days === 0 ? 'Bugün' : $days.' gün kaldı') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Yetkiler / yasaklar — "Admine Dair" ve "Admin-Süper Admin farkı" belgeleri. --}}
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
