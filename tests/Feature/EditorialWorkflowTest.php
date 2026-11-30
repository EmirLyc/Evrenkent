<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\User;
use App\Notifications\EditorialStepNotification;
use App\Notifications\EditorialWorkAssigned;
use App\Support\ContentPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Yönetim revizesi (12.10.2026), Faz I2 — yeni yayın akışı (kitaplar): Yazar "Yayınevine Gönder" →
 * Süper Admin yayın planı + Sorumlu Ata → sorumlunun İnceleme Kuyruğu → okuma modunda inceleme →
 * Nihai Onaya Gönder → Süper Admin yayın onayı (hemen / zamanlı) ya da geri gönder.
 */
class EditorialWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name = 'Test Kullanıcı'): User
    {
        return User::factory()->create(['name' => $name])->assignRole($role);
    }

    private function sorumlu(string $name = 'Test Sorumlu'): User
    {
        return $this->user(User::ROLE_EDITORIAL, $name);
    }

    private function submittedBook(?User $author = null, array $attributes = []): Book
    {
        $book = Book::factory()->for($author ?? $this->user('yazar', 'Test Yazar'), 'author')
            ->create(['title' => 'Deneme Kitabı', 'price' => 150, 'status' => ContentStatus::Gonderildi, ...$attributes]);
        Chapter::factory()->for($book)->create(['order' => 1, 'title' => 'İlk Bölüm', 'content' => '<p>Gizli taslak metni.</p>']);

        return $book;
    }

    private function assign(Book $book, User $assignee, User $admin)
    {
        return $this->actingAs($admin)->post(route('panel.adminpanel.kitaplar.sorumlu', $book), ['assignee_id' => $assignee->id]);
    }

    public function test_full_flow_from_submission_to_scheduled_publication(): void
    {
        Notification::fake();
        $author = $this->user('yazar', 'Test Yazar');
        $admin = $this->user('super_admin', 'Test Süper');
        $sorumlu = $this->sorumlu();
        $book = Book::factory()->for($author, 'author')->create(['title' => 'Akış Kitabı', 'status' => ContentStatus::Taslak]);
        Chapter::factory()->for($book)->create(['order' => 1]);

        // 1. Yazar "Yayınevine Gönder" → Hazırlık Aşamasındaki Kitaplar (İlk Değerlendirme Bekliyor).
        $this->actingAs($author)->post(route('panel.yayinlarim.kitap.gonder', $book))
            ->assertSessionHas('status', 'Kitap yayınevine gönderildi.');
        $book->refresh();
        $this->assertSame(ContentStatus::Gonderildi, $book->status);
        $this->assertSame(ReviewStage::IlkDegerlendirme, $book->review_stage);
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index'))
            ->assertOk()->assertSee('Akış Kitabı')->assertSee('İlk Değerlendirme Bekliyor');

        // 2. Süper Admin yayın planı (3 tarih) + sorumlu atar → İncelemede, sorumluya bildirim.
        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.yayin-plani', $book), [
            'editorial_review_due_at' => now()->addDays(10)->toDateString(),
            'ready_due_at' => now()->addDays(20)->toDateString(),
            'scheduled_publish_at' => now()->addDays(90)->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assign($book, $sorumlu, $admin)->assertRedirect()->assertSessionHasNoErrors();

        $book->refresh();
        $this->assertSame($sorumlu->id, $book->assignee_id);
        $this->assertSame(ContentStatus::Incelemede, $book->status);
        $this->assertSame(ReviewStage::EditoryalSurec, $book->review_stage);
        $this->assertSame(now()->addDays(90)->toDateString(), $book->scheduled_publish_at->toDateString());
        $this->assertNotNull($book->publication_planned_at);
        $this->assertSame(1, $book->editorialAssignments()->count());
        Notification::assertSentTo($sorumlu, EditorialWorkAssigned::class);

        // 3. Sorumlunun kuyruğunda; okuma modunda açar; Nihai Onaya Gönder.
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.inceleme-kuyrugu'))
            ->assertOk()->assertSee('Akış Kitabı')->assertSee('İnceleme bekliyor');
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.eser', $book))->assertOk()->assertSee('Nihai Onaya Gönder');
        $this->actingAs($sorumlu)->get(route('kitaplar.oku', $book))->assertOk()->assertSee('İnceleme Modu');
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.nihai-onay', $book), ['note' => 'Hazır.'])
            ->assertRedirect(route('panel.yayinisleri.eser', $book));
        $this->assertSame(ReviewStage::NihaiOnayda, $book->fresh()->review_stage);
        Notification::assertSentTo($admin, EditorialStepNotification::class);

        // 4. Süper Admin'in nihai onay listesinde; yayın onayı (plan tarihi önerilir) → zamanlı.
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['durum' => 'nihai_onayda']))
            ->assertOk()->assertSee('Akış Kitabı')->assertSee('Yayın Onayı Ver');
        $this->actingAs($admin)->get(route('panel.adminpanel.onaylar.kitap.onayla-form', $book))
            ->assertOk()->assertSee($book->scheduled_publish_at->format('Y-m-d\TH:i'), false);
        $this->actingAs($admin)->post(route('panel.adminpanel.onaylar.kitap.onayla', $book), [
            'price' => 199,
            'publish_mode' => 'ileri',
            'scheduled_publish_at' => now()->addDays(90)->format('Y-m-d\TH:i'),
        ])->assertRedirect();

        $book->refresh();
        $this->assertSame(ContentStatus::Onaylandi, $book->status);
        $this->assertSame(ReviewStage::YayinaHazir, $book->review_stage);
        $this->assertTrue($book->isPlanned());
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['sekme' => 'yayina-hazir']))
            ->assertOk()->assertSee('Akış Kitabı')->assertSee('Planlandı');

        // 5. Tarih gelince zamanlayıcı yayınlar; sorumlunun "Yayınlanmış Eserler"inde görünür.
        $this->travel(91)->days();
        ContentPublisher::publishDue();
        $book->refresh();
        $this->assertSame(ContentStatus::Yayinda, $book->status);
        $this->assertNull($book->review_stage);
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.eserlerim', ['sekme' => 'yayinlanmis']))
            ->assertOk()->assertSee('Akış Kitabı');

        // İşlem kaydı: atama, plan, nihai onaya gönderme, yazarın gönderimi.
        foreach (['yayinevine_gonderildi', 'yayin_plani', 'sorumlu_atandi', 'nihai_onaya_gonderildi'] as $event) {
            $this->assertTrue(Activity::where('log_name', 'yayin')->where('event', $event)->where('subject_id', $book->id)->exists(), $event);
        }
    }

    public function test_immediate_publication_after_final_approval(): void
    {
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu();
        $book = $this->submittedBook();
        $this->assign($book, $sorumlu, $admin);
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.nihai-onay', $book));

        $this->actingAs($admin)->post(route('panel.adminpanel.onaylar.kitap.onayla', $book), ['price' => 120, 'publish_mode' => 'simdi'])
            ->assertRedirect();

        $this->assertSame(ContentStatus::Yayinda, $book->fresh()->status);
    }

    public function test_super_admin_can_return_a_book_from_final_approval_with_a_note(): void
    {
        Notification::fake();
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu();
        $book = $this->submittedBook();
        $this->assign($book, $sorumlu, $admin);
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.nihai-onay', $book));

        $this->actingAs($admin)->post(route('panel.adminpanel.kitaplar.geri-gonder', $book), [])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(route('panel.adminpanel.kitaplar.geri-gonder', $book), ['note' => 'Kapak metnini kontrol edin.'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $book->refresh();
        $this->assertSame(ContentStatus::Incelemede, $book->status);
        $this->assertSame(ReviewStage::EditoryalSurec, $book->review_stage);
        $this->assertSame('Kapak metnini kontrol edin.', $book->reviews()->where('action', 'geri_gonderildi')->value('note'));
        Notification::assertSentTo($sorumlu, EditorialStepNotification::class);

        // Geri gönderme yalnız nihai onaydaki kitapta.
        $this->actingAs($admin)->post(route('panel.adminpanel.kitaplar.geri-gonder', $book), ['note' => 'x'])->assertForbidden();
    }

    public function test_reviewer_revision_goes_to_the_author_and_comes_back_to_the_same_reviewer(): void
    {
        Notification::fake();
        $author = $this->user('yazar', 'Test Yazar');
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu();
        $book = $this->submittedBook($author);
        $this->assign($book, $sorumlu, $admin);

        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.revizyon', $book), [])->assertSessionHasErrors('note');
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.revizyon', $book), ['note' => 'Kaynakçayı tamamlayın.'])
            ->assertRedirect(route('panel.yayinisleri.eser', $book));

        $book->refresh();
        $this->assertSame(ContentStatus::RevizyonIstendi, $book->status);
        $this->assertSame(ReviewStage::Revizyonda, $book->review_stage);
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.inceleme-kuyrugu'))->assertSee('Yazardan bekleniyor');
        // Sorumlu bu aşamada nihai onaya gönderemez.
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.nihai-onay', $book))->assertForbidden();

        // Yazar düzeltip gönderir → Süper Admin'e değil, aynı sorumluya "Yeniden inceleme".
        $this->actingAs($author)->post(route('panel.yayinlarim.kitap.gonder', $book))->assertRedirect();
        $book->refresh();
        $this->assertSame(ContentStatus::Incelemede, $book->status);
        $this->assertSame(ReviewStage::YenidenInceleme, $book->review_stage);
        $this->assertSame($sorumlu->id, $book->assignee_id);
        Notification::assertSentTo($sorumlu, EditorialStepNotification::class);
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.inceleme-kuyrugu', ['sekme' => 'revize']))
            ->assertOk()->assertSee('Deneme Kitabı')->assertSee('Yeniden inceleme');
    }

    public function test_reassigning_closes_the_previous_assignment_and_keeps_history(): void
    {
        $admin = $this->user('super_admin');
        $first = $this->sorumlu('Birinci Sorumlu');
        $second = $this->sorumlu('İkinci Sorumlu');
        $book = $this->submittedBook();

        $this->assign($book, $first, $admin);
        $this->assign($book, $second, $admin)->assertSessionHas('status');

        $book->refresh();
        $this->assertSame($second->id, $book->assignee_id);
        $this->assertSame(2, $book->editorialAssignments()->count());
        $this->assertSame(1, $book->editorialAssignments()->whereNull('ended_at')->count());
        $this->assertSame($second->id, $book->editorialAssignments()->whereNull('ended_at')->value('user_id'));

        // Eski sorumlu artık göremez, yeni sorumlu görür.
        $this->actingAs($first)->get(route('panel.yayinisleri.eser', $book))->assertForbidden();
        $this->actingAs($first)->get(route('kitaplar.oku', $book))->assertNotFound();
        $this->actingAs($second)->get(route('panel.yayinisleri.eser', $book))->assertOk();
    }

    public function test_only_editorial_managers_and_super_admins_can_be_assigned_and_never_the_author(): void
    {
        $author = $this->user('yazar');
        $admin = $this->user('super_admin');
        $book = $this->submittedBook($author);

        $this->assign($book, $this->user('okur'), $admin)->assertSessionHasErrors('assignee_id');
        $this->assign($book, $author, $admin)->assertSessionHasErrors('assignee_id');
        $this->assertNull($book->fresh()->assignee_id);

        // Süper Admin kendini atayabilir; atanmış Süper Admin nihai onaya göndermeden karar verir.
        $this->assign($book, $admin, $admin)->assertSessionHasNoErrors();
        $this->assertTrue($admin->can('approve', $book->fresh()));
    }

    public function test_reviewer_sees_only_works_assigned_to_them(): void
    {
        $admin = $this->user('super_admin');
        $mine = $this->sorumlu('Benim');
        $other = $this->sorumlu('Diğer');
        $myBook = $this->submittedBook(attributes: ['title' => 'Bana Atanan Kitap']);
        $otherBook = $this->submittedBook(attributes: ['title' => 'Başkasına Atanan Kitap']);
        $unassigned = $this->submittedBook(attributes: ['title' => 'Atanmamış Kitap']);
        $this->assign($myBook, $mine, $admin);
        $this->assign($otherBook, $other, $admin);
        $this->actingAs($mine)->get(route('panel.yayinisleri.ayarlar')); // atama sonrası flash mesajı tüketilsin

        foreach (['panel.yayinisleri.inceleme-kuyrugu', 'panel.yayinisleri.eserlerim', 'panel.yayinisleri.index'] as $route) {
            $response = $this->actingAs($mine)->get(route($route))->assertOk();
            $route === 'panel.yayinisleri.index'
                ? $response->assertSee('1 eser incelemenizi bekliyor')
                : $response->assertSee('Bana Atanan Kitap')->assertDontSee('Başkasına Atanan Kitap')->assertDontSee('Atanmamış Kitap');
        }

        // Başkasına atanmış / atanmamış kitap: inceleme sayfası 403, işlemler 403, okuma 404.
        foreach ([$otherBook, $unassigned] as $book) {
            $this->actingAs($mine)->get(route('panel.yayinisleri.eser', $book))->assertForbidden();
            $this->actingAs($mine)->post(route('panel.yayinisleri.eser.nihai-onay', $book))->assertForbidden();
            $this->actingAs($mine)->post(route('panel.yayinisleri.eser.revizyon', $book), ['note' => 'x'])->assertForbidden();
            $this->actingAs($mine)->get(route('kitaplar.oku', $book))->assertNotFound();
            $this->actingAs($mine)->get(route('kitaplar.show', $book))->assertNotFound();
        }
        $this->assertSame(ReviewStage::EditoryalSurec, $otherBook->fresh()->review_stage);
    }

    public function test_reviewer_cannot_assign_plan_approve_or_publish(): void
    {
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu();
        $book = $this->submittedBook();
        $this->assign($book, $sorumlu, $admin);
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.nihai-onay', $book));

        $this->actingAs($sorumlu)->post(route('panel.adminpanel.kitaplar.sorumlu', $book), ['assignee_id' => $sorumlu->id])->assertForbidden();
        $this->actingAs($sorumlu)->put(route('panel.adminpanel.kitaplar.yayin-plani', $book), [])->assertForbidden();
        $this->actingAs($sorumlu)->post(route('panel.adminpanel.kitaplar.geri-gonder', $book), ['note' => 'x'])->assertForbidden();
        $this->actingAs($sorumlu)->post(route('panel.adminpanel.onaylar.kitap.onayla', $book), ['price' => 1, 'publish_mode' => 'simdi'])->assertForbidden();
        $this->actingAs($sorumlu)->get(route('panel.adminpanel.kitaplar.index'))->assertForbidden();
        $this->assertSame(ContentStatus::Incelemede, $book->fresh()->status);
    }

    public function test_reviewer_reads_without_purchase_and_leaves_no_reader_records(): void
    {
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu();
        $book = $this->submittedBook();
        $this->assign($book, $sorumlu, $admin);

        $this->assertTrue($book->fresh()->isReadableBy($sorumlu));
        $this->assertFalse($book->fresh()->isReadableAsReader($sorumlu));
        $this->actingAs($sorumlu)->get(route('kitaplar.oku', $book))
            ->assertOk()->assertSee('Gizli taslak metni.', false)->assertSee('İnceleme Modu')
            ->assertSee(route('panel.yayinisleri.eser', $book), false)
            ->assertDontSee('Fosforla');
        $this->actingAs($sorumlu)->post(route('kitaplar.konum', $book), ['bolum' => 1, 'sayfa' => 3, 'toplam' => 10])->assertNoContent();

        // Yayımlandıktan sonra da (satın almadan) okur; yine okuma listesi / satın alma kaydı yok.
        ContentPublisher::publishBook($book->fresh());
        $this->actingAs($sorumlu)->get(route('kitaplar.oku', $book))->assertOk();
        $this->actingAs($sorumlu)->post(route('kitaplar.konum', $book), ['bolum' => 1, 'sayfa' => 3, 'toplam' => 10])->assertNoContent();

        $this->assertSame(0, $sorumlu->readingListItems()->count());
        $this->assertSame(0, $sorumlu->purchases()->count());
        $this->assertSame(0, $sorumlu->notes()->count());

        // Okur işareti de inceleme okumasında kapalı.
        $this->actingAs($sorumlu)->postJson(route('panel.isaretler.ekle'), [
            'type' => 'fosfor', 'noteable_type' => Book::class, 'noteable_id' => $book->id, 'quote' => 'Gizli',
            'anchor' => ['chapter' => 1, 'start' => 0, 'end' => 5],
        ])->assertForbidden();
    }

    public function test_super_admin_reads_unpublished_books_in_review_mode(): void
    {
        $admin = $this->user('super_admin');
        $book = $this->submittedBook();

        $this->actingAs($admin)->get(route('kitaplar.oku', $book))->assertOk()
            ->assertSee('Gizli taslak metni.', false)->assertSee('İnceleme Modu');
        $this->assertSame(0, $admin->readingListItems()->count());

        // Okur ve misafir hâlâ açamaz.
        $this->actingAs($this->user('okur'))->get(route('kitaplar.oku', $book))->assertNotFound();
    }

    public function test_books_page_has_three_headings_stage_cards_and_filters(): void
    {
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu('Filtre Sorumlu');
        $assigned = $this->submittedBook(attributes: ['title' => 'Atanmış Hazırlık']);
        $this->assign($assigned, $sorumlu, $admin);
        $this->submittedBook(attributes: ['title' => 'Bekleyen Hazırlık']);
        Book::factory()->create(['title' => 'Onaylı Plan', 'status' => ContentStatus::Onaylandi, 'scheduled_publish_at' => now()->addMonth()]);
        Book::factory()->create(['title' => 'Yayındaki Kitap', 'status' => ContentStatus::Yayinda]);
        Book::factory()->create(['title' => 'Yazarın Taslağı', 'status' => ContentStatus::Taslak]);

        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index'))->assertOk()
            ->assertSeeInOrder(['Hazırlık Aşamasındaki Kitaplar', 'Yayına Hazır Kitaplar', 'Yayınlanmış Kitaplar'])
            ->assertSee('Atanmış Hazırlık')->assertSee('Bekleyen Hazırlık')->assertSee('Filtre Sorumlu')
            ->assertDontSee('Onaylı Plan')->assertDontSee('Yayındaki Kitap')->assertDontSee('Yazarın Taslağı')
            ->assertSee('Sorumlu Ata / Değiştir')->assertSee('Kitap Bilgilerini Düzenle')->assertSee('Hatırlatma Tarihleri');

        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['sorumlu' => 'yok']))
            ->assertSee('Bekleyen Hazırlık')->assertDontSee('Atanmış Hazırlık');
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['durum' => 'incelemede']))
            ->assertSee('Atanmış Hazırlık')->assertDontSee('Bekleyen Hazırlık');
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['sekme' => 'yayinlanmis']))
            ->assertSee('Yayındaki Kitap')->assertDontSee('Atanmış Hazırlık');
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['sekme' => 'taslak']))
            ->assertSee('Yazarın Taslağı')->assertDontSee('Atanmış Hazırlık');
        // Sekmesiz arama bütün kitaplarda.
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.index', ['q' => 'Yayındaki']))
            ->assertSee('Yayındaki Kitap');
    }

    public function test_plan_dates_must_be_in_order_and_lock_the_authors_suggested_date(): void
    {
        $author = $this->user('yazar');
        $admin = $this->user('super_admin');
        $book = $this->submittedBook($author);

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.yayin-plani', $book), [
            'editorial_review_due_at' => now()->addDays(20)->toDateString(),
            'ready_due_at' => now()->addDays(10)->toDateString(),
        ])->assertSessionHasErrors('ready_due_at');

        $publish = now()->addDays(100);
        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.yayin-plani', $book), [
            'scheduled_publish_at' => $publish->toDateString(),
        ])->assertSessionHasNoErrors();

        // Revizyondaki yazar bilgileri kaydederken Süper Admin'in yayın tarihini ezemez.
        $book->update(['status' => ContentStatus::RevizyonIstendi]);
        $this->actingAs($author)->put(route('panel.yayinlarim.kitap.guncelle', $book), [
            'title' => $book->title, 'page_ratio' => array_key_first(\App\Http\Controllers\WorkController::RATIOS),
            'scheduled_publish_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ]);
        $this->assertSame($publish->toDateString(), $book->fresh()->scheduled_publish_at->toDateString());
        // Henüz onaylanmadığı için kamuya "Yakında" olarak görünmez.
        $this->app['auth']->forgetGuards();
        $this->get(route('kitaplar.show', $book))->assertNotFound();
    }

    public function test_internal_steps_are_hidden_from_the_author(): void
    {
        $author = $this->user('yazar');
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu('Gizli Sorumlu');
        $book = $this->submittedBook($author);
        $this->assign($book, $sorumlu, $admin);
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.nihai-onay', $book));
        $this->actingAs($admin)->post(route('panel.adminpanel.kitaplar.geri-gonder', $book), ['note' => 'İç not, yazar görmesin.']);

        $this->actingAs($author)->get(route('panel.yayinlarim.kitap.detay', $book))->assertOk()
            ->assertDontSee('İç not, yazar görmesin.')->assertDontSee('Sorumlu: Gizli Sorumlu');
        $this->actingAs($author)->get(route('panel.mesajlar.kitap', $book))->assertOk()
            ->assertDontSee('İç not, yazar görmesin.');
    }

    public function test_sidebar_badge_counts_actionable_queue_items(): void
    {
        $admin = $this->user('super_admin');
        $sorumlu = $this->sorumlu();
        $this->assign($this->submittedBook(), $sorumlu, $admin);
        $this->assign($this->submittedBook(), $sorumlu, $admin);

        $html = $this->actingAs($sorumlu)->get(route('panel.yayinisleri.index'))->getContent();
        $this->assertMatchesRegularExpression('/İnceleme Kuyruğu<\/span>\s*<span[^>]*title="İşlem bekleyen">2</s', $html);
    }
}
