<?php

namespace Tests\Unit;

use App\Services\ExtractorExcelDocenteService;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ExtractorExcelDocenteServiceTest extends TestCase
{
    public function test_extrae_planilla_libre_con_celdas_combinadas_y_omite_columnas_sensibles(): void
    {
        $ruta = $this->archivoExcelTemporal();
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Dotacion');

        $sheet->fromArray([
            ['Docente', 'RUT', 'Teléfono', 'Correo', 'Curso', 'Asignatura'],
            ['Carlos Díaz', '12.345.678-9', '+56912345678', 'carlos@colegio.cl', '1° Medio A', 'Matemática'],
            ['', '12.345.678-9', '+56912345678', 'carlos@colegio.cl', '1° Medio B', 'Física'],
        ], null, 'A1');
        $sheet->mergeCells('A2:A3');

        (new Xlsx($spreadsheet))->save($ruta);
        $spreadsheet->disconnectWorksheets();

        $resultado = (new ExtractorExcelDocenteService)->extraer(
            new UploadedFile($ruta, 'dotacion.xlsx', null, null, true)
        );

        $this->assertFalse($resultado['es_plantilla_oficial']);
        $this->assertSame(2, $resultado['filas_analizadas']);
        $this->assertContains('RUT', $resultado['columnas_ignoradas']);
        $this->assertContains('Teléfono', $resultado['columnas_ignoradas']);

        $hoja = $resultado['hojas_normalizadas'][0];
        $this->assertNotContains('RUT', $hoja['encabezados']);
        // Celda combinada propagada hacia la fila 3
        $this->assertSame('Carlos Díaz', $hoja['filas'][1]['celdas'][0]);
    }

    public function test_escudo_2_rechaza_planilla_con_encabezados_estudiantiles(): void
    {
        $ruta = $this->archivoExcelTemporal();
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Hoja1');
        $sheet->fromArray([
            ['Nombre Alumno', 'RUT Estudiante', 'Nombre Apoderado', 'Promedio Final', 'Asistencia'],
            ['Pedro Sintético', '25.111.222-3', 'Apoderado Uno', '5.5', '94%'],
        ], null, 'A1');

        (new Xlsx($spreadsheet))->save($ruta);
        $spreadsheet->disconnectWorksheets();

        $this->expectException(ValidationException::class);
        (new ExtractorExcelDocenteService)->extraer(
            new UploadedFile($ruta, 'notas_disfrazadas.xlsx', null, null, true)
        );
    }

    public function test_rechaza_excel_vacio_sin_filas_de_profesores(): void
    {
        $ruta = $this->archivoExcelTemporal();
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('Vacia');

        (new Xlsx($spreadsheet))->save($ruta);
        $spreadsheet->disconnectWorksheets();

        $this->expectException(ValidationException::class);
        (new ExtractorExcelDocenteService)->extraer(
            new UploadedFile($ruta, 'vacia.xlsx', null, null, true)
        );
    }
}
