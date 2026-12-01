<?php

namespace App\Support;

/**
 * Kitap Bilgilerini Düzenle (12.10.2026 revizesi, Faz I3) sekmelerindeki seçim listeleri ve
 * sekme tanımları — form, doğrulama ve testler aynı listeyi kullansın diye tek yerde.
 */
class BookDetails
{
    /**
     * Sekmeler (görsel 3.1.1–3.1.5): anahtar => [başlık, açıklama, ikon]. Anahtar URL'de ?sekme=.
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const TABS = [
        'temel' => ['Temel Bilgiler', 'Kitap adı, alt başlık, yazar, dil ve kategori', 'book-open'],
        'tanitim' => ['Tanıtım Bilgileri', 'Kitap açıklaması ve anahtar kelimeler', 'document-text'],
        'kapak' => ['Kapak ve Ön Okuma', 'Kitap kapağı ve ön okuma ayarları', 'photo'],
        'yayin' => ['Yayın Bilgileri', 'ISBN, edisyon, sayfa sayısı ve yasal bilgiler', 'newspaper'],
        'fiyat' => ['Fiyatlandırma', 'Satış fiyatı ve Premium indirimi', 'tag'],
    ];

    /**
     * Doğrulama hatası olan alan → hangi sekmede (hata olan sekme açılsın diye).
     *
     * @var array<string, string>
     */
    public const FIELD_TABS = [
        'kind' => 'temel', 'title' => 'temel', 'subtitle' => 'temel', 'language' => 'temel', 'series' => 'temel',
        'author_id' => 'temel', 'co_authors' => 'temel', 'slug' => 'temel', 'categories' => 'temel',
        'short_summary' => 'temel',
        'description' => 'tanitim', 'back_cover_text' => 'tanitim', 'keywords' => 'tanitim',
        'target_audiences' => 'tanitim', 'promo_video_url' => 'tanitim', 'average_rating' => 'tanitim',
        'review_count' => 'tanitim', 'map_count' => 'tanitim', 'author_note_count' => 'tanitim',
        'source_count' => 'tanitim', 'is_editors_pick' => 'tanitim',
        'cover_image' => 'kapak', 'preview_enabled' => 'kapak', 'preview_page_count' => 'kapak',
        'isbn' => 'yayin', 'publication_type' => 'yayin', 'edition_number' => 'yayin', 'publication_year' => 'yayin',
        'page_count' => 'yayin', 'print_language' => 'yayin', 'format' => 'yayin', 'original_language' => 'yayin',
        'dimensions' => 'yayin', 'translator' => 'yayin', 'publication_notes' => 'yayin', 'published_at' => 'yayin',
        'editorial_review_due_at' => 'yayin', 'ready_due_at' => 'yayin', 'scheduled_publish_at' => 'yayin',
        'price' => 'fiyat', 'discount_price' => 'fiyat', 'discount_ends_at' => 'fiyat', 'is_free' => 'fiyat',
        'premium_discount_mode' => 'fiyat', 'premium_discount_percent' => 'fiyat', 'is_on_sale' => 'fiyat',
        'sales_closed_reason' => 'fiyat',
    ];

    /** @var array<string, string> */
    public const LANGUAGES = [
        'tr' => 'Türkçe', 'en' => 'İngilizce', 'de' => 'Almanca', 'fr' => 'Fransızca', 'ar' => 'Arapça',
        'fa' => 'Farsça', 'ru' => 'Rusça', 'es' => 'İspanyolca', 'it' => 'İtalyanca', 'el' => 'Yunanca',
        'la' => 'Latince', 'ota' => 'Osmanlı Türkçesi',
    ];

    /** @var array<string, string> */
    public const PUBLICATION_TYPES = [
        'ilk_baski' => 'İlk Baskı',
        'yeni_baski' => 'Yeni Baskı',
        'gozden_gecirilmis' => 'Gözden Geçirilmiş Baskı',
        'genisletilmis' => 'Genişletilmiş Baskı',
        'ceviri' => 'Çeviri',
    ];

    /** @var array<string, string> */
    public const FORMATS = [
        'e_kitap' => 'E-kitap (dijital)',
        'basili' => 'Basılı',
        'e_kitap_basili' => 'E-kitap ve basılı',
    ];

    /** @var list<string> */
    public const AUDIENCES = ['Genel Okur', 'Öğrenci', 'Akademisyen', 'Profesyonel', 'Genç Okur', 'Çocuk'];

    /** Kitapta seçilebilecek özel premium indirim oranları (görsel 3.1.5: açılır liste). */
    public static function premiumPercentOptions(): array
    {
        return range(5, 90, 5);
    }

    public const PREMIUM_GLOBAL = 'global';

    public const PREMIUM_CUSTOM = 'custom';

    public const PREMIUM_OFF = 'off';

    /** Ön okuma sayfa sınırları (görsel 3.1.3: "1 ile 50 arasında"). */
    public const PREVIEW_MIN = 1;

    public const PREVIEW_MAX = 50;

    public static function tabForErrors(array $errorKeys): ?string
    {
        foreach ($errorKeys as $key) {
            $field = explode('.', $key)[0];
            if (isset(self::FIELD_TABS[$field])) {
                return self::FIELD_TABS[$field];
            }
        }

        return null;
    }
}
