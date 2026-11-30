<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Book;
use App\Models\MagazineIssue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Yönetim revizesi (12.10.2026), Faz I1: Süper Admin'in yeni sidebar'ı ("Süper Admin'e Dair" menüsü)
 * ve eski sayfaların yeni menüdeki yerleri.
 */
class SuperAdminShellTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create(['name' => 'Test Yönetici'])->assignRole('super_admin');
    }

    public function test_sidebar_has_the_new_groups_and_items(): void
    {
        $response = $this->actingAs($this->superAdmin())->get(route('panel.adminpanel.index'))->assertOk();

        foreach ([
            'Genel Bakış',
            'Yayın İşleri Yönetimi', 'Kitaplar', 'Dergiler', 'Sözlükler', 'Yayın Takvimi', 'Yazışmalar',
            'Finans Yönetimi', 'Gelir Analizi', 'Hak Edişler ve Ödemeler', 'Finansal Mutabakat',
            'Kullanıcı Yönetimi', 'Kullanıcılar',
            'Platform Yönetimi', 'Kategoriler', 'Platform Ayarları', 'Sistem Durumu', 'Güvenlik ve İşlem Kayıtları',
            'Hesap ve Destek', 'Hesabım', 'Yardım Merkezi', 'İletişim', 'Çıkış Yap',
        ] as $label) {
            $response->assertSee($label);
        }

        // Üst bar: ad + rol adı.
        $response->assertSee('Test Yönetici')->assertSee('Süper Admin');
        // Eski menü grupları kalktı.
        $response->assertDontSee('Gelir Merkezi')->assertDontSee('Denetim Merkezi');
    }

    public function test_every_sidebar_link_returns_200(): void
    {
        $admin = $this->superAdmin();
        $html = $this->actingAs($admin)->get(route('panel.adminpanel.index'))->assertOk()->getContent();

        preg_match('/<nav aria-label="Süper Admin menüsü".*?<\/nav>/s', $html, $nav);
        $this->assertNotEmpty($nav);
        preg_match_all('/<a href="([^"]+)" data-nav-key="([^"]+)"/', $nav[0], $links, PREG_SET_ORDER);

        $this->assertCount(17, $links);

        foreach ($links as [, $href, $key]) {
            $this->actingAs($admin)->get(html_entity_decode($href))->assertOk();
        }
    }

    public function test_each_page_marks_its_own_sidebar_item_active(): void
    {
        $admin = $this->superAdmin();
        $book = Book::factory()->create();
        $dictionary = Book::factory()->create(['kind' => Book::KIND_SOZLUK]);

        foreach ([
            [route('panel.adminpanel.index'), 'genel-bakis'],
            [route('panel.adminpanel.kitaplar.index'), 'kitaplar'],
            [route('panel.adminpanel.kitaplar.duzenle', $book), 'kitaplar'],
            [route('panel.adminpanel.onaylar.index'), 'kitaplar'],
            [route('panel.adminpanel.reddedilenler.index'), 'kitaplar'],
            [route('panel.adminpanel.kitaplar.index', ['tur' => 'sozluk']), 'sozlukler'],
            [route('panel.adminpanel.kitaplar.duzenle', $dictionary), 'sozlukler'],
            [route('panel.adminpanel.dergiler.index'), 'dergiler'],
            [route('panel.adminpanel.sayilar.index'), 'dergiler'],
            [route('panel.adminpanel.makaleler.index'), 'dergiler'],
            [route('panel.adminpanel.onaylar.index', ['tur' => 'dergiler']), 'dergiler'],
            [route('panel.adminpanel.onaylar.index', ['tur' => 'makaleler']), 'dergiler'],
            [route('panel.adminpanel.reddedilenler.index', ['tur' => 'dergiler']), 'dergiler'],
            [route('panel.adminpanel.kullanicilar.roller'), 'kullanicilar'],
            [route('panel.adminpanel.premium.edit'), 'platform-ayarlari'],
            [route('panel.adminpanel.indirimler.index'), 'platform-ayarlari'],
            [route('panel.adminpanel.placeholder', 'gelir-analizi'), 'gelir-analizi'],
        ] as [$url, $key]) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            preg_match_all('/data-nav-key="([^"]+)"\s+aria-current="page"/', $html, $active);
            $this->assertSame([$key], $active[1], "Etkin kalem: {$url}");
        }
    }

    public function test_pages_without_their_own_menu_item_stay_reachable_through_tabs(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index'))->assertOk()
            ->assertSee(route('panel.adminpanel.onaylar.index', ['tur' => 'kitaplar']), false)
            ->assertSee(route('panel.adminpanel.reddedilenler.index'), false);

        $this->actingAs($admin)->get(route('panel.adminpanel.dergiler.index'))->assertOk()
            ->assertSee(route('panel.adminpanel.sayilar.index'), false)
            ->assertSee(route('panel.adminpanel.makaleler.index'), false)
            ->assertSee(route('panel.adminpanel.onaylar.index', ['tur' => 'dergiler']), false);

        $this->actingAs($admin)->get(route('panel.adminpanel.platform-ayarlari'))->assertOk()
            ->assertSee(route('panel.adminpanel.premium.edit'), false)
            ->assertSee(route('panel.adminpanel.indirimler.index'), false);

        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index'))->assertOk()
            ->assertSee(route('panel.adminpanel.kullanicilar.roller'), false)
            ->assertSee('Yayın İşleri Sorumlusu');
    }

    public function test_pending_counts_appear_on_books_and_magazines(): void
    {
        Book::factory()->count(2)->create(['status' => 'gonderildi']);
        MagazineIssue::factory()->create(['status' => 'gonderildi']);
        Article::factory()->count(2)->create(['status' => 'incelemede']);

        $html = $this->actingAs($this->superAdmin())->get(route('panel.adminpanel.index'))->getContent();

        $this->assertMatchesRegularExpression('/data-nav-key="kitaplar".*?title="Onay bekleyen">2</s', $html);
        $this->assertMatchesRegularExpression('/data-nav-key="dergiler".*?title="Onay bekleyen">3</s', $html);
    }

    public function test_upcoming_sections_render_with_their_phase(): void
    {
        $this->actingAs($this->superAdmin())->get(route('panel.adminpanel.placeholder', 'finansal-mutabakat'))
            ->assertOk()->assertSee('Finansal Mutabakat')->assertSee('Faz I8');
    }

    public function test_super_admin_still_lands_on_the_home_page_after_login(): void
    {
        $admin = $this->superAdmin();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/panel/admin-panel');
    }
}
