@extends('layouts.admin-panel', ['panel' => 'yayin-isleri'])

@section('title', 'Ayarlar')

@section('content')
    @include('panel.yayin-isleri._header', [
        'icon' => 'cog-6-tooth',
        'title' => 'Ayarlar',
        'subtitle' => 'Panel tercihleriniz.',
    ])

    @include('panel.yayin-isleri._empty', [
        'icon' => 'wrench-screwdriver',
        'title' => 'Yakında',
        'text' => 'Bildirim ve takvim tercihleri bu sayfaya gelecek. Ad, e-posta ve şifrenizi şimdiden Hesabım sayfasından değiştirebilirsiniz.',
    ])

    <div class="text-center mt-5">
        <a href="{{ route('profile.edit') }}" class="btn-outline btn-sm inline-flex">Hesabım'a Git</a>
    </div>
@endsection
