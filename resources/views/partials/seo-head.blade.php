@php
    use App\Support\Seo;

    $pageTitle = trim($__env->yieldContent('title') ?: 'Coupons & Discount Codes');
    $metaTitle = Seo::title($pageTitle);
    $metaDescription = trim($__env->yieldContent('meta_description'))
        ?: Seo::description(config('site.default_description'));

    $ogTitle = trim($__env->yieldContent('og_title'))
        ?: $pageTitle;
    $ogDescription = trim($__env->yieldContent('og_description'))
        ?: $metaDescription;

    $canonical = trim($__env->yieldContent('canonical')) ?: Seo::canonical();
    $ogUrl = trim($__env->yieldContent('og_url')) ?: $canonical;
    if (! preg_match('#^https?://#i', $ogUrl)) {
        $ogUrl = Seo::absoluteUrl($ogUrl);
    }
    if (! preg_match('#^https?://#i', $canonical)) {
        $canonical = Seo::absoluteUrl($canonical);
    }

    $robots = trim($__env->yieldContent('meta_robots')) ?: 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
    $ogType = trim($__env->yieldContent('og_type')) ?: 'website';
    $ogImage = Seo::ogImage(trim($__env->yieldContent('og_image')) ?: null);
    $ogImageAlt = trim($__env->yieldContent('og_image_alt')) ?: $ogTitle;

    $documentTitle = $siteTitle;
    $documentDescription = $siteDescription;
    $shareTitle = $siteOgTitle;
    $shareDescription = $siteOgDescription;

    if (request()->routeIs('blog.show') && isset($post) && $post instanceof \App\Models\Post) {
        if (filled($post->meta_title)) {
            $documentTitle = $post->meta_title;
            $shareTitle = $post->meta_title;
        }
        if (filled($post->meta_description)) {
            $documentDescription = $post->meta_description;
            $shareDescription = $post->meta_description;
        }
    }
@endphp
<title>{{ $documentTitle }}</title>
<meta name="description" content="{{ $documentDescription }}">
<meta name="robots" content="{{ $robots }}">
<meta name="convertiser-verification" content="ff67d94429cb7d3afb3aebdf954a104d1908cecd" />
@include('partials.favicon')
<link rel="canonical" href="{{ $canonical }}">

<meta property="og:locale" content="{{ str_replace('_', '-', config('site.locale')) }}">
<meta property="og:type" content="{{ $ogType }}">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:title" content="{{ $shareTitle }}">
<meta property="og:description" content="{{ $shareDescription }}">
<meta property="og:url" content="{{ $ogUrl }}">
<meta property="og:image" content="{{ $ogImage }}">
<meta property="og:image:alt" content="{{ $ogImageAlt }}">
@stack('og_meta')

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $shareTitle }}">
<meta name="twitter:description" content="{{ $shareDescription }}">
<meta name="twitter:image" content="{{ $ogImage }}">
@if(config('site.twitter_handle'))
<meta name="twitter:site" content="{{ config('site.twitter_handle') }}">
@endif

@stack('head_links')
