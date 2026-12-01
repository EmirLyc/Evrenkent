<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Book;
use App\Models\MagazineIssue;
use Illuminate\Http\Request;

/**
 * Süper Admin kabuğunun (12.10.2026 yönetim revizesi, Faz I1) menü bilgisi: hangi sayfa
 * hangi sidebar kalemine ait. Yeni menüde kendi kalemi olmayan eski sayfalar (Onay
 * Bekleyenler, Reddedilenler, Dergi Sayıları, Makaleler, Premium Sistemi, İndirimler)
 * üst kalemlerinin altında sekme olarak durur ve o kalemi etkin gösterir.
 */
class SuperAdminNav
{
    /**
     * Henüz yapılmamış bölümler — "yakında" sayfası. Değer: [başlık, hangi fazda geleceği].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const UPCOMING = [
        'gelir-analizi' => ['Gelir Analizi', 'I8'],
        'hak-edisler' => ['Hak Edişler ve Ödemeler', 'I8'],
        'finansal-mutabakat' => ['Finansal Mutabakat', 'I8'],
        'sistem-durumu' => ['Sistem Durumu', 'I7'],
        'guvenlik-kayitlari' => ['Güvenlik ve İşlem Kayıtları', 'I7'],
        'ana-sayfa-yonetimi' => ['Ana Sayfa Yönetimi', 'I7'],
    ];

    /** Geçerli isteğin ait olduğu sidebar kalemi. */
    public static function section(Request $request): ?string
    {
        $route = $request->route();
        $name = $route?->getName() ?? '';
        $tur = (string) $request->query('tur', '');

        return match (true) {
            $name === 'panel.adminpanel.index' => 'genel-bakis',
            str_starts_with($name, 'panel.adminpanel.kitaplar.') => self::isDictionaryRequest($request) ? 'sozlukler' : 'kitaplar',
            str_starts_with($name, 'panel.adminpanel.onaylar.') => self::approvalSection($request),
            str_starts_with($name, 'panel.adminpanel.reddedilenler.') => in_array($tur, ['dergiler', 'makaleler'], true) ? 'dergiler' : 'kitaplar',
            str_starts_with($name, 'panel.adminpanel.dergiler.'),
            str_starts_with($name, 'panel.adminpanel.sayilar.'),
            str_starts_with($name, 'panel.adminpanel.makaleler.') => 'dergiler',
            $name === 'panel.adminpanel.placeholder' => (string) $route->parameter('section'),
            str_starts_with($name, 'panel.mesajlar.'),
            $name === 'panel.adminpanel.yazismalar' => 'yazismalar',
            $name === 'panel.adminpanel.yayin-takvimi' => 'yayin-takvimi',
            $name === 'panel.surumler.kitap' => 'kitaplar',
            str_starts_with($name, 'panel.adminpanel.kullanicilar.') => 'kullanicilar',
            str_starts_with($name, 'panel.adminpanel.kategoriler.') => 'kategoriler',
            $name === 'panel.adminpanel.platform-ayarlari',
            str_starts_with($name, 'panel.adminpanel.premium.'),
            str_starts_with($name, 'panel.adminpanel.indirimler.') => 'platform-ayarlari',
            $name === 'profile.edit' => 'hesabim',
            default => null,
        };
    }

    /**
     * Bir kalemin altındaki sekmeler (eski sayfalar buradan erişilir).
     *
     * @return list<array{label: string, href: string, active: bool}>
     */
    public static function tabs(string $group, Request $request): array
    {
        $name = $request->route()?->getName() ?? '';
        $tur = (string) $request->query('tur', '');

        $tabs = match ($group) {
            'kitaplar' => [
                // Faz I2: Kitaplar sayfası 3 başlıklı (Hazırlık / Yayına Hazır / Yayınlanmış); yazarların
                // henüz göndermediği taslaklar ayrı sekmede (eski "Tüm Kitaplar"da hepsi bir aradaydı).
                ['Kitaplar', route('panel.adminpanel.kitaplar.index'), str_starts_with($name, 'panel.adminpanel.kitaplar.') && $request->query('sekme') !== 'taslak'],
                ['Yazar Taslakları', route('panel.adminpanel.kitaplar.index', ['sekme' => 'taslak']), $name === 'panel.adminpanel.kitaplar.index' && $request->query('sekme') === 'taslak'],
                ['Onay Bekleyenler', route('panel.adminpanel.onaylar.index', ['tur' => 'kitaplar']), str_starts_with($name, 'panel.adminpanel.onaylar.')],
                ['Reddedilenler', route('panel.adminpanel.reddedilenler.index'), str_starts_with($name, 'panel.adminpanel.reddedilenler.')],
            ],
            'dergiler' => [
                ['Dergiler', route('panel.adminpanel.dergiler.index'), str_starts_with($name, 'panel.adminpanel.dergiler.')],
                ['Dergi Sayıları', route('panel.adminpanel.sayilar.index'), str_starts_with($name, 'panel.adminpanel.sayilar.')],
                ['Makaleler', route('panel.adminpanel.makaleler.index'), str_starts_with($name, 'panel.adminpanel.makaleler.')],
                ['Onay Bekleyenler', route('panel.adminpanel.onaylar.index', ['tur' => 'dergiler']), str_starts_with($name, 'panel.adminpanel.onaylar.')],
                ['Reddedilenler', route('panel.adminpanel.reddedilenler.index', ['tur' => 'dergiler']), str_starts_with($name, 'panel.adminpanel.reddedilenler.') && $tur !== ''],
            ],
            'platform-ayarlari' => [
                ['Genel', route('panel.adminpanel.platform-ayarlari'), $name === 'panel.adminpanel.platform-ayarlari'],
                ['Premium Sistemi', route('panel.adminpanel.premium.edit'), str_starts_with($name, 'panel.adminpanel.premium.')],
                ['İndirimler', route('panel.adminpanel.indirimler.index'), str_starts_with($name, 'panel.adminpanel.indirimler.')],
            ],
            default => [],
        };

        return array_map(fn (array $tab) => ['label' => $tab[0], 'href' => $tab[1], 'active' => $tab[2]], $tabs);
    }

    private static function isDictionaryRequest(Request $request): bool
    {
        if ($request->query('tur') === Book::KIND_SOZLUK) {
            return true;
        }

        $book = $request->route('book');

        return $book instanceof Book && $book->isDictionary();
    }

    /** Onay sayfaları: dergi sayısı ve makale onayları Dergiler'e, kitap/sözlük onayları Kitaplar'a. */
    private static function approvalSection(Request $request): string
    {
        $route = $request->route();

        if ($route->parameter('magazineIssue') instanceof MagazineIssue || $route->parameter('article') instanceof Article) {
            return 'dergiler';
        }

        if ($route->parameter('book') instanceof Book) {
            return 'kitaplar';
        }

        return in_array($request->query('tur'), ['dergiler', 'makaleler'], true) ? 'dergiler' : 'kitaplar';
    }
}
