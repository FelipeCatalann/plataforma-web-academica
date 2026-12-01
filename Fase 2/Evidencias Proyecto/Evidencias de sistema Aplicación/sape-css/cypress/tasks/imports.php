<?php

use Illuminate\Contracts\Console\Kernel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$dir = $argv[1];
$planillas = [
    'nomina' => [2, 'C', 2026, 201],
    'reimportar' => [1, 'A', 2026, 211],
    'cerrado' => [2, 'C', 2025, 301],
    'siguiente' => [2, 'C', 2027, 401],
];

foreach ($planillas as $nombre => [$grado, $letra, $anio, $seed]) {
    $path = "$dir/$nombre.xlsx";
    if ($kernel->call('sape:generar-sinteticos', ['grado' => $grado, 'letra' => $letra, 'ano' => $anio, '--alumnos' => 4, '--seed' => $seed, '--salida' => $path]) !== 0) {
        throw new RuntimeException('No se generó la planilla '.$nombre);
    }
}
$libro = IOFactory::load("$dir/nomina.xlsx");
(new Xls($libro))->save("$dir/nomina.xls");
$libro->removeSheetByIndex($libro->getIndex($libro->getSheetByName('CALIFICACIONES')));
(new Xlsx($libro))->save("$dir/incompleta.xlsx");
$libro->disconnectWorksheets();
$docentes = new Spreadsheet;
$docentes->getActiveSheet()->setTitle('Dotacion')->fromArray([
    ['Docente', 'Correo', 'Curso', 'Asignatura'],
    ['Docente sin carga de ensayo', 'sin-carga.'.getenv('E2E_WORKER').'@sape-e2e.test', '1° Medio B', 'Lenguaje'],
]);
(new Xlsx($docentes))->save("$dir/docentes.xlsx");
$docentes->disconnectWorksheets();

$libro = IOFactory::load("$dir/nomina.xlsx");
$libro->getSheetByName('CALIFICACIONES')->setCellValue('A3', 'identificador de ensayo inválido');
(new Xlsx($libro))->save("$dir/error-fila.xlsx");
$libro->disconnectWorksheets();
file_put_contents("$dir/invalida.csv", "curso,nombre\n2C,Ensayo\n");
file_put_contents("$dir/corrupta.xlsx", 'Esto no es un libro Excel.');

// Una entrada ZIP sin compresión permite alcanzar el tamaño exacto conservando las hojas.
foreach (['limite' => 10_485_760, 'superior' => 10_485_761] as $nombre => $tamano) {
    $destino = "$dir/$nombre.xlsx";
    copy("$dir/nomina.xlsx", $destino);
    $zip = new ZipArchive;
    if ($zip->open($destino) !== true) {
        throw new RuntimeException('No se abrió el archivo de prueba límite.');
    }
    $zip->addFromString('e2e-padding.bin', '');
    $zip->setCompressionName('e2e-padding.bin', ZipArchive::CM_STORE);
    $zip->close();
    clearstatcache(true, $destino);
    $restante = $tamano - filesize($destino);
    if ($zip->open($destino) !== true || $restante <= 0) {
        throw new RuntimeException('No se calculó el relleno del archivo de ensayo.');
    }
    $zip->addFromString('e2e-padding.bin', str_repeat('A', $restante));
    $zip->setCompressionName('e2e-padding.bin', ZipArchive::CM_STORE);
    $zip->close();
    clearstatcache(true, $destino);
    if (filesize($destino) !== $tamano) {
        throw new RuntimeException('El archivo de ensayo no tiene el tamaño previsto.');
    }
}
