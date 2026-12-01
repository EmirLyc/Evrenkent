<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Enums\ReviewStage;
use App\Models\Article;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\ContentMessage;
use App\Models\EditorialAlert;
use App\Models\MagazineIssue;
use App\Models\Meeting;
use App\Models\ReviewSuggestion;
use App\Models\User;
use App\Notifications\ContentMessageReceived;
use App\Notifications\EditorialStepNotification;
use App\Notifications\MeetingScheduled;
use App\Support\Conversations;
use App\Support\EditorialCalendar;
use App\Support\Revisions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Yönetim revizesi (12.10.2026), Faz I4 — inceleme ve iletişim: metne bağlı düzeltme önerileri,
 * sürüm karşılaştırma, Yazışmalar (izin matrisi, ek dosya, okundu), Görüşmeler, Takvim / Yayın
 * Takvimi (emniyet payı) ve "Riskli" bildirimi.
 */
class EditorialReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name = 'Test Kullanıcı'): User
    {
        return User::factory()->create(['name' => $name])->assignRole($role);
    }

    /** Sorumluya atanmış, editoryal süreçteki kitap (+ bir bölüm). */
    private function assignedBook(?User $author = null, ?User $assignee = null, array $attributes = []): Book
    {
        $assignee ??= $this->user(User::ROLE_EDITORIAL, 'Test Sorumlu');
        $book = Book::factory()->for($author ?? $this->user('yazar', 'Test Yazar'), 'author')->create([
            'title' => 'İnceleme Kitabı',
            'status' => ContentStatus::Incelemede,
            'review_stage' => ReviewStage::EditoryalSurec,
            'assignee_id' => $assignee->id,
            'assigned_at' => now(),
            ...$attributes,
        ]);
        Chapter::factory()->for($book)->create(['order' => 1, 'title' => 'İlk Bölüm', 'content' => '<p>Bu araştırmanın sonuçları örtüşmemektedirler.</p><p>İkinci paragraf.</p>']);

        return $book;
    }

    private function suggestionPayload(array $overrides = []): array
    {
        return [
            'kind' => 'duzeltme',
            'quote' => 'örtüşmemektedirler.',
            'suggested_text' => 'örtüşmemektedir.',
            'explanation' => 'Yüklemdeki çoğul eki gereksiz.',
            'anchor' => ['chapter' => 1, 'start' => 26, 'end' => 45, 'prefix' => 'sonuçları ', 'suffix' => "\nİkinci"],
            'page' => '1',
            'chapter_title' => 'İlk Bölüm',
            ...$overrides,
        ];
    }

    // --- Yazışma izin matrisi ---------------------------------------------------------------

    public function test_message_matrix_for_books(): void
    {
        Notification::fake();
        $author = $this->user('yazar', 'Test Yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL, 'Test Sorumlu');
        $admin = $this->user('super_admin', 'Test Süper');
        $book = $this->assignedBook($author, $sorumlu);
        $send = fn (User $user, string $body, string $kanal = 'yazar') => $this->actingAs($user)->post(route('panel.mesajlar.kitap.gonder', $book), ['body' => $body, 'kanal' => $kanal]);

        // Yazar ↔ sorumlu ✅
        $send($author, 'Merhaba sorumlu')->assertRedirect();
        $send($sorumlu, 'Merhaba yazar')->assertRedirect();
        Notification::assertSentTo($sorumlu, ContentMessageReceived::class);
        Notification::assertSentTo($author, ContentMessageReceived::class);

        // Süper Admin yazar kanalını salt-okur görür, yazamaz; yazar Süper Admin'e yazamaz.
        $this->actingAs($admin)->get(route('panel.adminpanel.yazismalar', ['yazisma' => Conversations::key($book, 'yazar')]))
            ->assertOk()->assertSee('Merhaba sorumlu')->assertSee('yalnız okuyabilirsiniz')->assertDontSee('data-composer', false);
        $send($admin, 'Süper Admin yazamaz')->assertForbidden();
        $send($author, 'Süper Admin’e yazıyorum', 'ic')->assertForbidden();

        // Okur, başka yazar, ilgisiz sorumlu, dergi editörü ❌ (görmek de yok).
        foreach ([$this->user('okur'), $this->user('yazar'), $this->user(User::ROLE_EDITORIAL), $this->user('dergi_editoru')] as $outsider) {
            $this->actingAs($outsider)->get(route('panel.mesajlar.kitap', $book))->assertForbidden();
            $send($outsider, 'izinsiz')->assertForbidden();
        }

        // İç kanal: sorumlu ↔ Süper Admin; yazar göremez.
        $send($sorumlu, 'Süper Admin’e iç not', 'ic')->assertRedirect();
        Notification::assertSentTo($admin, ContentMessageReceived::class);
        $send($admin, 'Sorumluya yanıt', 'ic')->assertRedirect();
        $this->actingAs($author)->get(route('panel.mesajlar.kitap', ['book' => $book, 'kanal' => 'ic']))->assertForbidden();
        $this->actingAs($author)->get(route('panel.mesajlar.kitap', $book))->assertOk()->assertDontSee('Süper Admin’e iç not');

        $this->assertSame(2, $book->messages()->where('channel', 'yazar')->count());
        $this->assertSame(2, $book->messages()->where('channel', 'ic')->count());
    }

    public function test_author_without_assignee_can_read_history_but_not_write(): void
    {
        $author = $this->user('yazar');
        $admin = $this->user('super_admin');
        $book = Book::factory()->for($author, 'author')->create(['status' => ContentStatus::Gonderildi]);
        // G1'den kalan eski Süper Admin mesajı kaybolmaz (yazar kanalında).
        $book->messages()->create(['user_id' => $admin->id, 'body' => 'Eski G1 mesajı']);

        $this->actingAs($author)->get(route('panel.mesajlar.kitap', $book))
            ->assertOk()->assertSee('Eski G1 mesajı')->assertSee('atandığında onunla buradan yazışabilirsiniz');
        $this->actingAs($author)->post(route('panel.mesajlar.kitap.gonder', $book), ['body' => 'x'])->assertForbidden();
    }

    public function test_message_matrix_for_articles(): void
    {
        Notification::fake();
        $author = $this->user('yazar');
        $editor = $this->user('dergi_editoru');
        $issue = MagazineIssue::factory()->for($editor, 'editor')->create();
        $article = Article::factory()->for($author, 'author')->for($issue, 'magazineIssue')->create(['status' => ContentStatus::Gonderildi]);

        $this->actingAs($author)->post(route('panel.mesajlar.makale.gonder', $article), ['body' => 'Editöre soru'])->assertRedirect();
        Notification::assertSentTo($editor, ContentMessageReceived::class);
        $this->actingAs($editor)->post(route('panel.mesajlar.makale.gonder', $article), ['body' => 'Yanıt'])->assertRedirect();

        $this->actingAs($this->user('dergi_editoru'))->post(route('panel.mesajlar.makale.gonder', $article), ['body' => 'x'])->assertForbidden();
        $this->actingAs($this->user('super_admin'))->post(route('panel.mesajlar.makale.gonder', $article), ['body' => 'x'])->assertForbidden();
        $this->actingAs($this->user('super_admin'))->get(route('panel.mesajlar.makale', $article))->assertOk()->assertSee('Editöre soru');

        // Yazarın ve editörün gelen kutusunda bu yazışma var.
        $this->actingAs($author)->get(route('panel.yazismalar'))->assertOk()->assertSee($article->title);
        $this->actingAs($editor)->get(route('panel.yazismalar'))->assertOk()->assertSee($article->title);
    }

    public function test_attachments_are_validated_and_only_participants_download(): void
    {
        Storage::fake(config('filesystems.documents_disk'));
        $author = $this->user('yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $book = $this->assignedBook($author, $sorumlu);

        $this->actingAs($author)->post(route('panel.mesajlar.kitap.gonder', $book), ['ek' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrors('ek');
        $this->actingAs($author)->post(route('panel.mesajlar.kitap.gonder', $book), ['ek' => UploadedFile::fake()->create('cok-buyuk.pdf', 11000, 'application/pdf')])
            ->assertSessionHasErrors('ek');

        $this->actingAs($author)->post(route('panel.mesajlar.kitap.gonder', $book), ['body' => 'Revize dosya ekte.', 'ek' => UploadedFile::fake()->create('rev2.pdf', 300, 'application/pdf')])
            ->assertRedirect()->assertSessionHasNoErrors();

        $message = $book->messages()->latest('id')->first();
        $this->assertSame('rev2.pdf', $message->attachment_name);
        Storage::disk(config('filesystems.documents_disk'))->assertExists($message->attachment_path);

        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar', ['yazisma' => Conversations::key($book, 'yazar')]))->assertOk()->assertSee('rev2.pdf');
        $this->actingAs($sorumlu)->get(route('panel.mesajlar.ek', $message))->assertOk();
        $this->actingAs($this->user('super_admin'))->get(route('panel.mesajlar.ek', $message))->assertOk();
        $this->actingAs($this->user('yazar'))->get(route('panel.mesajlar.ek', $message))->assertForbidden();
        $this->actingAs($this->user(User::ROLE_EDITORIAL))->get(route('panel.mesajlar.ek', $message))->assertForbidden();
    }

    public function test_unread_badge_and_read_receipts(): void
    {
        $author = $this->user('yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $book = $this->assignedBook($author, $sorumlu);

        $this->actingAs($author)->post(route('panel.mesajlar.kitap.gonder', $book), ['body' => 'Okundu mu?']);
        $this->assertSame(1, Conversations::totalUnread($sorumlu));

        // Liste açılınca (seçim yapılmadan) okunmuş sayılmaz; yazışma açılınca sayılır.
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar'))->assertOk()->assertSee('data-unread', false);
        $this->assertSame(1, Conversations::totalUnread($sorumlu));
        $this->actingAs($author)->get(route('panel.mesajlar.kitap', $book))->assertSee('data-read="0"', false);

        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar', ['yazisma' => Conversations::key($book, 'yazar')]))->assertOk();
        $this->assertSame(0, Conversations::totalUnread($sorumlu));
        $this->actingAs($author)->get(route('panel.mesajlar.kitap', $book))->assertSee('data-read="1"', false);
    }

    // --- Düzeltme önerileri -----------------------------------------------------------------

    public function test_suggestions_flow_from_draft_to_resolved(): void
    {
        Notification::fake();
        $author = $this->user('yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $book = $this->assignedBook($author, $sorumlu);

        // Okuma modunda inceleme çubuğu ve öneri ekleme.
        $this->actingAs($sorumlu)->get(route('kitaplar.oku', $book))->assertOk()
            ->assertSee('data-review-bar', false)->assertSee('Düzeltme Öner')->assertSee('Revizyon Talebini Gönder');

        $response = $this->actingAs($sorumlu)->postJson(route('panel.oneriler.store', $book), $this->suggestionPayload())->assertCreated();
        $this->assertSame('o'.ReviewSuggestion::first()->id, $response->json('id'));
        $this->actingAs($sorumlu)->postJson(route('panel.oneriler.store', $book), $this->suggestionPayload(['kind' => 'yorum', 'suggested_text' => null, 'explanation' => 'Kaynak eklenebilir mi?']))->assertCreated();
        $this->actingAs($sorumlu)->postJson(route('panel.oneriler.store', $book), $this->suggestionPayload(['suggested_text' => '']))->assertUnprocessable();

        $this->assertSame(2, $book->suggestions()->where('status', 'taslak')->count());

        // Taslaklar yazara görünmez (detay ve okuma).
        $this->actingAs($author)->get(route('panel.yayinlarim.kitap.detay', $book))->assertOk()->assertDontSee('Yüklemdeki çoğul eki gereksiz.');

        // Revizyon Talebi: not boş olsa da taslaklar varken gönderilir; taslaklar açık olur.
        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.revizyon', $book), ['note' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $book->refresh();
        $this->assertSame(ContentStatus::RevizyonIstendi, $book->status);
        $this->assertSame(2, $book->suggestions()->where('status', 'acik')->whereNotNull('sent_at')->count());

        // Yazar görür, çözüldü işaretler ve yanıt yazar.
        $this->actingAs($author)->get(route('panel.yayinlarim.kitap.detay', $book))->assertOk()
            ->assertSee('Düzeltme Önerileri')->assertSee('Yüklemdeki çoğul eki gereksiz.')->assertSee('örtüşmemektedir.');
        $this->actingAs($author)->get(route('kitaplar.oku', $book))->assertOk()->assertSee('Kaynak eklenebilir mi?');
        $suggestion = $book->suggestions()->where('kind', 'duzeltme')->first();
        $this->actingAs($author)->post(route('panel.oneriler.cozuldu', $suggestion))->assertRedirect();
        $this->actingAs($author)->post(route('panel.oneriler.yanit', $suggestion), ['author_reply' => 'Düzelttim.'])->assertRedirect();
        $suggestion->refresh();
        $this->assertSame('cozuldu', $suggestion->status);
        $this->assertSame('Düzelttim.', $suggestion->author_reply);

        // Başkası çözemez; iletilmiş öneri silinemez.
        $this->actingAs($this->user('yazar'))->post(route('panel.oneriler.cozuldu', $suggestion))->assertForbidden();
        $this->actingAs($sorumlu)->delete(route('panel.oneriler.destroy', $suggestion))->assertForbidden();

        // Sorumlu eser sayfasında durumları ve yanıtı görür.
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.eser', $book))->assertOk()
            ->assertSee('Düzeltme Önerileri ve Notlar')->assertSee('Çözüldü')->assertSee('Düzelttim.');
    }

    public function test_revision_request_needs_a_note_without_drafts_and_suggest_is_limited(): void
    {
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $book = $this->assignedBook(null, $sorumlu);

        $this->actingAs($sorumlu)->post(route('panel.yayinisleri.eser.revizyon', $book), ['note' => ''])->assertSessionHasErrors('note');

        // Başka sorumlu, atanmamış Süper Admin, yazar öneri ekleyemez.
        foreach ([$this->user(User::ROLE_EDITORIAL), $this->user('super_admin'), $book->author] as $user) {
            $this->actingAs($user)->postJson(route('panel.oneriler.store', $book), $this->suggestionPayload())->assertForbidden();
        }

        // Nihai onaydaki kitapta sorumlu da ekleyemez; taslağını silebilir ama nihai onayda değil.
        $draft = $book->suggestions()->create(['user_id' => $sorumlu->id, 'kind' => 'yorum', 'status' => 'taslak', 'quote' => 'x', 'explanation' => 'y']);
        $this->actingAs($sorumlu)->deleteJson(route('panel.oneriler.destroy', $draft))->assertOk();
        $book->update(['review_stage' => ReviewStage::NihaiOnayda]);
        $this->actingAs($sorumlu)->postJson(route('panel.oneriler.store', $book), $this->suggestionPayload())->assertForbidden();
    }

    // --- Sürümler ---------------------------------------------------------------------------

    public function test_each_submission_creates_a_revision_and_diff_is_shown(): void
    {
        $author = $this->user('yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $book = $this->assignedBook($author, $sorumlu, ['status' => ContentStatus::RevizyonIstendi, 'review_stage' => ReviewStage::Revizyonda]);
        Revisions::snapshot($book, $author);

        $book->chapters()->first()->update(['content' => '<p>Bu araştırmanın sonuçları örtüşmemektedir.</p><p>İkinci paragraf.</p><p>Yeni eklenen paragraf.</p>']);
        $this->actingAs($author)->post(route('panel.yayinlarim.kitap.gonder', $book))->assertRedirect();

        $this->assertSame(2, $book->revisions()->count());
        $this->assertSame(ReviewStage::YenidenInceleme, $book->fresh()->review_stage);

        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.eser', $book))->assertOk()->assertSee('Önceki sürümle karşılaştır');
        $this->actingAs($sorumlu)->get(route('panel.surumler.kitap', $book))->assertOk()
            ->assertSee('Yeni eklenen paragraf.')->assertSee('örtüşmemektedirler.')->assertSee('data-line="add"', false)->assertSee('data-line="del"', false)
            ->assertSee('+2 satır')->assertSee('−1 satır');
        $this->actingAs($this->user('super_admin'))->get(route('panel.surumler.kitap', $book))->assertOk();
        $this->actingAs($this->user(User::ROLE_EDITORIAL))->get(route('panel.surumler.kitap', $book))->assertForbidden();
        $this->actingAs($author)->get(route('panel.surumler.kitap', $book))->assertForbidden();

        // Aynı içerikle yeniden gönderim yeni sürüm açmaz.
        Revisions::snapshot($book->fresh(), $author);
        $this->assertSame(2, $book->revisions()->count());
    }

    // --- Görüşmeler -------------------------------------------------------------------------

    public function test_assignee_schedules_a_meeting_and_takes_notes(): void
    {
        Notification::fake();
        $author = $this->user('yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $admin = $this->user('super_admin');
        $book = $this->assignedBook($author, $sorumlu);
        $payload = [
            'title' => 'Editoryal görüşme',
            'date' => now()->addDays(2)->toDateString(),
            'time' => '14:30',
            'duration_minutes' => 45,
            'join_url' => 'https://zoom.us/j/111222333',
            'agenda' => 'İkinci bölüm',
            'participants' => [$author->id],
        ];

        $this->actingAs($this->user(User::ROLE_EDITORIAL))->post(route('panel.gorusmeler.store', $book), $payload)->assertForbidden();
        $this->actingAs($author)->post(route('panel.gorusmeler.store', $book), $payload)->assertForbidden();
        $this->actingAs($sorumlu)->post(route('panel.gorusmeler.store', $book), [...$payload, 'participants' => [$this->user('yazar')->id]])->assertSessionHasErrors('participants.0');
        $this->actingAs($sorumlu)->post(route('panel.gorusmeler.store', $book), [...$payload, 'join_url' => 'zoom'])->assertSessionHasErrors('join_url');

        $this->actingAs($sorumlu)->post(route('panel.gorusmeler.store', $book), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $meeting = Meeting::first();
        $this->assertSame(45, $meeting->duration_minutes);
        Notification::assertSentTo($author, MeetingScheduled::class);
        Notification::assertNotSentTo($admin, MeetingScheduled::class);

        // Not + durum; not yazara görünmez, görüşme görünür.
        $this->actingAs($sorumlu)->put(route('panel.gorusmeler.update', $meeting), ['notes' => 'Gizli görüşme notu', 'status' => 'yapildi'])->assertRedirect();
        $this->assertSame('yapildi', $meeting->fresh()->status);
        $this->actingAs($author)->get(route('panel.yayinlarim.kitap.detay', $book))->assertOk()
            ->assertSee('Editoryal görüşme')->assertSee('İkinci bölüm')->assertDontSee('Gizli görüşme notu');
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.eser', $book))->assertOk()->assertSee('Gizli görüşme notu');
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar', ['yazisma' => Conversations::key($book, 'yazar')]))->assertOk()->assertSee('Görüşme: Editoryal görüşme');
    }

    // --- Takvim -----------------------------------------------------------------------------

    public function test_safety_buffer_thresholds(): void
    {
        $plan = fn (int $ready, int $publish, array $extra = []) => EditorialCalendar::row(Book::factory()->make([
            'status' => ContentStatus::Incelemede,
            'review_stage' => ReviewStage::EditoryalSurec,
            'editorial_review_due_at' => now()->addDays(5),
            'ready_due_at' => now()->addDays($ready),
            'scheduled_publish_at' => now()->addDays($publish),
            ...$extra,
        ]));

        $this->assertSame('saglikli', $plan(10, 71)['health']);
        $this->assertSame(61, $plan(10, 71)['buffer']);
        $this->assertSame('dikkat', $plan(10, 70)['health']);
        $this->assertSame('dikkat', $plan(10, 25)['health']);
        $this->assertSame('riskli', $plan(10, 24)['health']);
        // Kaçan hedef: emniyet payı iyi olsa da Riskli.
        $overdue = $plan(10, 90, ['editorial_review_due_at' => now()->subDays(3)]);
        $this->assertSame('riskli', $overdue['health']);
        $this->assertSame(3, $overdue['delay']);
        // İnceleme tamamlandıysa (yazardan bekleniyor) geçen tarih risk değil.
        $this->assertSame('saglikli', $plan(10, 90, ['editorial_review_due_at' => now()->subDays(3), 'status' => ContentStatus::RevizyonIstendi, 'review_stage' => ReviewStage::Revizyonda])['health']);
        $this->assertSame('plansiz', EditorialCalendar::row(Book::factory()->make(['status' => ContentStatus::Gonderildi]))['health']);
    }

    public function test_admin_calendar_shows_only_own_works_and_super_admin_sees_all(): void
    {
        $sorumlu = $this->user(User::ROLE_EDITORIAL, 'Birinci Sorumlu');
        $other = $this->user(User::ROLE_EDITORIAL, 'İkinci Sorumlu');
        $admin = $this->user('super_admin');
        $dates = ['editorial_review_due_at' => now()->addDays(5), 'ready_due_at' => now()->addDays(15), 'scheduled_publish_at' => now()->addDays(20)];
        $mine = $this->assignedBook(null, $sorumlu, ['title' => 'Benim Eserim', ...$dates]);
        $this->assignedBook(null, $other, ['title' => 'Başkasının Eseri', ...$dates]);

        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.takvim'))->assertOk()
            ->assertSee('Benim Eserim')->assertDontSee('Başkasının Eseri')->assertSee('data-gantt', false)->assertSee('data-calendar-list', false);
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.takvim', ['eser' => $mine->id, 'gorunum' => 'liste']))->assertOk()
            ->assertSee('data-detail-panel="'.$mine->id.'"', false)->assertSee('Emniyet Payı')->assertSee('Riskli');
        $this->actingAs($sorumlu)->get(route('panel.adminpanel.yayin-takvimi'))->assertForbidden();

        $this->actingAs($admin)->get(route('panel.adminpanel.yayin-takvimi'))->assertOk()
            ->assertSee('Benim Eserim')->assertSee('Başkasının Eseri')->assertSee('Tüm Sorumlular');
        $this->actingAs($admin)->get(route('panel.adminpanel.yayin-takvimi', ['sorumlu' => $other->id]))->assertOk()
            ->assertSee('Başkasının Eseri')->assertDontSee('Benim Eserim');
        $this->actingAs($admin)->get(route('panel.adminpanel.yayin-takvimi', ['durum' => 'riskli']))->assertOk()->assertSee('Benim Eserim');
    }

    public function test_missed_deadline_notifies_super_admin_once(): void
    {
        Notification::fake();
        $admin = $this->user('super_admin');
        $book = $this->assignedBook(null, null, ['editorial_review_due_at' => now()->subDays(2), 'ready_due_at' => now()->addDays(20), 'scheduled_publish_at' => now()->addDays(90)]);

        $this->artisan('editorial:check-deadlines')->assertSuccessful();
        $this->artisan('editorial:check-deadlines')->assertSuccessful();

        Notification::assertSentToTimes($admin, EditorialStepNotification::class, 1);
        $this->assertSame(1, EditorialAlert::count());

        // Tarih değişirse yeni tarih kaçtığında yeniden bildirilir.
        $book->update(['editorial_review_due_at' => now()->subDay()]);
        $this->artisan('editorial:check-deadlines')->assertSuccessful();
        Notification::assertSentToTimes($admin, EditorialStepNotification::class, 2);
    }

    public function test_inbox_pages_and_new_conversation_options(): void
    {
        $author = $this->user('yazar', 'Test Yazar');
        $sorumlu = $this->user(User::ROLE_EDITORIAL);
        $admin = $this->user('super_admin');
        $book = $this->assignedBook($author, $sorumlu, ['title' => 'Gelen Kutusu Kitabı']);

        // Henüz mesaj yok: liste boş, eser "Yeni Yazışma"da; seçilince yazışma + Görüşme Planla.
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar'))->assertOk()
            ->assertSee('Gelen Kutusu Kitabı')->assertSee('Yeni Yazışma')->assertDontSee('data-thread-view', false);
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar', ['yazisma' => Conversations::key($book, 'yazar')]))->assertOk()
            ->assertSee('data-composer', false)->assertSee('Görüşme Planla');
        // Süper Admin: henüz mesaj yok ama "Yeni Yazışma"da sorumlusu olan kitabın iç kanalı var.
        $this->actingAs($admin)->get(route('panel.adminpanel.yazismalar'))->assertOk()->assertSee('Yeni Yazışma')
            ->assertSee('yazisma='.Conversations::key($book, 'ic'), false);
        $this->actingAs($admin)->get(route('panel.adminpanel.yazismalar', ['yazisma' => Conversations::key($book, 'ic')]))->assertOk()->assertSee('data-composer', false);
        $this->actingAs($author)->get(route('panel.yazismalar'))->assertOk()->assertSee('Gelen Kutusu Kitabı');
        $this->actingAs($this->user('okur'))->get(route('panel.yazismalar'))->assertOk()->assertSee('Henüz yazışma yok');
        $this->actingAs($sorumlu)->get(route('panel.yayinisleri.yazismalar', ['yazisma' => 'kitap-'.$book->id.'-gizli']))->assertOk();
        $this->actingAs($this->user(User::ROLE_EDITORIAL))->get(route('panel.yayinisleri.yazismalar', ['yazisma' => Conversations::key($book, 'yazar')]))->assertForbidden();
    }
}
