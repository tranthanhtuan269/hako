<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Support\BlogPostApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function showBySlug(Request $request): JsonResponse
    {
        $slug = trim((string) $request->query('slug', ''));

        if ($slug === '') {
            return response()->json(['message' => 'Query parameter slug is required.'], 422);
        }

        $post = Post::query()->where('slug', $slug)->first();

        if ($post === null) {
            return response()->json(['exists' => false, 'slug' => $slug]);
        }

        return response()->json([
            'exists' => true,
            'id' => $post->id,
            'slug' => $post->slug,
            'url' => BlogPostApi::postUrl($post),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = BlogPostApi::validateCreate($request->all());
        $post = BlogPostApi::createFromApi($data);

        return response()->json([
            'id' => $post->id,
            'url' => BlogPostApi::postUrl($post),
            'slug' => $post->slug,
        ], 201);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        $data = BlogPostApi::validateUpdate($request->all());
        $post = BlogPostApi::updateFromApi($post, $data);

        return response()->json([
            'id' => $post->id,
            'url' => BlogPostApi::postUrl($post),
            'slug' => $post->slug,
        ]);
    }
}