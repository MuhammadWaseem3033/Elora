<?php

namespace App\Providers;

use App\Models\Article;
use App\Models\Design;
use App\Observers\SocialContentObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $publicPath = config('app.public_path');

        if ($publicPath) {
            $this->app->usePublicPath($publicPath);
        }

        Design::observe(SocialContentObserver::class);

        Article::observe(SocialContentObserver::class);
    }
}
