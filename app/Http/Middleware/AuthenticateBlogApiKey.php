<?php

namespace App\Http\Middleware;

use App\Support\SiteIntegrations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateBlogApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! SiteIntegrations::blogApiKeyConfigured()) {
            return response()->json([
                'message' => 'Blog API is not configured. Set an API key in Admin → Integrations.',
            ], 503);
        }

        $provided = trim((string) $request->header('X-API-Key', ''));

        if ($provided === '' || ! SiteIntegrations::verifyBlogApiKey($provided)) {
            return response()->json(['message' => 'Invalid API key.'], 401);
        }

        return $next($request);
    }
}