<?php

namespace App\Providers;

use App\Models\ConfiguracionIAInstitucional;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Tests\Support\E2E\E2EServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app['config']->get('e2e.enabled', false) !== true) {
            return;
        }

        if (! $this->app->environment('testing')) {
            throw new LogicException('El modo E2E requiere APP_ENV=testing.');
        }

        $this->app->register(E2EServiceProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        RateLimiter::for('ia', function (Request $request) {
            $limiteInstalacion = ConfiguracionIAInstitucional::vigente()?->solicitudes_diarias_limite
                ?: (int) config('services.ia.solicitudes_diarias', 2000);

            return [
                Limit::perMinute(10)->by('cuenta-minuto:'.$request->user()->id),
                Limit::perDay(120)->by('cuenta-dia:'.$request->user()->id),
                Limit::perDay($limiteInstalacion)->by('instalacion-dia'),
            ];
        });
    }
}
