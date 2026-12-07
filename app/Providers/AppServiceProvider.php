<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\CustomerAddress;
use App\Policies\BookingPolicy;
use App\Policies\CustomerAddressPolicy;
use App\Services\AdminSidebarVisibilityService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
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
        Gate::policy(Booking::class, BookingPolicy::class);
        Gate::policy(CustomerAddress::class, CustomerAddressPolicy::class);

        // Grant super-admin role all permissions implicitly using Gate::before
        Gate::before(function ($user, string $ability) {
            return method_exists($user, 'hasRole') && $user->hasRole('super-admin', 'admin') ? true : null;
        });

        View::composer('admin::shared.nav', function ($view): void {
            $service = new AdminSidebarVisibilityService();
            $view->with('adminMenuVisible', $service->makeVisibilityChecker());
        });

        if (! $this->app->runningInConsole() && ! $this->app->runningUnitTests() && request()->hasHeader('host')) {
            $scheme = request()->isSecure() || request()->header('x-forwarded-proto') === 'https' ? 'https' : request()->getScheme();
            $host = request()->header('x-forwarded-host') ?: request()->getHttpHost();
            $appPath = trim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
            $baseUrl = $scheme . '://' . $host;
            if ($appPath !== '' && str_starts_with(request()->getRequestUri(), '/' . $appPath)) {
                $baseUrl .= '/' . $appPath;
            }
            \Illuminate\Support\Facades\URL::forceScheme($scheme);
            \Illuminate\Support\Facades\URL::forceRootUrl($baseUrl);
        }
    }
}
