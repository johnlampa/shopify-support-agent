<?php

namespace App\Providers;

use App\Ai\GeminiSignatures;
use App\Contracts\Store;
use App\Services\Stores\SandboxStore;
use App\Services\Stores\ShopifyStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Store::class, fn () => match (config('support.store')) {
            'sandbox' => new SandboxStore,
            'shopify' => new ShopifyStore(config('support.shopify')),
            default => throw new InvalidArgumentException('STORE_DRIVER must be "sandbox" or "shopify".'),
        });
    }

    public function boot(): void
    {
        Http::globalMiddleware(new GeminiSignatures);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
