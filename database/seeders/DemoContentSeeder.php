<?php

namespace Database\Seeders;

use App\Enums\ContentStatus;
use App\Enums\NoteType;
use App\Enums\ReadingStatus;
use App\Enums\ReviewStage;
use App\Models\Article;
use App\Models\Book;
use App\Models\Category;
use App\Models\Chapter;
use App\Models\Magazine;
use App\Models\MagazineIssue;
use App\Models\User;
use App\Notifications\ContentPublished;
use App\Notifications\ContentRevisionRequested;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Deneme/demo amaçlı gerçekçi içerik üretir (kitap, makale, dergi sayısı, kategori,
 * ve Okur'a ait favoriler/okuma listesi/notlar/satın almalar). Her rolün panelinde
 * her durum/bölüm en az bir kayıtla temsil edilir. Ana seed zincirine dahil değildir
 * — ayrıca çalıştırılır:
 *   php artisan db:seed --class=DemoContentSeeder
 */
class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $categories = collect(['Roman', 'Şiir', 'Tarih', 'Deneme', 'Bilim Kurgu'])
            ->mapWithKeys(fn (string $name) => [
                $name => Category::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name]
                ),
            ]);

        $author1 = User::firstOrCreate(
            ['email' => 'author@evrenkent.test'],
            ['name' => 'Ahmet Yılmaz', 'password' => bcrypt('password')]
        );
        if (! $author1->hasRole('yazar')) {
            $author1->assignRole('yazar');
        }

        $author2 = User::firstOrCreate(
            ['email' => 'elif.nazli@evrenkent.test'],
            ['name' => 'Elif Nazlı', 'password' => bcrypt('password')]
        );
        if (! $author2->hasRole('yazar')) {
            $author2->assignRole('yazar');
        }

        $editor = User::firstOrCreate(
            ['email' => 'editor@evrenkent.test'],
            ['name' => 'Ayşe Demir', 'password' => bcrypt('password')]
        );
        if (! $editor->hasRole('dergi_editoru')) {
            $editor->assignRole('dergi_editoru');
        }

        // Yayın İşleri Sorumlusu demo hesapları (Faz I1) — Railway'deki dolu veritabanına bu seeder'ı
        // tekrar çalıştırarak eklenir (DEPLOYMENT.md 8. adım). Rol migration'la gelir; yoksa da eklenir.
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => User::ROLE_EDITORIAL, 'guard_name' => 'web']);
        foreach ([
            ['sorumlu@evrenkent.test', 'Selin Arslan'],
            ['sorumlu2@evrenkent.test', 'Kerem Aydın'],
        ] as [$email, $name]) {
            $sorumlu = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => bcrypt('password')]);
            if (! $sorumlu->hasRole(User::ROLE_EDITORIAL)) {
                $sorumlu->assignRole(User::ROLE_EDITORIAL);
            }
        }

        $admin = User::where('email', 'admin@evrenkent.test')->first();
        $reader = User::where('email', 'reader@evrenkent.test')->first();

        // --- Kitaplar ---
        $books = [
            ['title' => 'Sislerin Ardındaki Fener', 'author' => $author2, 'category' => 'Roman', 'price' => 189, 'status' => ContentStatus::Yayinda],
            ['title' => 'Kökler ve Kanatlar', 'author' => $author2, 'category' => 'Şiir', 'price' => 120, 'status' => ContentStatus::Yayinda],
            ['title' => 'Zamanın İzinde', 'author' => $author1, 'category' => 'Tarih', 'price' => 245, 'status' => ContentStatus::Gonderildi],
            ['title' => 'Dinginliğin Kıyısında', 'author' => $author1, 'category' => 'Deneme', 'price' => 150, 'status' => ContentStatus::Taslak],
            ['title' => 'Medeniyetin Ayak İzleri', 'author' => $author2, 'category' => 'Tarih', 'price' => 210, 'status' => ContentStatus::RevizyonIstendi],
            ['title' => 'Uzak Sahiller', 'author' => $author2, 'category' => 'Bilim Kurgu', 'price' => 175, 'status' => ContentStatus::Onaylandi],
            ['title' => 'Kayıp Zamanın Şiirleri', 'author' => $author1, 'category' => 'Şiir', 'price' => 95, 'status' => ContentStatus::RevizyonIstendi],
            // Kitaplığım/anasayfa gibi listeleme sayfalarının gerçekçi görünmesi için ek örnekler.
            ['title' => 'Yıldızların Altında', 'author' => $author1, 'category' => 'Roman', 'price' => 165, 'status' => ContentStatus::Yayinda],
            ['title' => 'Sessiz Sokaklar', 'author' => $author2, 'category' => 'Roman', 'price' => 140, 'status' => ContentStatus::Yayinda],
            ['title' => 'Unutulan Mektuplar', 'author' => $author1, 'category' => 'Deneme', 'price' => 130, 'status' => ContentStatus::Yayinda],
            ['title' => 'Rüzgârın Şarkısı', 'author' => $author2, 'category' => 'Şiir', 'price' => 110, 'status' => ContentStatus::Yayinda],
            ['title' => 'Toprağın Hafızası', 'author' => $author1, 'category' => 'Tarih', 'price' => 220, 'status' => ContentStatus::Yayinda],
            ['title' => 'Ayna Kırıkları', 'author' => $author2, 'category' => 'Roman', 'price' => 175, 'status' => ContentStatus::Yayinda],
            ['title' => 'Zamansız Yolculuk', 'author' => $author1, 'category' => 'Bilim Kurgu', 'price' => 195, 'status' => ContentStatus::Yayinda],
            ['title' => 'Denizin Çağrısı', 'author' => $author2, 'category' => 'Deneme', 'price' => 145, 'status' => ContentStatus::Yayinda],
            ['title' => 'Karanlığın Ötesinde', 'author' => $author1, 'category' => 'Bilim Kurgu', 'price' => 210, 'status' => ContentStatus::Yayinda],
            ['title' => 'Son Mevsim', 'author' => $author2, 'category' => 'Şiir', 'price' => 100, 'status' => ContentStatus::Yayinda],
            ['title' => 'Kırık Aynalar Şehri', 'author' => $author1, 'category' => 'Roman', 'price' => 185, 'status' => ContentStatus::Taslak],
            ['title' => 'Geçmişin Gölgesinde', 'author' => $author2, 'category' => 'Tarih', 'price' => 200, 'status' => ContentStatus::Onaylandi],
            ['title' => 'Uzak Diyarlar', 'author' => $author1, 'category' => 'Bilim Kurgu', 'price' => 160, 'status' => ContentStatus::Gonderildi],
        ];

        $bookModels = [];
        foreach ($books as $data) {
            $book = Book::firstOrCreate(
                ['slug' => Str::slug($data['title'])],
                [
                    'author_id' => $data['author']->id,
                    'title' => $data['title'],
                    'description' => fake()->paragraphs(3, true),
                    'price' => $data['price'],
                    'status' => $data['status'],
                    'published_at' => $data['status'] === ContentStatus::Yayinda ? now()->subDays(random_int(1, 60)) : null,
                ]
            );

            $bookModels[$data['title']] = $book;

            $book->categories()->syncWithoutDetaching([$categories[$data['category']]->id]);

            if ($data['status'] === ContentStatus::RevizyonIstendi && $admin) {
                $book->reviews()->firstOrCreate([
                    'reviewer_id' => $admin->id,
                    'action' => 'revizyon_istendi',
                ], [
                    'note' => $data['title'] === 'Kayıp Zamanın Şiirleri'
                        ? 'Şiir başlıkları eksik, lütfen tamamlayın.'
                        : 'Kapak görseli eksik, lütfen ekleyip tekrar gönderin.',
                ]);
            }

            if ($data['status'] === ContentStatus::Gonderildi && $admin) {
                $book->reviews()->firstOrCreate([
                    'reviewer_id' => $author1->id,
                    'action' => 'gonderildi',
                ], [
                    'note' => 'Yazar tarafından Süper Admin onayına gönderildi.',
                ]);
            }
        }

        // --- Çoklu kategori/etiket örneği (kitap tanıtım sayfasındaki tıklanabilir
        // etiketlerin altyapısı) — yazar birden fazla kategori seçebiliyor artık,
        // demo veride de bunu gösterelim diye birkaç kitaba ikinci/üçüncü etiket eklendi.
        $bookModels['Sislerin Ardındaki Fener']->categories()->syncWithoutDetaching([
            $categories['Deneme']->id, $categories['Tarih']->id,
        ]);
        $bookModels['Zamansız Yolculuk']->categories()->syncWithoutDetaching([
            $categories['Deneme']->id,
        ]);

        // --- Editörün Seçkisi / Fırsatlar (anasayfa pillerinin altyapısı) ---
        // Süper Admin'in kitap formundan işaretlediği alanlar — demo
        // amaçlı birkaç yayında kitap üzerinde elle set ediliyor, pil boş görünmesin diye.
        foreach (['Sislerin Ardındaki Fener', 'Toprağın Hafızası', 'Zamansız Yolculuk', 'Rüzgârın Şarkısı'] as $title) {
            $bookModels[$title]->update(['is_editors_pick' => true]);
        }

        $discounted = [
            'Sessiz Sokaklar' => 112,
            'Unutulan Mektuplar' => 99,
            'Ayna Kırıkları' => 139,
            'Karanlığın Ötesinde' => 165,
        ];
        foreach ($discounted as $title => $discountPrice) {
            $bookModels[$title]->update(['discount_price' => $discountPrice]);
        }

        // --- Değerlendirme / İçerik İstatistikleri (kitap tanıtım sayfasının altyapısı) ---
        // Gerçek bir yorum sistemi kurulana kadar demo amaçlı elle girildi. Bilerek üç
        // farklı durumu temsil ediyor: tam dolu, kısmi (bazı istatistik alanları boş —
        // "sadece doldurulan alan gösterilir" davranışını kanıtlasın diye) ve hiç
        // girilmemiş (o kitapta bu bölüm hiç görünmemeli, sahte veri değil).
        $bookModels['Sislerin Ardındaki Fener']->update([
            'average_rating' => 4.8, 'review_count' => 128,
            // Belge / video sayısı elle girilmiyor, bölüm metninden hesaplanıyor.
            'page_count' => 248,
            'map_count' => 4, 'author_note_count' => 12, 'source_count' => 38,
        ]);
        $bookModels['Zamansız Yolculuk']->update([
            'average_rating' => 4.5, 'review_count' => 42,
            'page_count' => 310,
        ]);
        $bookModels['Toprağın Hafızası']->update([
            'average_rating' => 4.2, 'review_count' => 15,
        ]);

        // --- Çok Satanlar (anasayfa pilinin altyapısı) ---
        // Gerçek bir "en çok satan" sıralaması satın alma sayısından türetiliyor (sahte
        // sayaç yok) — bunun için birkaç demo okur ve dağılımlı satın alma kaydı gerekiyor.
        $demoBuyers = collect(range(1, 6))->map(
            fn (int $i) => User::firstOrCreate(
                ['email' => "demo.okur{$i}@evrenkent.test"],
                ['name' => "Demo Okur {$i}", 'password' => bcrypt('password')]
            )
        )->each(function (User $buyer) {
            if (! $buyer->hasRole('okur')) {
                $buyer->assignRole('okur');
            }
        });

        $purchaseCounts = [
            'Zamansız Yolculuk' => 5,
            'Sessiz Sokaklar' => 4,
            'Toprağın Hafızası' => 3,
            'Sislerin Ardındaki Fener' => 3,
            'Unutulan Mektuplar' => 2,
            'Ayna Kırıkları' => 1,
        ];
        foreach ($purchaseCounts as $title => $count) {
            $book = $bookModels[$title];
            $price = $book->discount_price ?? $book->price;

            foreach ($demoBuyers->take($count) as $buyer) {
                $buyer->purchases()->firstOrCreate(
                    ['book_id' => $book->id],
                    ['amount' => $price, 'purchased_at' => now()->subDays(random_int(1, 45)), 'payment_status' => 'completed']
                );
            }
        }

        // --- Dergi Sayıları ---
        $issues = [
            ['title' => 'Bilim Tarihi Dergisi - Sayı 23', 'number' => 23, 'status' => ContentStatus::Yayinda],
            ['title' => 'Astronomi Dergisi - Sayı 15', 'number' => 15, 'status' => ContentStatus::Yayinda],
            ['title' => 'Felsefe Dergisi - Sayı 10', 'number' => 10, 'status' => ContentStatus::Gonderildi],
            ['title' => 'Edebiyat Dergisi - Sayı 8', 'number' => 8, 'status' => ContentStatus::Taslak],
            ['title' => 'Sanat Tarihi Dergisi - Sayı 5', 'number' => 5, 'status' => ContentStatus::Onaylandi],
            ['title' => 'Matematik Dergisi - Sayı 12', 'number' => 12, 'status' => ContentStatus::RevizyonIstendi],
        ];

        $issueModels = [];
        foreach ($issues as $data) {
            // Faz E: her sayı bir dergiye bağlı — dergi adı başlıktan ("X Dergisi - Sayı N").
            // Demo editörü tüm dergilerin editörü, iki demo yazar tüm dergilere atanmış
            // (yazar sadece atandığı dergilere makale gönderebiliyor).
            $magazineName = trim(explode(' - Sayı', $data['title'])[0]);
            $magazine = Magazine::firstOrCreate(
                ['slug' => Str::slug($magazineName)],
                ['name' => $magazineName, 'editor_id' => $editor->id, 'description' => "{$magazineName}, Evrenkent'in dergi yayınlarından biri."]
            );
            $magazine->authors()->syncWithoutDetaching([$author1->id, $author2->id]);

            $issueModels[$data['title']] = MagazineIssue::firstOrCreate(
                ['title' => $data['title']],
                [
                    'magazine_id' => $magazine->id,
                    'editor_id' => $editor->id,
                    'issue_number' => $data['number'],
                    'status' => $data['status'],
                    'publish_date' => $data['status'] === ContentStatus::Yayinda ? now()->subDays(random_int(1, 90)) : null,
                ]
            );

            if ($data['status'] === ContentStatus::RevizyonIstendi && $admin) {
                $issueModels[$data['title']]->reviews()->firstOrCreate([
                    'reviewer_id' => $admin->id,
                    'action' => 'revizyon_istendi',
                ], [
                    'note' => 'Kapak görseli ve içindekiler eksik, lütfen tamamlayın.',
                ]);
            }
        }

        // --- Makaleler ---
        $articles = [
            ['title' => 'Evrenin Yaşı ve Genişlemesi', 'author' => $author1, 'issue' => 'Astronomi Dergisi - Sayı 15', 'category' => 'Bilim Kurgu', 'status' => ContentStatus::Yayinda],
            ['title' => 'Kara Deliklerin Sırları', 'author' => $author2, 'issue' => 'Astronomi Dergisi - Sayı 15', 'category' => 'Bilim Kurgu', 'status' => ContentStatus::Onaylandi],
            ['title' => 'Galileo\'nun Gözlemleri', 'author' => $author1, 'issue' => 'Bilim Tarihi Dergisi - Sayı 23', 'category' => 'Tarih', 'status' => ContentStatus::Yayinda],
            ['title' => 'Yıldızların Yaşam Döngüsü', 'author' => $author2, 'issue' => 'Felsefe Dergisi - Sayı 10', 'category' => 'Bilim Kurgu', 'status' => ContentStatus::Incelemede],
            ['title' => 'Kozmik Işınlar ve Dünya', 'author' => $author1, 'issue' => null, 'category' => 'Deneme', 'status' => ContentStatus::Taslak],
            ['title' => 'Kuantum Hesaplama Temelleri', 'author' => $author1, 'issue' => 'Felsefe Dergisi - Sayı 10', 'category' => 'Bilim Kurgu', 'status' => ContentStatus::Gonderildi],
            ['title' => 'Kayıp Uygarlıklar', 'author' => $author2, 'issue' => 'Bilim Tarihi Dergisi - Sayı 23', 'category' => 'Tarih', 'status' => ContentStatus::RevizyonIstendi],
        ];

        $articleModels = [];
        foreach ($articles as $data) {
            $article = Article::firstOrCreate(
                ['slug' => Str::slug($data['title'])],
                [
                    'author_id' => $data['author']->id,
                    'magazine_issue_id' => $data['issue'] ? $issueModels[$data['issue']]->id : null,
                    'title' => $data['title'],
                    'content' => fake()->paragraphs(4, true),
                    'status' => $data['status'],
                    'published_at' => $data['status'] === ContentStatus::Yayinda ? now()->subDays(random_int(1, 60)) : null,
                ]
            );

            $articleModels[$data['title']] = $article;

            $article->categories()->syncWithoutDetaching([$categories[$data['category']]->id]);

            if ($data['status'] === ContentStatus::Gonderildi) {
                $article->reviews()->firstOrCreate([
                    'reviewer_id' => $data['author']->id,
                    'action' => 'gonderildi',
                ], [
                    'note' => 'Yazar tarafından Dergi Editörüne gönderildi.',
                ]);
            }

            if ($data['status'] === ContentStatus::RevizyonIstendi && $admin) {
                $article->reviews()->firstOrCreate([
                    'reviewer_id' => $admin->id,
                    'action' => 'revizyon_istendi',
                ], [
                    'note' => 'Kaynakça eksik, lütfen ekleyin.',
                ]);
            }
        }

        // --- Bildirimler (header'daki zil ikonunun altyapısı) ---
        // Yukarıdaki revizyon/onay kayıtlarının bir kısmı için gerçek bildirim de
        // gönderiliyor — böylece Yazar/Dergi Editörü hesaplarıyla girişte zil dolu
        // görünüyor. notifyOnce() aynı içerik+tip için seeder tekrar çalıştırıldığında
        // bildirimin çoğalmasını engelliyor (idempotent).
        $this->notifyOnce($author1, new ContentRevisionRequested(
            $bookModels['Kayıp Zamanın Şiirleri'],
            'Şiir başlıkları eksik, lütfen tamamlayın.'
        ));
        $this->notifyOnce($author2, new ContentRevisionRequested(
            $bookModels['Medeniyetin Ayak İzleri'],
            'Kapak görseli eksik, lütfen ekleyip tekrar gönderin.'
        ));
        $this->notifyOnce($author2, new ContentRevisionRequested(
            $articleModels['Kayıp Uygarlıklar'],
            'Kaynakça eksik, lütfen ekleyin.'
        ));
        $this->notifyOnce($editor, new ContentRevisionRequested(
            $issueModels['Matematik Dergisi - Sayı 12'],
            'Kapak görseli ve içindekiler eksik, lütfen tamamlayın.'
        ));
        $this->notifyOnce($author2, new ContentPublished($bookModels['Sislerin Ardındaki Fener']));
        $this->notifyOnce($author1, new ContentPublished($articleModels['Evrenin Yaşı ve Genişlemesi']));

        // --- Bölümler (Okuma Modu demo içeriği) ---
        // 'Sislerin Ardındaki Fener' reader tarafından zaten satın alınmış (aşağıda) — kilidi açık okunabilir.
        // 'Kökler ve Kanatlar' satın alınmamış, ücretli — okuma sayfasında kilitli görünmeli.
        $chapterSets = [
            'Sislerin Ardındaki Fener' => [
                ['title' => 'Uyanış', 'content' => fake()->paragraphs(6, true)],
                ['title' => 'Sisin İçinde', 'content' => fake()->paragraphs(6, true)],
                ['title' => 'Fenerin Işığı', 'content' => fake()->paragraphs(6, true)],
            ],
            'Kökler ve Kanatlar' => [
                ['title' => 'İlk Dize', 'content' => fake()->paragraphs(4, true)],
                ['title' => 'Rüzgârın Sesi', 'content' => fake()->paragraphs(4, true)],
            ],
        ];

        foreach ($chapterSets as $title => $chapters) {
            $book = $bookModels[$title];
            foreach ($chapters as $index => $data) {
                Chapter::firstOrCreate(
                    ['book_id' => $book->id, 'order' => $index + 1],
                    ['title' => $data['title'], 'content' => $data['content']]
                );
            }
        }

        // --- Sözlük (Faz G3): yayındaki sözlük + başka bir kitapta sözlüğe bağlı kelimeler ---
        $this->call(DictionaryDemoSeeder::class);

        // --- Okur: Favoriler / Okuma Listesi / Notlar / Satın Alımlar ---
        if ($reader) {
            $sisler = $bookModels['Sislerin Ardındaki Fener'];
            $kokler = $bookModels['Kökler ve Kanatlar'];

            $reader->favorites()->firstOrCreate([
                'favoritable_type' => Book::class,
                'favoritable_id' => $sisler->id,
            ]);
            $reader->favorites()->firstOrCreate([
                'favoritable_type' => Book::class,
                'favoritable_id' => $kokler->id,
            ]);

            $reader->readingListItems()->firstOrCreate([
                'readable_type' => Book::class,
                'readable_id' => $sisler->id,
            ], [
                'status' => ReadingStatus::Listede,
            ]);
            $reader->readingListItems()->firstOrCreate([
                'readable_type' => Book::class,
                'readable_id' => $kokler->id,
            ], [
                'status' => ReadingStatus::Tamamlandi,
                'completed_at' => now()->subDays(5),
            ]);

            // Faz H5: defter başlıklı, zengin metinli bir belge.
            $reader->notes()->firstOrCreate([
                'type' => NoteType::Defter,
                'title' => 'Okuma günlüğüm',
            ], [
                'content' => '<p>Bugün güzel bir gün, yeni bir kitaba başlamalıyım.</p>',
            ]);
            $reader->notes()->firstOrCreate([
                'type' => NoteType::Not,
                'noteable_type' => Book::class,
                'noteable_id' => $sisler->id,
            ], [
                'content' => 'Bu kitaptaki karakter gelişimi çok başarılı.',
            ]);
            $reader->notes()->firstOrCreate([
                'type' => NoteType::Alinti,
                'noteable_type' => Book::class,
                'noteable_id' => $kokler->id,
            ], [
                'content' => 'Kökleri olmayan kanatlar, sadece rüzgarda savrulur.',
                'location' => 'Sayfa 12',
            ]);

            $reader->purchases()->firstOrCreate([
                'book_id' => $sisler->id,
            ], [
                'amount' => $sisler->price,
                'purchased_at' => now()->subDays(3),
                'payment_status' => 'completed',
            ]);
        }

        // Dolu içerikli kitaplar ve dergiler + okurun bu eserlerdeki işaretleri, defterleri (2026-09-29).
        $this->call(LibraryDemoSeeder::class);

        // Yeni yayın akışı (Faz I2): iki sorumluya farklı aşamalarda kitaplar.
        $this->seedEditorialWorkflow($author1, $author2, $admin, $categories, $bookModels);

        // Faz I3: 3 seviyeli kategoriler + Kitap Bilgilerini Düzenle alanları.
        $this->seedCategoryTreeAndDetails($categories, $bookModels);
        // Faz I4: düzeltme önerileri, sürümler, yazışmalar (ek dosyalı), görüşmeler.
        $this->seedEditorialReview($admin);

        $this->command?->info('Demo içerik oluşturuldu: '.count($categories).' kategori, '.count($books).' kitap, '.count($issues).' dergi sayısı, '.count($articles).' makale.');
    }

    /**
     * Faz I2 demo: Süper Admin'in Kitaplar sayfası (3 başlık, aşamalar, sorumlular, tarihler) ve
     * sorumluların İnceleme Kuyruğu / Sorumlu Olduğum Eserler sayfaları dolu görünsün. İdempotent:
     * kitaplar slug'la firstOrCreate; atama ve geçmiş yalnız kitabın henüz sorumlusu yokken yazılır
     * (tekrar çalıştırmak atamaları ve tarihleri değiştirmez).
     *
     * @param  \Illuminate\Support\Collection<string, Category>  $categories
     * @param  array<string, Book>  $bookModels
     */
    private function seedEditorialWorkflow(User $author1, User $author2, ?User $admin, $categories, array $bookModels): void
    {
        $selin = User::where('email', 'sorumlu@evrenkent.test')->first();
        $kerem = User::where('email', 'sorumlu2@evrenkent.test')->first();

        if (! $selin || ! $kerem) {
            return;
        }

        $day = fn (int $offset) => now()->startOfDay()->addDays($offset);

        // [başlık, alt başlık, yazar, kategori, durum, aşama, sorumlu, atanalı kaç gün, inceleme, hazır, yayın, son olay]
        $works = [
            ['Karanlık Madde ve İnsan', 'Evreni anlamak, kendimizi anlamaktır', $author2, 'Bilim Kurgu', ContentStatus::Incelemede, ReviewStage::EditoryalSurec, $selin, 2, 12, 30, 95, 'atandi'],
            ['İklim, Ekonomi ve Gelecek', 'Sürdürülebilir bir dünya mümkün mü?', $author2, 'Deneme', ContentStatus::Incelemede, ReviewStage::YenidenInceleme, $selin, 20, 3, 18, 80, 'yeniden'],
            ['Zihin ve Evren', 'Bilinç, fizik ve anlam üzerine denemeler', $author1, 'Deneme', ContentStatus::RevizyonIstendi, ReviewStage::Revizyonda, $selin, 15, 6, 25, 88, 'revizyon'],
            ['Yapay Zekâ ve Toplum', 'Fırsatlar, riskler ve gelecek', $author1, 'Bilim Kurgu', ContentStatus::Onaylandi, ReviewStage::YayinaHazir, $selin, 40, -20, -5, 45, 'onay'],
            ['Doğu Akdeniz\'in Jeopolitiği', 'Bölgesel güç dengeleri üzerine', $author2, 'Tarih', ContentStatus::Incelemede, ReviewStage::EditoryalSurec, $kerem, 9, -2, 16, 70, 'atandi'],
            ['Felsefede Özgürlük', 'Antik Çağ\'dan günümüze', $author1, 'Deneme', ContentStatus::Incelemede, ReviewStage::NihaiOnayda, $kerem, 25, -6, 10, 75, 'nihai'],
            ['Medeniyet ve İnanç', 'Tarihsel bir değerlendirme', $author2, 'Tarih', ContentStatus::Incelemede, ReviewStage::EditoryalSurec, $kerem, 1, 14, 35, 110, 'atandi'],
        ];

        foreach ($works as [$title, $subtitle, $author, $category, $status, $stage, $assignee, $assignedAgo, $reviewDue, $readyDue, $publishIn, $event]) {
            $book = Book::firstOrCreate(
                ['slug' => Str::slug($title)],
                [
                    'author_id' => $author->id,
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'description' => fake()->paragraphs(3, true),
                    'price' => 0,
                    'status' => ContentStatus::Taslak,
                ]
            );
            $book->categories()->syncWithoutDetaching([$categories[$category]->id]);

            foreach ([['Giriş', 5], ['Birinci Bölüm', 7], ['İkinci Bölüm', 7]] as $i => [$chapterTitle, $paragraphs]) {
                Chapter::firstOrCreate(
                    ['book_id' => $book->id, 'order' => $i + 1],
                    ['title' => $chapterTitle, 'content' => collect(fake()->paragraphs($paragraphs))->map(fn ($p) => "<p>{$p}</p>")->implode('')]
                );
            }

            if ($book->assignee_id !== null) {
                continue;
            }

            $assignedAt = now()->subDays($assignedAgo)->setTime(10, 15);
            $book->reviews()->forceCreate(['reviewer_id' => $author->id, 'action' => 'gonderildi', 'note' => 'Yazar tarafından yayınevine gönderildi.', 'created_at' => $assignedAt->copy()->subDays(2), 'updated_at' => $assignedAt->copy()->subDays(2)]);
            $book->editorialAssignments()->create(['user_id' => $assignee->id, 'assigned_by' => $admin?->id, 'assigned_at' => $assignedAt]);
            $book->reviews()->forceCreate(['reviewer_id' => $admin?->id, 'action' => 'atandi', 'note' => 'Sorumlu: '.$assignee->name, 'created_at' => $assignedAt, 'updated_at' => $assignedAt]);

            $later = $assignedAt->copy()->addDays(max(1, intdiv($assignedAgo, 2)));
            $followUps = match ($event) {
                'revizyon' => [[$assignee, 'revizyon_istendi', 'Üçüncü bölümdeki kaynaklandırmayı tamamlayın; şekil açıklamalarını genişletin.']],
                'yeniden' => [[$assignee, 'revizyon_istendi', 'Ek tabloların kaynaklarını ekleyin.'], [$author, 'gonderildi', 'Yazar düzeltip yeniden gönderdi; sorumluya döndü.']],
                'nihai' => [[$assignee, 'nihai_onaya_gonderildi', 'Tüm düzeltmeler yapıldı, gömülü belgeler test edildi.']],
                'onay' => [[$assignee, 'nihai_onaya_gonderildi', null], [$admin, 'onaylandi', 'Yayın tarihi: '.$day($publishIn)->format('d.m.Y H:i')]],
                default => [],
            };
            foreach ($followUps as $i => [$by, $action, $note]) {
                $at = $later->copy()->addHours($i * 26);
                $book->reviews()->forceCreate(['reviewer_id' => $by?->id, 'action' => $action, 'note' => $note, 'created_at' => $at, 'updated_at' => $at]);
            }

            $book->forceFill([
                'status' => $status,
                'review_stage' => $stage,
                'assignee_id' => $assignee->id,
                'assigned_at' => $assignedAt,
                'editorial_review_due_at' => $day($reviewDue),
                'ready_due_at' => $day($readyDue),
                'scheduled_publish_at' => $day($publishIn),
                'publication_planned_at' => $assignedAt,
                'price' => $status === ContentStatus::Onaylandi ? 185 : 0,
            ])->save();
        }

        // Yayınlanmış bir eser (Sorumlu Olduğum Eserler › Yayınlanmış) ve atanmamış ilk değerlendirmeler
        // (Zamanın İzinde, Uzak Diyarlar — yukarıda "Gönderildi") Süper Admin'in listesinde kalır.
        $published = $bookModels['Yıldızların Altında'] ?? null;
        if ($published && $published->assignee_id === null) {
            $at = ($published->published_at ?? now())->copy()->subDays(30);
            $published->editorialAssignments()->create(['user_id' => $selin->id, 'assigned_by' => $admin?->id, 'assigned_at' => $at]);
            $published->forceFill(['assignee_id' => $selin->id, 'assigned_at' => $at])->saveQuietly();
        }
    }

    /**
     * Faz I4 demo — idempotent (her parça yalnız o eserde henüz yoksa yazılır):
     *  - Karanlık Madde ve İnsan: 2 taslak öneri, yazar ↔ sorumlu yazışması (PDF ekli), yaklaşan Zoom görüşmesi.
     *  - Zihin ve Evren: yazara iletilmiş 3 öneri (biri çözüldü, yanıtlı), yapılmış görüşme + not, 1 sürüm.
     *  - İklim, Ekonomi ve Gelecek: 2 sürüm (fark gösterilsin), çözülmüş öneri, yazışma.
     *  - Felsefede Özgürlük: sorumlu ↔ Süper Admin iç yazışması.
     */
    private function seedEditorialReview(?User $admin): void
    {
        $find = fn (string $title) => Book::where('slug', Str::slug($title))->with(['assignee', 'author', 'chapters'])->first();
        $dark = $find('Karanlık Madde ve İnsan');
        $mind = $find('Zihin ve Evren');
        $climate = $find('İklim, Ekonomi ve Gelecek');
        $freedom = $find('Felsefede Özgürlük');

        // Bölümdeki bir cümleyi seçilmiş gibi bul: [bölüm sırası, cümle, başlangıç].
        $pick = function (Book $book, int $order, int $paragraph) {
            $chapter = $book->chapters->firstWhere('order', $order);
            $paragraphs = \App\Support\Revisions::lines((string) $chapter?->content);
            if (! isset($paragraphs[$paragraph])) {
                return null;
            }
            $offset = 0;
            for ($i = 0; $i < $paragraph; $i++) {
                $offset += mb_strlen($paragraphs[$i]) + 1;
            }
            $sentence = preg_split('/(?<=\.)\s+/', $paragraphs[$paragraph])[0];

            return [$chapter, $sentence, $offset];
        };
        $suggest = function (Book $book, int $order, int $paragraph, string $kind, string $status, ?string $explanation, ?string $reply = null, string $page = '') use ($pick) {
            $found = $pick($book, $order, $paragraph);
            if (! $found) {
                return;
            }
            [$chapter, $sentence, $offset] = $found;
            $words = explode(' ', rtrim($sentence, '.'));
            $suggested = $kind === 'duzeltme' ? implode(' ', array_reverse(array_slice($words, -2))).' '.implode(' ', array_slice($words, 0, -2)).'.' : null;
            $book->suggestions()->create([
                'user_id' => $book->assignee_id,
                'kind' => $kind,
                'status' => $status,
                'quote' => $sentence,
                'anchor' => ['chapter' => $chapter->order, 'start' => $offset, 'end' => $offset + mb_strlen($sentence), 'prefix' => '', 'suffix' => ''],
                'chapter_order' => $chapter->order,
                'chapter_title' => $chapter->title,
                // Sayfa numarası okuma sayfasında dizgiden hesaplanır; demo kayıtta uydurulmaz.
                'page' => null,
                'suggested_text' => $suggested ? ucfirst(mb_strtolower($suggested)) : null,
                'explanation' => $explanation,
                'sent_at' => $status !== 'taslak' ? now()->subDays(3) : null,
                'author_reply' => $reply,
                'replied_at' => $reply ? now()->subDays(2) : null,
                'resolved_at' => $status === 'cozuldu' ? now()->subDays(2) : null,
                'resolved_by' => $status === 'cozuldu' ? $book->author_id : null,
            ]);
        };
        $message = function (Book $book, User $from, string $body, \Illuminate\Support\Carbon $at, string $channel = 'yazar', array $attachment = []) {
            $book->messages()->forceCreate(['user_id' => $from->id, 'body' => $body, 'channel' => $channel, 'created_at' => $at, 'updated_at' => $at] + $attachment);
        };

        if ($dark?->assignee) {
            if (! $dark->suggestions()->exists()) {
                $suggest($dark, 2, 0, 'duzeltme', 'taslak', 'Cümlenin öğe dizilişi okumayı zorlaştırıyor; yüklemi sona almak daha akıcı olur.', null, '5');
                $suggest($dark, 2, 2, 'yorum', 'taslak', 'Bu iddia için bir kaynak gösterilebilir mi?', null, '6');
            }
            if (! $dark->messages()->exists()) {
                $path = 'yazismalar/kitap-'.$dark->id.'/karanlik-madde-rev2.pdf';
                $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
                \Illuminate\Support\Facades\Storage::disk(config('filesystems.documents_disk'))->put($path, $pdf);
                $base = now()->subDays(1)->setTime(10, 24);
                $message($dark, $dark->author, "Merhaba,\nGönderdiğiniz notları inceledim. Üçüncü bölümdeki kaynaklandırmayı güncelleyebilirim. Başka dikkat etmemi istediğiniz bir nokta var mı?", $base);
                $message($dark, $dark->assignee, "Merhaba,\nTeşekkürler. Belirttiğimiz kaynakları eklemeniz yeterli olacak. Ayrıca ikinci bölümdeki şeklin açıklamasını biraz daha ayrıntılandırabilir misiniz?", $base->copy()->addMinutes(39));
                $message($dark, $dark->author, "Talep ettiğiniz düzenlemeleri tamamladım. Güncellenmiş dosyayı ekte paylaşıyorum.", now()->subHours(3), 'yazar', [
                    'attachment_path' => $path, 'attachment_name' => 'KaranlikMaddeveInsan_rev2.pdf', 'attachment_size' => strlen($pdf), 'attachment_mime' => 'application/pdf',
                ]);
            }
            if (! $dark->meetings()->exists()) {
                $meeting = $dark->meetings()->create([
                    'organizer_id' => $dark->assignee_id,
                    'title' => 'Editoryal görüşme — ikinci bölüm',
                    'starts_at' => now()->addDays(3)->setTime(14, 0),
                    'duration_minutes' => 45,
                    'join_url' => 'https://zoom.us/j/1234567890',
                    'agenda' => "İkinci bölümdeki kaynaklar\nŞekil açıklamaları",
                ]);
                $meeting->participants()->sync([$dark->author_id]);
            }
        }

        if ($mind?->assignee) {
            if (! $mind->suggestions()->exists()) {
                $suggest($mind, 1, 0, 'duzeltme', 'acik', 'Yüklemle özne uyumu: tekil özneye tekil yüklem.', null, '2');
                $suggest($mind, 2, 1, 'yorum', 'acik', 'Bu paragraf biraz daha açılabilir.', null, '4');
                $suggest($mind, 3, 0, 'duzeltme', 'cozuldu', 'Terim tutarlılığı açısından.', 'Düzelttim, teşekkürler.', '7');
            }
            if (! $mind->revisions()->exists()) {
                \App\Support\Revisions::snapshot($mind, $mind->author);
            }
            if (! $mind->meetings()->exists()) {
                $meeting = $mind->meetings()->create([
                    'organizer_id' => $mind->assignee_id,
                    'title' => 'Revizyon görüşmesi',
                    'starts_at' => now()->subDays(4)->setTime(11, 0),
                    'duration_minutes' => 30,
                    'join_url' => 'https://zoom.us/j/9876543210',
                    'agenda' => 'Kaynaklandırma ve şekil açıklamaları',
                    'notes' => 'Yazar üçüncü bölümdeki kaynakları bir hafta içinde ekleyecek; şekil açıklamaları genişletilecek.',
                    'status' => 'yapildi',
                ]);
                $meeting->participants()->sync([$mind->author_id]);
            }
            if (! $mind->messages()->exists()) {
                $message($mind, $mind->author, 'Toplantı için perşembe öğleden sonra uygunum.', now()->subDays(6)->setTime(16, 5));
                $message($mind, $mind->assignee, 'Görüşme notlarını eser sayfasına ekledim. Önerileri detay sayfanızda görebilirsiniz.', now()->subDays(4)->setTime(12, 10));
            }
        }

        if ($climate?->assignee && $climate->revisions()->count() < 2) {
            $current = $climate->chapters->sortBy('order')->values();
            $old = $current->map(function ($chapter, $i) {
                $paragraphs = \App\Support\Revisions::lines((string) $chapter->content);
                if ($i === 1) {
                    array_pop($paragraphs);
                    $paragraphs[0] = 'Bu bölümün ilk taslağında kaynaklar henüz eklenmemişti.';
                }

                return ['order' => (int) $chapter->order, 'title' => $chapter->title, 'content' => collect($paragraphs)->map(fn ($p) => '<p>'.e($p).'</p>')->implode('')];
            })->all();
            $climate->revisions()->delete();
            $climate->revisions()->forceCreate(['number' => 1, 'submitted_by' => $climate->author_id, 'snapshot' => $old, 'created_at' => now()->subDays(12), 'updated_at' => now()->subDays(12)]);
            \App\Support\Revisions::snapshot($climate, $climate->author);
            if (! $climate->suggestions()->exists()) {
                $suggest($climate, 2, 0, 'yorum', 'cozuldu', 'Ek tabloların kaynaklarını ekleyin.', 'Kaynakları ekledim.', '3');
            }
            if (! $climate->messages()->exists()) {
                $message($climate, $climate->author, 'Ek tabloyu da ekledim, yeniden gönderdim.', now()->subDays(2)->setTime(9, 40));
            }
        }

        // Atanmış diğer demo eserlerin de ilk gönderim sürümü olsun (eser sayfasındaki "Sürümler").
        Book::whereNotNull('assignee_id')->whereDoesntHave('revisions')->get()
            ->each(fn (Book $book) => \App\Support\Revisions::snapshot($book, $book->author));

        if ($freedom?->assignee && $admin && ! $freedom->messages()->where('channel', 'ic')->exists()) {
            $message($freedom, $freedom->assignee, 'Nihai onaya gönderdim; gömülü belgelerin hepsi test edildi. Yayın tarihi için bir değişiklik öngörmüyorum.', now()->subDays(1)->setTime(15, 30), 'ic');
        }
    }

    /**
     * Bir bildirimi sadece aynı alıcıya, aynı içerik+tip için daha önce gönderilmediyse
     * yollar — seeder tekrar çalıştırıldığında bildirimlerin çoğalmasını engeller.
     */
    /**
     * Faz I3 demo: mevcut düz kategoriler kök kalır; altlarına birkaç 2. ve 3. seviye kategori, ayrıca
     * görseldeki "Bilim" dalı. İdempotent (slug'la firstOrCreate, bağlar syncWithoutDetaching).
     *
     * @param  \Illuminate\Support\Collection<string, Category>  $categories
     * @param  array<string, Book>  $bookModels
     */
    private function seedCategoryTreeAndDetails($categories, array $bookModels): void
    {
        $node = function (string $name, ?Category $parent, int $position, ?string $description = null): Category {
            return Category::firstOrCreate(['slug' => Str::slug(($parent ? $parent->slug.'-' : '').$name)], [
                'name' => $name,
                'parent_id' => $parent?->id,
                'level' => $parent ? $parent->level + 1 : 1,
                'position' => $position,
                'description' => $description,
            ]);
        };

        $tarih = $categories['Tarih'];
        $osmanli = $node('Osmanlı Tarihi', $tarih, 1, 'Osmanlı Devleti’nin siyasi, sosyal ve kültürel tarihi üzerine eserler.');
        $node('Dünya Tarihi', $tarih, 2);
        $node('Klasik Dönem', $osmanli, 1);
        $node('Modernleşme', $osmanli, 2);

        $roman = $categories['Roman'];
        $node('Tarihî Roman', $roman, 1);
        $node('Polisiye', $roman, 2);

        $bilim = $node('Bilim', null, 10, 'Doğa bilimleri, astronomi ve bilim tarihi.');
        $astronomi = $node('Astronomi', $bilim, 1, 'Gök cisimleri, evrenin yapısı ve gözlem.');
        $node('Fizik', $bilim, 2);
        $node('Bilim Tarihi', $bilim, 3);
        $node('Kozmoloji', $astronomi, 1);
        $gunes = $node('Güneş Sistemi', $astronomi, 2, 'Gezegenler, uydular, küçük gök cisimleri ve ilgili konular hakkında eserler.');
        $node('Yıldızlar', $astronomi, 3);

        if (isset($bookModels['Toprağın Hafızası'])) {
            $bookModels['Toprağın Hafızası']->categories()->syncWithoutDetaching([$osmanli->id]);
        }
        if (isset($bookModels['Karanlığın Ötesinde'])) {
            $bookModels['Karanlığın Ötesinde']->categories()->syncWithoutDetaching([$gunes->id]);
        }

        // Bir yayınlanmış kitabın künye/tanıtım alanları dolu görünsün (yalnız boşsa).
        $book = $bookModels['Sislerin Ardındaki Fener'] ?? null;
        if ($book && ! $book->isbn) {
            $book->update([
                'language' => 'tr', 'isbn' => '978-625-00-0001-7', 'publication_type' => 'ilk_baski',
                'edition_number' => 1, 'publication_year' => 2026, 'print_language' => 'tr', 'format' => 'e_kitap',
                'keywords' => ['Deniz', 'Fener', 'Hafıza'], 'target_audiences' => ['Genel Okur'],
                'back_cover_text' => 'Sisli bir kıyıda, yıllardır yanmayan bir fenerin sırrı.',
                'short_summary' => 'Bir fener bekçisinin kızı, babasının bıraktığı defterlerin izini sürer.',
                'preview_enabled' => true, 'preview_page_count' => 10,
            ]);
        }
    }

    private function notifyOnce(User $recipient, Notification $notification): void
    {
        $data = $notification->toArray($recipient);

        $alreadySent = $recipient->notifications()
            ->where('type', $notification::class)
            ->whereJsonContains('data->url', $data['url'])
            ->exists();

        if (! $alreadySent) {
            $recipient->notify($notification);
        }
    }
}
