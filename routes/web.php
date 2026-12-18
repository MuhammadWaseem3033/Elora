<?php

use App\Http\Controllers\AdvertisementController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StaticPageController;
use App\Http\Controllers\PinterestRssController;
use App\Http\Controllers\Social\PinterestAuthController;
use Filament\Http\Middleware\Authenticate as FilamentAuthenticate;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/', [HomeController::class, 'index'])
    ->name('home');

Route::get('/category/{slug}', [CategoryController::class, 'show'])
    ->name('category.show');

// Journal - All Articles
Route::get('/journal', [JournalController::class, 'index'])
    ->name('journal.index');

// Journal - Articles by Category
Route::get('/journal/category/{slug}', [JournalController::class, 'category'])
    ->name('journal.category');
// Individual Journal Article
Route::get('/journal/{slug}', [JournalController::class, 'show'])
    ->name('journal.show');
// Static Pages
Route::get('/page/{slug}', [StaticPageController::class, 'show'])
    ->name('page.show');
// Contact Us
Route::get('/contact', [ContactController::class, 'index'])
    ->name('contact.index');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');

// Individual Fashion Design
Route::get('/design/{slug}', [DesignController::class, 'show'])
    ->name('design.show');

Route::post('/newsletter/subscribe', [NewsletterController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('newsletter.subscribe');

Route::post('/advertisements/{advertisement}/click', [AdvertisementController::class, 'click'])
    ->middleware('throttle:60,1')
    ->name('advertisement.click');

Route::get('/search', [SearchController::class, 'index'])
    ->name('search.index');

/*
|--------------------------------------------------------------------------
| Google Sitemap
|--------------------------------------------------------------------------
*/

Route::get('/sitemap.xml', [SitemapController::class, 'index'])
    ->name('sitemap');

Route::get('/robots.txt', [SitemapController::class, 'robots'])
    ->name('robots');

/*
|--------------------------------------------------------------------------
| Social Studio - Pinterest OAuth Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin/social/pinterest')
    ->name('social.pinterest.')
    ->middleware([
        SetUpPanel::class . ':admin',
        FilamentAuthenticate::class,
    ])
    ->group(function () {

        Route::get('/connect', [
            PinterestAuthController::class,
            'redirect',
        ])->name('connect');

        Route::get('/callback', [
            PinterestAuthController::class,
            'callback',
        ])->name('callback');
    });
/*
|--------------------------------------------------------------------------
| Pinterest RSS Auto-Publishing
|--------------------------------------------------------------------------
*/

Route::get('/rss/pinterest/{slug}', [
    PinterestRssController::class,
    'show',
])->name('pinterest.rss.category');
