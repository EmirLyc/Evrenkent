<?php

namespace Tests\Feature;

use App\Enums\ContentStatus;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Faz I3: 3 seviyeli kategori ağacı (Platform Yönetimi › Kategoriler, görsel 11.1) — ekleme, seviye
 * sınırı, sıralama, Pasife Al (silme yerine), katalog filtresinin alt ağacı kapsaması.
 */
class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    /** @return array{0: Category, 1: Category, 2: Category, 3: Category} */
    private function tree(): array
    {
        $bilim = Category::factory()->create(['name' => 'Bilim', 'slug' => 'bilim']);
        $astro = Category::factory()->create(['name' => 'Astronomi', 'slug' => 'astronomi', 'parent_id' => $bilim->id, 'level' => 2, 'position' => 1]);
        $fizik = Category::factory()->create(['name' => 'Fizik', 'slug' => 'fizik', 'parent_id' => $bilim->id, 'level' => 2, 'position' => 2]);
        $kozmo = Category::factory()->create(['name' => 'Kozmoloji', 'slug' => 'kozmoloji', 'parent_id' => $astro->id, 'level' => 3]);

        return [$bilim, $astro, $fizik, $kozmo];
    }

    public function test_children_get_the_next_level_and_level_three_cannot_have_children(): void
    {
        [$bilim, $astro, , $kozmo] = $this->tree();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('panel.adminpanel.kategoriler.store'), ['name' => 'Güneş Sistemi', 'parent_id' => $astro->id])
            ->assertRedirect();
        $gunes = Category::where('name', 'Güneş Sistemi')->sole();
        $this->assertSame(3, $gunes->level);
        $this->assertSame('gunes-sistemi', $gunes->slug);
        $this->assertSame('Bilim › Astronomi › Güneş Sistemi', $gunes->path());
        $this->assertSame($admin->id, $gunes->updated_by);

        $this->actingAs($admin)->post(route('panel.adminpanel.kategoriler.store'), ['name' => 'Çok Derin', 'parent_id' => $kozmo->id])
            ->assertSessionHasErrors('parent_id');
        $this->actingAs($admin)->get(route('panel.adminpanel.kategoriler.yeni', ['parent' => $kozmo->id]))->assertNotFound();

        // Aynı ad başka dalda: slug çakışmaz.
        $this->actingAs($admin)->post(route('panel.adminpanel.kategoriler.store'), ['name' => 'Astronomi', 'parent_id' => $bilim->id]);
        $this->assertSame('astronomi-2', Category::where('name', 'Astronomi')->latest('id')->first()->slug);
    }

    public function test_three_column_page_shows_the_selected_path_and_detail(): void
    {
        [$bilim, $astro, , $kozmo] = $this->tree();
        Book::factory()->create(['status' => ContentStatus::Yayinda])->categories()->attach($kozmo);

        $this->actingAs($this->admin())
            ->get(route('panel.adminpanel.kategoriler.index', ['l1' => $bilim->id, 'l2' => $astro->id, 'l3' => $kozmo->id]))
            ->assertOk()
            ->assertSee('1. Temel Kategoriler')
            ->assertSee('Astronomi (1 kategori)')
            ->assertSee('Bilim &gt; Astronomi &gt; Kozmoloji', false)
            ->assertSee('1 (1 kitap · 0 makale · 0 sözlük)')
            ->assertSee('Pasife Al');

        // Tutarsız seçim (2. seviye kategori l1 olarak) yok sayılır.
        $this->actingAs($this->admin())
            ->get(route('panel.adminpanel.kategoriler.index', ['l1' => $astro->id]))
            ->assertOk()
            ->assertDontSee('data-category-detail', false);
    }

    public function test_deactivating_keeps_existing_links_and_hides_from_new_selection(): void
    {
        [, $astro] = $this->tree();
        $book = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 50]);
        $book->categories()->attach($astro);
        $other = Book::factory()->create(['status' => ContentStatus::Yayinda, 'price' => 50]);
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('panel.adminpanel.kategoriler.durum', $astro))->assertRedirect();
        $this->assertFalse($astro->refresh()->is_active);
        $this->assertTrue($book->categories->contains($astro));
        $this->assertSame(1, Activity::where('event', 'kategori_pasif')->count());

        // Kitap formunda: bağlı kitapta görünür, diğer kitapta (ve pasif dalın çocukları) görünmez.
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.duzenle', $book))->assertSee('Astronomi');
        $this->actingAs($admin)->get(route('panel.adminpanel.kitaplar.duzenle', $other))
            ->assertDontSee('Astronomi')->assertDontSee('Kozmoloji')->assertSee('Fizik');

        // Silme: bağlı kategori silinmez.
        $this->actingAs($admin)->delete(route('panel.adminpanel.kategoriler.sil', $astro))->assertSessionHasErrors('category');
        $this->assertModelExists($astro);
    }

    public function test_siblings_can_be_reordered(): void
    {
        [, $astro, $fizik] = $this->tree();

        $this->actingAs($this->admin())->patch(route('panel.adminpanel.kategoriler.sira', $fizik), ['yon' => 'yukari'])->assertRedirect();

        $this->assertLessThan($astro->refresh()->position, $fizik->refresh()->position);
    }

    public function test_catalog_filter_includes_subcategories(): void
    {
        [, , , $kozmo] = $this->tree();
        $deep = Book::factory()->create(['status' => ContentStatus::Yayinda, 'title' => 'Derindeki Kitap']);
        $deep->categories()->attach($kozmo);
        Book::factory()->create(['status' => ContentStatus::Yayinda, 'title' => 'İlgisiz Kitap']);

        $this->get(route('kitaplar.index', ['kategori' => 'bilim']))
            ->assertOk()->assertSee('Derindeki Kitap')->assertDontSee('İlgisiz Kitap');
        $this->get(route('kitaplar.index', ['kategori' => 'kozmoloji']))->assertSee('Derindeki Kitap');
    }

    public function test_existing_flat_categories_are_roots(): void
    {
        $flat = Category::factory()->create();

        $this->assertNull($flat->parent_id);
        $this->assertSame(1, $flat->refresh()->level);
        $this->assertTrue($flat->is_active);
    }
}
