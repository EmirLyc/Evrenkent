@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'Sorumlu Olduğum Eserler')

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'document-text',
        'title' => 'Sorumlu Olduğum Eserler',
        'subtitle' => 'Süper Admin\'in size atadığı eserler.',
    ])

    {{-- Word: "iki üst başlık: Aktif eserler ve Yayınlanmış eserler". --}}
    <nav aria-label="Eser durumu" class="-mx-4 sm:mx-0 mb-6 border-b border-slate-200">
        <div class="flex gap-1 overflow-x-auto px-4 sm:px-0">
            @foreach (['aktif' => 'Aktif Eserler', 'yayinlanmis' => 'Yayınlanmış Eserler'] as $key => $label)
                <a href="{{ route('panel.yayinisleri.eserlerim', $key === 'aktif' ? [] : ['sekme' => $key]) }}"
                    @class([
                        'shrink-0 whitespace-nowrap px-3 py-2 text-sm border-b-2 -mb-px transition-colors',
                        'border-brand-500 text-brand-800 font-medium' => $tab === $key,
                        'border-transparent text-slate-500 hover:text-slate-900' => $tab !== $key,
                    ])>{{ $label }}</a>
            @endforeach
        </div>
    </nav>

    @include('panel.yayin-isleri._empty', [
        'icon' => 'document-text',
        'title' => $tab === 'aktif' ? 'Size atanmış aktif eser yok' : 'Sorumlu olduğunuz yayınlanmış eser yok',
        'text' => $tab === 'aktif'
            ? 'Bir eser size atandığında burada görünür; nihai onaya gönderdiğiniz eserler de yayımlanana kadar burada kalır.'
            : 'Sorumlusu olduğunuz eserler yayımlandığında burada listelenir.',
    ])
@endsection
