<?php

namespace Tests\Integration;

use App\Models\AnioEscolar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GestionAnualMultiTemporadaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::findOrCreate('Administrador', 'web'));
    }

    private function generarPlanilla(string $grado, string $letra, int $anio, int $seed = 1101): string
    {
        $ruta = $this->archivoExcelTemporal();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => $grado,
            'letra' => $letra,
            'ano' => (string) $anio,
            '--alumnos' => '4',
            '--seed' => (string) $seed,
            '--salida' => $ruta,
        ])->assertSuccessful();

        return $ruta;
    }

    private function importarPlanillaViaHttp(string $ruta, string $nombre): void
    {
        $archivo = fn () => ['archivo_excel' => new UploadedFile($ruta, $nombre, null, null, true)];
        $this->actingAs($this->admin)->postJson(route('admin.importar.revisar'), $archivo())->assertOk();
        $this->actingAs($this->admin)->post(route('admin.importar.store'), $archivo())
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    private function avanzarTemporadaViaHttp(int $anio): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.abrir'), [
                'anio' => $anio,
                'confirmacion_anio' => (string) $anio,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_coexistencia_2025_2026_2027_aisla_kpis_catalogo_y_construye_comparativa_interanual(): void
    {
        $excel2025 = $this->generarPlanilla('1', 'A', 2025, 2101);
        $excel2026 = $this->generarPlanilla('1', 'A', 2026, 2101);
        $excel2027 = $this->generarPlanilla('1', 'A', 2027, 2101);

        // Temporada histórica 2025 abierta temporalmente + temporada actual 2026
        AnioEscolar::updateOrCreate(['anio' => 2025], ['estado' => 'activo', 'es_actual' => false]);
        AnioEscolar::updateOrCreate(['anio' => 2026], ['estado' => 'activo', 'es_actual' => true]);

        $this->importarPlanillaViaHttp($excel2025, 'nomina_2025_1MA.xlsx');
        $this->importarPlanillaViaHttp($excel2026, 'nomina_2026_1MA.xlsx');

        // Pasar al año 2027 cierra 2026 automáticamente y habilita 2027 como año actual
        $this->avanzarTemporadaViaHttp(2027);

        // Revisar e importar 2027 ya como año actual
        $respRev2027 = $this->actingAs($this->admin)->postJson(route('admin.importar.revisar'), [
            'archivo_excel' => new UploadedFile($excel2027, 'nomina_2027_1MA.xlsx', null, null, true),
        ])->assertOk();

        $respRev2027
            ->assertJsonPath('resumen.anio_escolar', 2027)
            ->assertJsonPath('resumen.anio_activo', 2027)
            ->assertJsonPath('resumen.difiere_anio_activo', false);

        $this->actingAs($this->admin)->post(route('admin.importar.store'), [
            'archivo_excel' => new UploadedFile($excel2027, 'nomina_2027_1MA.xlsx', null, null, true),
        ])->assertRedirect()->assertSessionHasNoErrors();

        // 1. Panel Director en 2026 solo muestra el curso de 2026 (jamás mezcla 2025 ni 2027)
        $resp2026 = $this->actingAs($this->admin)->get(route('admin.director', ['anio' => 2026]))->assertOk();
        $props2026 = $resp2026->viewData('page')['props'];

        $this->assertSame(2026, $props2026['temporadaActual']['anio']);
        $this->assertTrue($props2026['temporadaActual']['es_cerrado']);
        $this->assertCount(1, $props2026['cursos']);
        $this->assertSame(2026, (int) $props2026['cursos'][0]['anioEscolar']);
        $this->assertCount(12, $props2026['catalogoCursos']);
        $this->assertSame(
            [2025, 2026, 2027],
            array_column($props2026['comparativaAnual'], 'anio')
        );

        // 2. Panel Director en 2025 solo muestra el curso de 2025
        $resp2025 = $this->actingAs($this->admin)->get(route('admin.director', ['anio' => 2025]))->assertOk();
        $props2025 = $resp2025->viewData('page')['props'];
        $this->assertSame(2025, $props2025['temporadaActual']['anio']);
        $this->assertCount(1, $props2025['cursos']);
        $this->assertSame(2025, (int) $props2025['cursos'][0]['anioEscolar']);
    }

    public function test_rechaza_planilla_con_anios_mezclados_o_fuera_de_rango(): void
    {
        $ruta = $this->generarPlanilla('1', 'A', 2026, 3101);
        $libro = IOFactory::load($ruta);
        // Cambiar la fila 3 de NOMINA a 2027 manteniendo fila 2 en 2026
        $libro->getSheetByName('NOMINA')->setCellValue('A3', 2027);
        $libro->getSheetByName('CALIFICACIONES')->setCellValue('A3', 2027);
        (new Xlsx($libro))->save($ruta);

        $this->actingAs($this->admin)
            ->postJson(route('admin.importar.revisar'), [
                'archivo_excel' => new UploadedFile($ruta, 'mezclado.xlsx', null, null, true),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('archivo_excel');

        $this->assertDatabaseCount('cursos', 0);

        // Año fuera de rango (2099)
        $rutaFuera = $this->generarPlanilla('1', 'B', 2026, 3102);
        $libroFuera = IOFactory::load($rutaFuera);
        $libroFuera->getSheetByName('NOMINA')->setCellValue('A2', 2099);
        (new Xlsx($libroFuera))->save($rutaFuera);

        $this->actingAs($this->admin)
            ->postJson(route('admin.importar.revisar'), [
                'archivo_excel' => new UploadedFile($rutaFuera, 'anio_invalido.xlsx', null, null, true),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('archivo_excel');
    }

    public function test_asignar_profesor_jefe_en_nuevo_anio_conserva_jefatura_historica_anterior(): void
    {
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2026, 4101), 'nomina_2026_1MA.xlsx');
        $curso2026 = DB::table('cursos')->where('anioEscolar', 2026)->first();

        $profesor = User::factory()->create();
        $profesor->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $this->actingAs($this->admin)->post(route('admin.asignar.curso'), [
            'profesor_id' => $profesor->id,
            'tipo_rol' => 'jefe',
            'curso_id' => $curso2026->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->avanzarTemporadaViaHttp(2027);
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2027, 4101), 'nomina_2027_1MA.xlsx');
        $curso2027 = DB::table('cursos')->where('anioEscolar', 2027)->first();

        $this->actingAs($this->admin)->post(route('admin.asignar.curso'), [
            'profesor_id' => $profesor->id,
            'tipo_rol' => 'jefe',
            'curso_id' => $curso2027->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Ambos años conservan la jefatura del mismo docente sin pisarse entre temporadas
        $this->assertDatabaseHas('cursos', ['id' => $curso2026->id, 'profesor_jefe_id' => $profesor->id]);
        $this->assertDatabaseHas('cursos', ['id' => $curso2027->id, 'profesor_jefe_id' => $profesor->id]);
    }

    public function test_clonar_asignaciones_copia_jefaturas_y_asignaturas_sin_sobrescribir_y_audita(): void
    {
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2026, 5101), 'nomina_2026_1MA.xlsx');
        $curso2026 = DB::table('cursos')->where('anioEscolar', 2026)->first();

        $profJefe = User::factory()->create();
        $profJefe->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $profAsig = User::factory()->create();
        $profAsig->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $asigCurso2026 = DB::table('asignatura_curso')->where('curso_id', $curso2026->id)->first();
        DB::table('cursos')->where('id', $curso2026->id)->update(['profesor_jefe_id' => $profJefe->id]);
        DB::table('asignatura_curso')->where('id', $asigCurso2026->id)->update(['profesor_id' => $profAsig->id]);

        // Avanzar a 2027, subir planilla de 2027 y traspasar profesores desde 2026
        $this->avanzarTemporadaViaHttp(2027);
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2027, 5101), 'nomina_2027_1MA.xlsx');
        $curso2027 = DB::table('cursos')->where('anioEscolar', 2027)->first();

        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.clonar', 2027), ['anio_origen' => 2026])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('cursos', [
            'id' => $curso2027->id,
            'profesor_jefe_id' => $profJefe->id,
        ]);

        $asignadaEn2027 = DB::table('asignatura_curso')
            ->where('curso_id', $curso2027->id)
            ->where('profesor_id', $profAsig->id)
            ->exists();
        $this->assertTrue($asignadaEn2027);

        $this->assertDatabaseHas('registro_bitacoras', [
            'accion' => 'CLONAR_CARGA_DOCENTE_ANUAL',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_cierre_automatico_protege_historico_bloquea_cerrar_actual_y_permite_reabrir_para_corregir(): void
    {
        $excel2026 = $this->generarPlanilla('1', 'A', 2026, 6101);
        $this->importarPlanillaViaHttp($excel2026, 'nomina_2026_1MA.xlsx');
        $curso2026 = DB::table('cursos')->where('anioEscolar', 2026)->first();

        $prof = User::factory()->create();
        $prof->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        // 0. No permite cerrar manualmente el año actual en curso (2026)
        $this->actingAs($this->admin)
            ->patch(route('admin.temporadas.estado', 2026), ['estado' => 'cerrado'])
            ->assertSessionHasErrors('estado');

        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'activo', 'es_actual' => true]);

        // Avanzar a 2027 cierra 2026 automáticamente en modo histórico
        $this->avanzarTemporadaViaHttp(2027);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'cerrado', 'es_actual' => false]);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2027, 'estado' => 'activo', 'es_actual' => true]);

        // 1. Bloquea borrado de Excel en año histórico cerrado
        $this->actingAs($this->admin)
            ->delete(route('admin.cursos.eliminarExcel', $curso2026->id))
            ->assertSessionHasErrors('curso');
        $this->assertDatabaseHas('cursos', ['id' => $curso2026->id]);

        // 2. Bloquea subida de nueva planilla en año histórico cerrado
        $excel2026B = $this->generarPlanilla('1', 'B', 2026, 6102);
        $this->actingAs($this->admin)
            ->postJson(route('admin.importar.revisar'), [
                'archivo_excel' => new UploadedFile($excel2026B, 'nomina_2026_1MB.xlsx', null, null, true),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('archivo_excel');

        // 3. Bloquea reasignación docente en año histórico cerrado
        $this->actingAs($this->admin)
            ->post(route('admin.asignar.curso'), [
                'profesor_id' => $prof->id,
                'tipo_rol' => 'jefe',
                'curso_id' => $curso2026->id,
            ])
            ->assertSessionHasErrors('curso_ids');

        // 4. Reabrir año histórico para corregir mantiene 2027 como año actual y deja auditoría
        $this->actingAs($this->admin)
            ->patch(route('admin.temporadas.estado', 2026), ['estado' => 'activo'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'activo', 'es_actual' => false]);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2027, 'estado' => 'activo', 'es_actual' => true]);
        $this->assertDatabaseHas('registro_bitacoras', ['accion' => 'REABRIR_TEMPORADA_ESCOLAR']);

        // 5. Volver a cerrar año histórico 2026 tras corregir
        $this->actingAs($this->admin)
            ->patch(route('admin.temporadas.estado', 2026), ['estado' => 'cerrado'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'cerrado', 'es_actual' => false]);
        $this->assertDatabaseHas('registro_bitacoras', ['accion' => 'CERRAR_TEMPORADA_ESCOLAR']);
    }

    public function test_paneles_docentes_filtran_por_anio_y_entregan_historial_anual_del_estudiante(): void
    {
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2026, 7101), 'nomina_2026_1MA.xlsx');
        $this->avanzarTemporadaViaHttp(2027);
        $this->importarPlanillaViaHttp($this->generarPlanilla('2', 'A', 2027, 7101), 'nomina_2027_2MA.xlsx');

        $curso2026 = DB::table('cursos')->where('anioEscolar', 2026)->first();
        $curso2027 = DB::table('cursos')->where('anioEscolar', 2027)->first();

        // Garantizar al menos un estudiante vigente compartido entre 2026 y 2027
        $estCompartidoId = DB::table('matriculas')
            ->where('curso_id', $curso2026->id)
            ->where('vigente', true)
            ->orderBy('id')
            ->value('estudiante_id');

        $matExistente2027 = DB::table('matriculas')
            ->where('curso_id', $curso2027->id)
            ->where('estudiante_id', $estCompartidoId)
            ->first();

        if ($matExistente2027) {
            DB::table('matriculas')
                ->where('id', $matExistente2027->id)
                ->update(['vigente' => true]);
        } else {
            $mat2027Primera = DB::table('matriculas')
                ->where('curso_id', $curso2027->id)
                ->where('vigente', true)
                ->orderBy('id')
                ->first();

            DB::table('matriculas')
                ->where('id', $mat2027Primera->id)
                ->update(['estudiante_id' => $estCompartidoId, 'vigente' => true]);
        }

        $docente = User::factory()->create();
        $docente->assignRole(
            Role::findOrCreate('Profesor Jefe', 'web'),
            Role::findOrCreate('Profesor de Asignatura', 'web')
        );

        DB::table('cursos')->whereIn('id', [$curso2026->id, $curso2027->id])->update(['profesor_jefe_id' => $docente->id]);
        DB::table('asignatura_curso')->whereIn('curso_id', [$curso2026->id, $curso2027->id])->update(['profesor_id' => $docente->id]);

        // Panel Jefe en 2027 entrega el curso 2027 y el historial de 2026 para el estudiante compartido
        $respJefe = $this->actingAs($docente)->get(route('profesor.jefe', ['anio' => 2027]))->assertOk();
        $propsJefe = $respJefe->viewData('page')['props'];

        $this->assertSame(2027, (int) $propsJefe['curso']['anioEscolar']);
        $this->assertSame([2027, 2026], array_column($propsJefe['aniosDisponibles'], 'anio'));

        $estEnJefe = collect($propsJefe['curso']['estudiantes'])->firstWhere('id', $estCompartidoId);
        $this->assertNotNull($estEnJefe);
        $this->assertNotEmpty($estEnJefe['historial_anios']);
        $this->assertSame(2026, $estEnJefe['historial_anios'][0]['anio']);
        $this->assertSame('1° Medio A', $estEnJefe['historial_anios'][0]['curso']);

        // Panel Asignatura en 2026 solo retorna cursos de 2026 (no mezcla 2027) y oculta asistencia del historial
        $respAsig = $this->actingAs($docente)->get(route('profesor.asignatura', ['anio' => 2026]))->assertOk();
        $propsAsig = $respAsig->viewData('page')['props'];

        $this->assertCount(1, $propsAsig['cursos']);
        $this->assertSame(2026, (int) $propsAsig['cursos'][0]['anioEscolar']);
        $estEnAsig = collect($propsAsig['cursos'][0]['estudiantes'])->firstWhere('id', $estCompartidoId);
        $this->assertNotEmpty($estEnAsig['historial_anios']);
        $this->assertSame(2027, $estEnAsig['historial_anios'][0]['anio']);
        $this->assertArrayNotHasKey('asistencia_anual', $estEnAsig['historial_anios'][0]);
    }

    public function test_avance_lineal_exige_confirmacion_escrita_bloquea_saltos_y_cierra_anio_anterior(): void
    {
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2026, 8101), 'nomina_2026_1MA.xlsx');

        // 1. No permite saltar de 2026 directamente a 2028 ni elegir un año arbitrario (2022)
        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.abrir'), ['anio' => 2028, 'confirmacion_anio' => '2028'])
            ->assertSessionHasErrors('anio');

        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.abrir'), ['anio' => 2022, 'confirmacion_anio' => '2022'])
            ->assertSessionHasErrors('anio');

        // 2. Exige escribir exactamente el año destino para confirmar
        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.abrir'), ['anio' => 2027])
            ->assertSessionHasErrors('confirmacion_anio');

        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.abrir'), ['anio' => 2027, 'confirmacion_anio' => '2026'])
            ->assertSessionHasErrors('confirmacion_anio');

        // 3. Con confirmación escrita válida, pasa a 2027 y cierra 2026 automáticamente
        $this->avanzarTemporadaViaHttp(2027);

        $this->assertDatabaseHas('anios_escolares', ['anio' => 2027, 'estado' => 'activo', 'es_actual' => true]);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'cerrado', 'es_actual' => false]);
        $this->assertDatabaseHas('registro_bitacoras', ['accion' => 'AVANZAR_TEMPORADA_ESCOLAR']);

        // 4. Configuración entrega las temporadas escolares para Administrador
        $respConfig = $this->actingAs($this->admin)->get(route('configuracion.index'))->assertOk();
        $propsConfig = $respConfig->viewData('page')['props'];
        $this->assertSame(2027, $propsConfig['temporadaActual']['anio']);
        $this->assertSame([2027, 2026], array_column($propsConfig['aniosDisponibles'], 'anio'));
    }

    public function test_rechaza_planillas_de_temporadas_no_activas_y_acepta_tras_avanzar(): void
    {
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2026, 9101), 'nomina_2026_1MA.xlsx');

        // 1. Bloquea 2028 mientras el colegio está en 2026 y no lo registra
        $excel2028 = $this->generarPlanilla('1', 'A', 2028, 9102);
        $resp2028 = $this->actingAs($this->admin)
            ->postJson(route('admin.importar.revisar'), [
                'archivo_excel' => new UploadedFile($excel2028, 'prueba_2028_1MA.xlsx', null, null, true),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('archivo_excel');

        $this->assertStringContainsString('2028', (string) $resp2028->json('errors.archivo_excel.0'));
        $this->assertDatabaseMissing('anios_escolares', ['anio' => 2028]);
        $this->assertDatabaseMissing('cursos', ['anioEscolar' => 2028]);

        // 2. Bloquea 2027 antes de pasar al año 2027
        $excel2027 = $this->generarPlanilla('1', 'A', 2027, 9103);
        $resp2027 = $this->actingAs($this->admin)
            ->postJson(route('admin.importar.revisar'), [
                'archivo_excel' => new UploadedFile($excel2027, 'prueba_2027_1MA.xlsx', null, null, true),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('archivo_excel');

        $this->assertStringContainsString('Pasar al año 2027', (string) $resp2027->json('errors.archivo_excel.0'));
        $this->assertDatabaseMissing('anios_escolares', ['anio' => 2027]);

        // 3. Tras pasar al año 2027, la misma planilla pasa revisión e importa limpiamente
        $this->avanzarTemporadaViaHttp(2027);
        $this->importarPlanillaViaHttp($excel2027, 'prueba_2027_1MA.xlsx');

        $this->assertDatabaseHas('cursos', ['anioEscolar' => 2027, 'nivel' => '1', 'letra' => 'A']);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2027, 'estado' => 'activo', 'es_actual' => true]);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'cerrado', 'es_actual' => false]);
    }

    public function test_deshacer_cambio_de_anio_solo_funciona_si_temporada_nueva_esta_vacia(): void
    {
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2026, 9501), 'nomina_2026_1MA.xlsx');
        $this->avanzarTemporadaViaHttp(2027);

        // 0. Exige escribir "confirmar" antes de deshacer
        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.deshacer'))
            ->assertSessionHasErrors('confirmacion_texto');

        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.deshacer'), ['confirmacion_texto' => 'volver'])
            ->assertSessionHasErrors('confirmacion_texto');

        // 1. Con 2027 vacío (0 cursos) y "confirmar", deshacer vuelve limpiamente a 2026 y elimina 2027
        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.deshacer'), ['confirmacion_texto' => 'confirmar'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'activo', 'es_actual' => true]);
        $this->assertDatabaseMissing('anios_escolares', ['anio' => 2027]);
        $this->assertDatabaseHas('registro_bitacoras', ['accion' => 'DESHACER_AVANCE_TEMPORADA']);

        // 2. Si volvemos a avanzar a 2027 y subimos un curso, ya no se permite deshacer
        $this->avanzarTemporadaViaHttp(2027);
        $this->importarPlanillaViaHttp($this->generarPlanilla('1', 'A', 2027, 9502), 'nomina_2027_1MA.xlsx');

        $this->actingAs($this->admin)
            ->post(route('admin.temporadas.deshacer'), ['confirmacion_texto' => 'confirmar'])
            ->assertSessionHasErrors('anio');

        $this->assertDatabaseHas('anios_escolares', ['anio' => 2027, 'estado' => 'activo', 'es_actual' => true]);
        $this->assertDatabaseHas('anios_escolares', ['anio' => 2026, 'estado' => 'cerrado', 'es_actual' => false]);
    }

    public function test_autorizacion_rutas_temporadas_bloquea_no_administradores(): void
    {
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $this->actingAs($docente)->post(route('admin.temporadas.abrir'), ['anio' => 2027, 'confirmacion_anio' => '2027'])->assertForbidden();
        $this->actingAs($docente)->post(route('admin.temporadas.deshacer'))->assertForbidden();
        $this->actingAs($docente)->patch(route('admin.temporadas.estado', 2026), ['estado' => 'cerrado'])->assertForbidden();
        $this->actingAs($docente)->post(route('admin.temporadas.clonar', 2027), ['anio_origen' => 2026])->assertForbidden();
    }
}
