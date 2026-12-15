<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ImportacionExcelFormatoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $usuario = User::factory()->create();
        $usuario->assignRole(Role::findOrCreate('Administrador', 'web'));
        $this->actingAs($usuario);
    }

    public static function formatosExcel(): array
    {
        return [
            'XLSX' => ['xlsx'],
            'XLS' => ['xls'],
        ];
    }

    public function test_actualizar_migracion_de_main_conserva_los_vinculos_y_los_datos_anteriores(): void
    {
        $this->assertFalse(Schema::hasTable('importacion_excel_curso_legacy'));

        $actual = require database_path('migrations/2026_11_24_000001_create_importacion_excel_curso_table.php');
        $anterior = require database_path('migrations/2026_11_16_000002_create_importacion_excel_curso_table.php');
        $limpieza = require database_path('migrations/2026_12_10_000001_drop_importacion_excel_curso_legacy_table.php');
        $actual->down();
        $anterior->up();

        $curso = (string) Str::uuid();
        $importacion = (string) Str::uuid();
        DB::table('cursos')->insert(['id' => $curso, 'nivel' => '1', 'letra' => 'A', 'anioEscolar' => 2026]);
        DB::table('importacion_excels')->insert(['id' => $importacion, 'archivoOriginal' => 'ensayo.xlsx']);
        DB::table('importacion_excel_curso')->insert([
            ['importacion_id' => $importacion, 'curso_id' => $curso, 'identidad_curso' => '1MA', 'filas_calificaciones' => 5],
            ['importacion_id' => $importacion, 'curso_id' => $curso, 'identidad_curso' => '1MEDIOA', 'filas_calificaciones' => 3],
            ['importacion_id' => $importacion, 'curso_id' => null, 'identidad_curso' => 'SIN_CURSO', 'filas_calificaciones' => 2],
        ]);

        $actual->up();
        $anterior->up();

        $this->assertDatabaseHas('importacion_excel_curso', ['importacion_excel_id' => $importacion, 'curso_id' => $curso]);
        $this->assertDatabaseCount('importacion_excel_curso', 1);
        $this->assertDatabaseCount('importacion_excel_curso_legacy', 3);

        $limpieza->up();

        $this->assertFalse(Schema::hasTable('importacion_excel_curso_legacy'));
        $this->assertDatabaseHas('importacion_excel_curso', ['importacion_excel_id' => $importacion, 'curso_id' => $curso]);
        $this->assertDatabaseCount('importacion_excel_curso', 1);
    }

    #[DataProvider('formatosExcel')]
    public function test_cp_005_importa_excel_y_no_duplica_al_repetirlo(string $formato): void
    {
        $ruta = $this->libroSintetico($formato);
        $archivo = fn () => ['archivo_excel' => new UploadedFile($ruta, "nomina.$formato", null, null, true)];

        $this->postJson(route('admin.importar.revisar'), $archivo())
            ->assertOk()
            ->assertJsonPath('resumen.cursos.0', '1° Medio A (2026)')
            ->assertJsonPath('resumen.estudiantes', 4)
            ->assertJsonPath('resumen.ya_procesada', false);
        $this->assertDatabaseCount('cursos', 0);
        $this->assertDatabaseCount('calificaciones', 0);
        $this->post(route('admin.importar.store'), $archivo())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cursos', 1);
        $this->assertDatabaseHas('importacion_excels', ['estadoImportacion' => 'PROCESADA']);
        $totalNotas = DB::table('calificaciones')->count();
        $this->assertGreaterThan(0, $totalNotas);

        $this->postJson(route('admin.importar.revisar'), $archivo())
            ->assertOk()
            ->assertJsonPath('resumen.ya_procesada', true);
        $this->post(route('admin.importar.store'), $archivo())->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('cursos', 1);
        $this->assertDatabaseCount('calificaciones', $totalNotas);
        $this->assertDatabaseCount('importacion_excels', 1);
    }

    public function test_importacion_json_responde_confirmacion_sin_redireccion(): void
    {
        $ruta = $this->libroSintetico('xlsx');
        $archivo = fn () => ['archivo_excel' => new UploadedFile($ruta, 'nomina.xlsx', null, null, true)];

        $this->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
        $this->postJson(route('admin.importar.store'), $archivo(), ['X-SAPE-Import-Async' => '1'])
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('cursos', 1);
        $this->assertDatabaseHas('importacion_excels', ['estadoImportacion' => 'PROCESADA']);

        // Sin la cabecera asíncrona explícita se mantiene la redirección 302 esperada por el flujo estándar y E2E.
        $this->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
        $this->postJson(route('admin.importar.store'), $archivo())->assertRedirect();
    }

    public function test_cp_016_servidor_rechaza_csv_sin_guardar_datos(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('nomina.csv', "ANO,CURSO\n2026,A\n");

        $this->postJson(route('admin.importar.revisar'), ['archivo_excel' => $archivo])
            ->assertUnprocessable()->assertJsonValidationErrors('archivo_excel');

        $this->assertDatabaseCount('cursos', 0);
        $this->assertDatabaseCount('calificaciones', 0);
        $this->assertDatabaseCount('importacion_excels', 0);
    }

    public function test_cp_030_rechaza_excel_sin_calificaciones_y_conserva_datos_previos(): void
    {
        $valido = new UploadedFile($this->libroSintetico('xlsx'), 'valido.xlsx', null, null, true);
        $this->postJson(route('admin.importar.revisar'), ['archivo_excel' => $valido])->assertOk();
        $this->post(route('admin.importar.store'), ['archivo_excel' => $valido])
            ->assertRedirect()->assertSessionHasNoErrors();

        $cursos = DB::table('cursos')->orderBy('id')->get()->all();
        $calificaciones = DB::table('calificaciones')->orderBy('id')->get()->all();
        $this->assertNotEmpty($calificaciones);
        $incompleto = new UploadedFile($this->libroSintetico('xlsx', incompleto: true), 'incompleto.xlsx', null, null, true);

        $this->postJson(route('admin.importar.revisar'), ['archivo_excel' => $incompleto])
            ->assertUnprocessable()->assertJsonValidationErrors('archivo_excel');

        $this->assertEquals($cursos, DB::table('cursos')->orderBy('id')->get()->all());
        $this->assertEquals($calificaciones, DB::table('calificaciones')->orderBy('id')->get()->all());
        $this->assertDatabaseCount('importacion_excels', 1);
    }

    public function test_importar_dos_cursos_guarda_correos_de_apoderado_unicos_sin_colisionar_por_telefono(): void
    {
        $rutaA = $this->archivoExcelTemporal();
        $rutaB = $this->archivoExcelTemporal();

        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'A', 'ano' => '2026', '--alumnos' => '4', '--seed' => '1201', '--salida' => $rutaA,
        ])->assertSuccessful();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'B', 'ano' => '2026', '--alumnos' => '4', '--seed' => '1202', '--salida' => $rutaB,
        ])->assertSuccessful();

        foreach ([[$rutaA, 'curso_1MA.xlsx'], [$rutaB, 'curso_1MB.xlsx']] as [$ruta, $nombre]) {
            $archivo = fn () => ['archivo_excel' => new UploadedFile($ruta, $nombre, null, null, true)];
            $this->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
            $this->post(route('admin.importar.store'), $archivo())->assertRedirect()->assertSessionHasNoErrors();
        }

        $correos = DB::table('apoderados')->whereNotNull('correo')->pluck('correo')->all();
        $this->assertCount(8, $correos);
        $this->assertCount(8, array_unique($correos));
        foreach ($correos as $correo) {
            $this->assertStringEndsWith('@ejemplo.cl', $correo);
        }
    }

    public function test_confirmacion_por_token_importa_sin_reenviar_archivo_y_respalda_si_temporal_expira(): void
    {
        $ruta = $this->libroSintetico('xlsx');
        $archivo = fn () => ['archivo_excel' => new UploadedFile($ruta, 'nomina_token.xlsx', null, null, true)];

        $respRevision = $this->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
        $token = $respRevision->json('revision_token');
        $this->assertIsString($token);
        $this->assertNotEmpty($token);

        $rutaTemporal = session('importacion_revisada.archivo_temporal');
        $this->assertIsString($rutaTemporal);
        $this->assertFileExists($rutaTemporal);

        $this->postJson(
            route('admin.importar.store'),
            ['revision_token' => $token],
            ['X-SAPE-Import-Async' => '1']
        )
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertFileDoesNotExist($rutaTemporal);
        $this->assertDatabaseCount('cursos', 1);
        $this->assertDatabaseHas('importacion_excels', [
            'archivoOriginal' => 'nomina_token.xlsx',
            'estadoImportacion' => 'PROCESADA',
        ]);

        // Si el archivo temporal desaparece antes de confirmar, devuelve 409 conservando la sesión para reenvío con archivo
        $respSegunda = $this->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
        $segundoToken = $respSegunda->json('revision_token');
        $segundaRuta = session('importacion_revisada.archivo_temporal');
        @unlink($segundaRuta);

        $this->postJson(
            route('admin.importar.store'),
            ['revision_token' => $segundoToken],
            ['X-SAPE-Import-Async' => '1']
        )
            ->assertStatus(409)
            ->assertJsonPath('code', 'temporal_expirado');

        $this->postJson(route('admin.importar.store'), $archivo(), ['X-SAPE-Import-Async' => '1'])
            ->assertOk();
    }

    public function test_importacion_por_lotes_mantiene_consultas_sql_acotadas(): void
    {
        $ruta = $this->archivoExcelTemporal();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '2', 'letra' => 'A', 'ano' => '2026', '--alumnos' => '20', '--seed' => '2201', '--salida' => $ruta,
        ])->assertSuccessful();

        $archivo = fn () => ['archivo_excel' => new UploadedFile($ruta, 'curso_20_alumnos.xlsx', null, null, true)];
        $respRevision = $this->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
        $token = $respRevision->json('revision_token');

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->postJson(
                route('admin.importar.store'),
                ['revision_token' => $token],
                ['X-SAPE-Import-Async' => '1']
            )->assertOk();
            $totalConsultas = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        $this->assertDatabaseCount('matriculas', 20);
        $this->assertGreaterThan(100, DB::table('calificaciones')->count());
        $this->assertLessThan(60, $totalConsultas, "Se esperaban menos de 60 consultas SQL en la importación por lotes, se ejecutaron {$totalConsultas}.");
    }

    private function libroSintetico(string $formato, bool $incompleto = false): string
    {
        $ruta = $this->archivoExcelTemporal();

        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1',
            'letra' => $incompleto ? 'B' : 'A',
            'ano' => '2026',
            '--alumnos' => '4',
            '--seed' => $incompleto ? '1102' : '1101',
            '--salida' => $ruta,
        ])->assertSuccessful();

        if ($formato === 'xls' || $incompleto) {
            $libro = IOFactory::load($ruta);
            if ($incompleto) {
                $libro->removeSheetByIndex($libro->getIndex($libro->getSheetByName('CALIFICACIONES')));
            }
            $escritor = $formato === 'xls' ? new Xls($libro) : new Xlsx($libro);
            $escritor->save($ruta);
            $libro->disconnectWorksheets();
        }

        return $ruta;
    }
}
