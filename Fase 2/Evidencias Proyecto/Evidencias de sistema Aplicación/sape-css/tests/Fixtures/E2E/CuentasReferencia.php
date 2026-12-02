<?php

namespace Tests\Fixtures\E2E;

final class CuentasReferencia
{
    public static function catalogo(string $worker): array
    {
        $perfiles = [
            'director' => ['Dirección de ensayo', ['Administrador']],
            'jefe' => ['Jefatura de ensayo', ['Profesor Jefe']],
            'asignatura' => ['Docente de asignatura de ensayo', ['Profesor de Asignatura']],
            'dual' => ['Docente con ambos roles de ensayo', ['Profesor Jefe', 'Profesor de Asignatura']],
            'sin_rol' => ['Cuenta sin rol de ensayo', []],
        ];

        $cuentas = [];
        foreach ($perfiles as $perfil => [$nombre, $roles]) {
            $cuentas[$perfil] = [
                'name' => $nombre,
                'email' => str_replace('_', '-', $perfil).'.'.$worker.'@sape-e2e.test',
                'roles' => $roles,
            ];
        }

        return $cuentas;
    }
}
