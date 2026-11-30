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
 * Yönetim revizesi (12.10.2026), Faz I1: işlem kaydı altyapısı (spatie/laravel-activitylog).
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_logout_and_failed_login_are_recorded(): void
    {
        $user = User::factory()->create()->assignRole('okur');

        $this->post('/login', ['email' => $user->email, 'password' => 'yanlis-sifre']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/logout');

        $events = Activity::inLog(AuditLog::LOG_ACCOUNT)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['giris_basarisiz', 'giris', 'cikis'], $events);

        $failed = Activity::where('event', 'giris_basarisiz')->first();
        $this->assertNull($failed->causer_id);
        $this->assertTrue($failed->subject->is($user));
        $this->assertSame($user->email, $failed->properties['email']);
        $this->assertArrayHasKey('ip', $failed->properties->all());

        $login = Activity::where('event', 'giris')->first();
        $this->assertTrue($login->causer->is($user));
    }

    public function test_role_change_is_recorded_with_old_and_new_roles(): void
    {
        $admin = User::factory()->create()->assignRole('super_admin');
        $target = User::factory()->create()->assignRole('yazar');

        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $target), [
            'name' => $target->name, 'email' => $target->email, 'roles' => [User::ROLE_EDITORIAL],
        ])->assertRedirect();

        $log = Activity::inLog(AuditLog::LOG_ROLE)->sole();
        $this->assertSame('rol_degisti', $log->event);
        $this->assertTrue($log->subject->is($target));
        $this->assertTrue($log->causer->is($admin));
        $this->assertSame(['yazar'], $log->properties['eski']);
        $this->assertSame([User::ROLE_EDITORIAL], $log->properties['yeni']);

        // Rol aynı kalırsa yeni kayıt düşmez.
        $this->actingAs($admin)->put(route('panel.adminpanel.kullanicilar.guncelle', $target), [
            'name' => 'Yeni Ad', 'email' => $target->email, 'roles' => [User::ROLE_EDITORIAL],
        ]);
        $this->assertSame(1, Activity::inLog(AuditLog::LOG_ROLE)->count());
    }

    public function test_content_status_change_is_recorded_once_per_change(): void
    {
        $admin = User::factory()->create()->assignRole('super_admin');
        $book = Book::factory()->create(['status' => ContentStatus::Gonderildi]);

        $this->assertSame(0, Activity::inLog(AuditLog::LOG_PUBLICATION)->count(), 'Oluşturma kaydedilmez');

        $this->actingAs($admin);
        $book->update(['status' => ContentStatus::Onaylandi]);
        $book->update(['title' => 'Başka Başlık']);

        $log = Activity::inLog(AuditLog::LOG_PUBLICATION)->sole();
        $this->assertSame('durum_degisti', $log->event);
        $this->assertTrue($log->subject->is($book));
        $this->assertTrue($log->causer->is($admin));
        $this->assertSame('gonderildi', $log->properties['eski']);
        $this->assertSame('onaylandi', $log->properties['yeni']);
    }

    public function test_status_change_without_a_user_is_recorded_as_system(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Onaylandi]);

        $book->update(['status' => ContentStatus::Yayinda]);

        $log = Activity::inLog(AuditLog::LOG_PUBLICATION)->sole();
        $this->assertNull($log->causer_id);
    }
}
