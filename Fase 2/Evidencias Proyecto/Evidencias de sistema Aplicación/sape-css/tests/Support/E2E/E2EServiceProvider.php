<?php

namespace Tests\Support\E2E;

use Illuminate\Support\ServiceProvider;
use Tests\Support\E2E\Console\PrepararDatosCommand;

final class E2EServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $configuracion = $this->app['config'];
        $conexion = $configuracion->get('database.default');

        if (Guardas::verificar(
            $this->app->environment(),
            $configuracion->get('e2e.enabled', false) === true,
            $configuracion->get('database.connections.'.$conexion, []),
        ) && $this->app->runningInConsole()) {
            $this->commands([PrepararDatosCommand::class]);
        }
    }
}
