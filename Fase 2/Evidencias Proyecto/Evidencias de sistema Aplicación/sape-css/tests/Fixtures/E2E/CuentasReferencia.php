<?php

namespace Tests\Fixtures\E2E;

use InvalidArgumentException;

final class CuentasReferencia
{
    public static function catalogo(string $worker): array
    {
        if ($worker !== 'local' && preg_match('/\A[1-9][0-9]*\z/', $worker) !== 1) {
            throw new InvalidArgumentException('El worker de las cuentas E2E debe ser local o un entero positivo.');
        }

        $perfiles = [
            'director' => ['Dirección de ensayo', ['Administrador'], true],
            'jefe' => ['Jefatura de ensayo', ['Profesor Jefe'], true],
            'asignatura' => ['Docente de asignatura de ensayo', ['Profesor de Asignatura'], true],
            'dual' => ['Docente con ambos roles de ensayo', ['Profesor Jefe', 'Profesor de Asignatura'], true],
            'sin_carga' => ['Docente sin carga de ensayo', ['Profesor de Asignatura'], true],
            'sin_rol' => ['Cuenta sin rol de ensayo', [], true],
            'no_verificado' => ['Cuenta sin verificar de ensayo', [], false],
            'revocado' => ['Cuenta con rol revocado de ensayo', [], true],
        ];

        $cuentas = [];

        foreach ($perfiles as $clave => [$nombre, $roles, $verificada]) {
            $cuentas[$clave] = [
                'name' => $nombre,
                'email' => str_replace('_', '-', $clave).'.'.$worker.'@sape-e2e.test',
                'roles' => $roles,
                'verified' => $verificada,
            ];
        }

        return $cuentas;
    }
}
