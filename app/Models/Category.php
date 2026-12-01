<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Kategori — 12.10.2026 revizesi Faz I3'ten beri 3 seviyeli ağaç (Platform Yönetimi › Kategoriler,
 * görsel 11.1): 1. Temel Kategoriler → 2. Seviye → 3. Seviye. Silme yerine pasifleştirme: pasif
 * kategori yeni seçimlerde görünmez, mevcut kitap/makale bağları korunur. Eski düz kategoriler kök.
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    public const MAX_LEVEL = 3;

    /** @var array<int, string> */
    public const LEVEL_LABELS = [1 => 'Temel Kategoriler', 2 => '2. Seviye Kategoriler', 3 => '3. Seviye Kategoriler'];

    protected $fillable = ['name', 'slug', 'parent_id', 'level', 'position', 'is_active', 'description', 'updated_by'];

    protected $attributes = ['level' => 1, 'position' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function books(): BelongsToMany
    {
        // Pivot tablo migration'da 'category_book' olarak oluşturuldu (Eloquent'in
        // alfabetik varsayılanı 'book_category' olurdu) — burada açıkça belirtiyoruz.
        return $this->belongsToMany(Book::class, 'category_book');
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'category_article');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('name');
    }

    /** Kökten bu kategoriye kadar ad yolu: "Bilim › Astronomi › Güneş Sistemi". */
    public function path(string $separator = ' › '): string
    {
        $names = [$this->name];
        $node = $this;
        $guard = 0;

        while ($node->parent_id && $guard++ < self::MAX_LEVEL) {
            $node = $node->relationLoaded('parent') ? $node->parent : $node->parent()->first();
            if (! $node) {
                break;
            }
            array_unshift($names, $node->name);
        }

        return implode($separator, $names);
    }

    /** Kendisi + tüm alt kategorilerinin id'leri (katalog filtresi alt ağacı kapsasın diye). */
    public function subtreeIds(): array
    {
        $ids = [$this->id];
        $frontier = [$this->id];

        for ($depth = $this->level; $depth < self::MAX_LEVEL && $frontier; $depth++) {
            $frontier = self::whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = array_merge($ids, $frontier);
        }

        return $ids;
    }

    /** Alt kategori eklenebilir mi (3. seviyenin altı yok). */
    public function canHaveChildren(): bool
    {
        return $this->level < self::MAX_LEVEL;
    }

    /**
     * Ağacın tamamı, sıralı ve düz liste olarak (ebeveyn hemen önce gelir) — kitap formundaki
     * seçici ve filtre açılır listeleri için. $includeIds: pasif olsa da gösterilecekler (kitaba
     * zaten bağlı olanlar).
     *
     * @param  list<int>  $includeIds
     * @return Collection<int, Category>
     */
    public static function tree(bool $activeOnly = true, array $includeIds = []): Collection
    {
        $all = self::query()->ordered()->get();
        $byParent = $all->groupBy(fn (Category $c) => (int) $c->parent_id);
        $out = new Collection;

        $walk = function (int $parentId, bool $parentVisible) use (&$walk, $byParent, $out, $activeOnly, $includeIds) {
            foreach ($byParent->get($parentId, []) as $category) {
                $visible = $parentVisible && (! $activeOnly || $category->is_active || in_array($category->id, $includeIds, true));
                // Pasif bir dalın altındaki bağlı kategori de görünsün (bağ kopmasın).
                if ($visible || in_array($category->id, $includeIds, true)) {
                    $out->push($category);
                }
                $walk($category->id, $visible);
            }
        };
        $walk(0, true);

        // Ebeveynleri yükle (path() sorgusuz çalışsın).
        $index = $all->keyBy('id');
        $all->each(fn (Category $c) => $c->setRelation('parent', $c->parent_id ? $index->get($c->parent_id) : null));

        return $out;
    }

    /** Ad'dan benzersiz slug üretir (alt kategoriler başka dallardaki adlarla çakışabilir). */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'kategori';
        $slug = $base;
        $i = 2;

        while (self::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
