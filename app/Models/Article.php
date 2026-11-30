<?php

namespace App\Models;

use App\Enums\ContentStatus;
use App\Models\Concerns\HasDocuments;
use App\Models\Concerns\HasRichContent;
use App\Models\Concerns\IsPublication;
use App\Models\Concerns\LogsStatusChanges;
use App\Support\WorkOutline;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

class Article extends Model
{
    use HasDocuments;

    /** @use HasFactory<ArticleFactory> */
    use HasFactory;

    use HasRichContent;
    use IsPublication;
    use LogsStatusChanges;

    protected function contentDocuments(): Collection
    {
        return $this->documents;
    }

    protected function renderContext(): array
    {
        return WorkOutline::for($this)->articleContext();
    }

    protected $fillable = [
        'author_id', 'magazine_issue_id', 'title', 'subtitle', 'slug', 'description', 'cover_image',
        'content', 'status', 'published_at', 'scheduled_publish_at', 'page_ratio', 'heading_numbering',
    ];

    protected function casts(): array
    {
        return [
            'heading_numbering' => 'boolean',
            'status' => ContentStatus::class,
            'published_at' => 'datetime',
            'scheduled_publish_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Makalenin sayfasının URL'i — Book::url() ile aynı isim/imza, panel
     * listelerinde noteable/favoritable gibi polymorphic ilişkilerde tip
     * kontrolü yapmadan tek tip `$item->url()` çağrılabilsin diye.
     */
    public function url(): string
    {
        return route('makaleler.show', $this);
    }

    /**
     * Makale sayfasını bu kullanıcı görebilir mi — yayındaysa herkes, değilse
     * sadece yazarı ve Süper Admin (önizleme). Hem makale sayfası hem not ekleme
     * aynı kuralı kullansın diye tek yerde (bkz. NoteController::store).
     */
    public function isVisibleTo(?User $user): bool
    {
        return $this->status === ContentStatus::Yayinda
            || ($user && $user->id === $this->author_id)
            || ($user && $user->hasRole('super_admin'));
    }

    public function magazineIssue(): BelongsTo
    {
        return $this->belongsTo(MagazineIssue::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_article');
    }

    public function reviews(): MorphMany
    {
        return $this->morphMany(ContentReview::class, 'reviewable');
    }

    public function favorites(): MorphMany
    {
        return $this->morphMany(Favorite::class, 'favoritable');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ContentStatus::Yayinda);
    }
}
