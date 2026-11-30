<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Yayın İşleri Sorumlusu ("Admin") paneli — 12.10.2026 yönetim revizesi, Faz I1 iskeleti.
 *
 * Atama (eser ↔ sorumlu), 3 hedef tarih ve editoryal alt durum Faz I2'de geliyor; o güne kadar
 * bu role atanmış eser olamayacağı için sayfalar dürüst boş durum gösterir — sahte satır/sayı yok.
 * Erişim route'ta (role:yayin_sorumlusu); finans, kullanıcı ve platform sayfaları Süper Admin
 * grubunda kaldığı için bu rol oralara giremez.
 */
class YayinIsleriController extends Controller
{
    public function index(Request $request): View
    {
        return view('panel.yayin-isleri.index', ['user' => $request->user()]);
    }

    public function incelemeKuyrugu(): View
    {
        return view('panel.yayin-isleri.inceleme-kuyrugu');
    }

    /** Word: "Bu sayfada iki üst başlık: Aktif eserler ve Yayınlanmış eserler." */
    public function eserlerim(Request $request): View
    {
        $tab = $request->query('sekme') === 'yayinlanmis' ? 'yayinlanmis' : 'aktif';

        return view('panel.yayin-isleri.eserlerim', ['tab' => $tab]);
    }

    public function yazismalar(): View
    {
        return view('panel.yayin-isleri.yazismalar');
    }

    public function takvim(): View
    {
        return view('panel.yayin-isleri.takvim');
    }

    public function ayarlar(): View
    {
        return view('panel.yayin-isleri.ayarlar');
    }
}
