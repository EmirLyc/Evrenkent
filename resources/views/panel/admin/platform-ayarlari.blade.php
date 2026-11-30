@extends('layouts.admin-panel')

@section('title', 'Platform Ayarları')

@section('content')
    <x-admin-subnav group="platform-ayarlari" />

    <div class="mb-6">
        <h1 class="font-serif text-xl font-semibold text-slate-900">Platform Ayarları</h1>
        <p class="text-sm text-slate-500 mt-1">Platform genelindeki ayarlar. Ana sayfa slaytları ve vitrin yönetimi yönetim revizesinin Faz I7'sinde buraya gelecek.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <a href="{{ route('panel.adminpanel.premium.edit') }}" class="card card-hover p-5 block min-w-0">
            <div class="flex items-center gap-3 mb-2">
                <span class="flex items-center justify-center w-9 h-9 rounded-lg bg-brand-50 text-brand-600 shrink-0">
                    <x-heroicon-o-sparkles class="w-5 h-5" />
                </span>
                <h2 class="font-medium text-slate-900 truncate">Premium Sistemi</h2>
            </div>
            <p class="text-sm text-slate-500">Abonelik planı fiyatları, premium indirim oranı ve ücretsiz hesapların çalışma alanı sınırları.</p>
        </a>

        <a href="{{ route('panel.adminpanel.indirimler.index') }}" class="card card-hover p-5 block min-w-0">
            <div class="flex items-center gap-3 mb-2">
                <span class="flex items-center justify-center w-9 h-9 rounded-lg bg-brand-50 text-brand-600 shrink-0">
                    <x-heroicon-o-receipt-percent class="w-5 h-5" />
                </span>
                <h2 class="font-medium text-slate-900 truncate">İndirimler</h2>
            </div>
            <p class="text-sm text-slate-500">İndirimdeki kitaplar ve yüzde bazlı toplu kampanyalar.</p>
        </a>

        <a href="{{ route('panel.adminpanel.placeholder', 'ana-sayfa-yonetimi') }}" class="card card-hover p-5 block min-w-0">
            <div class="flex items-center gap-3 mb-2">
                <span class="flex items-center justify-center w-9 h-9 rounded-lg bg-slate-100 text-slate-500 shrink-0">
                    <x-heroicon-o-home-modern class="w-5 h-5" />
                </span>
                <h2 class="font-medium text-slate-900 truncate">Ana Sayfa Yönetimi</h2>
                <span class="ml-auto pill-tag text-[11px] px-2 py-0.5 shrink-0">Yakında</span>
            </div>
            <p class="text-sm text-slate-500">Açık/koyu ana sayfa slaytları ve vitrin sekmeleri (Faz I7).</p>
        </a>
    </div>
@endsection
