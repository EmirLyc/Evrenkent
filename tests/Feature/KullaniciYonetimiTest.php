<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Book;
use App\Models\User;
use App\Support\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Yönetim revizesi (12.10.2026), Faz I6 — Kullanıcı Yönetimi: liste (sekmeler, KPI, filtreler,
 * önizleme), Kullanıcıyı Görüntüle, Rolü Düzenle (tek rol), Hesap Geçmişi, askıya alma.
 */
class KullaniciYonetimiTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['name' => 'Yönetici Kişi'])->assignRole('super_admin');
    }

    public function test_list_shows_role_tabs_with_counts_kpis_and_columns(): void
    {
        $admin = $this->admin();
        User::factory()->count(3)->create()->each->assignRole('okur');
        User::factory()->create(['name' => 'Yazar Kişi'])->assignRole('yazar');
        User::factory()->create()->assignRole(User::ROLE_EDITORIAL);

        $response = $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index'))->assertOk();

        foreach (['Okurlar', 'Yazarlar', 'Dergi Editörleri', 'Yayın İşleri Sorumluları', 'Süper Admin'] as $tab) {
            $response->assertSee($tab);
        }
        $response->assertSee('(3)', false) // Okurlar
            ->assertSee('Toplam Kullanıcı')->assertSee('Aktif Kullanıcı')->assertSee('Premium Abone')->assertSee('Bu Ay Yeni Kayıt')
            ->assertSee('Kayıt Tarihi')->assertSee('Son Giriş')->assertSee('Hesap Geçmişini Gör')->assertSee('Kullanıcıyı Görüntüle')
            ->assertSee('Rolü Düzenle')
            ->assertDontSee('kalıcı olarak silinecek');

        // Okurlar sekmesi yalnız okurları listeler; yazar rozetinin yanında kapsadığı "Okur" da görünür.
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['rol' => 'okur']))
            ->assertOk()->assertDontSee('Yazar Kişi');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['rol' => 'yazar']))
            ->assertSee('Yazar Kişi')->assertSee('Kapsanan yetki');
    }

    public function test_status_premium_and_registration_filters(): void
    {
        $admin = $this->admin();
        $suspended = User::factory()->create(['name' => 'Askıdaki Okur'])->assignRole('okur');
        $suspended->suspend($admin, 'Deneme');
        User::factory()->create(['name' => 'Premium Okur', 'is_premium' => true])->assignRole('okur');
        User::factory()->create(['name' => 'Eski Okur', 'created_at' => now()->subYears(2)])->assignRole('okur');

        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['durum' => 'askida']))
            ->assertSee('Askıdaki Okur')->assertDontSee('Premium Okur');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['durum' => 'aktif']))
            ->assertDontSee('Askıdaki Okur')->assertSee('Premium Okur');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['premium' => 'aktif']))
            ->assertSee('Premium Okur')->assertDontSee('Eski Okur');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['premium' => 'pasif']))
            ->assertDontSee('Premium Okur')->assertSee('Eski Okur');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['kayit' => '30']))
            ->assertSee('Premium Okur')->assertDontSee('Eski Okur');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.index', ['kayit' => '30', 'sirala' => '-ad', 'adet' => 50]))
            ->assertOk()->assertSee('Filtreleri Temizle');
    }

    public function test_preview_panel_and_profile_page_with_all_tabs(): void
    {
        $admin = $this->admin();
        $author = User::factory()->create(['name' => 'Elif Kaya', 'phone' => '+90 532 000 00 00', 'city' => 'İzmir'])->assignRole('yazar');
        Book::factory()->create(['author_id' => $author->id, 'title' => 'Teknoloji ve İnsan', 'status' => ContentStatus::Yayinda]);

        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.onizleme', $author))
            ->assertOk()->assertSee('turbo-frame id="kullanici-onizleme"', false)
            ->assertSee('+90 532 000 00 00')->assertSee('Teknoloji ve İnsan');

        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.goster', $author))
            ->assertOk()->assertSee('Elif Kaya')->assertSee('İzmir')->assertSee('Teknoloji ve İnsan')
            ->assertSee('Hesabı Askıya Al')->assertSee('Kullanıcı Bilgileri')->assertSee('Son Etkinlikler');

        foreach (['roller', 'yayinlar', 'satin-alimlar', 'etkinlik', 'guvenlik', 'notlar'] as $tab) {
            $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.goster', [$author, 'sekme' => $tab]))->assertOk();
        }
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.goster', [$author, 'sekme' => 'notlar']))
            ->assertSee('Yönetici notu yok');

        // Kendi profilinde ve Süper Admin'de askıya alma yok.
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.goster', $admin))
            ->assertOk()->assertSee('Kendi hesabınızı askıya alamazsınız.');
    }

    public function test_role_popup_assigns_a_single_role_and_reduces_legacy_multiple_roles(): void
    {
        $admin = $this->admin();
        $legacy = User::factory()->create()->assignRole(['yazar', 'okur', 'dergi_editoru']);

        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.rol', $legacy), ['role' => 'dergi_editoru'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $legacy->refresh();
        $this->assertSame(['dergi_editoru'], $legacy->getRoleNames()->all());
        // Madde 51: dergi editörü yazarlık yetkisini kapsar.
        $this->assertTrue($legacy->canAuthor());

        $log = Activity::inLog(AuditLog::LOG_ROLE)->latest('id')->first();
        $this->assertTrue($log->causer->is($admin));
        $this->assertSame(['dergi_editoru'], $log->properties['yeni']);
    }

    public function test_super_admin_role_is_locked_in_the_popup(): void
    {
        $admin = $this->admin();
        $otherAdmin = User::factory()->create()->assignRole('super_admin');
        $reader = User::factory()->create()->assignRole('okur');

        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.rol', $otherAdmin), ['role' => 'okur'])->assertForbidden();
        $this->assertTrue($otherAdmin->fresh()->hasRole('super_admin'));

        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.rol', $reader), ['role' => 'super_admin'])
            ->assertSessionHasErrors('role');
        $this->assertFalse($reader->fresh()->hasRole('super_admin'));

        // Düzenleme formu da tek rol kabul eder, Süper Admin atamaz.
        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $reader), [
            'name' => $reader->name, 'email' => $reader->email, 'roles' => ['yazar', 'okur'],
        ])->assertSessionHasErrors('roles');
        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $reader), [
            'name' => $reader->name, 'email' => $reader->email, 'roles' => ['super_admin'],
        ])->assertSessionHasErrors('roles.0');
        $this->assertSame(['okur'], $reader->fresh()->getRoleNames()->all());
    }

    public function test_editorial_manager_cannot_use_user_management_actions(): void
    {
        $manager = User::factory()->create()->assignRole(User::ROLE_EDITORIAL);
        $target = User::factory()->create()->assignRole('okur');

        $this->actingAs($manager)->get(route('panel.adminpanel.kullanicilar.goster', $target))->assertForbidden();
        $this->actingAs($manager)->get(route('panel.adminpanel.kullanicilar.gecmis', $target))->assertForbidden();
        $this->actingAs($manager)->put(route('panel.adminpanel.kullanicilar.rol', $target), ['role' => 'yazar'])->assertForbidden();
        $this->actingAs($manager)->post(route('panel.adminpanel.kullanicilar.askiya-al', $target), ['reason' => 'x'])->assertForbidden();
        $this->assertFalse($target->fresh()->isSuspended());
    }

    public function test_suspended_user_cannot_log_in_and_their_open_session_is_dropped(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create()->assignRole('okur');

        $this->actingAs($admin)->post(route('panel.adminpanel.kullanicilar.askiya-al', $user), [])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post(route('panel.adminpanel.kullanicilar.askiya-al', $user), [
            'reason' => 'Kural ihlali', 'until' => now()->addDays(10)->toDateString(),
        ])->assertRedirect(route('panel.adminpanel.kullanicilar.goster', $user));

        $user->refresh();
        $this->assertTrue($user->isSuspended());
        $this->assertSame('Kural ihlali', $user->suspension_reason);
        $this->assertTrue($user->suspendedBy->is($admin));

        // Açık oturum bir sonraki istekte düşer.
        $this->actingAs($user)->get(route('panel.index'))->assertRedirect(route('login'));
        $this->assertGuest();

        // Doğru şifreyle de giremez.
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $log = Activity::where('event', 'askiya_alindi')->sole();
        $this->assertTrue($log->subject->is($user));
        $this->assertSame('Kural ihlali', $log->properties['sebep']);

        // Askı kaldırılınca girebilir.
        $this->actingAs($admin)->delete(route('panel.adminpanel.kullanicilar.askiyi-kaldir', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->isSuspended());
        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame(1, Activity::where('event', 'askidan_cikarildi')->count());
    }

    public function test_timed_suspension_expires_by_itself(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create()->assignRole('okur');
        $user->suspend($admin, 'Süreli', now()->addDay());

        $this->assertTrue($user->fresh()->isSuspended());
        $this->travel(2)->days();
        $this->assertFalse($user->fresh()->isSuspended());
        $this->assertSame(0, User::suspended()->count());
    }

    public function test_cannot_suspend_self_or_another_super_admin(): void
    {
        $admin = $this->admin();
        $otherAdmin = User::factory()->create()->assignRole('super_admin');

        $this->actingAs($admin)->post(route('panel.adminpanel.kullanicilar.askiya-al', $admin), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->post(route('panel.adminpanel.kullanicilar.askiya-al', $otherAdmin), ['reason' => 'x'])->assertForbidden();
        $this->assertFalse($admin->fresh()->isSuspended());
        $this->assertFalse($otherAdmin->fresh()->isSuspended());
    }

    public function test_login_records_last_login_time_and_ip(): void
    {
        $user = User::factory()->create()->assignRole('okur');

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $user->refresh();
        $this->assertNotNull($user->last_login_at);
        $this->assertSame('127.0.0.1', $user->last_login_ip);
    }

    public function test_profile_fields_are_saved_and_changes_are_logged(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create()->assignRole('okur');

        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $user), [
            'name' => $user->name, 'email' => $user->email, 'roles' => ['okur'],
            'phone' => '+90 532 000 00 00', 'birth_date' => '1994-03-14', 'country' => 'Türkiye', 'city' => 'İzmir',
            'locale' => 'tr', 'newsletter_opt_in' => '1', 'marketing_opt_in' => '0',
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('+90 532 000 00 00', $user->phone);
        $this->assertSame('1994-03-14', $user->birth_date->toDateString());
        $this->assertSame('İzmir', $user->city);
        $this->assertTrue($user->newsletter_opt_in);
        $this->assertFalse($user->marketing_opt_in);

        $log = Activity::where('event', 'profil_guncellendi')->sole();
        $this->assertTrue($log->causer->is($admin));
        $this->assertContains('phone', $log->properties['alanlar']);

        // Aynı bilgiler tekrar kaydedilince yeni kayıt düşmez.
        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $user), [
            'name' => $user->name, 'email' => $user->email, 'roles' => ['okur'], 'phone' => '+90 532 000 00 00',
        ]);
        $this->assertSame(1, Activity::where('event', 'profil_guncellendi')->count());
    }

    public function test_account_history_lists_and_filters_the_users_records(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['name' => 'Elif Kaya'])->assignRole('okur');

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/logout');
        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.rol', $user), ['role' => 'yazar']);
        $this->actingAs($user)->put(route('password.update'), [
            'current_password' => 'password', 'password' => 'yeni-sifre-123', 'password_confirmation' => 'yeni-sifre-123',
        ])->assertSessionHasNoErrors();

        $response = $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.gecmis', $user))->assertOk();
        $response->assertSee('Başarılı giriş')->assertSee('Oturum kapatıldı')->assertSee('Yazar rolü atandı')
            ->assertSee('Şifre değiştirildi')->assertSee('Kullanıcı (kendi)')->assertSee('Yönetici Kişi (Süper Admin)');

        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.gecmis', [$user, 'islem' => 'rol']))
            ->assertSee('Yazar rolü atandı')->assertDontSee('Başarılı giriş');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.gecmis', [$user, 'islem' => 'guvenlik']))
            ->assertSee('Başarılı giriş')->assertDontSee('Yazar rolü atandı');
        $this->actingAs($admin)->get(route('panel.adminpanel.kullanicilar.gecmis', [$user, 'baslangic' => now()->addDay()->toDateString()]))
            ->assertSee('Bu filtrelere uyan kayıt yok.');
    }

    public function test_permanent_deletion_is_gone(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->delete('/panel/admin-panel/kullanicilar/'.$user->id)->assertStatus(405);
        $this->assertModelExists($user);
        $this->assertFalse($admin->can('delete', $user));
    }
}
