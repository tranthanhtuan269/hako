<?php

namespace App\Models;

use App\Support\PublicImage;
use App\Support\AuthorProfile;
use App\Support\DynamicCouponContent;
use App\Support\HtmlCleaner;
use App\Support\PostAffiliateContent;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Post extends Model
{
    protected $fillable = [
        'user_id',
        'store_id',
        'title',
        'slug',
        'excerpt',
        'category',
        'tags',
        'content',
        'meta_title',
        'meta_description',
        'featured_image',
        'author_name',
        'published_at',
        'is_published',
        'is_pinned_home',
        'home_pin_sort_order',
        'view_count',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'is_published' => 'boolean',
        'is_pinned_home' => 'boolean',
        'tags' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Post $post) {
            if (empty($post->slug)) {
                $post->slug = Str::slug($post->title);
            }
        });

        static::saving(function (Post $post) {
            if ($post->user_id) {
                $user = $post->relationLoaded('user') ? $post->user : User::query()->find($post->user_id);

                if ($user) {
                    if (! $post->isDirty('author_name') || blank($post->author_name)) {
                        $post->author_name = $user->name;
                    }

                    $user->ensureAuthorSlug();
                }
            } elseif (blank($post->author_name)) {
                $post->author_name = config('site.default_author.name');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function resolveStore(): ?Store
    {
        if ($this->store_id) {
            $store = $this->relationLoaded('store')
                ? $this->store
                : $this->store()->first();

            return ($store && $store->is_active) ? $store : null;
        }

        if (! preg_match('#/stores/([a-z0-9\-]+)#i', (string) $this->content, $matches)) {
            return null;
        }

        return Store::query()->active()->where('slug', $matches[1])->first();
    }

    public function renderedContent(): string
    {
        $html = PostAffiliateContent::embed($this->content, $this->resolveStore());
        $html = DynamicCouponContent::expand($html, $this->resolveStore());

        return self::wrapTablesForMobile($html);
    }

    private static function wrapTablesForMobile(string $html): string
    {
        if ($html === '' || ! str_contains(strtolower($html), '<table')) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/<div class="article-table-scroll">\s*(<table\b[^>]*>.*?<\/table>)\s*<\/div>|(<table\b[^>]*>.*?<\/table>)/is',
            static function (array $matches): string {
                $table = $matches[1] !== '' ? $matches[1] : $matches[2];

                return '<div class="article-table-scroll">'.$table.'</div>';
            },
            $html
        ) ?: $html;
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where(function (Builder $q) {
                $q->whereNull('published_at')
                    ->orWhere('published_at', '<=', Carbon::now());
            });
    }

    public function scopePinnedHome(Builder $query): Builder
    {
        return $query->where('is_pinned_home', true);
    }

    public static function homeFeaturedQuery(int $limit = 6): Builder
    {
        return static::query()
            ->published()
            ->with('user')
            ->orderByDesc('is_pinned_home')
            ->orderByDesc('home_pin_sort_order')
            ->orderByDesc('published_at')
            ->limit($limit);
    }

    public static function stableReviewPostSlug(Store $store): string
    {
        $slug = $store->reviewPostSlug();
        $original = $slug;
        $i = 1;

        while (
            Post::query()
                ->where('slug', $slug)
                ->where(function (Builder $q) use ($store): void {
                    $q->whereNull('store_id')
                        ->orWhere('store_id', '!=', $store->id);
                })
                ->exists()
        ) {
            $slug = $original.'-'.$i++;
        }

        return $slug;
    }

    public function scopeForStore(Builder $query, Store $store): Builder
    {
        return $query->where(function (Builder $q) use ($store) {
            $q->where('store_id', $store->id)
                ->orWhere('content', 'like', '%/stores/'.$store->slug.'%');
        });
    }

    public function hasStoredFeaturedImage(): bool
    {
        return PublicImage::isStored($this->featured_image);
    }

    public function featuredImageUrl(): ?string
    {
        return PublicImage::url($this->featured_image);
    }

    public function seoTitle(): string
    {
        return $this->meta_title ?: $this->title;
    }

    public function ogShareTitle(): string
    {
        return $this->title;
    }

    public function ogShareDescription(): string
    {
        return $this->seoDescription();
    }

    public function ogImageUrl(): ?string
    {
        return $this->featuredImageUrl();
    }

    public function cardTitle(int $maxLength = 90): string
    {
        return static::normalizeTitle($this->title, $maxLength);
    }

    public static function normalizeTitle(string $title, int $maxLength = 90): string
    {
        $title = HtmlCleaner::decodeEntities($title);
        $title = preg_replace('/\s+/u', ' ', trim(str_replace(["\r\n", "\r", "\n"], ' ', $title)));

        return Str::limit($title, $maxLength, '…');
    }

    protected function title(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => HtmlCleaner::decodeEntities($value ?? ''),
            set: fn (?string $value) => HtmlCleaner::decodeEntities($value ?? ''),
        );
    }

    public function seoDescription(): string
    {
        if ($this->meta_description) {
            return $this->meta_description;
        }

        return Str::limit(strip_tags($this->excerpt ?: $this->content), 160);
    }

    public function readingTime(): int
    {
        $words = str_word_count(strip_tags($this->content));

        return max(1, (int) ceil($words / 200));
    }

    public function incrementViews(): void
    {
        $this->increment('view_count');
    }

    public function authorProfile(): AuthorProfile
    {
        return AuthorProfile::forPost($this);
    }
}
