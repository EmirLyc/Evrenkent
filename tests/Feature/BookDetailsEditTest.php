<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use App\Support\BookDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Faz I3 (12.10.2026 revizesi): Kitap Bilgilerini Düzenle — 5 sekme, yeni alanlar, yayın planı,
 * sekme durumu ve hata olan sekmenin açılması.
 */
class BookDetailsEditTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** @return array<string, mixed> */
    private function base(Book $book, array $extra = []): array
    {
        return array_merge(['author_id' => $book->author_id, 'title' => $book->title, 'slug' => $book->slug, 'price' => 120], $extra);
    }

    public function test_edit_page_shows_five_tabs_and_opens_the_requested_tab(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 120]);
        $admin = $this->user('super_admin');

        $response = $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => 'fiyat']));

        $response->assertOk();
        foreach (BookDetails::TABS as [$title]) {
            $response->assertSee($title);
        }
        $response->assertSee("tab: 'fiyat'", false)
            ->assertSee('Satış Durumu')
            ->assertSee('Pasif (Satıştan Kaldır)')
            ->assertSee('Ön Okuma Ayarları')
            ->assertSee('Bibliyografik Bilgiler');

        // Bilinmeyen sekme → Temel Bilgiler.
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => 'yok']))
            ->assertSee("tab: 'temel'", false);
    }

    public function test_only_super_admin_can_open_the_edit_page(): void
    {
        $book = Book::factory()->create();

        $this->actingAs($this->user('yayin_sorumlusu'))->get(route('panel.adminpanel.kitaplar.duzenle', $book))->assertForbidden();
        $this->actingAs($book->author)->get(route('panel.adminpanel.kitaplar.duzenle', $book))->assertForbidden();
    }

    public function test_all_new_fields_are_saved_and_redirect_keeps_the_tab(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);

        $this->actingAs($this->user('super_admin'))
            ->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
                'sekme' => 'yayin',
                'subtitle' => 'Alt başlık',
                'language' => 'tr',
                'series' => 'Bilim Dizisi',
                'co_authors' => ['', 'Ayşe Kaya', 'ayşe kaya', ' Mehmet Er '],
                'short_summary' => 'Kısa özet',
                'description' => 'Uzun tanıtım',
                'back_cover_text' => 'Arka kapak',
                'keywords' => ['', 'Yapay Zekâ', 'Toplum'],
                'target_audiences' => ['', 'Öğrenci', 'Akademisyen'],
                'promo_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'preview_enabled' => '1',
                'preview_page_count' => 12,
                'isbn' => '978-625-00-0000-1',
                'publication_type' => 'ilk_baski',
                'edition_number' => 1,
                'publication_year' => 2026,
                'print_language' => 'tr',
                'format' => 'e_kitap',
                'original_language' => 'en',
                'dimensions' => '16 × 24 cm',
                'translator' => 'Çevirmen Kişi',
                'publication_notes' => 'Not',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => 'yayin']));

        $book->refresh();
        $this->assertSame(['Ayşe Kaya', 'Mehmet Er'], $book->co_authors);
        $this->assertSame(['Yapay Zekâ', 'Toplum'], $book->keywords);
        $this->assertSame(['Öğrenci', 'Akademisyen'], $book->target_audiences);
        $this->assertTrue($book->preview_enabled);
        $this->assertSame(12, $book->preview_page_count);
        $this->assertSame('978-625-00-0000-1', $book->isbn);
        $this->assertSame(2026, $book->publication_year);
        $this->assertSame('Bilim Dizisi', $book->series);
        $this->assertSame('Arka kapak', $book->back_cover_text);

        // Listeler boş gönderilince temizlenir; formda olmayan alanlar dokunulmadan kalır.
        $this->actingAs($this->user('super_admin'))
            ->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, ['keywords' => [''], 'co_authors' => ['']]))
            ->assertSessionHasNoErrors();
        $book->refresh();
        $this->assertNull($book->keywords);
        $this->assertSame('978-625-00-0000-1', $book->isbn);
        $this->assertTrue($book->preview_enabled);
    }

    public function test_validation_error_reopens_the_tab_with_the_error(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)
            ->from(route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => 'temel']))
            ->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, ['sekme' => 'temel', 'preview_enabled' => '1', 'preview_page_count' => 80]))
            ->assertSessionHasErrors('preview_page_count');

        // Test istemcisi oturum çerezini taşımadığı için hata çantası oturuma elle konuyor (tarayıcıda yönlendirmeyle gelir;
        // oturum JSON serileştirmeli olduğundan çanta dizi biçiminde).
        $this->withSession(['errors' => ['default' => ['format' => ':message', 'messages' => ['preview_page_count' => ['Hatalı']]]]])
            ->actingAs($admin)
            ->get(route('panel.adminpanel.kitaplar.duzenle', ['book' => $book, 'sekme' => 'temel']))
            ->assertSee('Kaydedilmedi')
            ->assertSee("tab: 'kapak'", false);

        $this->actingAs($admin)
            ->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, ['promo_video_url' => 'https://example.com/video']))
            ->assertSessionHasErrors('promo_video_url');
    }

    public function test_cover_can_be_replaced_and_removed_up_to_ten_megabytes(): void
    {
        Storage::fake('public');
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'cover_image' => UploadedFile::fake()->image('kapak.jpg', 1600, 2400)->size(9000),
        ]))->assertSessionHasNoErrors();
        $cover = $book->refresh()->cover_image;
        Storage::disk('public')->assertExists($cover);

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, ['remove_cover' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertNull($book->refresh()->cover_image);
        Storage::disk('public')->assertMissing($cover);

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'cover_image' => UploadedFile::fake()->image('kapak.jpg')->size(11000),
        ]))->assertSessionHasErrors('cover_image');
    }

    public function test_publication_plan_dates_are_editable_on_the_publication_tab(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Gonderildi, 'price' => 0]);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'editorial_review_due_at' => '2027-01-10',
            'ready_due_at' => '2027-02-01',
            'scheduled_publish_at' => '2027-04-01',
        ]))->assertSessionHasNoErrors();

        $book->refresh();
        $this->assertSame('2027-01-10', $book->editorial_review_due_at->toDateString());
        $this->assertSame('2027-04-01', $book->scheduled_publish_at->toDateString());
        $this->assertNotNull($book->publication_planned_at);
        $this->assertSame(1, $book->reviews()->where('action', 'plan_guncellendi')->count());

        // Aynı tarihlerle kaydetmek yeni plan kaydı üretmez; sıra kuralı aynı.
        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'editorial_review_due_at' => '2027-01-10', 'ready_due_at' => '2027-02-01', 'scheduled_publish_at' => '2027-04-01',
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, $book->reviews()->where('action', 'plan_guncellendi')->count());

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'editorial_review_due_at' => '2027-03-10', 'ready_due_at' => '2027-02-01',
        ]))->assertSessionHasErrors('ready_due_at');
    }

    public function test_plan_dates_are_ignored_for_a_published_book(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);

        $this->actingAs($this->user('super_admin'))->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'editorial_review_due_at' => '2027-01-10',
        ]))->assertSessionHasNoErrors();

        $this->assertNull($book->refresh()->editorial_review_due_at);
    }

    public function test_categories_are_selected_from_the_tree_and_inactive_ones_hidden_unless_attached(): void
    {
        $root = Category::factory()->create(['name' => 'Bilim Kökü']);
        $child = Category::factory()->create(['name' => 'Astronomi Dalı', 'parent_id' => $root->id, 'level' => 2]);
        $leaf = Category::factory()->create(['name' => 'Kozmoloji Yaprağı', 'parent_id' => $child->id, 'level' => 3]);
        $inactive = Category::factory()->create(['name' => 'Eski Kategori', 'is_active' => false]);
        $inactiveAttached = Category::factory()->create(['name' => 'Bağlı Pasif', 'is_active' => false]);

        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $book->categories()->attach($inactiveAttached);
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.duzenle', $book))
            ->assertSee('Kozmoloji Yaprağı')
            ->assertSee('Bilim Kökü › Astronomi Dalı')
            ->assertSee('Bağlı Pasif')
            ->assertDontSee('Eski Kategori');

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'categories_present' => '1', 'categories' => [$leaf->id, $root->id],
        ]))->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$leaf->id, $root->id], $book->categories()->pluck('categories.id')->all());

        // Hiç seçilmeyince (yalnız işaret) bağlar kalkar; işaret de yoksa dokunulmaz.
        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book))->assertSessionHasNoErrors();
        $this->assertSame(2, $book->categories()->count());
        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, ['categories_present' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(0, $book->categories()->count());
    }

    public function test_row_menu_links_to_the_five_tab_page(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Gonderildi]);

        $this->actingAs($this->user('super_admin'))->get(route('panel.adminpanel.kitaplar.index'))
            ->assertSee(route('panel.adminpanel.kitaplar.duzenle', $book), false)
            ->assertSee('Kitap Bilgilerini Düzenle');
    }

    public function test_price_and_premium_changes_are_written_to_the_audit_log(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);

        $this->actingAs($this->user('super_admin'))->put(route('panel.adminpanel.kitaplar.guncelle', $book), $this->base($book, [
            'price' => 150, 'premium_discount_mode' => BookDetails::PREMIUM_CUSTOM, 'premium_discount_percent' => 20,
        ]))->assertSessionHasNoErrors();

        $log = Activity::where('event', 'fiyat_degisti')->sole();
        $this->assertSame('150.00', $log->properties['yeni']['fiyat']);
        $this->assertSame(20, $log->properties['yeni']['premium_oran']);
    }
}
