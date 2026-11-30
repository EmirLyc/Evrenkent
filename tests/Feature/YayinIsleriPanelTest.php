<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Yönetim revizesi (12.10.2026), Faz I1: Yayın İşleri Sorumlusu ("Admin") rolü ve paneli.
 */
class YayinIsleriPanelTest extends TestCase
{
    use RefreshDatabase;

    private function sorumlu(): User
    {
        return User::factory()->create(['name' => 'Test Sorumlu'])->assignRole(User::ROLE_EDITORIAL);
    }

    public function test_role_exists_with_its_display_name(): void
    {
        $this->assertTrue(Role::where('name', 'yayin_sorumlusu')->exists());
        $this->assertSame('Yayın İşleri Sorumlusu', User::roleLabel(User::ROLE_EDITORIAL));
        $this->assertSame('Yayın İşleri Sorumlusu', $this->sorumlu()->primaryRoleLabel());
    }

    public function test_every_sidebar_link_of_the_panel_returns_200(): void
    {
        $user = $this->sorumlu();

        foreach ([
            'panel.yayinisleri.index',
            'panel.yayinisleri.inceleme-kuyrugu',
            'panel.yayinisleri.eserlerim',
            'panel.yayinisleri.yazismalar',
            'panel.yayinisleri.takvim',
            'panel.yayinisleri.ayarlar',
        ] as $name) {
            $this->actingAs($user)->get(route($name))->assertOk()
                ->assertSee('Yayın İşleri Paneli')
                ->assertSee('Test Sorumlu');
        }

        $this->actingAs($user)->get(route('panel.yayinisleri.eserlerim', ['sekme' => 'yayinlanmis']))->assertOk()
            ->assertSee('Sorumlu olduğunuz yayınlanmış eser yok');

        // Hesap ve Destek kalemleri panel dışındaki ortak sayfalar.
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->actingAs($user)->get(route('panel.yardim'))->assertOk();
    }

    public function test_sidebar_shows_the_five_sections_and_account_items(): void
    {
        $response = $this->actingAs($this->sorumlu())->get(route('panel.yayinisleri.index'))->assertOk();

        foreach (['Ana Sayfa', 'İnceleme Kuyruğu', 'Sorumlu Olduğum Eserler', 'Yazışmalar', 'Takvim', 'Hesabım', 'Ayarlar', 'Yardım Merkezi', 'Çıkış Yap'] as $label) {
            $response->assertSee($label);
        }

        // Süper Admin menüsü bu panelde yok.
        $response->assertDontSee('Finans Yönetimi')->assertDontSee(route('panel.adminpanel.index'), false);
    }

    public function test_empty_states_are_honest(): void
    {
        $this->actingAs($this->sorumlu())->get(route('panel.yayinisleri.inceleme-kuyrugu'))
            ->assertOk()->assertSee('Size atanmış eser yok');
    }

    public function test_panel_is_closed_to_other_roles(): void
    {
        foreach (['super_admin', 'dergi_editoru', 'yazar', 'okur'] as $role) {
            $user = User::factory()->create()->assignRole($role);
            $this->actingAs($user)->get(route('panel.yayinisleri.index'))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('panel.yayinisleri.index'))->assertRedirect(route('login'));
    }

    public function test_editorial_manager_cannot_reach_super_admin_finance_user_and_platform_pages(): void
    {
        $user = $this->sorumlu();
        $target = User::factory()->create();

        foreach ([
            route('panel.adminpanel.index'),
            route('panel.adminpanel.placeholder', 'gelir-analizi'),
            route('panel.adminpanel.placeholder', 'hak-edisler'),
            route('panel.adminpanel.placeholder', 'finansal-mutabakat'),
            route('panel.adminpanel.kullanicilar.index'),
            route('panel.adminpanel.kullanicilar.duzenle', $target),
            route('panel.adminpanel.kullanicilar.roller'),
            route('panel.adminpanel.kategoriler.index'),
            route('panel.adminpanel.platform-ayarlari'),
            route('panel.adminpanel.premium.edit'),
            route('panel.adminpanel.indirimler.index'),
            route('panel.adminpanel.placeholder', 'sistem-durumu'),
            route('panel.adminpanel.placeholder', 'guvenlik-kayitlari'),
            route('panel.adminpanel.kitaplar.index'),
            route('panel.adminpanel.onaylar.index'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }

        // Rol değiştiremez, fiyat/premium ayarı yazamaz.
        $this->actingAs($user)->put(route('panel.adminpanel.kullanicilar.guncelle', $target), [
            'name' => $target->name, 'email' => $target->email, 'roles' => ['super_admin'],
        ])->assertForbidden();
        $this->assertFalse($target->fresh()->hasRole('super_admin'));

        $this->actingAs($user)->put(route('panel.adminpanel.premium.guncelle'), [])->assertForbidden();
    }

    public function test_login_redirects_to_the_panel_and_panel_path_points_there(): void
    {
        $user = $this->sorumlu();

        $this->assertSame('/panel/yayin-isleri', $user->panelPath());
        $this->assertSame('/panel/yayin-isleri', $user->redirectPath());

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/panel/yayin-isleri');
    }

    public function test_site_menu_links_to_the_panel_only_for_the_role(): void
    {
        $this->actingAs($this->sorumlu())->get('/')->assertOk()
            ->assertSee(route('panel.yayinisleri.index'), false)
            ->assertSee('Yayın İşleri Paneli');

        $okur = User::factory()->create()->assignRole('okur');
        $this->actingAs($okur)->get('/')->assertOk()
            ->assertDontSee(route('panel.yayinisleri.index'), false);
    }

    public function test_old_admin_bookmarks_land_on_the_panel(): void
    {
        $this->actingAs($this->sorumlu())->get('/admin')->assertRedirect('/panel/yayin-isleri');
    }

    public function test_super_admin_can_assign_the_role_from_user_management(): void
    {
        $admin = User::factory()->create()->assignRole('super_admin');
        $target = User::factory()->create();

        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.duzenle', $target))
            ->assertOk()->assertSee('Yayın İşleri Sorumlusu');

        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $target), [
            'name' => $target->name, 'email' => $target->email, 'roles' => [User::ROLE_EDITORIAL],
        ])->assertRedirect();

        $this->assertTrue($target->fresh()->isEditorialManager());
    }
}
