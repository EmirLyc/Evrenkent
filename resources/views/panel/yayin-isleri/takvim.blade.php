@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'Takvim')

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'calendar-days',
        'title' => 'Takvim',
        'subtitle' => 'Sorumlu olduğunuz eserlerin önemli tarihlerini ve yayın hazırlık sürecini görüntüleyin.',
    ])

    {{-- Lejant: her eser için Süper Admin'in gireceği 3 tarih (Faz I2 + I4). --}}
    <div class="flex flex-wrap gap-x-6 gap-y-2 mb-5 text-sm text-slate-600">
        <span class="inline-flex items-center gap-2"><span class="w-3 h-3 rounded-full bg-navy"></span>İlk Editoryal İncelemenin Bitişi</span>
        <span class="inline-flex items-center gap-2"><span class="w-3 h-3 rotate-45 bg-amber-400"></span>Yayına Hazır</span>
        <span class="inline-flex items-center gap-2"><x-heroicon-s-star class="w-4 h-4 text-navy" />Yayın Tarihi</span>
    </div>

    @include('panel.yayin-isleri._empty', [
        'icon' => 'calendar-days',
        'title' => 'Takviminizde eser yok',
        'text' => 'Süper Admin bir eseri size atadığında, belirlediği üç tarih (İlk Editoryal İncelemenin Bitişi, Yayına Hazır, Yayın Tarihi) takviminize otomatik işlenir.',
    ])
@endsection
