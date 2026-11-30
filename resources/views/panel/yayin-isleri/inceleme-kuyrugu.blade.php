@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'İnceleme Kuyruğu')

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'clipboard-document-list',
        'title' => 'İnceleme Kuyruğu',
        'subtitle' => 'Şu anda işlem yapmanız gereken eserler. Yeni atananlar ve revize dosyalar önceliklidir.',
    ])

    @include('panel.yayin-isleri._empty', [
        'icon' => 'clipboard-document-list',
        'title' => 'Size atanmış eser yok',
        'text' => 'Süper Admin bir kitabı, makaleyi ya da dergi sayısını size atadığında incelemeniz gereken eserler burada listelenir.',
    ])
@endsection
