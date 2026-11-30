@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'Yazışmalar')

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'chat-bubble-left-right',
        'title' => 'Yazışmalar',
        'subtitle' => 'Sorumlu olduğunuz eserlerin yazarlarıyla yazışmalarınız.',
    ])

    @include('panel.yayin-isleri._empty', [
        'icon' => 'chat-bubble-left-right',
        'title' => 'Henüz yazışma yok',
        'text' => 'Yazarlarla yalnız size atanmış eserler üzerinden yazışabilirsiniz. Bir eser size atandığında yazışması burada açılır.',
    ])
@endsection
