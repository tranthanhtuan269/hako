<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AffiliateRefRedirect
{
    public static function to(Request $request, ?string $affiliateUrl): ?RedirectResponse
    {
        if ($request->query('ref') !== '1') {
            return null;
        }

        return self::away($affiliateUrl);
    }

    public static function away(?string $affiliateUrl): ?RedirectResponse
    {
        $url = trim((string) $affiliateUrl);

        if (! preg_match('#^https?://#i', $url)) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $ownHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host === '' || ($ownHost !== '' && $host === $ownHost)) {
            return null;
        }

        return redirect()->away($url, 302);
    }
}
