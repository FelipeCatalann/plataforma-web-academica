<?php

namespace Tests\Feature;

use App\Imports\ImportadorSyscol;
use App\Models\AnioEscolar;
use App\Models\ConfiguracionIAInstitucional;
use App\Models\Curso;
use App\Models\Estudiante;
use App\Models\MensajeChat;
use App\Models\SesionChat;
use App\Models\User;
use App\Services\ConfiguracionIAService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditoriaSeguridadYRegresionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_ruta_inicio_renderiza_welcome_para_invitado_y_redirige_autenticado(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Welcome')
                ->where('canLogin', true));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_ver_modelos_groq_responde_200_502_y_503(): void
    {
        $admin = $this->crearAdmin();

        Http::fake([
            'https://api.groq.com/openai/v1/models' => Http::sequence()
                ->push(['data' => [['id' => 'openai/gpt-oss-120b']]], 200)
                ->push(['error' => 'upstream'], 500)
                ->pushFailedConnection('Timeout'),
        ]);

        $this->actingAs($admin)->getJson('/ver-modelos-groq')
            ->assertOk()
            ->assertJsonPath('data.0.id', 'openai/gpt-oss-120b');

        $this->actingAs($admin)->getJson('/ver-modelos-groq')->assertStatus(502);
        $this->actingAs($admin)->getJson('/ver-modelos-groq')->assertStatus(503);
    }

    public function test_reenvio_verificacion_correo_para_no_verificado_y_verificado(): void
    {
        Notification::fake();

        $noVerificado = User::factory()->unverified()->create();
        $this->actingAs($noVerificado)
            ->post(route('verification.send'))
            ->assertRedirect();
        Notification::assertSentTo($noVerificado, VerifyEmail::class);

        $verificado = User::factory()->create();
        $this->actingAs($verificado)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_rev_015_usuario_sin_rol_escolar_no_accede_a_directorio_ni_envio_correo_gmail(): void
    {
        $externo = User::factory()->create();

        $this->actingAs($externo)->getJson(route('correo.directorio'))->assertForbidden();
        $this->actingAs($externo)->postJson(route('correo.preparar'), [
            'tipo_destinatario' => 'equipo_docente',
            'correo_destino' => 'docente@colegio.cl',
            'asunto' => 'Intento sin rol',
            'cuerpo' => 'Contenido de prueba desde usuario sin rol escolar.',
        ])->assertForbidden();
    }

    public function test_rev_011_no_admin_no_puede_verificar_institucional_ni_agregar_clave_si_byok_deshabilitado(): void
    {
        $admin = $this->crearAdmin();
        $this->actingAs($admin)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'plan_activo' => 'pago_openai',
            'proveedor' => 'openai',
            'api_key' => 'sk-inst-colegio-8888',
            'modelo_chat' => 'gpt-4.1-mini',
            'modelo_informes' => 'gpt-4.1-mini',
            'permitir_clave_personal_docentes' => false,
        ])->assertOk();

        $inst = ConfiguracionIAInstitucional::vigente();
        $this->assertNull($inst->verificada_en);

        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        Http::fake([
            'api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-4o-mini']]], 200),
        ]);

        // Un no-Admin no puede marcar verificada_en enviando clave propia + probar_institucional=true
        $this->actingAs($docente)->postJson(route('configuracion.probar-ia'), [
            'proveedor' => 'openai',
            'api_key' => 'sk-personal-ajena-1234',
            'probar_institucional' => true,
        ])->assertForbidden();
        $this->assertNull($inst->fresh()->verificada_en);

        // Con BYOK deshabilitado, un docente no puede registrar clave personal
        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'agregar_modelo',
            'proveedor' => 'openai',
            'model_id' => 'gpt-4o-mini',
            'api_key' => 'sk-personal-docente-5555',
        ])->assertForbidden();

        // El Administrador sí puede verificar la configuración institucional
        $this->actingAs($admin)->postJson(route('configuracion.probar-ia'), [
            'probar_institucional' => true,
        ])->assertOk();
        $this->assertNotNull($inst->fresh()->verificada_en);
    }

    public function test_rev_012_plan_institucional_groq_no_es_sobrescrito_y_acciones_configuracion_ia(): void
    {
        $admin = $this->crearAdmin();
        $this->actingAs($admin)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'plan_activo' => 'pago_groq_developer',
            'proveedor' => 'groq',
            'api_key' => 'gsk-institucional-9999',
            'modelo_chat' => 'llama-3.3-70b-versatile',
            'modelo_informes' => 'qwen/qwen3.8-27b',
            'presupuesto_mensual_usd' => 100,
            'alerta_porcentaje' => 25,
            'permitir_clave_personal_docentes' => true,
        ])->assertOk();

        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $servicio = app(ConfiguracionIAService::class);
        // Sin selección manual del docente, debe respetar el modelo_chat institucional Groq (no sobrescribirlo con gpt-oss-120b)
        $credChat = $servicio->resolverCredencialesAgente($docente, 'chat');
        $this->assertSame('llama-3.3-70b-versatile', $credChat['model']);
        $this->assertSame('institucional_bd', $credChat['origen_credencial']);

        // Alerta de presupuesto entre 10% y 49% debe activarse (REV-017)
        $alerta = $servicio->evaluarEstadoPresupuesto('pago', 30.0, 100.0, 25);
        $this->assertSame('aviso', $alerta['nivel']);

        // Agregar modelo personal, volver al plan institucional, eliminar modelo y consultar cuota
        $respAdd = $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'agregar_modelo',
            'proveedor' => 'openai',
            'model_id' => 'gpt-4o-mini',
            'nombre' => 'Mi OpenAI',
            'api_key' => 'sk-mi-clave-7777',
            'activar_inmediatamente' => true,
        ])->assertOk();
        $modeloPersonalId = $respAdd->json('configuracionIA.modelos_personalizados.0.id');

        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'usar_plan_institucional',
        ])->assertOk()->assertJsonPath('configuracionIA.modelo_activo_id', ConfiguracionIAService::MODELO_INSTITUCIONAL_ID);

        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'eliminar_modelo',
            'modelo_id' => $modeloPersonalId,
        ])->assertOk()->assertJsonCount(0, 'configuracionIA.modelos_personalizados');

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'OK']]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
            ], 200),
        ]);
        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'consultar_cuota',
        ])->assertOk()->assertJsonPath('ok', true);

        // GET /configuracion para docente no expone datos exclusivos de administración
        $this->actingAs($docente)->get(route('configuracion.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Configuracion/Index')
                ->where('rolInfo.esAdministrador', false)
                ->where('historialImportaciones', [])
                ->missing('configuracionInstitucional.api_key_masked'));
    }

    public function test_rev_010_informe_ia_unifica_token_estudiante_limpia_reasoning_effort_y_maneja_errores(): void
    {
        [$curso, $estudiante, $profesor] = $this->crearCursoConEstudianteYProfesorJefe('Javiera Ignacia', 'Muñoz Rojas');

        // 1. Nombre en minúsculas/sin tildes en palabras_clave se anonimiza a [ESTUDIANTE] (nunca filtra [ALUMNO_1] ni el nombre)
        // y al hacer fallback desde gpt-oss-20b a llama-3.3-70b-versatile en reintento length, limpia reasoning_effort
        // 2. Luego prueba respuesta vacía (502) y error de red (503) usando Http::sequence
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push(
                    ['choices' => [['finish_reason' => 'length', 'message' => ['content' => 'Corte parcial de [ESTUDIANTE]']]]],
                    200,
                    ['x-ratelimit-remaining-tokens' => '500']
                )
                ->push(
                    ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'Informe formal de [ESTUDIANTE] ([RUN]) en [CURSO].']]]],
                    200
                )
                ->push(
                    ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => '   ']]]],
                    200
                )
                ->pushFailedConnection('Red caída'),
        ]);

        $resp = $this->actingAs($profesor)->postJson(route('informes.generar'), [
            'estudiante_id' => $estudiante->id,
            'curso_id' => $curso->id,
            'destinatario' => 'Apoderado',
            'palabras_clave' => 'Observo que javiera munoz necesita reforzar lectura diaria.',
            'modelo_id' => 'openai/gpt-oss-20b',
        ]);

        $resp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('modelo', 'llama-3.3-70b-versatile');

        $informe = (string) $resp->json('informe');
        $this->assertStringContainsString('Javiera Ignacia Muñoz Rojas', $informe);
        $this->assertStringNotContainsString('[ALUMNO_1]', $informe);
        $this->assertStringNotContainsString('[ESTUDIANTE]', $informe);

        $primera = Http::recorded()[0][0];
        $segunda = Http::recorded()[1][0];
        $promptEnviado = (string) ($primera['messages'][1]['content'] ?? '');
        $this->assertStringNotContainsStringIgnoringCase('javiera', $promptEnviado);
        $this->assertStringNotContainsStringIgnoringCase('munoz', $promptEnviado);
        $this->assertStringNotContainsString('[ALUMNO_1]', $promptEnviado);
        $this->assertArrayHasKey('reasoning_effort', $primera->data());
        $this->assertArrayNotHasKey('reasoning_effort', $segunda->data());

        // 2. Respuesta vacía del proveedor devuelve 502 en vez de success=true
        $this->actingAs($profesor)->postJson(route('informes.generar'), [
            'estudiante_id' => $estudiante->id,
            'curso_id' => $curso->id,
            'destinatario' => 'Apoderado',
        ])->assertStatus(502);

        // 3. Error de red devuelve 503
        $this->actingAs($profesor)->postJson(route('informes.generar'), [
            'estudiante_id' => $estudiante->id,
            'curso_id' => $curso->id,
            'destinatario' => 'Apoderado',
        ])->assertStatus(503);

        // 4. Sin API key configurada devuelve 422 requiere_configuracion=true
        config(['services.ia.groq_api_key' => '']);
        $this->actingAs($profesor)->postJson(route('informes.generar'), [
            'estudiante_id' => $estudiante->id,
            'curso_id' => $curso->id,
            'destinatario' => 'Apoderado',
        ])->assertUnprocessable()->assertJsonPath('requiere_configuracion', true);
    }

    public function test_rev_013_chatbot_trunca_modelo_nombre_largo_limpia_br_en_cero_y_protege_sesiones_ajenas(): void
    {
        [$curso, , $profesor] = $this->crearCursoConEstudianteYProfesorJefe('Benjamín Andrés', 'Soto Paredes');

        // Agregar modelo personalizado con nombre y model_id largos (etiqueta > 120 caracteres)
        $this->actingAs($profesor)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'agregar_modelo',
            'proveedor' => 'openrouter',
            'model_id' => 'anthropic/claude-3.7-sonnet-extended-thinking-very-long-identifier-2026',
            'nombre' => 'Modelo Pedagógico Institucional Personalizado Extra Largo',
            'api_key' => 'sk-or-v1-clave-larga-1234',
            'activar_inmediatamente' => true,
        ])->assertOk();

        // Respuesta que comienza con <br> en índice 0 (REV-013 stripos === false) + segundo intento con error de red 503
        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [['finish_reason' => 'stop', 'message' => ['content' => '<br>Punto inicial<br>Segundo punto']]],
                    'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
                ], 200)
                ->pushFailedConnection('Sin conexión'),
        ]);

        $resp = $this->actingAs($profesor)->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Resume el curso.',
            'curso_id' => $curso->id,
        ])->assertOk();

        $texto = (string) $resp->json('respuesta');
        $this->assertStringNotContainsString('<br>', $texto);
        $this->assertStringContainsString('Punto inicial', $texto);
        $this->assertStringContainsString('Segundo punto', $texto);

        $sesionId = $resp->json('sesion_id');
        $modeloGuardado = (string) MensajeChat::where('sesion_id', $sesionId)->where('autor', 'ASISTENTE_IA')->value('modelo_nombre');
        $this->assertNotEmpty($modeloGuardado);
        $this->assertLessThanOrEqual(80, mb_strlen($modeloGuardado));

        // Otro usuario no puede eliminar la sesión ajena y un ID no-UUID responde 404
        $otroDocente = User::factory()->create();
        $otroDocente->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));
        $this->actingAs($otroDocente)
            ->deleteJson(route('chat.sesiones.eliminar', ['sesion' => $sesionId]))
            ->assertOk();
        $this->assertDatabaseHas('sesion_chats', ['id' => $sesionId]);
        $this->actingAs($otroDocente)
            ->deleteJson(route('chat.sesiones.eliminar', ['sesion' => 'no-es-uuid']))
            ->assertNotFound();

        // Error de red en chatbot responde 503
        $this->actingAs($profesor)->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Segunda consulta sin red.',
            'curso_id' => $curso->id,
        ])->assertStatus(503);
    }

    public function test_rev_014_reimportar_excel_multicurso_restaura_curso_eliminado_y_borra_sesiones_chat(): void
    {
        $admin = $this->crearAdmin();
        $this->actingAs($admin);

        // Combinar dos cursos sintéticos (1MA y 1MB de 2026) en un solo archivo Excel multi-curso
        $rutaA = $this->archivoExcelTemporal();
        $rutaB = $this->archivoExcelTemporal();
        $rutaMulti = $this->archivoExcelTemporal();

        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'A', 'ano' => '2026', '--alumnos' => '3', '--seed' => '3101', '--salida' => $rutaA,
        ])->assertSuccessful();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'B', 'ano' => '2026', '--alumnos' => '3', '--seed' => '3102', '--salida' => $rutaB,
        ])->assertSuccessful();

        $libroA = IOFactory::load($rutaA);
        $libroB = IOFactory::load($rutaB);
        foreach (['NOMINA', 'CALIFICACIONES'] as $hojaNombre) {
            $sA = $libroA->getSheetByName($hojaNombre);
            $sB = $libroB->getSheetByName($hojaNombre);
            $filaDestino = $sA->getHighestDataRow() + 1;
            $filasB = $sB->toArray(null, true, true, false);
            foreach (array_slice($filasB, 1) as $fila) {
                $sA->fromArray($fila, null, "A{$filaDestino}");
                $filaDestino++;
            }
        }
        (new Xlsx($libroA))->save($rutaMulti);
        $libroA->disconnectWorksheets();
        $libroB->disconnectWorksheets();

        $subir = fn () => ['archivo_excel' => new UploadedFile($rutaMulti, 'multicurso_2026.xlsx', null, null, true)];

        $this->postJson(route('admin.importar.revisar'), $subir())
            ->assertOk()
            ->assertJsonCount(2, 'resumen.cursos')
            ->assertJsonPath('resumen.ya_procesada', false);
        $this->post(route('admin.importar.store'), $subir())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cursos', 2);

        $cursoA = Curso::where('nivel', '1')->where('letra', 'A')->where('anioEscolar', 2026)->firstOrFail();
        $sesion = SesionChat::create([
            'user_id' => $admin->id,
            'curso_id' => $cursoA->id,
            'titulo' => 'Sesión del curso A',
            'estado' => 'ACTIVA',
        ]);
        MensajeChat::create([
            'sesion_id' => $sesion->id,
            'autor' => 'DOCENTE',
            'contenido' => 'Mensaje del curso A',
        ]);

        // Eliminar solo Curso A: debe borrar también su sesión/mensajes de chat
        $this->delete(route('admin.cursos.eliminarExcel', ['curso' => $cursoA->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cursos', 1);
        $this->assertDatabaseMissing('sesion_chats', ['id' => $sesion->id]);
        $this->assertDatabaseMissing('mensaje_chats', ['sesion_id' => $sesion->id]);

        // Resubir el mismo Excel multi-curso: ya_procesada debe ser false y debe restaurar Curso A
        $this->postJson(route('admin.importar.revisar'), $subir())
            ->assertOk()
            ->assertJsonPath('resumen.ya_procesada', false);
        $this->post(route('admin.importar.store'), $subir())->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('cursos', 2);
        $this->assertTrue(Curso::where('nivel', '1')->where('letra', 'A')->where('anioEscolar', 2026)->exists());
    }

    public function test_rev_017_clonar_asignaciones_con_sobrescribir_permite_intercambio_de_jefes(): void
    {
        $admin = $this->crearAdmin();
        $this->actingAs($admin);

        AnioEscolar::updateOrCreate(['anio' => 2026], ['estado' => 'CERRADO']);
        AnioEscolar::updateOrCreate(['anio' => 2027], ['estado' => 'ACTIVO']);

        $profA = User::factory()->create(['name' => 'Prof. Alicia']);
        $profB = User::factory()->create(['name' => 'Prof. Bruno']);
        $rolJefe = Role::findOrCreate('Profesor Jefe', 'web');
        $profA->assignRole($rolJefe);
        $profB->assignRole($rolJefe);

        // En 2026: Alicia tiene 1A y Bruno tiene 1B
        $this->insertarCurso('1', 'A', 2026, $profA->id);
        $this->insertarCurso('1', 'B', 2026, $profB->id);

        // En 2027 están intercambiados: Bruno tiene 1A y Alicia tiene 1B
        $c27A = $this->insertarCurso('1', 'A', 2027, $profB->id);
        $c27B = $this->insertarCurso('1', 'B', 2027, $profA->id);

        $this->post(route('admin.temporadas.clonar', ['anio' => 2027]), [
            'anio_origen' => 2026,
            'sobrescribir' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($profA->id, $c27A->fresh()->profesor_jefe_id);
        $this->assertSame($profB->id, $c27B->fresh()->profesor_jefe_id);

        // Validar rechazo cuando anio_origen === anio_destino
        $this->post(route('admin.temporadas.clonar', ['anio' => 2027]), [
            'anio_origen' => 2027,
        ])->assertSessionHasErrors('anio_origen');
    }

    public function test_rev_017_importadores_rechazan_apellido_y_nota_vacios_y_aceptan_fecha_chilena(): void
    {
        // 1. Fecha chilena DD/MM/YYYY se importa sin error
        $rutaValida = $this->crearExcelManual([
            ['ANO', 'GRADO', 'CURSO', 'RUN_TOKEN', 'NOMBRES', 'APELLIDOS', 'FECHA_INCORPORACION', 'FECHA_RETIRO', 'NOMBRE_APODERADO', 'TELEFONO_APODERADO'],
            [2026, 1, 'A', '25.100.200-1', 'Sofía', 'Lagos Vera', '15/03/2026', '', 'María Vera', '+56911112222'],
        ], [
            ['ANO', 'GRADO', 'CURSO', 'RUN_TOKEN', 'SEMESTRE', 'COD_SUBSECTOR', 'SUBSECTOR', 'NOTA_FINAL', 'NOTA_CONCEPTUAL', 'EXIMIDO'],
            [2026, 1, 'A', '25.100.200-1', 1, 'MAT', 'Matemática', 5.8, '', ''],
        ]);

        Excel::import(new ImportadorSyscol, $rutaValida);
        $this->assertDatabaseHas('matriculas', ['fechaIngreso' => '2026-03-15']);

        // 2. Apellido vacío en NOMINA se rechaza con ValidationException (no TypeError)
        $rutaSinApellido = $this->crearExcelManual([
            ['ANO', 'GRADO', 'CURSO', 'RUN_TOKEN', 'NOMBRES', 'APELLIDOS', 'FECHA_INCORPORACION'],
            [2026, 1, 'B', '25.100.201-K', 'Diego', '', '15/03/2026'],
        ], [
            ['ANO', 'GRADO', 'CURSO', 'RUN_TOKEN', 'SEMESTRE', 'COD_SUBSECTOR', 'SUBSECTOR', 'NOTA_FINAL', 'NOTA_CONCEPTUAL', 'EXIMIDO'],
            [2026, 1, 'B', '25.100.201-K', 1, 'MAT', 'Matemática', 5.0, '', ''],
        ]);

        try {
            Excel::import(new ImportadorSyscol, $rutaSinApellido);
            $this->fail('Debió rechazar fila sin apellidos en NOMINA.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('archivo_excel', $e->errors());
        }

        // 3. Fila sin nota, concepto ni eximido en CALIFICACIONES se rechaza (no inserta 0.0 REGULAR)
        $rutaSinNota = $this->crearExcelManual([
            ['ANO', 'GRADO', 'CURSO', 'RUN_TOKEN', 'NOMBRES', 'APELLIDOS', 'FECHA_INCORPORACION'],
            [2026, 1, 'C', '25.100.202-8', 'Tomás', 'Ríos Castro', '15/03/2026'],
        ], [
            ['ANO', 'GRADO', 'CURSO', 'RUN_TOKEN', 'SEMESTRE', 'COD_SUBSECTOR', 'SUBSECTOR', 'NOTA_FINAL', 'NOTA_CONCEPTUAL', 'EXIMIDO'],
            [2026, 1, 'C', '25.100.202-8', 1, 'MAT', 'Matemática', '', '', ''],
        ]);

        try {
            Excel::import(new ImportadorSyscol, $rutaSinNota);
            $this->fail('Debió rechazar fila sin calificación en CALIFICACIONES.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('archivo_excel', $e->errors());
        }
    }

    public function test_sesion_chat_prunable_selecciona_sesiones_expiradas(): void
    {
        $user = User::factory()->create();
        $expirada = SesionChat::create([
            'user_id' => $user->id,
            'titulo' => 'Sesión vencida',
            'estado' => 'ACTIVA',
            'expiraEn' => now()->subDay(),
        ]);
        $vigente = SesionChat::create([
            'user_id' => $user->id,
            'titulo' => 'Sesión vigente',
            'estado' => 'ACTIVA',
            'expiraEn' => now()->addDays(15),
        ]);

        $idsPurgables = (new SesionChat)->prunable()->pluck('id')->all();
        $this->assertContains($expirada->id, $idsPurgables);
        $this->assertNotContains($vigente->id, $idsPurgables);
    }

    public function test_crear_profesor_validaciones_negativas_y_correo_gmail_con_cc(): void
    {
        $admin = $this->crearAdmin();
        User::factory()->create(['email' => 'existente@colegio.cl']);

        $this->actingAs($admin)->post(route('admin.profesores.store'), [
            'nombre' => 'Ana',
            'primer_apellido' => 'Rojas',
            'email' => 'existente@colegio.cl',
            'password' => 'ClaveSegura2026!',
            'password_confirmation' => 'ClaveSegura2026!',
            'rol_inicial' => 'Profesor de Asignatura',
        ])->assertSessionHasErrors('email');

        $profAsig = User::factory()->create();
        $profAsig->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $resp = $this->actingAs($profAsig)->postJson(route('correo.preparar'), [
            'tipo_destinatario' => 'equipo_docente',
            'nombre_destino' => 'Dirección UTP',
            'correo_destino' => 'utp@colegio.cl',
            'cc' => 'jefe@colegio.cl',
            'asunto' => 'Coordinación evaluación Matemática',
            'cuerpo' => 'Comparto la pauta de evaluación del semestre para revisión.',
        ])->assertOk();

        $this->assertStringContainsString('cc=jefe%40colegio.cl', (string) $resp->json('gmail_url'));
    }

    private function crearAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        return $admin;
    }

    private function insertarCurso(string $nivel, string $letra, int $anio, ?int $profesorJefeId = null): Curso
    {
        $id = (string) Str::uuid();
        DB::table('cursos')->insert([
            'id' => $id,
            'nivel' => $nivel,
            'letra' => $letra,
            'anioEscolar' => $anio,
            'profesor_jefe_id' => $profesorJefeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Curso::findOrFail($id);
    }

    private function crearCursoConEstudianteYProfesorJefe(string $nombres, string $apellidos): array
    {
        $profesor = User::factory()->create();
        $profesor->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $curso = $this->insertarCurso('1', 'A', 2026, $profesor->id);

        $estudianteId = (string) Str::uuid();
        DB::table('estudiantes')->insert([
            'id' => $estudianteId,
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'identificadorInterno' => '25.999.888-7',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $estudiante = Estudiante::findOrFail($estudianteId);

        $apoderadoId = (string) Str::uuid();
        DB::table('apoderados')->insert([
            'id' => $apoderadoId,
            'nombre' => 'Apoderado Prueba',
            'telefono' => '+56988887777',
            'correo' => 'apoderado.test@ejemplo.cl',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $matriculaId = (string) Str::uuid();
        DB::table('matriculas')->insert([
            'id' => $matriculaId,
            'estudiante_id' => $estudiante->id,
            'curso_id' => $curso->id,
            'apoderado_id' => $apoderadoId,
            'fechaIngreso' => '2026-03-01',
            'estado' => 'ACTIVO',
            'vigente' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $asigId = (string) Str::uuid();
        DB::table('asignaturas')->insert([
            'id' => $asigId,
            'codigo' => 'MAT-T',
            'nombre' => 'Matemática',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $asigCursoId = (string) Str::uuid();
        DB::table('asignatura_curso')->insert([
            'id' => $asigCursoId,
            'curso_id' => $curso->id,
            'asignatura_id' => $asigId,
            'profesor_id' => $profesor->id,
            'ponderacion' => 1.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('calificaciones')->insert([
            'id' => (string) Str::uuid(),
            'matricula_id' => $matriculaId,
            'asignatura_curso_id' => $asigCursoId,
            'valor' => 5.2,
            'ponderacion' => 1.00,
            'evaluacion' => 'REGULAR',
            'semestre' => 1,
            'fecha' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$curso, $estudiante, $profesor];
    }

    private function crearExcelManual(array $nomina, array $calificaciones): string
    {
        $ruta = $this->archivoExcelTemporal();
        $spreadsheet = new Spreadsheet;
        $sheetNomina = $spreadsheet->getActiveSheet();
        $sheetNomina->setTitle('NOMINA');
        $sheetNomina->fromArray($nomina, null, 'A1');

        $sheetCalif = $spreadsheet->createSheet();
        $sheetCalif->setTitle('CALIFICACIONES');
        $sheetCalif->fromArray($calificaciones, null, 'A1');

        (new Xlsx($spreadsheet))->save($ruta);
        $spreadsheet->disconnectWorksheets();

        return $ruta;
    }
}
