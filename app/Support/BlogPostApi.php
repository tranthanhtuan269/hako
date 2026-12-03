<?php

namespace App\Support;

use App\Models\Post;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BlogPostApi
{
    private const CONTENT_MAX = 500_000;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validateCreate(array $input): array
    {
        return self::normalize(self::rules($input, true));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validateUpdate(array $input): array
    {
        return self::normalize(self::rules($input, false));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createFromApi(array $data): Post
    {
        $post = new Post;
        self::fillPost($post, $data, true);

        $post->slug = self::uniqueSlug(filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $post->title);

        $post->user_id = self::automationUserId();
        $post->save();

        return $post->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function updateFromApi(Post $post, array $data): Post
    {
        self::fillPost($post, $data, false);

        if (array_key_exists('slug', $data) && filled($data['slug'])) {
            $post->slug = self::uniqueSlug((string) $data['slug'], $post->id);
        }

        $post->save();

        return $post->fresh();
    }

    public static function postUrl(Post $post): string
    {
        return route('blog.show', $post->slug);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function fillPost(Post $post, array $data, bool $isCreate): void
    {
        foreach (['title', 'excerpt', 'meta_title', 'meta_description', 'category'] as $field) {
            if (array_key_exists($field, $data)) {
                $post->{$field} = $data[$field];
            }
        }

        if (array_key_exists('tags', $data)) {
            $post->tags = $data['tags'];
        }

        if (array_key_exists('content', $data)) {
            $content = HtmlCleaner::clean((string) $data['content']) ?? '';
            $post->content = PublicImage::localizeHtmlImages($content, 'posts/api') ?? $content;
        } elseif ($isCreate) {
            throw ValidationException::withMessages(['content' => 'Content is required.']);
        }

        if (array_key_exists('store_slug', $data)) {
            $post->store_id = self::resolveStoreId($data['store_slug']);
        }

        if (array_key_exists('status', $data)) {
            $published = $data['status'] === 'published';
            $post->is_published = $published;

            if ($published) {
                $post->published_at = $post->published_at ?? now();
            } elseif ($isCreate) {
                $post->published_at = null;
            }
        }

        if (array_key_exists('featured_image_url', $data)) {
            $post->featured_image = self::resolveFeaturedImage(
                $data['featured_image_url'],
                $post->featured_image
            );
        }

        if (blank($post->author_name)) {
            $post->author_name = config('site.default_author.name');
        }
    }

    private static function resolveFeaturedImage(?string $url, ?string $existing): ?string
    {
        if (! filled($url)) {
            return $existing;
        }

        if (! RemoteUrlGuard::isSafeHttpUrl($url)) {
            throw ValidationException::withMessages([
                'featured_image_url' => 'Featured image URL must be a public http(s) address.',
            ]);
        }

        if ($existing && PublicImage::isStored($existing) && $url !== $existing) {
            PublicImage::delete($existing);
        }

        $owner = (string) (self::automationUserId() ?? 'api');

        return PublicImage::storeBlogFeaturedFromRemote($url, $owner)
            ?? PublicImage::ingestRemote($url, "posts/{$owner}");
    }

    private static function resolveStoreId(?string $slug): ?int
    {
        if (! filled($slug)) {
            return null;
        }

        $store = Store::query()->active()->where('slug', $slug)->first();

        if ($store === null) {
            throw ValidationException::withMessages([
                'store_slug' => 'No active store matches this slug.',
            ]);
        }

        return (int) $store->id;
    }

    private static function automationUserId(): ?int
    {
        $adminId = User::query()->where('is_admin', true)->orderBy('id')->value('id');

        if ($adminId) {
            return (int) $adminId;
        }

        $fallback = User::query()->orderBy('id')->value('id');

        return $fallback ? (int) $fallback : null;
    }

    private static function uniqueSlug(string $slugOrTitle, ?int $ignoreId = null): string
    {
        $slug = Str::slug($slugOrTitle);
        $original = $slug;
        $i = 1;

        while (Post::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $original.'-'.$i++;
        }

        return $slug;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function rules(array $input, bool $requireAll): array
    {
        $rules = [
            'title' => [$requireAll ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'content' => [$requireAll ? 'required' : 'sometimes', 'string', 'max:'.self::CONTENT_MAX],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'featured_image_url' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:120'],
            'tags' => ['nullable', 'array', 'max:30'],
            'tags.*' => ['string', 'max:60'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'status' => [$requireAll ? 'required' : 'sometimes', 'in:draft,published'],
            'store_slug' => ['nullable', 'string', 'max:255'],
        ];

        $validator = validator($input, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalize(array $data): array
    {
        if (isset($data['tags']) && is_array($data['tags'])) {
            $data['tags'] = array_values(array_unique(array_filter(array_map(
                static fn ($tag) => Str::limit(trim((string) $tag), 60, ''),
                $data['tags']
            ))));
        }

        if (isset($data['category'])) {
            $data['category'] = Str::limit(trim((string) $data['category']), 120, '');
        }

        return $data;
    }
}