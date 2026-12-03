<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Member\AffiliateController as MemberAffiliateController;
use App\Http\Controllers\Member\ImportAffiliateController;
use App\Http\Controllers\Member\KeywordGeneratorController;
use App\Http\Controllers\Member\CouponController as MemberCouponController;
use App\Http\Controllers\Member\DashboardController as MemberDashboardController;
use App\Http\Controllers\Member\PostController as MemberPostController;
use App\Http\Controllers\Member\StoreController as MemberStoreController;
use App\Http\Controllers\EditorImageController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\AuthorController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PostController as AdminPostController;
use App\Http\Controllers\Admin\StoreController as AdminStoreController;
use App\Http\Controllers\Admin\NavLinkController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\OntopcouponHomepageController;
use App\Http\Controllers\Admin\TrackingController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\DomainChangeController;
use App\Http\Controllers\Admin\IntegrationsController;
use App\Http\Controllers\Admin\AffiliateExcelImportController;
use App\Http\Controllers\Admin\AffiliateSignupController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AdsSettingsController;
use App\Http\Controllers\Admin\AffiliateOrderController as AdminAffiliateOrderController;
use App\Http\Controllers\Admin\AffiliatePayoutController as AdminAffiliatePayoutController;
use App\Http\Controllers\ReferralController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/search', [HomeController::class, 'search'])->middleware('noindex')->name('search');

Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
Route::get('/coupons/{slug}', [CouponController::class, 'show'])->name('coupons.show');
Route::post('/coupons/{slug}/reveal', [CouponController::class, 'reveal'])->middleware('noindex')->name('coupons.reveal');
Route::get('/coupons/{slug}/go', [CouponController::class, 'go'])->middleware('noindex')->name('coupons.go');

Route::get('/stores', [StoreController::class, 'index'])->name('stores.index');
Route::get('/stores/{slug}', [StoreController::class, 'show'])->name('stores.show');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{slug}', [CategoryController::class, 'show'])->name('categories.show');

Route::get('/about-us', [PageController::class, 'about'])->name('pages.about');
Route::get('/contact-us', [PageController::class, 'contact'])->name('pages.contact');
Route::post('/contact-us', [PageController::class, 'contactSubmit'])->name('pages.contact.submit');
Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('pages.privacy');
Route::get('/terms-of-service', [PageController::class, 'terms'])->name('pages.terms');
Route::get('/cookie-policy', [PageController::class, 'cookies'])->name('pages.cookies');
Route::get('/disclaimer', [PageController::class, 'disclaimer'])->name('pages.disclaimer');

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/authors', [AuthorController::class, 'index'])->name('authors.index');
Route::get('/authors/{slug}', [AuthorController::class, 'show'])->name('authors.show');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

Route::middleware(['guest', 'noindex'])->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
    Route::get('/register', fn () => redirect()->route('login'))->name('register');
    Route::post('/register', fn () => abort(404));
});

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'noindex'])->post('/editor/upload-image', [EditorImageController::class, 'store'])
    ->name('editor.upload-image');

Route::middleware(['auth', 'noindex'])->prefix('dashboard')->name('member.')->group(function () {
    Route::get('/', [MemberDashboardController::class, 'index'])->name('dashboard');
    Route::get('import-affiliate', [ImportAffiliateController::class, 'create'])->name('import-affiliate.create');
    Route::post('import-affiliate/preview', [ImportAffiliateController::class, 'preview'])->name('import-affiliate.preview');
    Route::post('import-affiliate', [ImportAffiliateController::class, 'store'])->name('import-affiliate.store');
    Route::get('keywords', [KeywordGeneratorController::class, 'create'])->name('keywords.create');
    Route::get('keywords/load', [KeywordGeneratorController::class, 'load'])->name('keywords.load');
    Route::get('keywords/export-csv', [KeywordGeneratorController::class, 'exportCsv'])->name('keywords.export-csv');
    Route::get('keywords/export-assets-csv', [KeywordGeneratorController::class, 'exportAssetsCsv'])->name('keywords.export-assets-csv');
    Route::get('keywords/export-targeting-csv', [KeywordGeneratorController::class, 'exportTargetingCsv'])->name('keywords.export-targeting-csv');
    Route::post('keywords', [KeywordGeneratorController::class, 'generate'])->name('keywords.generate');
    Route::resource('stores', MemberStoreController::class)->except(['show']);
    Route::resource('coupons', MemberCouponController::class)->except(['show']);
    Route::resource('posts', MemberPostController::class)->except(['show']);

    Route::middleware('affiliate.enabled')->group(function () {
        Route::get('affiliate', [MemberAffiliateController::class, 'index'])->name('affiliate.index');
        Route::get('affiliate/orders', [MemberAffiliateController::class, 'orders'])->name('affiliate.orders');
        Route::get('affiliate/payouts', [MemberAffiliateController::class, 'payouts'])->name('affiliate.payouts');
        Route::post('affiliate/payouts', [MemberAffiliateController::class, 'storePayout'])->name('affiliate.payouts.store');
    });
});

Route::middleware(['auth', 'admin', 'noindex'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('domain-change', [DomainChangeController::class, 'index'])->name('domain-change.index');
    Route::post('domain-change', [DomainChangeController::class, 'store'])->name('domain-change.store');
    Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
    Route::put('account/password', [AccountController::class, 'updatePassword'])->name('account.password');
    Route::get('coupons/catalog-display', [AdminCouponController::class, 'catalogDisplay'])->name('coupons.catalog-display');
    Route::put('coupons/catalog-display', [AdminCouponController::class, 'updateCatalogDisplay'])->name('coupons.catalog-display.update');
    Route::put('coupons/sort-order', [AdminCouponController::class, 'updateSortOrder'])->name('coupons.sort-order');
    Route::resource('coupons', AdminCouponController::class)->except(['show']);
    Route::get('stores/catalog-display', [AdminStoreController::class, 'catalogDisplay'])->name('stores.catalog-display');
    Route::put('stores/catalog-display', [AdminStoreController::class, 'updateCatalogDisplay'])->name('stores.catalog-display.update');
    Route::put('stores/sort-order', [AdminStoreController::class, 'updateSortOrder'])->name('stores.sort-order');
    Route::get('stores/export', [AdminStoreController::class, 'export'])->name('stores.export');
    Route::get('stores/{store}/coupons', [AdminStoreController::class, 'coupons'])->name('stores.coupons');
    Route::put('stores/{store}/coupons/sort-order', [AdminStoreController::class, 'updateCouponsSortOrder'])->name('stores.coupons.sort-order');
    Route::put('stores/{store}/coupons/{coupon}', [AdminStoreController::class, 'updateCoupon'])->name('stores.coupons.update');
    Route::patch('stores/{store}/home-pin', [AdminStoreController::class, 'toggleHomePin'])->name('stores.toggle-home-pin');
    Route::patch('stores/{store}/redirect-affiliate', [AdminStoreController::class, 'toggleRedirectToAffiliate'])->name('stores.toggle-redirect-affiliate');
    Route::patch('stores/{store}/ads-listed', [AdminStoreController::class, 'toggleAdsListed'])->name('stores.toggle-ads-listed');
    Route::patch('stores/bulk-destroy', [AdminStoreController::class, 'bulkDestroy'])->name('stores.bulk-destroy');
    Route::resource('stores', AdminStoreController::class)->except(['show']);
    Route::resource('categories', AdminCategoryController::class)->except(['show']);
    Route::patch('posts/{post}/home-pin', [AdminPostController::class, 'toggleHomePin'])->name('posts.toggle-home-pin');
    Route::resource('posts', AdminPostController::class)->except(['show']);
    Route::patch('nav-links/toggle-search', [NavLinkController::class, 'toggleSearch'])->name('nav-links.toggle-search');
    Route::patch('nav-links/{nav_link}/toggle-active', [NavLinkController::class, 'toggleActive'])->name('nav-links.toggle-active');
    Route::resource('nav-links', NavLinkController::class)->except(['show']);
    Route::get('themes', [ThemeController::class, 'index'])->name('themes.index');
    Route::put('themes', [ThemeController::class, 'update'])->name('themes.update');
    Route::get('ontopcoupon-homepage', [OntopcouponHomepageController::class, 'edit'])->name('ontopcoupon-homepage.edit');
    Route::put('ontopcoupon-homepage', [OntopcouponHomepageController::class, 'update'])->name('ontopcoupon-homepage.update');
    Route::get('tracking', [TrackingController::class, 'index'])->name('tracking.index');
    Route::put('tracking', [TrackingController::class, 'update'])->name('tracking.update');
    Route::get('branding', [BrandingController::class, 'index'])->name('branding.index');
    Route::put('branding', [BrandingController::class, 'update'])->name('branding.update');
    Route::get('integrations', [IntegrationsController::class, 'index'])->name('integrations.index');
    Route::put('integrations', [IntegrationsController::class, 'update'])->name('integrations.update');
    Route::get('affiliate-signups', [AffiliateSignupController::class, 'index'])->name('affiliate-signups.index');
    Route::get('affiliate-signups/feed', [AffiliateSignupController::class, 'feed'])->name('affiliate-signups.feed');
    Route::post('affiliate-signups/{project}/register', [AffiliateSignupController::class, 'register'])->name('affiliate-signups.register');

    Route::get('affiliate-excel-import', [AffiliateExcelImportController::class, 'index'])->name('affiliate-excel-import.index');
    Route::get('affiliate-excel-import/template', [AffiliateExcelImportController::class, 'template'])->name('affiliate-excel-import.template');
    Route::post('affiliate-excel-import/upload', [AffiliateExcelImportController::class, 'upload'])->name('affiliate-excel-import.upload');
    Route::post('affiliate-excel-import/process-next', [AffiliateExcelImportController::class, 'processNext'])->name('affiliate-excel-import.process-next');
    Route::post('affiliate-excel-import/items/{item}/process', [AffiliateExcelImportController::class, 'processItem'])->name('affiliate-excel-import.process-item');
    Route::post('affiliate-excel-import/items/{item}/process-step', [AffiliateExcelImportController::class, 'processStep'])->name('affiliate-excel-import.process-step');
    Route::delete('affiliate-excel-import/items/{item}', [AffiliateExcelImportController::class, 'destroyItem'])->name('affiliate-excel-import.destroy-item');
    Route::post('affiliate-excel-import/clear-pending', [AffiliateExcelImportController::class, 'clearPending'])->name('affiliate-excel-import.clear-pending');

    Route::get('ads-settings', [AdsSettingsController::class, 'index'])->name('ads-settings.index');
    Route::put('ads-settings', [AdsSettingsController::class, 'update'])->name('ads-settings.update');
    Route::post('ads-settings/reset', [AdsSettingsController::class, 'reset'])->name('ads-settings.reset');

    Route::middleware('affiliate.enabled')->group(function () {
        Route::get('affiliate/orders', [AdminAffiliateOrderController::class, 'index'])->name('affiliate.orders.index');
        Route::get('affiliate/orders/create', [AdminAffiliateOrderController::class, 'create'])->name('affiliate.orders.create');
        Route::post('affiliate/orders', [AdminAffiliateOrderController::class, 'store'])->name('affiliate.orders.store');
        Route::get('affiliate/orders/{order}/edit', [AdminAffiliateOrderController::class, 'edit'])->name('affiliate.orders.edit');
        Route::put('affiliate/orders/{order}', [AdminAffiliateOrderController::class, 'update'])->name('affiliate.orders.update');
        Route::get('affiliate/payouts', [AdminAffiliatePayoutController::class, 'index'])->name('affiliate.payouts.index');
        Route::get('affiliate/payouts/{payout}/edit', [AdminAffiliatePayoutController::class, 'edit'])->name('affiliate.payouts.edit');
        Route::put('affiliate/payouts/{payout}', [AdminAffiliatePayoutController::class, 'update'])->name('affiliate.payouts.update');
    });
});

Route::middleware('affiliate.enabled')->group(function () {
    Route::get('/ref/{code}', [ReferralController::class, 'landing'])->name('referral.landing');
});
