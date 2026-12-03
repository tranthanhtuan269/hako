<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\SiteSetting;
use App\Support\SiteIntegrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BlogPostApiTest extends TestCase
{
    use RefreshDatabase;

    private string $apiKey = 'test-blog-api-key-123456789012345678901234';

    protected function setUp(): void
    {
        parent::setUp();
        SiteSetting::set('blog_api_key_hash', Hash::make($this->apiKey));
    }

    public function test_rejects_missing_api_key(): void
    {
        $this->getJson('/api/posts?slug=demo')->assertStatus(401);
    }

    public function test_checks_slug_existence(): void
    {
        $post = Post::create([
            'title' => 'Demo',
            'slug' => 'demo-post',
            'content' => '<p>Hello</p>',
            'is_published' => true,
            'published_at' => now(),
            'author_name' => 'API',
        ]);

        $this->withHeader('X-API-Key', $this->apiKey)
            ->getJson('/api/posts?slug=demo-post')
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'id' => $post->id,
                'slug' => 'demo-post',
            ]);

        $this->withHeader('X-API-Key', $this->apiKey)
            ->getJson('/api/posts?slug=missing')
            ->assertOk()
            ->assertJson(['exists' => false, 'slug' => 'missing']);
    }

    public function test_creates_published_post(): void
    {
        $response = $this->withHeader('X-API-Key', $this->apiKey)->postJson('/api/posts', [
            'title' => 'API Article',
            'slug' => 'api-article',
            'content' => '<p>Body</p><script>alert(1)</script>',
            'excerpt' => 'Short',
            'category' => 'Guides',
            'tags' => ['coupons', 'deals'],
            'status' => 'published',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['id', 'url', 'slug']);

        $post = Post::query()->where('slug', 'api-article')->first();
        $this->assertNotNull($post);
        $this->assertTrue($post->is_published);
        $this->assertSame('Guides', $post->category);
        $this->assertSame(['coupons', 'deals'], $post->tags);
        $this->assertStringNotContainsString('<script>', $post->content);
    }

    public function test_updates_post_fields(): void
    {
        $post = Post::create([
            'title' => 'Old',
            'slug' => 'update-me',
            'content' => '<p>Old</p>',
            'is_published' => false,
            'author_name' => 'API',
        ]);

        $this->withHeader('X-API-Key', $this->apiKey)
            ->putJson('/api/posts/'.$post->id, [
                'title' => 'New title',
                'status' => 'published',
            ])
            ->assertOk()
            ->assertJson(['id' => $post->id, 'slug' => 'update-me']);

        $post->refresh();
        $this->assertSame('New title', $post->title);
        $this->assertTrue($post->is_published);
    }

    public function test_returns_service_unavailable_when_not_configured(): void
    {
        SiteIntegrations::clearBlogApiKey();

        $this->withHeader('X-API-Key', $this->apiKey)
            ->getJson('/api/posts?slug=demo')
            ->assertStatus(503);
    }
}