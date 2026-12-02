<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\Support\E2E\Guardas;

require __DIR__.'/../../vendor/autoload.php';

try {
    $entorno = Guardas::entorno();
    $formato = $argv[1] ?? '';
    if (! in_array($formato, ['xls', 'xlsx'], true)) {
        throw new LogicException('Formato de planilla de ensayo no disponible.');
    }

    $app = require __DIR__.'/../../bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    Guardas::verificarConexion($entorno);
    Guardas::verificarMarca($entorno);

    $archivo = tempnam(sys_get_temp_dir(), 'sape-cypress-');
    if ($archivo === false) {
        throw new RuntimeException('No se pudo crear la planilla temporal de ensayo.');
    }
    try {
        $codigo = $kernel->call('sape:generar-sinteticos', [
            'grado' => '1',
            'letra' => 'A',
            'ano' => '2026',
            '--alumnos' => '4',
            '--seed' => '1101',
            '--salida' => $archivo,
        ]);
        if ($codigo !== 0) {
            throw new RuntimeException('El generador de planillas sintéticas terminó con error.');
        }

        if ($formato === 'xls') {
            $libro = (new Xlsx)->load($archivo);
            (new Xls($libro))->save($archivo);
            $libro->disconnectWorksheets();
        }

        $contenido = file_get_contents($archivo);
        if ($contenido === false || $contenido === '') {
            throw new RuntimeException('La planilla sintética quedó vacía.');
        }
        echo json_encode(base64_encode($contenido), JSON_THROW_ON_ERROR).PHP_EOL;
    } finally {
        unlink($archivo);
    }
} catch (Throwable) {
    fwrite(STDERR, "No se pudo generar la planilla sintética de Cypress.\n");
    exit(1);
}
