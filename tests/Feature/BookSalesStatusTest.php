<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Book;
use App\Models\User;
use App\Support\BookDetails;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Faz I3: kitabı pasif etme (Satışta / Pasif) ve kitap bazlı premium indirimi.
 * Pasif kitap satıştan kalkar ama daha önce alanların erişimi sürer (Word: yazarın cayma hakkı).
 */
class BookSalesStatusTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    private function deactivate(Book $book, string $reason = 'Yazar cayma hakkını kullandı'): void
    {
        $this->actingAs($this->user('super_admin'))
            ->put(route('panel.adminpanel.kitaplar.guncelle', $book), [
                'author_id' => $book->author_id, 'title' => $book->title, 'slug' => $book->slug,
                'price' => $book->price > 0 ? $book->price : null, 'is_free' => $book->price > 0 ? null : 1,
                'is_on_sale' => '0', 'sales_closed_reason' => $reason,
            ])
            ->assertSessionHasNoErrors();
        $book->refresh();
    }

    public function test_deactivating_requires_a_reason_and_records_date_and_audit_log(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $admin = $this->user('super_admin');
        $payload = ['author_id' => $book->author_id, 'title' => $book->title, 'slug' => $book->slug, 'price' => 100, 'is_on_sale' => '0'];

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $payload)
            ->assertSessionHasErrors('sales_closed_reason');
        $this->assertTrue($book->refresh()->is_on_sale);

        $this->deactivate($book);
        $this->assertFalse($book->is_on_sale);
        $this->assertNotNull($book->sales_closed_at);
        $this->assertSame('Yazar cayma hakkını kullandı', $book->sales_closed_reason);
        $log = Activity::where('event', 'satistan_kaldirildi')->sole();
        $this->assertSame('Yazar cayma hakkını kullandı', $log->properties['sebep']);

        // Yeniden satışa açınca tarih ve sebep temizlenir.
        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), ['is_on_sale' => '1'] + $payload)
            ->assertSessionHasNoErrors();
        $book->refresh();
        $this->assertTrue($book->is_on_sale);
        $this->assertNull($book->sales_closed_at);
        $this->assertNull($book->sales_closed_reason);
        $this->assertSame(1, Activity::where('event', 'satisa_acildi')->count());
    }

    public function test_inactive_book_disappears_from_catalog_search_and_home(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100, 'title' => 'Kaybolan Kitap', 'is_editors_pick' => true]);
        $this->get(route('kitaplar.index'))->assertSee('Kaybolan Kitap');

        $this->deactivate($book);

        $this->get(route('kitaplar.index'))->assertDontSee('Kaybolan Kitap');
        $this->get(route('kitaplar.index', ['raf' => 'editorun-seckisi']))->assertDontSee('Kaybolan Kitap');
        $this->get(route('home'))->assertDontSee('Kaybolan Kitap');
        $this->get(route('arama', ['q' => 'Kaybolan']))->assertDontSee('Kaybolan Kitap');
        $this->assertSame(0, Book::listed()->count());
        $this->assertSame(1, Book::published()->count());
    }

    public function test_inactive_book_cannot_be_bought_added_to_cart_or_checked_out(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $reader = $this->user('okur');
        $reader->cartItems()->create(['book_id' => $book->id]);

        $this->deactivate($book);

        $this->actingAs($reader)->post(route('panel.satin-al', $book))->assertRedirect();
        $this->assertFalse($reader->hasPurchased($book));

        $this->actingAs($reader)->postJson(route('panel.sepet.kitap.ekle', $book))->assertStatus(422)->assertJson(['reason' => 'not_on_sale']);

        $this->actingAs($reader)->get(route('panel.sepetim'))->assertSee('Satışta değil');
        $this->actingAs($reader)->post(route('panel.sepet.checkout'))->assertSessionHas('status', fn ($s) => str_contains($s, 'Satışta olmadığı için'));
        $this->assertFalse($reader->hasPurchased($book));
        $this->assertSame(0, $reader->cartItems()->count());

        $this->actingAs($reader)->get(route('kitaplar.show', $book))
            ->assertOk()->assertSee('Satışta değil')->assertDontSee('Satın Al</button>', false);
    }

    public function test_previous_buyers_keep_reading_an_inactive_book(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $book->chapters()->create(['title' => 'Bölüm 1', 'order' => 1, 'content' => '<p>Metin</p>']);
        $buyer = $this->user('okur');
        $buyer->purchase($book);
        $stranger = $this->user('okur');

        $this->deactivate($book);

        $this->assertTrue($book->isReadableBy($buyer));
        $this->assertFalse($book->isReadableBy($stranger));
        $this->actingAs($buyer)->get(route('kitaplar.oku', $book))->assertOk();
        $this->actingAs($buyer)->get(route('kitaplar.show', $book))->assertSee('Satın alındı');
        $this->actingAs($stranger)->get(route('kitaplar.oku', $book))->assertRedirect(route('kitaplar.show', $book));
    }

    public function test_free_inactive_book_stays_open_only_to_those_who_added_it_before(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 0]);
        $claimer = $this->user('okur');
        $claimer->purchase($book);
        $listed = $this->user('okur');
        $listed->readingListItems()->create(['readable_type' => Book::class, 'readable_id' => $book->id, 'status' => 'listede']);
        $stranger = $this->user('okur');

        $this->travel(1)->minutes();
        $this->deactivate($book);
        $this->travel(1)->minutes();

        $this->assertTrue($book->isReadableBy($claimer));
        $this->assertTrue($book->isReadableBy($listed));
        $this->assertFalse($book->isReadableBy($stranger));

        // Pasiften sonra okuma listesine eklemek erişim açmaz; kitaplığa ekleme de kapalı.
        $this->actingAs($stranger)->post(route('panel.okuma-listesi.kitap.ekle', $book));
        $this->assertFalse($book->fresh()->isReadableBy($stranger->fresh()));
        $this->actingAs($stranger)->post(route('panel.satin-al', $book));
        $this->assertFalse($stranger->hasPurchased($book));
    }

    public function test_book_level_premium_discount_global_custom_and_off(): void
    {
        PlatformSettings::set(['premium_discount_percent' => 30]);
        $premium = $this->user('okur', ['is_premium' => true, 'premium_until' => now()->addMonth()]);
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 200]);

        $this->assertSame('140.00', $book->priceFor($premium), 'varsayılan: genel oran');

        $book->update(['premium_discount_mode' => BookDetails::PREMIUM_CUSTOM, 'premium_discount_percent' => 10]);
        $this->assertSame('180.00', $book->priceFor($premium));
        $this->assertTrue($book->isPremiumPriceFor($premium));

        $book->update(['premium_discount_mode' => BookDetails::PREMIUM_OFF]);
        $this->assertSame('200.00', $book->priceFor($premium));
        $this->assertFalse($book->isPremiumPriceFor($premium));
        $this->assertSame(0, $book->premiumDiscountPercent());

        // Satın alma tutarı aynı merkezi hesaptan.
        $book->update(['premium_discount_mode' => BookDetails::PREMIUM_CUSTOM, 'premium_discount_percent' => 50]);
        $this->assertSame('100.00', $premium->purchase($book->fresh())->amount);

        // Genel oran değişince "genel" moddaki kitap da değişir.
        $global = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        PlatformSettings::set(['premium_discount_percent' => 20]);
        $this->assertSame('80.00', $global->fresh()->priceFor($premium));
    }

    public function test_premium_settings_are_validated_on_the_pricing_tab(): void
    {
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 100]);
        $base = ['author_id' => $book->author_id, 'title' => $book->title, 'slug' => $book->slug, 'price' => 100];
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $base + ['premium_discount_mode' => 'custom'])
            ->assertSessionHasErrors('premium_discount_percent');

        $this->actingAs($admin)->put(route('panel.adminpanel.kitaplar.guncelle', $book), $base + ['premium_discount_mode' => 'off', 'premium_discount_percent' => 40])
            ->assertSessionHasNoErrors();
        $this->assertSame('off', $book->refresh()->premium_discount_mode);
        $this->assertNull($book->premium_discount_percent);
    }
}
