<?php

namespace Tests\Support\E2E;

use LogicException;

final class Guardas
{
    public static function verificar(string $entorno, bool $habilitado, array $conexion): bool
    {
        if (! $habilitado) {
            return false;
        }

        if ($entorno !== 'testing') {
            throw new LogicException('El modo E2E requiere APP_ENV=testing.');
        }

        if (($conexion['driver'] ?? null) !== 'pgsql') {
            throw new LogicException('El modo E2E requiere una conexión PostgreSQL de ensayo.');
        }

        $database = $conexion['database'] ?? null;

        if (! is_string($database) || preg_match('/\Asape_e2e(?:_worker_[1-9][0-9]*)?\z/', $database) !== 1) {
            throw new LogicException('La base de datos no está permitida para E2E.');
        }

        if (($conexion['url'] ?? null) !== null && $conexion['url'] !== '') {
            throw new LogicException('El modo E2E no permite sustituir la conexión mediante DB_URL.');
        }

        if (isset($conexion['read']) || isset($conexion['write'])) {
            throw new LogicException('El modo E2E no permite conexiones alternativas de lectura o escritura.');
        }

        return true;
    }
}
