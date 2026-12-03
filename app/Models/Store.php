<?php

namespace App\Models;

use App\Support\MediaEmbedParser;

use App\Support\HtmlCleaner;
use App\Support\PostAffiliateContent;
use App\Support\PublicImage;
use App\Support\Seo;
use App\Support\DynamicCouponContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Store extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'logo',
        'website',
        'affiliate_url',
        'redirect_to_affiliate',
        'description',
        'category_id',
        'sort_order',
        'show_on_stores',
        'stores_list_sort_order',
        'store_coupon_limit',
        'is_active',
        'is_pinned_home',
        'is_listed_ads',
        'home_pin_sort_order',
        'view_count',
    ];

    protected $casts = [
        'redirect_to_affiliate' => 'boolean',
        'is_active' => 'boolean',
        'is_pinned_home' => 'boolean',
        'is_listed_ads' => 'boolean',
        'show_on_stores' => 'boolean',
        'store_coupon_limit' => 'integer',
        'stores_list_sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Store $store) {
            if (empty($store->slug)) {
                $store->slug = Str::slug($store->name);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function clickDailies(): HasMany
    {
        return $this->hasMany(CouponClickDaily::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function keywordSet(): HasOne
    {
        return $this->hasOne(StoreKeywordSet::class);
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function incrementViews(): void
    {
        $this->increment('view_count');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePinnedHome(Builder $query): Builder
    {
        return $query->where('is_pinned_home', true);
    }

    public static function homeFeaturedQuery(int $limit = 12): Builder
    {
        return static::query()
            ->active()
            ->orderByDesc('is_pinned_home')
            ->orderByDesc('home_pin_sort_order')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($limit);
    }

    public function scopeVisibleOnStoresPage(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('show_on_stores'), true);
    }

    public static function publicCatalogQuery(): Builder
    {
        return static::query()
            ->active()
            ->visibleOnStoresPage()
            ->orderByDesc('stores_list_sort_order')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public function listingDescription(): ?string
    {
        $text = HtmlCleaner::plainText($this->description);

        return $text !== '' ? $text : null;
    }

    public function activeCouponsCount(): int
    {
        return $this->coupons()->valid()->count();
    }

    public function storeCouponLimit(): int
    {
        return max(1, (int) ($this->store_coupon_limit ?? 16));
    }

    public function publicStoreCouponsQuery(): Builder
    {
        return Coupon::query()
            ->where('store_id', $this->getKey())
            ->valid()
            ->where('show_on_store', true)
            ->orderByDesc('store_sort_order')
            ->orderByDesc('coupons_sort_order')
            ->orderByDesc('is_featured')
            ->latest();
    }

    public function renderedDescription(): string
    {
        $html = (string) ($this->description ?? '');

        if ($html === '') {
            return '';
        }

        return MediaEmbedParser::convert(
            HtmlCleaner::wrapTablesForScroll(
                HtmlCleaner::stripAffiliateNotices(
                    DynamicCouponContent::expand(
                        PostAffiliateContent::embed($html, $this),
                        $this,
                        null,
                        false
                    )
                )
            )
        );
    }

    public function visibleStoreCouponsCount(): int
    {
        return $this->publicStoreCouponsQuery()->count();
    }

    public function bestOfferLabel(): ?string
    {
        $coupons = $this->relationLoaded('coupons')
            ? $this->coupons
            : $this->publicStoreCouponsQuery()->get(['title', 'type', 'discount_type', 'discount_value']);

        $maxPercent = 0.0;
        $maxFixed = 0.0;
        $hasFreeShip = false;

        foreach ($coupons as $coupon) {
            $ticket = $coupon->ticketDisplay();

            $maxPercent = max($maxPercent, $ticket['percent']);
            $maxFixed = max($maxFixed, $ticket['fixed']);

            if ($ticket['kind'] === 'free_shipping') {
                $hasFreeShip = true;
            }
        }

        if ($maxPercent > 0) {
            return 'Up to '.(int) $maxPercent.'% off';
        }

        if ($maxFixed > 0) {
            return 'Up to $'.number_format($maxFixed, 0, '.', ',').' off';
        }

        if ($hasFreeShip) {
            return 'Free shipping';
        }

        return null;
    }

    public function domain(): ?string
    {
        if (! $this->website) {
            return null;
        }

        $host = parse_url($this->website, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./', '', strtolower($host)) : null;
    }

    public static function normalizeMerchantHost(?string $url): ?string
    {
        if (! filled($url)) {
            return null;
        }

        $url = trim($url);
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            $host = parse_url('https://'.$url, PHP_URL_HOST);
        }

        if (! is_string($host) || $host === '') {
            return null;
        }

        return preg_replace('/^www\./', '', strtolower($host));
    }

    /**
     * Find an existing store for the same merchant (by domain / affiliate host) for this user.
     * When several match, returns the most recently updated store.
     */
    public static function findForMerchantImport(
        int $userId,
        ?string $website,
        ?string $affiliateUrl,
        ?string $domain = null,
    ): ?self {
        $hosts = array_values(array_unique(array_filter([
            filled($domain) ? preg_replace('/^www\./', '', strtolower(trim($domain))) : null,
            self::normalizeMerchantHost($website),
            self::normalizeMerchantHost($affiliateUrl),
        ])));

        if ($hosts === []) {
            return null;
        }

        return self::query()
            ->ownedBy($userId)
            ->get()
            ->filter(function (self $store) use ($hosts): bool {
                $storeHosts = array_values(array_unique(array_filter([
                    $store->domain(),
                    self::normalizeMerchantHost($store->website),
                    self::normalizeMerchantHost($store->affiliate_url),
                ])));

                return $storeHosts !== [] && array_intersect($hosts, $storeHosts) !== [];
            })
            ->sortByDesc(fn (self $store) => $store->updated_at?->timestamp ?? 0)
            ->first();
    }

    public function reviewPostSlug(): string
    {
        return Str::slug($this->slug.'-review');
    }

    /** Affiliate tracking link — used when shoppers click through to the merchant. */
    public function shopUrl(): ?string
    {
        return $this->affiliate_url ?: $this->website;
    }

    /** href for store name / logo / chips: affiliate when set, else internal store page. */
    public function clickHref(): string
    {
        return $this->shopUrl() ?? route('stores.show', $this->slug);
    }

    public function clickOpensExternal(): bool
    {
        return filled($this->shopUrl());
    }

    /** Public store URL you enter in the website field. */
    public function publicWebsiteUrl(): ?string
    {
        return filled($this->website) ? $this->website : null;
    }

    public function publicWebsiteLabel(): ?string
    {
        if (! filled($this->website)) {
            return null;
        }

        $host = parse_url($this->website, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./', '', $host) : $this->website;
    }

    public function shopLinkLabel(): string
    {
        return $this->publicWebsiteLabel() ?? 'Shop at '.$this->name;
    }

    public function hasStoredLogo(): bool
    {
        return PublicImage::isStored($this->logo);
    }

    public function logoUrl(): ?string
    {
        if ($this->hasStoredLogo() && PublicImage::isValidImage($this->logo)) {
            return PublicImage::url($this->logo);
        }

        return null;
    }

    /**
     * Re-download logo to local storage (merchant URL, Clearbit, Google favicon, …).
     */
    public function ensureLogoStored(?string $primaryUrl = null): bool
    {
        if ($this->hasStoredLogo() && PublicImage::isValidImage($this->logo)) {
            return true;
        }

        $previous = $this->logo;

        if ($previous && PublicImage::isStored($previous)) {
            PublicImage::delete($previous);
        }

        $stored = PublicImage::ingestStoreLogo(
            $primaryUrl ?? (PublicImage::isRemote($previous) ? $previous : null),
            $this->domain(),
            $this->user_id ?? 0
        );

        if (! $stored) {
            $this->forceFill(['logo' => null])->saveQuietly();

            return false;
        }

        $this->forceFill(['logo' => $stored])->saveQuietly();

        return true;
    }

    /** @deprecated Only used internally; logos must be stored locally. */
    public function faviconUrl(): ?string
    {
        return null;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];

        return strtoupper(collect($words)->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
    }

    public function seoTitle(): string
    {
        return "{$this->name} Coupons & Promo Codes";
    }

    public function ogShareTitle(): string
    {
        return $this->name;
    }

    public function ogShareDescription(): string
    {
        $plain = HtmlCleaner::plainText($this->description);

        if (filled($plain)) {
            return Seo::description($plain);
        }

        return $this->seoDescription();
    }

    public function seoDescription(): string
    {
        $count = $this->visibleStoreCouponsCount();
        $base = HtmlCleaner::plainText($this->description)
            ?: "Browse {$count} {$this->name} coupon codes and discount deals. Updated daily on " . config('site.name') . '.';

        return Seo::description($base);
    }

    public function ogImageUrl(): ?string
    {
        return $this->logoUrl();
    }

    /**
     * @return array{name: string, image: ?string, description: string, coupon_count: int, category: ?string, website_label: ?string}
     */
    public function shareMeta(): array
    {
        return [
            'name' => $this->name,
            'image' => $this->ogImageUrl(),
            'description' => $this->seoDescription(),
            'coupon_count' => $this->visibleStoreCouponsCount(),
            'category' => $this->category?->name,
            'website_label' => $this->publicWebsiteLabel(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function structuredData(): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $this->seoTitle(),
            'url' => route('stores.show', $this->slug),
            'description' => $this->seoDescription(),
            'image' => $this->ogImageUrl() ? Seo::absoluteUrl($this->ogImageUrl()) : null,
            'about' => array_filter([
                '@type' => 'Organization',
                'name' => $this->name,
                'url' => $this->publicWebsiteUrl(),
                'logo' => $this->ogImageUrl() ? Seo::absoluteUrl($this->ogImageUrl()) : null,
                'category' => $this->category?->name,
            ], fn ($value) => filled($value)),
        ], fn ($value) => filled($value));
    }

    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => HtmlCleaner::normalizePlainText($value),
            set: fn (?string $value) => HtmlCleaner::normalizePlainText($value),
        );
    }
}
