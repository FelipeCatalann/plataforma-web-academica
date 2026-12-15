<?php

namespace Tests\Feature;

use App\Models\RegistroBitacora;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AsignacionDocenteIATest extends TestCase
{
    use RefreshDatabase;

    private const INSTRUCCION_DOCENTE_SIN_NOMBRE = 'crea un profesor para 2 medioa con 5 materias matematicas , lenguaje , historia,ingles,ciencias ';

    public function test_creacion_sin_identidad_pide_nombre_y_apellido_antes_de_llamar_ia(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"docentes_nuevos":[],"asignaciones":[{"profesor_ref":"nuevo_1","curso":"2°A","tipo_rol":"asignatura","asignatura":"Matemática"}]}'],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);
        $admin = $this->crearAdministrador();
        $this->crearCursoConAsignatura('2', 'A', 'Matemática');

        $this->actingAs($admin)->postJson('/admin/asignacion-ia/analizar', [
            'instrucciones' => self::INSTRUCCION_DOCENTE_SIN_NOMBRE,
            'anio_escolar' => 2026,
        ])->assertUnprocessable()
            ->assertJsonPath('codigo', 'IDENTIDAD_DOCENTE_REQUERIDA')
            ->assertJsonPath('message', '¿Cuál es el nombre y primer apellido del docente que quieres crear?');

        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_creacion_con_nombre_pero_sin_apellido_rechaza_la_respuesta_incompleta(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"docentes_nuevos":[],"asignaciones":[]}'],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);
        $admin = $this->crearAdministrador();
        $this->crearCursoConAsignatura('2', 'A', 'Matemática');

        $this->actingAs($admin)->postJson('/admin/asignacion-ia/analizar', [
            'instrucciones' => self::INSTRUCCION_DOCENTE_SIN_NOMBRE,
            'anio_escolar' => 2026,
            'docente_nuevo' => ['nombre' => 'Camila'],
        ])->assertUnprocessable()->assertJsonValidationErrors('docente_nuevo.primer_apellido');

        Http::assertNothingSent();
    }

    public function test_creacion_con_identidad_confirmada_conserva_las_cinco_asignaturas_en_la_propuesta(): void
    {
        Http::preventStrayRequests();
        $admin = $this->crearAdministrador();
        [$curso, $matematica] = $this->crearCursoConAsignatura('2', 'A', 'Matemática');
        $materias = ['Matemática' => $matematica];
        foreach (['Lengua y Literatura', 'Historia, Geografía y Ciencias Sociales', 'Inglés', 'Ciencias Naturales'] as $nombre) {
            $id = (string) Str::uuid();
            DB::table('asignaturas')->insert([
                'id' => $id, 'nombre' => $nombre, 'codigo' => strtoupper(Str::slug($nombre, '')),
            ]);
            DB::table('asignatura_curso')->insert([
                'id' => (string) Str::uuid(), 'curso_id' => $curso, 'asignatura_id' => $id, 'ponderacion' => 1.00,
            ]);
            $materias[$nombre] = $id;
        }

        $asignaciones = [];
        foreach (array_keys($materias) as $nombre) {
            $asignaciones[] = [
                'profesor_ref' => 'nuevo_1',
                'curso' => '2°A',
                'tipo_rol' => 'asignatura',
                'asignatura' => $nombre,
            ];
        }
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode([
                        'docentes_nuevos' => [['temp_id' => 'nuevo_1', 'nombre' => '', 'primer_apellido' => '']],
                        'asignaciones' => $asignaciones,
                        'no_reconocidos' => [],
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);

        $respuesta = $this->actingAs($admin)->postJson('/admin/asignacion-ia/analizar', [
            'instrucciones' => self::INSTRUCCION_DOCENTE_SIN_NOMBRE,
            'anio_escolar' => 2026,
            'docente_nuevo' => ['nombre' => 'Camila', 'primer_apellido' => 'Rojas'],
        ])->assertOk()
            ->assertJsonCount(1, 'docentes_nuevos')
            ->assertJsonPath('docentes_nuevos.0.nombre', 'Camila')
            ->assertJsonPath('docentes_nuevos.0.primer_apellido', 'Rojas')
            ->assertJsonCount(5, 'asignaciones')
            ->assertJsonCount(0, 'no_reconocidos');

        $this->assertEqualsCanonicalizing(array_values($materias), array_column($respuesta->json('asignaciones'), 'asignatura_id'));
        foreach ($respuesta->json('asignaciones') as $asignacion) {
            $this->assertSame($curso, $asignacion['curso_id']);
            $this->assertSame($respuesta->json('docentes_nuevos.0.temp_id'), $asignacion['profesor_ref']);
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_creacion_con_nombre_en_el_texto_analiza_sin_pedir_datos_adicionales(): void
    {
        Http::preventStrayRequests();
        $admin = $this->crearAdministrador();
        $this->crearCursoConAsignatura('2', 'A', 'Matemática');
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"docentes_nuevos":[{"temp_id":"nuevo_1","nombre":"Camila","primer_apellido":"Rojas"}],"asignaciones":[{"profesor_ref":"nuevo_1","curso":"2°A","tipo_rol":"asignatura","asignatura":"Matemática"}]}'],
                    'finish_reason' => 'stop',
                ]],
            ]),
        ]);

        $this->actingAs($admin)->postJson('/admin/asignacion-ia/analizar', [
            'instrucciones' => 'Crea a Camila Rojas como profesora para 2° Medio A en Matemática.',
            'anio_escolar' => 2026,
        ])->assertOk()
            ->assertJsonPath('docentes_nuevos.0.nombre', 'Camila')
            ->assertJsonCount(1, 'asignaciones')
            ->assertJsonCount(0, 'no_reconocidos');

        Http::assertSentCount(1);
    }

    public function test_crear_profesor_manual_queda_verificado_de_inmediato(): void
    {
        $admin = $this->crearAdministrador();

        $this->actingAs($admin)
            ->post('/admin/profesores', [
                'rol_inicial' => 'Profesor Jefe',
                'nombre' => 'Elena',
                'primer_apellido' => 'Vargas',
                'segundo_apellido' => 'Pino',
                'email' => 'elvargasp.jefe@colegio.cl',
                'password' => 'ClaveSegura123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $docente = User::where('email', 'elvargasp.jefe@colegio.cl')->firstOrFail();
        $this->assertNotNull($docente->email_verified_at);

        // El docente recién creado puede entrar directamente al dashboard sin pasar por verificación de correo
        $this->actingAs($docente)->get('/dashboard')->assertOk();
    }

    public function test_crear_profesor_manual_permite_omitir_segundo_apellido(): void
    {
        $admin = $this->crearAdministrador();

        $this->actingAs($admin)
            ->post('/admin/profesores', [
                'rol_inicial' => 'Profesor de Asignatura',
                'nombre' => 'Elena',
                'primer_apellido' => 'Vargas',
                'segundo_apellido' => '',
                'email' => 'elvargas.asig@colegio.cl',
                'password' => 'ClaveSegura123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $docente = User::where('email', 'elvargas.asig@colegio.cl')->firstOrFail();
        $this->assertSame('Elena Vargas', $docente->name);

        $this->actingAs($admin)
            ->post('/admin/profesores', [
                'rol_inicial' => 'Profesor de Asignatura',
                'nombre' => 'Carlos',
                'primer_apellido' => 'Soto',
                'segundo_apellido' => '123',
                'email' => 'casoto.asig@colegio.cl',
                'password' => 'ClaveSegura123!',
            ])
            ->assertSessionHasErrors('segundo_apellido');
    }

    public function test_analizar_excel_rechaza_archivos_que_no_son_excel(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $admin = $this->crearAdministrador();
        $pdf = UploadedFile::fake()->create('profesores.pdf', 20, 'application/pdf');
        $csv = UploadedFile::fake()->create('profesores.csv', 10, 'text/csv');

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar-excel', ['archivo_excel' => $pdf])
            ->assertStatus(422)
            ->assertJsonValidationErrors('archivo_excel');

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar-excel', ['archivo_excel' => $csv])
            ->assertStatus(422)
            ->assertJsonValidationErrors('archivo_excel');

        Http::assertNothingSent();
    }

    public function test_analizar_excel_bloquea_planilla_syscol_de_estudiantes_antes_de_llamar_ia(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $admin = $this->crearAdministrador();
        $archivo = $this->crearExcelTemporal([
            'NOMINA' => [
                ['RUN', 'Nombres', 'Apellidos', 'Apoderado'],
                ['22.111.222-3', 'Estudiante', 'Sintetico', 'Apoderado Uno'],
            ],
            'CALIFICACIONES' => [
                ['RUN', 'Matemática', 'Lenguaje'],
                ['22.111.222-3', '5.5', '6.0'],
            ],
        ], 'Syscol_1MA.xlsx');

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar-excel', ['archivo_excel' => $archivo])
            ->assertStatus(422)
            ->assertJsonValidationErrors('archivo_excel');

        Http::assertNothingSent();
    }

    public function test_analizar_excel_formato_desconocido_filtra_columnas_sensibles_adapta_con_ia_y_no_escribe_bd(): void
    {
        Http::preventStrayRequests();

        $admin = $this->crearAdministrador();
        [$curso1A, $asigMate] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');
        $profExistente = $this->crearDocente('Ana Morales', 'ana@colegio.cl', 'Profesor de Asignatura');

        $archivo = $this->crearExcelTemporal([
            'Dotacion_2026' => [
                ['PLANILLA INTERNA DE DOTACIÓN DOCENTE'],
                ['Docente', 'RUT', 'Teléfono', 'Horas Contrato', 'Correo', 'Cargo', 'Curso', 'Ramo'],
                ['Camila Rojas Fuentes', '15.999.888-7', '+56987654321', '44', 'camila.rojas@colegio.cl', 'Jefatura', '1MA', ''],
                ['Ana Morales', '14.555.444-2', '+56911112222', '38', 'ana@colegio.cl', 'Subsector', '1°A', 'Mat.'],
                ['Pedro Lagos', '13.222.111-0', '+56933334444', '30', '', 'Subsector', '4°C', 'Astronomía'],
            ],
        ], 'Dotacion_UTP_Libre.xlsx');

        $jsonIA = json_encode([
            'resumen_ia' => 'Se adaptó la planilla externa de dotación: 1 docente nuevo y 2 asignaciones.',
            'diagnostico_excel' => [
                'formato_detectado' => 'Tabla libre de dotación docente',
                'mapeo_columnas' => [
                    ['columna_excel' => 'Docente', 'campo_sape' => 'Nombre y apellidos'],
                    ['columna_excel' => 'Correo', 'campo_sape' => 'Correo'],
                    ['columna_excel' => 'Cargo', 'campo_sape' => 'Rol'],
                    ['columna_excel' => 'Curso', 'campo_sape' => 'Curso'],
                    ['columna_excel' => 'Ramo', 'campo_sape' => 'Asignatura'],
                ],
                'notas_adaptacion' => ['Se omitió la fila de título superior.'],
            ],
            'docentes_nuevos' => [
                [
                    'temp_id' => 'nuevo_1',
                    'nombre' => 'Camila',
                    'primer_apellido' => 'Rojas',
                    'segundo_apellido' => 'Fuentes',
                    'correo_detectado' => 'camila.rojas@colegio.cl',
                    'rol_inicial' => 'Profesor Jefe',
                    'origen_excel' => "Hoja 'Dotacion_2026' · Fila 3",
                    'confianza' => 'alta',
                ],
            ],
            'asignaciones' => [
                [
                    'profesor_ref' => 'nuevo_1',
                    'profesor_nombre_detectado' => 'Camila Rojas Fuentes',
                    'curso_id' => $curso1A,
                    'curso_detectado' => '1MA',
                    'tipo_rol' => 'jefe',
                    'asignatura_id' => null,
                    'asignatura_detectada' => '',
                    'origen_excel' => "Hoja 'Dotacion_2026' · Fila 3",
                    'confianza' => 'alta',
                ],
                [
                    'profesor_ref' => (string) $profExistente->id,
                    'profesor_nombre_detectado' => 'Ana Morales',
                    'curso_id' => '',
                    'curso_detectado' => '1°A',
                    'tipo_rol' => 'asignatura',
                    'asignatura_id' => '',
                    'asignatura_detectada' => 'Mat.',
                    'origen_excel' => "Hoja 'Dotacion_2026' · Fila 4",
                    'confianza' => 'alta',
                ],
                [
                    'profesor_ref' => 'inexistente',
                    'profesor_nombre_detectado' => 'Pedro Lagos',
                    'curso_id' => 'uuid-inventado',
                    'curso_detectado' => '4°C',
                    'tipo_rol' => 'asignatura',
                    'asignatura_id' => 'asig-inventada',
                    'asignatura_detectada' => 'Astronomía',
                    'origen_excel' => "Hoja 'Dotacion_2026' · Fila 5",
                    'confianza' => 'baja',
                ],
            ],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => $jsonIA],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 420, 'completion_tokens' => 210, 'total_tokens' => 630],
            ], 200),
        ]);

        $usuariosAntes = User::count();

        $response = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar-excel', [
                'archivo_excel' => $archivo,
                'nota_contexto' => 'Prioriza la hoja Dotacion_2026',
            ])
            ->assertOk();

        // Verifica que columnas sensibles (RUT, Teléfono, Horas Contrato) nunca se enviaron a la IA
        Http::assertSent(function ($request) {
            $body = json_encode($request->data());

            return ! str_contains($body, '15.999.888-7')
                && ! str_contains($body, '+56987654321')
                && str_contains($body, 'Camila Rojas Fuentes');
        });

        // Verifica que el análisis es 100% de solo lectura
        $this->assertSame($usuariosAntes, User::count());
        $this->assertDatabaseHas('cursos', ['id' => $curso1A, 'profesor_jefe_id' => null]);

        $data = $response->json();
        $this->assertSame('adaptacion_ia', $data['diagnostico_adaptacion']['modo_procesamiento']);
        $this->assertContains('RUT', $data['diagnostico_adaptacion']['columnas_ignoradas']);
        $this->assertContains('Teléfono', $data['diagnostico_adaptacion']['columnas_ignoradas']);
        $this->assertContains('Horas Contrato', $data['diagnostico_adaptacion']['columnas_ignoradas']);

        // Prioriza correo del Excel para docente nuevo
        $this->assertCount(1, $data['docentes_nuevos']);
        $this->assertSame('camila.rojas@colegio.cl', $data['docentes_nuevos'][0]['email']);
        $this->assertSame('excel', $data['docentes_nuevos'][0]['origen_email']);

        // Resuelve abreviatura "Mat." y "1°A" determinísticamente a los IDs reales
        $this->assertCount(2, $data['asignaciones']);
        $this->assertSame($asigMate, $data['asignaciones'][1]['asignatura_id']);

        // Alucinación de UUID inexistente se movió a no_reconocidos
        $this->assertGreaterThanOrEqual(1, count($data['no_reconocidos']));
    }

    public function test_descargar_y_procesar_plantilla_oficial_sin_consumir_ia(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $admin = $this->crearAdministrador();
        [$curso1A, $asigMate] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');

        // 1. Descargar plantilla
        $this->actingAs($admin)
            ->get('/admin/asignacion-ia/plantilla-excel')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // 2. Subir plantilla oficial llena
        $archivo = $this->crearExcelTemporal([
            'CARGA_DOCENTE' => [
                ['Nombre', 'Primer Apellido', 'Segundo Apellido', 'Correo', 'Rol', 'Curso', 'Asignatura'],
                ['Sofía', 'Mendoza', 'Cruz', 'sofia.mendoza@colegio.cl', 'Profesor de Asignatura', '1° Medio A', 'Matemática'],
            ],
        ], 'Plantilla_Carga_Docente_SAPE.xlsx');

        $response = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar-excel', ['archivo_excel' => $archivo])
            ->assertOk();

        // Cero llamadas HTTP a proveedores IA
        Http::assertNothingSent();

        $data = $response->json();
        $this->assertSame('plantilla_directa', $data['diagnostico_adaptacion']['modo_procesamiento']);
        $this->assertCount(1, $data['docentes_nuevos']);
        $this->assertSame('sofia.mendoza@colegio.cl', $data['docentes_nuevos'][0]['email']);
        $this->assertCount(1, $data['asignaciones']);
        $this->assertSame($curso1A, $data['asignaciones'][0]['curso_id']);
        $this->assertSame($asigMate, $data['asignaciones'][0]['asignatura_id']);
    }

    public function test_confirmar_lote_crea_docentes_verificados_usa_correo_excel_aplica_cargas_y_registra_bitacora(): void
    {
        $admin = $this->crearAdministrador();
        [$curso1A, $asigMate] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');

        $response = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/confirmar', [
                'docentes_nuevos' => [
                    [
                        'temp_id' => 'nuevo_1',
                        'nombre' => 'Camila',
                        'primer_apellido' => 'Rojas',
                        'segundo_apellido' => 'Fuentes',
                        'email' => 'camila.rojas@colegio.cl',
                        'origen_email' => 'excel',
                        'rol_inicial' => 'Profesor Jefe',
                    ],
                    [
                        'temp_id' => 'nuevo_2',
                        'nombre' => 'Diego',
                        'primer_apellido' => 'Paredes',
                        'segundo_apellido' => '',
                        'email' => '',
                        'origen_email' => 'autogenerado',
                        'rol_inicial' => 'Profesor de Asignatura',
                    ],
                ],
                'asignaciones' => [
                    [
                        'profesor_ref' => 'nuevo_1',
                        'curso_id' => $curso1A,
                        'tipo_rol' => 'jefe',
                        'asignatura_id' => null,
                    ],
                    [
                        'profesor_ref' => 'nuevo_2',
                        'curso_id' => $curso1A,
                        'tipo_rol' => 'asignatura',
                        'asignatura_id' => $asigMate,
                    ],
                ],
                'metadatos_origen' => [
                    'canal' => 'excel_ia',
                    'nombre_archivo' => 'Dotacion.xlsx',
                ],
            ])
            ->assertOk();

        $json = $response->json();
        $this->assertSame(2, $json['resumen']['docentes_creados']);
        $this->assertSame(2, $json['resumen']['asignaciones_aplicadas']);
        $this->assertCount(2, $json['credenciales_creadas']);

        $credCamila = collect($json['credenciales_creadas'])->firstWhere('email', 'camila.rojas@colegio.cl');
        $this->assertNotNull($credCamila);
        $this->assertGreaterThanOrEqual(12, strlen($credCamila['password_temporal']));

        $camila = User::where('email', 'camila.rojas@colegio.cl')->firstOrFail();
        $this->assertNotNull($camila->email_verified_at);
        $this->assertTrue(Hash::check($credCamila['password_temporal'], $camila->password));
        $this->assertTrue($camila->hasRole('Profesor Jefe'));

        $diego = User::where('email', 'diparedes.asig@colegio.cl')->firstOrFail();
        $this->assertNotNull($diego->email_verified_at);
        $this->assertTrue($diego->hasRole('Profesor de Asignatura'));

        $this->assertDatabaseHas('cursos', ['id' => $curso1A, 'profesor_jefe_id' => $camila->id]);
        $this->assertDatabaseHas('asignatura_curso', [
            'curso_id' => $curso1A,
            'asignatura_id' => $asigMate,
            'profesor_id' => $diego->id,
        ]);

        // Bitácora auditable registrada SIN contraseñas en texto plano
        $bitacora = RegistroBitacora::where('accion', 'APLICAR_LOTE_ASIGNACION_DOCENTE')->firstOrFail();
        $metadatosJson = json_encode($bitacora->metadatos);
        $this->assertStringNotContainsString($credCamila['password_temporal'], $metadatosJson);

        // Docente creado por IA entra directo al dashboard sin verificación pendiente
        $this->actingAs($camila)->get('/dashboard')->assertOk();
    }

    public function test_confirmar_solo_nomina_de_profesores_sin_asignaciones_funciona(): void
    {
        $admin = $this->crearAdministrador();

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/confirmar', [
                'docentes_nuevos' => [
                    [
                        'temp_id' => 'nuevo_1',
                        'nombre' => 'Valentina',
                        'primer_apellido' => 'Soto',
                        'segundo_apellido' => 'Lara',
                        'email' => 'valentina.soto@colegio.cl',
                        'origen_email' => 'excel',
                        'rol_inicial' => 'Profesor de Asignatura',
                    ],
                ],
                'asignaciones' => [],
            ])
            ->assertOk()
            ->assertJsonPath('resumen.docentes_creados', 1)
            ->assertJsonPath('resumen.asignaciones_aplicadas', 0);

        $this->assertDatabaseHas('users', ['email' => 'valentina.soto@colegio.cl']);
    }

    public function test_confirmar_lote_rechaza_doble_jefatura_y_hace_rollback_total(): void
    {
        $admin = $this->crearAdministrador();
        [$curso1A] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');
        $prof1 = $this->crearDocente('Carlos Uno', 'c1@colegio.cl', 'Profesor Jefe');

        $usuariosAntes = User::count();

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/confirmar', [
                'docentes_nuevos' => [
                    [
                        'temp_id' => 'nuevo_1',
                        'nombre' => 'Lucía',
                        'primer_apellido' => 'Díaz',
                        'segundo_apellido' => 'Mora',
                        'email' => 'lucia.diaz@colegio.cl',
                        'rol_inicial' => 'Profesor Jefe',
                    ],
                ],
                'asignaciones' => [
                    ['profesor_ref' => (string) $prof1->id, 'curso_id' => $curso1A, 'tipo_rol' => 'jefe'],
                    ['profesor_ref' => 'nuevo_1', 'curso_id' => $curso1A, 'tipo_rol' => 'jefe'],
                ],
            ])
            ->assertStatus(422);

        $this->assertSame($usuariosAntes, User::count());
        $this->assertDatabaseHas('cursos', ['id' => $curso1A, 'profesor_jefe_id' => null]);
    }

    public function test_asignacion_manual_multiple_asigna_varios_cursos_y_asignaturas_en_un_guardado(): void
    {
        $admin = $this->crearAdministrador();
        [$curso1A, $mate1A] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');
        [$curso1B, $mate1B] = $this->crearCursoConAsignatura('1', 'B', 'Matemática');

        // Agregar Historia solo a 1°A para probar que omite limpiamente combinaciones inexistentes en 1°B
        $histId = (string) Str::uuid();
        DB::table('asignaturas')->insert(['id' => $histId, 'codigo' => 'HIST', 'nombre' => 'Historia']);
        DB::table('asignatura_curso')->insert([
            'id' => (string) Str::uuid(),
            'curso_id' => $curso1A,
            'asignatura_id' => $histId,
            'ponderacion' => 1.00,
        ]);

        $docente = $this->crearDocente('Matías Fuentes', 'matias@colegio.cl', 'Profesor de Asignatura');

        $this->actingAs($admin)
            ->post('/admin/asignar-curso', [
                'profesor_id' => $docente->id,
                'tipo_rol' => 'asignatura',
                'curso_ids' => [$curso1A, $curso1B],
                'asignatura_nombres' => ['Matemática', 'Historia'],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('asignatura_curso', ['curso_id' => $curso1A, 'asignatura_id' => $mate1A, 'profesor_id' => $docente->id]);
        $this->assertDatabaseHas('asignatura_curso', ['curso_id' => $curso1B, 'asignatura_id' => $mate1B, 'profesor_id' => $docente->id]);
        $this->assertDatabaseHas('asignatura_curso', ['curso_id' => $curso1A, 'asignatura_id' => $histId, 'profesor_id' => $docente->id]);
        $this->assertDatabaseMissing('asignatura_curso', ['curso_id' => $curso1B, 'asignatura_id' => $histId]);
    }

    public function test_analizar_texto_conversacional_y_reanalizar_excel_en_sesion(): void
    {
        Http::preventStrayRequests();

        $admin = $this->crearAdministrador();
        [$curso1A, $mate1A] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');
        $prof = $this->crearDocente('Ana Morales', 'ana@colegio.cl', 'Profesor de Asignatura');

        $jsonIA = json_encode([
            'resumen_ia' => 'Se asignará Matemática en 1° Medio A a Ana Morales.',
            'diagnostico_excel' => [
                'formato_detectado' => 'Instrucción conversacional',
                'mapeo_columnas' => [],
                'notas_adaptacion' => [],
            ],
            'docentes_nuevos' => [],
            'asignaciones' => [[
                'profesor_ref' => (string) $prof->id,
                'profesor_nombre_detectado' => 'Ana Morales',
                'curso_id' => $curso1A,
                'curso_detectado' => '1° Medio A',
                'tipo_rol' => 'asignatura',
                'asignatura_id' => $mate1A,
                'asignatura_detectada' => 'Matemática',
                'origen_excel' => '',
                'confianza' => 'alta',
            ]],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => $jsonIA],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 80, 'total_tokens' => 200],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', [
                'instrucciones' => 'Asigna a Ana Morales en Matemática de 1° Medio A.',
            ])
            ->assertOk()
            ->assertJsonPath('asignaciones.0.profesor_ref', (string) $prof->id)
            ->assertJsonPath('asignaciones.0.curso_id', $curso1A)
            ->assertJsonPath('asignaciones.0.asignatura_id', $mate1A);
    }

    public function test_prompt_compacto_evita_uuids_y_informa_el_limite_sin_cambiar_de_modelo(): void
    {
        Http::preventStrayRequests();
        $admin = $this->crearAdministrador();
        [$curso1A, $mate1A] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');
        $this->crearDocente('Ana Morales', 'ana@colegio.cl', 'Profesor de Asignatura');

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Request too large for model'],
            ], 413),
        ]);

        $this->actingAs($admin)->postJson('/admin/asignacion-ia/analizar', [
            'instrucciones' => 'Asigna a Ana Morales en Matemática de 1°A.',
        ])->assertUnprocessable();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($curso1A, $mate1A) {
            $body = json_encode($request->data());

            return ! str_contains($body, $curso1A) && ! str_contains($body, $mate1A);
        });
    }

    public function test_autoasigna_curso_pendiente_si_ia_propone_materia_sin_especificar_curso(): void
    {
        Http::preventStrayRequests();

        $admin = $this->crearAdministrador();
        [$curso1A] = $this->crearCursoConAsignatura('1', 'A', 'Ciencias Naturales');
        [$curso3A, $asigFilo] = $this->crearCursoConAsignatura('3', 'A', 'Filosofía');

        $jsonIA = json_encode([
            'resumen_ia' => 'Se propone 1 docente nuevo de Filosofía.',
            'diagnostico_excel' => ['formato_detectado' => 'Instrucción conversacional', 'mapeo_columnas' => [], 'notas_adaptacion' => []],
            'docentes_nuevos' => [[
                'temp_id' => 'nuevo_1',
                'nombre' => 'Gabriel',
                'primer_apellido' => 'Ríos',
                'segundo_apellido' => 'Campos',
                'correo_detectado' => '',
                'rol_inicial' => 'Profesor de Asignatura',
                'confianza' => 'alta',
            ]],
            'asignaciones' => [[
                'profesor_ref' => 'nuevo_1',
                'curso' => '',
                'tipo_rol' => 'asignatura',
                'asignatura' => 'Filosofía',
                'confianza' => 'alta',
            ]],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::response([
                'choices' => [['message' => ['content' => $jsonIA], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 420, 'completion_tokens' => 110, 'total_tokens' => 530],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', [
                'instrucciones' => 'Crea 1 profesor de asignatura al azar de Filosofía.',
            ])
            ->assertOk()
            ->assertJsonPath('asignaciones.0.curso_id', $curso3A)
            ->assertJsonPath('asignaciones.0.asignatura_id', $asigFilo)
            ->assertJsonCount(0, 'no_reconocidos');

        // Confirmar que el prompt agrupó correctamente los cursos por currículo (1°A separado de 3°A)
        Http::assertSent(function ($request) {
            $body = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return str_contains($body, 'Cursos [1°A] imparten: Ciencias Naturales')
                && str_contains($body, 'Cursos [3°A] imparten: Filosofía');
        });
    }

    public function test_reubica_electivo_de_3ro_o_4to_si_ia_lo_cruzo_con_2do_medio_sin_pedido_explicito(): void
    {
        Http::preventStrayRequests();

        $admin = $this->crearAdministrador();
        [$curso2A] = $this->crearCursoConAsignatura('2', 'A', 'Ciencias Naturales');
        [$curso3A, $asigFiloPol] = $this->crearCursoConAsignatura('3', 'A', 'Filosofía Política');

        $jsonIA = json_encode([
            'resumen_ia' => 'Se propone docente nuevo de Filosofía Política.',
            'diagnostico_excel' => ['formato_detectado' => 'Instrucción conversacional', 'mapeo_columnas' => [], 'notas_adaptacion' => []],
            'docentes_nuevos' => [[
                'temp_id' => 'nuevo_1',
                'nombre' => 'Tomás',
                'primer_apellido' => 'Vega',
                'segundo_apellido' => 'Ríos',
                'correo_detectado' => '',
                'rol_inicial' => 'Profesor de Asignatura',
                'confianza' => 'alta',
            ]],
            'asignaciones' => [[
                'profesor_ref' => 'nuevo_1',
                'curso' => '2°A',
                'tipo_rol' => 'asignatura',
                'asignatura' => 'Filosofía Política',
                'confianza' => 'alta',
            ]],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::response([
                'choices' => [['message' => ['content' => $jsonIA], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 420, 'completion_tokens' => 110, 'total_tokens' => 530],
            ], 200),
        ]);

        // Caso 1: el usuario NO pidió 2°A explícitamente → reubica automáticamente a 3°A (donde sí existe)
        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', [
                'instrucciones' => 'Crea 1 profesor al azar de una materia pertinente.',
            ])
            ->assertOk()
            ->assertJsonPath('asignaciones.0.curso_id', $curso3A)
            ->assertJsonPath('asignaciones.0.asignatura_id', $asigFiloPol)
            ->assertJsonCount(0, 'no_reconocidos');

        // Caso 2: el usuario SÍ pidió explícitamente 2° Medio A → reporta en no_reconocidos indicando en qué curso sí existe
        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', [
                'instrucciones' => 'Asigna a un profesor nuevo de Filosofía Política en 2° Medio A.',
            ])
            ->assertOk()
            ->assertJsonCount(0, 'asignaciones')
            ->assertJsonCount(1, 'no_reconocidos');
    }

    public function test_excel_externo_expande_formato_compacto_cursos_asignaturas_y_reintenta_si_se_trunca(): void
    {
        $admin = $this->crearAdministrador();
        [$curso1A, $asigCienciasNat] = $this->crearCursoConAsignatura('1', 'A', 'Ciencias Naturales');
        [$curso3A, $asigCienciasCiu] = $this->crearCursoConAsignatura('3', 'A', 'Ciencias para la Ciudadanía');

        $archivo = $this->crearExcelTemporal([
            'Dotacion_2026' => [
                ['Docente', 'RUT', 'Correo Institucional', 'Jefatura', 'Asignaturas', 'Cursos'],
                ['Diana Meneses', '17.340.521-9', 'diana.meneses@colegio.cl', '1° Medio A', 'Ciencias Naturales; Ciencias para la Ciudadanía', '1°A, 3°A'],
            ],
        ], 'dotacion_compacta.xlsx');

        $jsonCompacto = json_encode([
            'resumen_ia' => 'Se interpretó la dotación compacta en 1 docente.',
            'diagnostico_excel' => [
                'formato_detectado' => 'Planilla compacta por docente',
                'mapeo_columnas' => [
                    ['columna_excel' => 'Docente', 'campo_sape' => 'Nombre y apellidos'],
                    ['columna_excel' => 'Asignaturas', 'campo_sape' => 'Asignatura'],
                    ['columna_excel' => 'Cursos', 'campo_sape' => 'Curso'],
                ],
                'notas_adaptacion' => [],
            ],
            'docentes_nuevos' => [[
                'temp_id' => 'nuevo_1',
                'nombre' => 'Diana',
                'primer_apellido' => 'Meneses',
                'segundo_apellido' => '',
                'correo_detectado' => 'diana.meneses@colegio.cl',
                'rol_inicial' => 'Profesor Jefe',
                'origen_excel' => "Hoja 'Dotacion_2026' · Fila 2",
                'confianza' => 'alta',
            ]],
            'asignaciones' => [
                [
                    'profesor_ref' => 'nuevo_1',
                    'profesor_nombre_detectado' => 'Diana Meneses',
                    'curso' => '1°A',
                    'tipo_rol' => 'jefe',
                    'asignatura' => null,
                    'origen_excel' => "Hoja 'Dotacion_2026' · Fila 2",
                    'confianza' => 'alta',
                ],
                [
                    'profesor_ref' => 'nuevo_1',
                    'profesor_nombre_detectado' => 'Diana Meneses',
                    'cursos' => ['1°A', '3°A'],
                    'tipo_rol' => 'asignatura',
                    'asignaturas' => ['Ciencias Naturales', 'Ciencias para la Ciudadanía'],
                    'origen_excel' => "Hoja 'Dotacion_2026' · Fila 2",
                    'confianza' => 'alta',
                ],
            ],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        // Primer intento truncado por length -> el servicio reintenta y recupera el JSON compacto.
        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['content' => '{"resumen_ia":"cortado'],
                        'finish_reason' => 'length',
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => ['content' => $jsonCompacto],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 150, 'total_tokens' => 450],
                ], 200),
        ]);

        $response = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar-excel', [
                'archivo_excel' => $archivo,
            ])
            ->assertOk();

        // Verifica que no se envía max_tokens restrictivo al proveedor OpenRouter.
        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            $data = $request->data();

            return ! array_key_exists('max_tokens', $data) && ! array_key_exists('max_completion_tokens', $data);
        });

        $data = $response->json();
        $this->assertCount(1, $data['docentes_nuevos']);
        // 1 jefatura (1°A) + 2 asignaturas emparejadas exactamente por currículo (Ciencias Naturales en 1°A y Ciencias para la Ciudadanía en 3°A).
        $this->assertCount(3, $data['asignaciones']);
        $this->assertCount(0, $data['no_reconocidos']);

        $pares = collect($data['asignaciones'])
            ->map(fn (array $a) => ($a['tipo_rol'] ?? '').':'.($a['curso_id'] ?? '').':'.($a['asignatura_id'] ?? ''))
            ->all();

        $this->assertContains("jefe:{$curso1A}:", $pares);
        $this->assertContains("asignatura:{$curso1A}:{$asigCienciasNat}", $pares);
        $this->assertContains("asignatura:{$curso3A}:{$asigCienciasCiu}", $pares);
    }

    public function test_rechaza_instruccion_con_marcadores_de_plantilla_entre_corchetes_sin_llamar_ia(): void
    {
        $admin = $this->crearAdministrador();
        $this->crearCursoConAsignatura('1', 'A', 'Inglés');

        Http::fake();

        $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', [
                'instrucciones' => 'Reemplaza a Blanca High por [Docente nuevo o existente] en todas sus asignaturas y cursos actuales.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['instrucciones']);

        Http::assertNothingSent();
    }

    public function test_descarta_docente_con_nombre_de_marcador_de_plantilla_si_el_llm_lo_devuelve(): void
    {
        $admin = $this->crearAdministrador();
        [$cursoId, $asigId] = $this->crearCursoConAsignatura('1', 'A', 'Inglés');

        $jsonConMarcador = json_encode([
            'resumen_ia' => 'Propuesta de reemplazo.',
            'docentes_nuevos' => [
                [
                    'temp_id' => 'nuevo_1',
                    'nombre' => 'Docente nuevo',
                    'primer_apellido' => 'o existente',
                    'segundo_apellido' => '',
                    'correo_detectado' => '',
                    'rol_inicial' => 'Profesor de Asignatura',
                    'origen_excel' => '',
                    'confianza' => 'media',
                ],
                [
                    'temp_id' => 'nuevo_2',
                    'nombre' => 'Nuevo',
                    'primer_apellido' => 'Jefe',
                    'segundo_apellido' => '1°A',
                    'correo_detectado' => '',
                    'rol_inicial' => 'Profesor Jefe',
                    'origen_excel' => '',
                    'confianza' => 'media',
                ],
            ],
            'asignaciones' => [
                [
                    'profesor_ref' => 'nuevo_1',
                    'profesor_nombre_detectado' => 'Docente nuevo o existente',
                    'curso_id' => $cursoId,
                    'tipo_rol' => 'asignatura',
                    'asignatura_id' => $asigId,
                    'confianza' => 'media',
                ],
                [
                    'profesor_ref' => 'nuevo_2',
                    'profesor_nombre_detectado' => 'Nuevo Jefe 1°A',
                    'curso_id' => $cursoId,
                    'tipo_rol' => 'jefe',
                    'asignatura_id' => null,
                    'confianza' => 'media',
                ],
            ],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => $jsonConMarcador],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 80, 'total_tokens' => 180],
            ], 200),
        ]);

        $response = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', [
                'instrucciones' => 'Reemplaza a Blanca High en Inglés de 1° Medio A.',
            ])
            ->assertOk();

        $data = $response->json();
        $this->assertCount(0, $data['docentes_nuevos']);
        $this->assertCount(0, $data['asignaciones']);
        $this->assertCount(2, $data['no_reconocidos']);
    }

    public function test_asignar_jefaturas_vacantes_envia_vacantes_y_devuelve_sin_cambios_cuando_esta_cubierto(): void
    {
        $admin = $this->crearAdministrador();
        $docenteConJefatura = $this->crearDocente('Elías Soto Carrasco', 'elias.soto@colegio.cl', 'Profesor Jefe');
        $docenteSinJefatura = $this->crearDocente('Camila Rojas Medina', 'camila.rojas@colegio.cl', 'Profesor de Asignatura');

        [$curso1A] = $this->crearCursoConAsignatura('1', 'A', 'Matemática');
        [$curso1B] = $this->crearCursoConAsignatura('1', 'B', 'Matemática');
        DB::table('cursos')->where('id', $curso1B)->update(['profesor_jefe_id' => $docenteConJefatura->id]);

        $jsonPropuesta = json_encode([
            'resumen_ia' => 'Se propuso a Camila Rojas Medina como Profesor Jefe de 1°A.',
            'docentes_nuevos' => [],
            'asignaciones' => [
                [
                    'profesor_ref' => (string) $docenteSinJefatura->id,
                    'profesor_nombre_detectado' => 'Camila Rojas Medina',
                    'curso' => '1°A',
                    'tipo_rol' => 'jefe',
                    'asignatura' => null,
                    'confianza' => 'alta',
                ],
            ],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        $jsonSinVacantes = json_encode([
            'resumen_ia' => 'Todos los cursos del año ya tienen Profesor Jefe asignado.',
            'docentes_nuevos' => [],
            'asignaciones' => [],
            'no_reconocidos' => [],
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['content' => $jsonPropuesta],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 60, 'total_tokens' => 180],
                ], 200)
                ->push([
                    'choices' => [[
                        'message' => ['content' => $jsonSinVacantes],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 40, 'total_tokens' => 160],
                ], 200),
        ]);

        $prompt = 'Revisa los cursos que aún no tienen Profesor Jefe y propón docentes existentes sin jefatura actual para asumirlos.';

        $res1 = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', ['instrucciones' => $prompt])
            ->assertOk()
            ->json();

        $this->assertCount(0, $res1['docentes_nuevos']);
        $this->assertCount(1, $res1['asignaciones']);
        $this->assertSame((string) $docenteSinJefatura->id, $res1['asignaciones'][0]['profesor_ref']);
        $this->assertSame($curso1A, $res1['asignaciones'][0]['curso_id']);
        $this->assertSame('jefe', $res1['asignaciones'][0]['tipo_rol']);
        $this->assertSame([], $res1['asignaciones'][0]['conflictos']);

        // Cubrir 1°A y verificar que el prompt informa "Cursos sin Profesor Jefe: ninguno"
        DB::table('cursos')->where('id', $curso1A)->update(['profesor_jefe_id' => $docenteSinJefatura->id]);

        $res2 = $this->actingAs($admin)
            ->postJson('/admin/asignacion-ia/analizar', ['instrucciones' => $prompt])
            ->assertOk()
            ->json();

        $this->assertCount(0, $res2['docentes_nuevos']);
        $this->assertCount(0, $res2['asignaciones']);
        Http::assertSent(function ($request) {
            $sys = (string) ($request->data()['messages'][0]['content'] ?? '');

            return str_contains($sys, 'Cursos sin Profesor Jefe: ninguno');
        });
    }

    private function crearAdministrador(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        return $admin;
    }

    private function crearDocente(string $nombre, string $email, string $rol): User
    {
        $user = User::factory()->create(['name' => $nombre, 'email' => $email]);
        $user->assignRole(Role::findOrCreate($rol, 'web'));

        return $user;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function crearCursoConAsignatura(string $nivel, string $letra, string $nombreAsignatura): array
    {
        $cursoId = (string) Str::uuid();
        DB::table('cursos')->insert([
            'id' => $cursoId,
            'nivel' => $nivel,
            'letra' => $letra,
            'anioEscolar' => 2026,
        ]);

        $asig = DB::table('asignaturas')->where('nombre', $nombreAsignatura)->first();
        $asigId = $asig ? (string) $asig->id : (string) Str::uuid();
        if (! $asig) {
            DB::table('asignaturas')->insert([
                'id' => $asigId,
                'codigo' => strtoupper(Str::slug($nombreAsignatura, '')),
                'nombre' => $nombreAsignatura,
            ]);
        }

        DB::table('asignatura_curso')->insert([
            'id' => (string) Str::uuid(),
            'curso_id' => $cursoId,
            'asignatura_id' => $asigId,
            'ponderacion' => 1.00,
        ]);

        return [$cursoId, $asigId];
    }

    /**
     * @param  array<string, list<list<string>>>  $hojas
     */
    private function crearExcelTemporal(array $hojas, string $nombreArchivo): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $primera = true;

        foreach ($hojas as $titulo => $filas) {
            $sheet = $primera ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $primera = false;
            $sheet->setTitle($titulo);
            $sheet->fromArray($filas, null, 'A1');
        }

        $ruta = tempnam(sys_get_temp_dir(), 'sape_doc_').'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($ruta);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $ruta,
            $nombreArchivo,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
}
