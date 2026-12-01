@extends('layouts.admin-panel', $super ? [] : ['panel' => 'yayin-isleri'])

{{--
    Takvim (Yayın İşleri Sorumlusu, mockup 5.0) / Yayın Takvimi (Süper Admin, mockup 6.0) — Faz I4.
    Veri: App\Support\EditorialCalendar (3 tarih, emniyet payı ≥61 yeşil / 15–60 sarı / ≤14 kırmızı,
    kaçan hedef = Riskli). Ay / 3 Ay Gantt (md ve üstü) ve Liste; telefonda her zaman liste.
    Sağ detay paneli ?eser= ile (Genel Bakış / Süreç / Yazışmalar / Görüşmeler).
--}}

@section('title', $super ? 'Yayın Takvimi' : 'Takvim')

@php
    $H = \App\Support\EditorialCalendar::HEALTH;
    $current = array_filter([
        'gorunum' => $view !== '3ay' ? $view : null,
        'baslangic' => $from->format('Y-m') !== now()->format('Y-m') ? $from->format('Y-m') : null,
        'tur' => $kind ?: null,
        'durum' => $health ?: null,
        'sorumlu' => $assignee ?: null,
        'q' => $q ?: null,
        'eser' => $selected ? $selected['book']->id : null,
    ]);
    $url = fn (array $params = []) => route($baseRoute, array_filter(array_merge($current, $params), fn ($v) => $v !== null && $v !== ''));
    $step = $view === 'ay' ? 1 : 3;
    $rangeLabel = $months === 1
        ? $from->translatedFormat('F Y')
        : $from->translatedFormat('F').' – '.$to->translatedFormat('F Y');
    $shape = [
        'inceleme' => 'w-3.5 h-3.5 rounded-full bg-sky-600',
        'hazir' => 'w-3 h-3 rotate-45 bg-amber-400',
        'yayin' => '',
    ];
    $milestoneIcon = function (string $key, string $extra = '') use ($shape) {
        return $key === 'yayin'
            ? '<svg viewBox="0 0 24 24" class="w-4 h-4 text-navy '.$extra.'" fill="currentColor" aria-hidden="true"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6L2.5 9.4l6.6-.8z"/></svg>'
            : '<span class="inline-block '.$shape[$key].' '.$extra.'" aria-hidden="true"></span>';
    };
    $daysClass = fn (array $m) => $m['done'] ? 'bg-emerald-50 text-emerald-700' : ($m['days'] === null ? 'bg-slate-100 text-slate-500' : ($m['days'] < 0 ? 'bg-red-50 text-red-700' : ($m['days'] <= 7 ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700')));
    $segment = ['saglikli' => 'bg-emerald-300', 'dikkat' => 'bg-amber-300', 'riskli' => 'bg-red-300', 'plansiz' => 'bg-slate-200'];
@endphp

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'calendar-days',
        'title' => $super ? 'Yayın Takvimi' : 'Takvim',
        'subtitle' => $super
            ? 'Kitap ve sözlüklerin tüm önemli tarihlerini ve yayın süreçlerini takip edin.'
            : 'Sorumlu olduğunuz eserlerin önemli tarihlerini ve yayın hazırlık sürecini görüntüleyin.',
    ])

    {{-- KPI şeridi --}}
    <section class="card grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-slate-100 mb-5" data-kpis>
        <a href="{{ $url(['durum' => null, 'eser' => null]) }}" class="flex items-start gap-3 p-4 hover:bg-slate-50 rounded-tl-xl">
            <span class="grid place-items-center w-10 h-10 rounded-lg bg-slate-100 text-navy shrink-0"><x-heroicon-o-book-open class="w-5 h-5" /></span>
            <span class="min-w-0">
                <span class="block text-2xl font-semibold text-slate-900 leading-none" data-kpi="aktif">{{ $kpis['aktif'] }}</span>
                <span class="block text-sm font-medium text-slate-800 mt-1">{{ $super ? 'Aktif Yayın' : 'Aktif Eser' }}</span>
                <span class="block text-xs text-slate-500">{{ $super ? 'Takvimde yer alan toplam eser' : 'Sorumlu olduğunuz toplam eser' }}</span>
            </span>
        </a>
        @foreach (['saglikli', 'dikkat', 'riskli'] as $key)
            <a href="{{ $url(['durum' => $health === $key ? null : $key, 'eser' => null]) }}" @class(['flex items-start gap-3 p-4 hover:bg-slate-50', 'bg-slate-50' => $health === $key])>
                <span class="w-3 h-3 rounded-full mt-1.5 shrink-0 {{ $H[$key][2] }}"></span>
                <span class="min-w-0">
                    <span class="block text-2xl font-semibold text-slate-900 leading-none" data-kpi="{{ $key }}">{{ $kpis[$key] }}</span>
                    <span class="block text-sm font-medium text-slate-800 mt-1">{{ $H[$key][0] }}</span>
                    <span class="block text-xs text-slate-500">{{ $H[$key][1] }}</span>
                </span>
            </a>
        @endforeach
    </section>

    {{-- Kontroller --}}
    <div class="flex flex-col xl:flex-row xl:items-center gap-3 mb-4">
        <div class="flex items-center gap-3 flex-wrap">
            <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5 text-sm" role="group" aria-label="Görünüm">
                @foreach (['ay' => 'Ay', '3ay' => '3 Ay', 'liste' => 'Liste'] as $key => $label)
                    <a href="{{ $url(['gorunum' => $key === '3ay' ? null : $key]) }}" @class(['px-3 py-1.5 rounded-md', 'bg-navy text-white' => $view === $key, 'text-slate-600 hover:bg-slate-50' => $view !== $key])>{{ $label }}</a>
                @endforeach
            </div>
            <div class="inline-flex items-center gap-1">
                <a href="{{ $url(['baslangic' => $from->copy()->subMonths($step)->format('Y-m')]) }}" class="grid place-items-center w-9 h-9 rounded-md border border-slate-200 bg-white hover:bg-slate-50" aria-label="Önceki"><x-heroicon-o-chevron-left class="w-4 h-4" /></a>
                <span class="font-serif text-base sm:text-lg font-semibold text-slate-900 px-2 min-w-[10rem] text-center" data-range>{{ $rangeLabel }}</span>
                <a href="{{ $url(['baslangic' => $from->copy()->addMonths($step)->format('Y-m')]) }}" class="grid place-items-center w-9 h-9 rounded-md border border-slate-200 bg-white hover:bg-slate-50" aria-label="Sonraki"><x-heroicon-o-chevron-right class="w-4 h-4" /></a>
                @if ($from->format('Y-m') !== now()->format('Y-m'))
                    <a href="{{ $url(['baslangic' => null]) }}" class="text-sm text-navy hover:underline ml-1">Bugün</a>
                @endif
            </div>
        </div>
        <form method="GET" action="{{ route($baseRoute) }}" class="flex flex-wrap items-center gap-2 xl:ml-auto">
            @foreach (['gorunum' => $current['gorunum'] ?? null, 'baslangic' => $current['baslangic'] ?? null] as $name => $value)
                @if ($value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endif
            @endforeach
            <input type="search" name="q" value="{{ $q }}" placeholder="Eser ya da yazar ara…" class="rounded-md border-slate-300 text-sm w-full sm:w-48 focus:border-slate-500 focus:ring-slate-500">
            <select name="tur" class="rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500" onchange="this.form.requestSubmit()" aria-label="Yayın türü">
                <option value="">Tüm Yayın Türleri</option>
                <option value="kitap" @selected($kind === 'kitap')>Kitap</option>
                <option value="sozluk" @selected($kind === 'sozluk')>Sözlük</option>
            </select>
            <select name="durum" class="rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500" onchange="this.form.requestSubmit()" aria-label="Durum">
                <option value="">Tüm Durumlar</option>
                @foreach ($H as $key => $h)
                    <option value="{{ $key }}" @selected($health === $key)>{{ $h[0] }}</option>
                @endforeach
            </select>
            @if ($super)
                <select name="sorumlu" class="rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500" onchange="this.form.requestSubmit()" aria-label="Sorumlu">
                    <option value="">Tüm Sorumlular</option>
                    <option value="yok" @selected($assignee === 'yok')>Atanmamış</option>
                    @foreach ($assignees as $person)
                        <option value="{{ $person->id }}" @selected($assignee === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
            @endif
            <button type="submit" class="btn-outline btn-sm">Filtrele</button>
        </form>
    </div>

    {{-- Lejant --}}
    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 mb-3 text-xs sm:text-sm text-slate-600">
        <span class="inline-flex items-center gap-2">{!! $milestoneIcon('inceleme') !!} İlk Editoryal İncelemenin Bitişi</span>
        <span class="inline-flex items-center gap-2">{!! $milestoneIcon('hazir') !!} Yayına Hazır</span>
        <span class="inline-flex items-center gap-2">{!! $milestoneIcon('yayin') !!} Yayın Tarihi</span>
        <span class="inline-flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full bg-violet-500"></span> Görüşme</span>
        @if ($kpis['plansiz'] > 0)
            <a href="{{ $url(['durum' => 'plansiz']) }}" class="text-slate-500 hover:underline">{{ $kpis['plansiz'] }} eserin yayın planı girilmemiş</a>
        @endif
    </div>

    <div @class(['grid grid-cols-1 gap-4 items-start mb-5', 'xl:grid-cols-[minmax(0,1fr)_22rem]' => $selected])>
        <div class="min-w-0">
            @if ($rows->isEmpty())
                <div class="card p-8 text-center" data-empty>
                    <x-heroicon-o-calendar-days class="w-10 h-10 text-slate-300 mx-auto" />
                    <h2 class="font-serif text-lg font-semibold text-slate-900 mt-3">{{ $allCount ? 'Filtreye uyan eser yok' : ($super ? 'Takvimde eser yok' : 'Takviminizde eser yok') }}</h2>
                    <p class="text-sm text-slate-500 mt-1 max-w-md mx-auto">
                        {{ $allCount ? 'Filtreleri değiştirip yeniden deneyin.' : ($super
                            ? 'Yayın sürecindeki eserler ve Yayın Planı\'nda girdiğiniz üç tarih burada görünür.'
                            : 'Süper Admin bir eseri size atadığında, belirlediği üç tarih (İlk Editoryal İncelemenin Bitişi, Yayına Hazır, Yayın Tarihi) takviminize otomatik işlenir.') }}
                    </p>
                </div>
            @else
                {{-- Gantt (Ay / 3 Ay) — yalnız md ve üstü; telefonda liste. --}}
                @if ($view !== 'liste')
                    <section class="card overflow-hidden hidden md:block" data-gantt>
                        <div class="grid grid-cols-[13rem_minmax(0,1fr)] lg:grid-cols-[16rem_minmax(0,1fr)] border-b border-slate-100 bg-slate-50/60">
                            <div class="px-4 py-2 text-sm font-medium text-slate-600 self-end">Eser</div>
                            <div class="relative h-14">
                                @foreach ($header['months'] as $month)
                                    <div class="absolute top-0 h-7 border-l border-slate-200 text-center text-sm font-medium text-slate-700 leading-7 truncate" style="left: {{ $month['left'] }}%; width: {{ $month['width'] }}%">{{ $month['label'] }}</div>
                                @endforeach
                                @foreach ($header['ticks'] as $tick)
                                    <div class="absolute top-7 h-7 text-[11px] text-slate-400 leading-7 -translate-x-1/2" style="left: {{ $tick['left'] }}%">{{ $tick['label'] }}</div>
                                @endforeach
                                @if ($today !== null)
                                    <div class="absolute bottom-0 -translate-x-1/2 rounded bg-navy px-1.5 text-[10px] font-medium text-white leading-4" style="left: {{ $today }}%">Bugün</div>
                                @endif
                            </div>
                        </div>
                        <ul class="divide-y divide-slate-100">
                            @foreach ($rows as $row)
                                @php
                                    $b = $row['book'];
                                    $ms = $row['milestones'];
                                    $isSel = $selected && $selected['book']->id === $b->id;
                                    $p = fn ($k) => \App\Support\EditorialCalendar::clamp($ms[$k]['date'], $from, $to);
                                    $visible = fn ($k) => \App\Support\EditorialCalendar::position($ms[$k]['date'], $from, $to);
                                    $rowMeetings = $rangeMeetings->get($b->id, collect());
                                @endphp
                                <li>
                                    <a href="{{ $url(['eser' => $isSel ? null : $b->id]) }}" @class(['grid grid-cols-[13rem_minmax(0,1fr)] lg:grid-cols-[16rem_minmax(0,1fr)] hover:bg-sky-50/50', 'bg-sky-50' => $isSel]) data-gantt-row="{{ $b->id }}">
                                        <div class="flex items-center gap-2.5 px-4 py-2.5 min-w-0">
                                            <x-book-cover :book="$b" class="w-8 h-11 rounded shrink-0" icon-class="w-4 h-4" />
                                            <div class="min-w-0">
                                                <div class="text-sm font-medium text-slate-900 truncate">{{ $b->title }}</div>
                                                <div class="text-xs text-slate-500 truncate">{{ $row['kind'] }} · {{ $row['stage'] }}</div>
                                                @if ($super)
                                                    <div class="text-[11px] text-slate-400 truncate">{{ $b->assignee?->name ?? 'Atanmamış' }}</div>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="relative h-16 mx-2">
                                            @if ($today !== null)
                                                <div class="absolute inset-y-0 border-l border-dashed border-sky-400" style="left: {{ $today }}%"></div>
                                            @endif
                                            @if ($row['health'] === 'plansiz' && ! collect($ms)->contains(fn ($m) => $m['date']))
                                                <span class="absolute inset-0 flex items-center pl-6 text-xs text-slate-400 italic">Yayın planı girilmemiş</span>
                                            @endif
                                            @if ($p('inceleme') !== null && $p('hazir') !== null)
                                                <div class="absolute top-6 h-1.5 rounded-full {{ $ms['inceleme']['overdue'] || $ms['hazir']['overdue'] ? 'bg-red-200' : 'bg-slate-200' }}" style="left: {{ min($p('inceleme'), $p('hazir')) }}%; width: {{ abs($p('hazir') - $p('inceleme')) }}%"></div>
                                            @endif
                                            @if ($p('hazir') !== null && $p('yayin') !== null)
                                                <div class="absolute top-6 h-1.5 rounded-full {{ $segment[$row['health']] }}" style="left: {{ min($p('hazir'), $p('yayin')) }}%; width: {{ abs($p('yayin') - $p('hazir')) }}%"></div>
                                            @endif
                                            @foreach (['inceleme', 'hazir', 'yayin'] as $k)
                                                @if ($visible($k) !== null)
                                                    <div class="absolute top-[1.05rem] -translate-x-1/2 flex flex-col items-center" style="left: {{ $visible($k) }}%" title="{{ $ms[$k]['label'] }}: {{ $ms[$k]['date']->translatedFormat('j F Y') }} — {{ \App\Support\EditorialCalendar::daysLabel($ms[$k]) }}">
                                                        <span class="grid place-items-center h-4 {{ $ms[$k]['overdue'] ? 'rounded-full ring-2 ring-red-400 ring-offset-1' : '' }}">{!! $milestoneIcon($k) !!}</span>
                                                        <span class="mt-1 text-[10px] text-slate-500 whitespace-nowrap">{{ $ms[$k]['date']->translatedFormat('j M') }}</span>
                                                    </div>
                                                @endif
                                            @endforeach
                                            @foreach ($rowMeetings as $meeting)
                                                @php $mp = \App\Support\EditorialCalendar::position($meeting->starts_at, $from, $to); @endphp
                                                @if ($mp !== null)
                                                    <span class="absolute top-1 -translate-x-1/2 w-2.5 h-2.5 rounded-full bg-violet-500 ring-2 ring-white" style="left: {{ $mp }}%" title="Görüşme: {{ $meeting->title }} — {{ $meeting->starts_at->translatedFormat('j M H:i') }}" data-meeting-dot></span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                {{-- Liste (Liste görünümü; telefonda her görünümde) --}}
                <section @class(['card divide-y divide-slate-100', 'md:hidden' => $view !== 'liste']) data-calendar-list>
                    @foreach ($rows as $row)
                        @php $b = $row['book']; $isSel = $selected && $selected['book']->id === $b->id; @endphp
                        <a href="{{ $url(['eser' => $isSel ? null : $b->id]) }}" @class(['block p-4 hover:bg-slate-50', 'bg-sky-50' => $isSel]) data-list-row="{{ $b->id }}">
                            <div class="flex items-start gap-3">
                                <x-book-cover :book="$b" class="w-10 h-14 rounded shrink-0" icon-class="w-4 h-4" />
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-slate-900 truncate">{{ $b->title }}</div>
                                            <div class="text-xs text-slate-500 truncate">{{ $row['kind'] }} · {{ $row['stage'] }}@if ($super) · {{ $b->assignee?->name ?? 'Atanmamış' }}@endif</div>
                                        </div>
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset shrink-0 {{ $H[$row['health']][3] }}" data-health="{{ $row['health'] }}">{{ $H[$row['health']][0] }}</span>
                                    </div>
                                    <ul class="mt-2 grid grid-cols-1 sm:grid-cols-3 gap-1.5 text-xs">
                                        @foreach ($row['milestones'] as $m)
                                            <li class="flex items-center gap-2 min-w-0">
                                                <span class="w-4 grid place-items-center shrink-0">{!! $milestoneIcon($m['key']) !!}</span>
                                                <span class="text-slate-500 truncate sm:hidden">{{ $m['label'] }}:</span>
                                                <span class="text-slate-800 font-medium whitespace-nowrap">{{ $m['date']?->translatedFormat('j M Y') ?? '—' }}</span>
                                                @if ($m['date'])
                                                    <span class="rounded px-1.5 py-0.5 whitespace-nowrap {{ $daysClass($m) }}">{{ \App\Support\EditorialCalendar::daysLabel($m) }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($row['buffer'] !== null)
                                        <p class="text-xs text-slate-500 mt-1.5">Emniyet payı: <span class="font-medium text-slate-700">{{ $row['buffer'] }} gün</span></p>
                                    @endif
                                </div>
                            </div>
                        </a>
                    @endforeach
                </section>
            @endif
        </div>

        {{-- Sağ detay paneli --}}
        @if ($selected)
            @php
                $b = $selected['book'];
                $d = $selectedDetail;
                $box = [
                    'saglikli' => ['bg-emerald-50 border-emerald-200 text-emerald-800', 'Zamanında', $selected['buffer'] !== null ? 'Yayına '.$selected['buffer'].' gün emniyet payı var.' : ''],
                    'dikkat' => ['bg-amber-50 border-amber-200 text-amber-900', 'Dikkat', 'Emniyet payı '.$selected['buffer'].' gün — hedef 61 gün ve üzeri.'],
                    'riskli' => ['bg-red-50 border-red-200 text-red-800', 'Riskli', $selected['overdue'] ? $selected['overdue']['label'].' hedefi '.abs($selected['overdue']['days']).' gün geçti.' : 'Emniyet payı yalnız '.$selected['buffer'].' gün.'],
                    'plansiz' => ['bg-slate-50 border-slate-200 text-slate-700', 'Plansız', 'Yayın planı (tarihler) henüz girilmedi.'],
                ][$selected['health']];
            @endphp
            <aside class="card p-4 sm:p-5 min-w-0 xl:sticky xl:top-20" x-data="{ tab: 'genel' }" data-detail-panel="{{ $b->id }}">
                <div class="flex items-start gap-3">
                    <x-book-cover :book="$b" class="w-12 h-16 rounded shrink-0" />
                    <div class="min-w-0 flex-1">
                        <h2 class="font-serif text-lg font-semibold text-slate-900 leading-tight">{{ $b->title }}</h2>
                        <p class="text-sm text-slate-500">{{ $b->author?->name }}</p>
                        <p class="text-xs text-slate-500">{{ $selected['kind'] }} · {{ $selected['stage'] }}</p>
                    </div>
                    <a href="{{ $url(['eser' => null]) }}" class="p-1 text-slate-400 hover:text-slate-700" aria-label="Kapat"><x-heroicon-o-x-mark class="w-5 h-5" /></a>
                </div>

                <nav class="flex gap-4 border-b border-slate-100 mt-4 text-sm overflow-x-auto" aria-label="Detay">
                    @foreach (['genel' => 'Genel Bakış', 'surec' => 'Süreç', 'yazisma' => 'Yazışmalar', 'gorusme' => 'Görüşmeler'] as $key => $label)
                        <button type="button" class="pb-2 -mb-px border-b-2 whitespace-nowrap" :class="tab === '{{ $key }}' ? 'border-navy text-navy font-medium' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="tab = '{{ $key }}'">{{ $label }}</button>
                    @endforeach
                </nav>

                <div x-show="tab === 'genel'" class="pt-4 space-y-4">
                    <div class="rounded-lg border px-3 py-2.5 {{ $box[0] }}">
                        <div class="text-sm font-semibold inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full {{ $H[$selected['health']][2] }}"></span> {{ $box[1] }}</div>
                        @if ($box[2]) <div class="text-xs mt-0.5">{{ $box[2] }}</div> @endif
                    </div>
                    <ul class="space-y-2.5">
                        @foreach ($selected['milestones'] as $m)
                            <li class="flex items-start gap-2.5 rounded-lg border border-slate-100 px-3 py-2">
                                <span class="w-4 grid place-items-center mt-1 shrink-0">{!! $milestoneIcon($m['key']) !!}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs text-slate-500">{{ $m['label'] }}</span>
                                    <span class="block text-sm font-medium text-slate-900">{{ $m['date']?->translatedFormat('j F Y') ?? 'Belirlenmedi' }}</span>
                                </span>
                                @if ($m['date'])
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium shrink-0 mt-1 {{ $daysClass($m) }}">{{ \App\Support\EditorialCalendar::daysLabel($m) }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm">
                        <dt class="text-slate-500">Sorumlu Kişi</dt>
                        <dd class="text-slate-900">{{ $b->assignee?->name ?? 'Atanmamış' }}@if ($super) <a href="{{ route('panel.adminpanel.kitaplar.index', ['q' => $b->title]) }}" class="ml-1 text-xs text-navy underline">Değiştir</a>@endif</dd>
                        <dt class="text-slate-500">Yayın Türü</dt><dd class="text-slate-900">{{ $selected['kind'] }}</dd>
                        <dt class="text-slate-500">Mevcut Aşama</dt><dd class="text-slate-900">{{ $selected['stage'] }}</dd>
                        <dt class="text-slate-500">Planlanan Yayın</dt><dd class="text-slate-900">{{ $selected['milestones']['yayin']['date']?->translatedFormat('j F Y') ?? '—' }}</dd>
                        <dt class="text-slate-500">Emniyet Payı</dt>
                        <dd class="text-slate-900" title="Yayın Tarihi − Yayına Hazır. 61 gün ve üzeri sağlıklı, 15–60 dikkat, 14 ve altı riskli.">{{ $selected['buffer'] !== null ? $selected['buffer'].' gün' : '—' }} <x-heroicon-o-information-circle class="inline w-4 h-4 text-slate-400" /></dd>
                        <dt class="text-slate-500">Tahmini Gecikme</dt><dd class="text-slate-900">{{ $selected['delay'] ? $selected['delay'].' gün' : '—' }}</dd>
                    </dl>
                </div>

                <div x-show="tab === 'surec'" x-cloak class="pt-4">
                    @forelse ($d['reviews'] as $review)
                        <div class="flex gap-2.5 py-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400 mt-2 shrink-0"></span>
                            <div class="min-w-0">
                                <div class="text-sm text-slate-800">{{ $review->lastActionLabel() }}</div>
                                <div class="text-xs text-slate-500">{{ $review->reviewer?->name ?? 'Sistem' }} · {{ $review->created_at->translatedFormat('j M Y H:i') }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Henüz işlem yok.</p>
                    @endforelse
                </div>

                <div x-show="tab === 'yazisma'" x-cloak class="pt-4 space-y-3">
                    @forelse ($d['messages'] as $message)
                        <div class="rounded-lg bg-slate-50 px-3 py-2">
                            <div class="text-xs text-slate-500">{{ $message->user->name }} · {{ $message->created_at->translatedFormat('j M H:i') }}</div>
                            <div class="text-sm text-slate-800 line-clamp-3">{{ $message->body !== '' ? $message->body : '📎 '.$message->attachment_name }}</div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Bu eserde henüz yazışma yok.</p>
                    @endforelse
                    <a href="{{ $d['threadUrl'] }}" class="inline-flex items-center gap-1 text-sm font-medium text-navy hover:underline">Yazışmaya git <x-heroicon-o-arrow-right class="w-4 h-4" /></a>
                </div>

                <div x-show="tab === 'gorusme'" x-cloak class="pt-4 space-y-2">
                    @forelse ($d['meetings'] as $meeting)
                        <div class="rounded-lg border border-violet-100 bg-violet-50/50 px-3 py-2">
                            <div class="text-sm font-medium text-slate-900">{{ $meeting->title }}</div>
                            <div class="text-xs text-slate-600">{{ $meeting->starts_at->translatedFormat('j F Y H:i') }} · {{ $meeting->duration_minutes }} dk · {{ $meeting->statusLabel() }}</div>
                            @if ($meeting->notes)
                                <p class="text-xs text-slate-600 mt-1 line-clamp-3">Not: {{ $meeting->notes }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Planlanmış görüşme yok.</p>
                    @endforelse
                </div>

                <a href="{{ $d['workUrl'] }}" class="btn-dark w-full justify-center mt-5">Eseri Görüntüle <x-heroicon-o-chevron-right class="w-4 h-4" /></a>
            </aside>
        @endif
    </div>

    {{-- Alt kartlar --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        @foreach ([['Yaklaşan Tarihler', $upcoming, 'Önümüzdeki 30 günde hedef yok.'], ['Dikkat Gerektirenler', $attention, 'Dikkat gerektiren eser yok.']] as [$title, $items, $empty])
            <section class="card p-4 min-w-0" data-card="{{ \Illuminate\Support\Str::slug($title) }}">
                <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">{{ $title }}</h2>
                @forelse ($items as $m)
                    @php $risky = $m['days'] < 0; @endphp
                    <a href="{{ $url(['eser' => $m['row']['book']->id]) }}" class="flex items-center gap-3 py-2 border-t border-slate-50 first:border-0 hover:bg-slate-50 rounded-md -mx-1 px-1">
                        <span @class(['w-11 shrink-0 rounded-md text-center py-1 leading-tight', 'bg-red-50 text-red-700' => $risky, 'bg-amber-50 text-amber-800' => ! $risky && $m['days'] <= 7, 'bg-slate-50 text-slate-800' => ! $risky && $m['days'] > 7])>
                            <span class="block text-base font-semibold">{{ $m['date']->format('j') }}</span>
                            <span class="block text-[10px] uppercase">{{ $m['date']->translatedFormat('M') }}</span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium text-slate-900 truncate">{{ $m['row']['book']->title }}</span>
                            <span class="block text-xs text-slate-500 truncate">{{ $m['row']['kind'] }} · {{ $m['label'] }}</span>
                        </span>
                        <span class="rounded-full px-2 py-0.5 text-[11px] font-medium shrink-0 {{ $risky ? 'bg-red-50 text-red-700' : $daysClass($m) }}">{{ $risky ? 'Riskli ('.abs($m['days']).' gün)' : \App\Support\EditorialCalendar::daysLabel($m) }}</span>
                    </a>
                @empty
                    <p class="text-sm text-slate-500">{{ $empty }}</p>
                @endforelse
            </section>
        @endforeach
        <section class="card p-4 min-w-0" data-card="gorusmeler">
            <h2 class="font-serif text-base font-semibold text-slate-900 mb-3">Yaklaşan Görüşmeler</h2>
            @forelse ($meetings as $meeting)
                <div class="flex items-center gap-3 py-2 border-t border-slate-50 first:border-0">
                    <span class="w-11 shrink-0 rounded-md text-center py-1 leading-tight bg-violet-50 text-violet-800">
                        <span class="block text-base font-semibold">{{ $meeting->starts_at->format('j') }}</span>
                        <span class="block text-[10px] uppercase">{{ $meeting->starts_at->translatedFormat('M') }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium text-slate-900 truncate">{{ $meeting->title }}</span>
                        <span class="block text-xs text-slate-500 truncate">{{ $meeting->meetable?->title }} · {{ $meeting->starts_at->format('H:i') }} · {{ $meeting->duration_minutes }} dk</span>
                    </span>
                    @if ($meeting->join_url)
                        <a href="{{ $meeting->join_url }}" target="_blank" rel="noopener" class="text-xs font-medium text-violet-700 hover:underline shrink-0">Katıl</a>
                    @endif
                </div>
            @empty
                <p class="text-sm text-slate-500">Önümüzdeki 30 günde görüşme yok.</p>
            @endforelse
        </section>
    </div>
@endsection
