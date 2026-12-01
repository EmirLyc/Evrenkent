@extends('layouts.admin-panel')

{{-- Kategori ekle / düzenle (Faz I3). Üst kategori eklerken sabittir (sütundaki "+" ile gelir); taşıma yok. --}}

@php
    $title = $category ? 'Kategoriyi Düzenle' : ($parent ? 'Yeni Alt Kategori' : 'Yeni Temel Kategori');
    $level = $category?->level ?? ($parent ? $parent->level + 1 : 1);
    $input = 'w-full rounded-md border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500';
@endphp

@section('title', $title)

@section('content')
    <div class="max-w-lg mx-auto">
        <nav class="flex items-center gap-1.5 text-sm text-slate-500 mb-4">
            <a href="{{ route('panel.adminpanel.kategoriler.index') }}" class="hover:text-slate-900">Kategoriler</a>
            <x-heroicon-o-chevron-right class="w-3.5 h-3.5" />
            <span class="text-slate-900 font-medium">{{ $title }}</span>
        </nav>
        <h1 class="font-serif text-xl font-semibold text-slate-900">{{ $title }}</h1>
        <p class="text-sm text-slate-500 mt-1 mb-5">
            {{ \App\Models\Category::LEVEL_LABELS[$level] ?? '' }}@if ($parent) · Üst kategori: <strong class="font-medium text-slate-700">{{ $parent->path() }}</strong>@endif
        </p>

        <form method="POST" action="{{ $category ? route('panel.adminpanel.kategoriler.guncelle', $category) : route('panel.adminpanel.kategoriler.store') }}" class="card p-5 sm:p-6 space-y-5">
            @csrf
            @if ($category)
                @method('PUT')
            @elseif ($parent)
                <input type="hidden" name="parent_id" value="{{ $parent->id }}">
            @endif

            <div>
                <label for="name" class="block text-sm font-medium text-slate-700 mb-1">Ad <span class="text-red-500">*</span></label>
                <input id="name" name="name" type="text" required value="{{ old('name', $category?->name) }}" class="{{ $input }}">
                @error('name') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
                @error('parent_id') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="description" class="block text-sm font-medium text-slate-700 mb-1">Açıklama</label>
                <textarea id="description" name="description" rows="3" maxlength="1000" class="{{ $input }}">{{ old('description', $category?->description) }}</textarea>
                @error('description') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="slug" class="block text-sm font-medium text-slate-700 mb-1">Bağlantı adı (slug)</label>
                <input id="slug" name="slug" type="text" value="{{ old('slug', $category?->slug) }}" placeholder="Boş bırakılırsa addan üretilir" class="{{ $input }}">
                <p class="text-xs text-slate-400 mt-1">Katalogdaki kategori bağlantısında kullanılır (/kitaplar?kategori=…), benzersiz olmalı.</p>
                @error('slug') <p class="text-sm text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col-reverse sm:flex-row sm:items-center gap-3 pt-1">
                <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('panel.adminpanel.kategoriler.index') }}" class="btn-outline btn-sm justify-center">Vazgeç</a>
                <button type="submit" class="btn-dark btn-sm justify-center sm:ml-auto">{{ $category ? 'Değişiklikleri Kaydet' : 'Kategoriyi Oluştur' }}</button>
            </div>
        </form>
    </div>
@endsection
