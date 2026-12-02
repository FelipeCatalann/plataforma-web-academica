<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Estudiante;
use App\Services\ConexionIA;
use App\Services\ConfiguracionIAService;
use App\Services\PrivacidadService;
use App\Services\ProveedorIAAdapter;
use App\Services\RendimientoAcademico;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InformeIAController extends Controller
{
    private const DESTINATARIOS = [
        'Apoderado',
        'Unidad Técnico Pedagógica (UTP)',
        'Departamento de Psicología / Convivencia Escolar',
        'Dirección del Establecimiento',
    ];

    public function generarInforme(Request $request, ConfiguracionIAService $iaService)
    {
        // 1. Ampliar tiempo de ejecución
        set_time_limit(120);

        // Validamos que vengan todos los campos del Modal
        $esApoyo = $request->input('modo') === 'apoyo';
        $request->validate([
            'estudiante_id' => 'required|uuid',
            'curso_id' => 'required|uuid',
            'modo' => 'nullable|in:informe,apoyo',
            'destinatario' => [Rule::requiredIf(! $esApoyo), 'nullable', 'string', Rule::in(self::DESTINATARIOS)],
            'palabras_clave' => 'nullable|string|max:500',
            'modelo_id' => 'nullable|string|max:120',
            'tono_ia' => 'nullable|string|in:formal_decreto67,cercano_familia,ejecutivo_breve',
            'extension_ia' => 'nullable|string|in:breve,equilibrada,detallada',
            'precision_ia' => 'nullable|string|in:estricto,balanceado,dinamico',
        ]);

        $estudiante = Estudiante::find($request->estudiante_id);
        $curso = Curso::find($request->curso_id);
        abort_if(! $estudiante || ! $curso, 404, 'No se encontró el estudiante o el curso.');
        Gate::authorize($esApoyo ? 'acompanarEstudiante' : 'generarInforme', [$estudiante, $curso]);

        try {
            $cursoTexto = "{$curso->nivel}° Medio {$curso->letra}";
            $puedeVerTodoElCurso = Gate::allows('verCursoCompleto', $curso);

            $asignaturasPermitidas = DB::table('asignatura_curso')->where('curso_id', $curso->id);
            if (! $puedeVerTodoElCurso) {
                $asignaturasPermitidas->where('profesor_id', $request->user()->id);
            }

            $calificaciones = $estudiante->calificaciones()
                ->where('matriculas.curso_id', $curso->id)
                ->where('matriculas.vigente', true)
                ->where('calificaciones.valor', '>', 0)
                ->whereIn('calificaciones.asignatura_curso_id', $asignaturasPermitidas->select('id'));
            $notas = (clone $calificaciones)->pluck('calificaciones.valor')
                ->map(fn ($valor) => (float) $valor)
                ->all();

            // 2. ENMASCARAMIENTO (Ley 19.628)
            $nombreReal = trim($estudiante->nombres.' '.$estudiante->apellidos);
            $runReal = $estudiante->identificadorInterno ?? $estudiante->run ?? 'Sin Registro';

            $promedio = count($notas) > 0 ? array_sum($notas) / count($notas) : null;
            $promedioFmt = $promedio !== null ? number_format($promedio, 1) : 'sin promedio numérico';
            $listaNotas = count($notas) > 0 ? implode(', ', $notas) : 'Sin notas numéricas registradas';

            // 3. Resolver credenciales y preferencias de IA del usuario (o fallback a Groq del sistema)
            $credenciales = $iaService->resolverCredencialesAgente(
                $request->user(),
                'informes',
                array_filter([
                    'modelo_id' => $request->input('modelo_id'),
                    'tono_ia' => $request->input('tono_ia'),
                    'extension_ia' => $request->input('extension_ia'),
                    'precision_ia' => $request->input('precision_ia'),
                ], fn ($v) => $v !== null && $v !== '')
            );

            $destinatario = $request->destinatario;
            $privacidad = app(PrivacidadService::class);
            $sanear = function (string $texto) use ($privacidad, $estudiante, $runReal): string {
                $anonimizado = $privacidad->anonimizar($texto, [$estudiante])['texto'];
                $unificado = str_replace(['[ALUMNO_1]', '[ALUMNO_SIN_ESPECIFICAR]'], '[ESTUDIANTE]', $anonimizado);

                return $privacidad->ocultarContactos(str_ireplace((string) $runReal, '[RUN]', $unificado));
            };
            $observaciones = $sanear((string) $request->palabras_clave);
            $textoPalabrasClave = $observaciones !== ''
                ? "Considera además estos puntos clave observados por el profesor: {$observaciones}."
                : '';

            $instrucciones = $sanear($credenciales['instrucciones_personalizadas']);
            $extraInstrucciones = $instrucciones !== ''
                ? "Instrucción adicional del docente: {$instrucciones}."
                : '';

            // 4. Prompt de usuario ocultando la identidad
            $prompt = "Redacta un informe pedagógico formal y respetuoso dirigido a: {$destinatario}.
            El estudiante [ESTUDIANTE] (RUT: [RUN]), perteneciente a [CURSO], tiene un promedio de {$promedioFmt} en las calificaciones autorizadas para este docente.
            Sus calificaciones recientes son: {$listaNotas}.
            
            {$textoPalabrasClave}
            {$credenciales['instruccion_tono']}
            {$credenciales['instruccion_extension']}
            {$extraInstrucciones}
            
            Escribe exactamente 3 párrafos formales:
            1. Situación académica actual basada en sus notas.
            2. Fortalezas actitudinales o análisis de los puntos clave mencionados.
            3. Sugerencias de mejora pedagógica o derivación.
            
            IMPORTANTE: No uses formato Markdown (ni asteriscos, ni negritas, ni tablas). Escribe solo en texto plano con saltos de línea.";

            if ($esApoyo) {
                $evidencia = $calificaciones
                    ->join('asignatura_curso', 'asignatura_curso.id', '=', 'calificaciones.asignatura_curso_id')
                    ->join('asignaturas', 'asignaturas.id', '=', 'asignatura_curso.asignatura_id')
                    ->orderBy('calificaciones.semestre')
                    ->orderBy('calificaciones.fecha')
                    ->get(['calificaciones.valor', 'calificaciones.semestre', 'calificaciones.asignatura_curso_id', 'asignaturas.nombre as asignatura_nombre']);
                $alertas = RendimientoAcademico::resumir($evidencia)['alertas'];
                if ($alertas === []) {
                    throw ValidationException::withMessages([
                        'estudiante_id' => 'El estudiante no registra asignaturas bajo 4,0 para sugerir un apoyo.',
                    ]);
                }

                $detalle = collect($alertas)->map(static function (array $alerta): string {
                    $porSemestre = collect($alerta['notas'])->groupBy('semestre')
                        ->map(static fn ($notas, $semestre) => "Semestre {$semestre}: ".implode(', ', $notas->pluck('valor')->all()));

                    return "{$alerta['asignatura']} (promedio {$alerta['promedio']}). ".$porSemestre->implode('; ');
                })->implode("\n");
                $prompt = 'Prepara un borrador breve de apoyo para que lo revise el profesor jefe. '
                    .'Sugiere una acción de refuerzo y cómo evaluar su avance. Usa solo las notas de la evidencia. '
                    ."No infieras causas ni decidas la promoción. Escribe en texto plano.\n{$detalle}";
            }

            if (mb_strlen($prompt) > 32000) {
                return response()->json(['error' => 'El contexto es demasiado extenso para generar el informe.'], 422);
            }

            // 5. Petición multi-proveedor vía ProveedorIAAdapter
            if (empty($credenciales['api_key'])) {
                return response()->json([
                    'error' => 'Falta configurar una API Key de IA. Activa el plan del colegio o conecta tu clave en Configuración → IA.',
                    'requiere_configuracion' => true,
                ], 422);
            }

            $proveedor = (string) ($credenciales['proveedor'] ?? 'groq');
            $presupuesto = ProveedorIAAdapter::presupuestoTokens($proveedor, (string) $credenciales['model'], (int) $credenciales['max_tokens']);
            $endpoint = ProveedorIAAdapter::endpointGeneracion($proveedor);
            $peticion = ProveedorIAAdapter::prepararPeticion($proveedor, [
                'model' => $credenciales['model'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Eres un profesor jefe y orientador experto en redacción de informes pedagógicos formales.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
                'temperature' => $credenciales['temperature'],
                'max_tokens' => $presupuesto,
            ]);

            $cliente = ConexionIA::cliente($credenciales['base_url'], $credenciales['headers'], 30);
            $response = $cliente->post($endpoint, $peticion);
            $usoRespaldoGroq = false;

            if ($proveedor === 'groq' && ProveedorIAAdapter::esErrorLimiteTemporal($response)) {
                $respaldo = ProveedorIAAdapter::modeloRespaldoGroq((string) $credenciales['model']);
                if ($respaldo !== null) {
                    $usoRespaldoGroq = true;
                    $credenciales['model'] = $respaldo['model'];
                    $credenciales['modelo_nombre'] = $respaldo['nombre'];
                    $peticion = ProveedorIAAdapter::prepararPeticion($proveedor, [
                        'model' => $credenciales['model'],
                        'messages' => [
                            [
                                'role' => 'system',
                                'content' => 'Eres un profesor jefe y orientador experto en redacción de informes pedagógicos formales.',
                            ],
                            [
                                'role' => 'user',
                                'content' => $prompt,
                            ],
                        ],
                        'temperature' => $credenciales['temperature'],
                        'max_tokens' => ProveedorIAAdapter::presupuestoTokens($proveedor, (string) $credenciales['model'], (int) $credenciales['max_tokens']),
                    ]);
                    $response = $cliente->post($endpoint, $peticion);
                }
            }

            $extraida = $response->successful() ? ProveedorIAAdapter::extraerRespuesta($response, $proveedor) : null;
            if ($response->successful() && ($extraida['finish_reason'] ?? null) === 'length') {
                $iaService->registrarConsumoYCuota($request->user(), $credenciales, $response);
                $tokensRestantesHeader = $response->header('x-ratelimit-remaining-tokens');
                $tokensRestantes = ($tokensRestantesHeader !== '' && is_numeric($tokensRestantesHeader))
                    ? (int) $tokensRestantesHeader
                    : null;

                if ($proveedor === 'groq' && ! $usoRespaldoGroq && $tokensRestantes !== null && $tokensRestantes < 2500) {
                    $respaldo = ProveedorIAAdapter::modeloRespaldoGroq((string) $credenciales['model']);
                    if ($respaldo !== null) {
                        $usoRespaldoGroq = true;
                        $credenciales['model'] = $respaldo['model'];
                        $credenciales['modelo_nombre'] = $respaldo['nombre'];
                        $peticion['model'] = $respaldo['model'];
                        if (! ProveedorIAAdapter::esModeloRazonamientoGroq($respaldo['model'])) {
                            unset($peticion['reasoning_effort']);
                        }
                    }
                }

                ProveedorIAAdapter::ampliarParaReintento($proveedor, $peticion, "\nRedacta de forma íntegra y concisa.");
                $response = $cliente->post($endpoint, $peticion);

                if ($proveedor === 'groq' && ! $usoRespaldoGroq && ProveedorIAAdapter::esErrorLimiteTemporal($response)) {
                    $respaldo = ProveedorIAAdapter::modeloRespaldoGroq((string) $credenciales['model']);
                    if ($respaldo !== null) {
                        $usoRespaldoGroq = true;
                        $credenciales['model'] = $respaldo['model'];
                        $credenciales['modelo_nombre'] = $respaldo['nombre'];
                        $peticion['model'] = $respaldo['model'];
                        if (! ProveedorIAAdapter::esModeloRazonamientoGroq($respaldo['model'])) {
                            unset($peticion['reasoning_effort']);
                        }
                        $response = $cliente->post($endpoint, $peticion);
                    }
                }

                $extraida = $response->successful() ? ProveedorIAAdapter::extraerRespuesta($response, $proveedor) : null;
            }

            if ($response->successful()) {
                $iaService->registrarConsumoYCuota($request->user(), $credenciales, $response);
                $informeTokenizado = trim((string) ($extraida['content'] ?? ''));

                if ($informeTokenizado === '') {
                    return response()->json([
                        'error' => 'El proveedor de IA devolvió una respuesta vacía. Intenta generar el informe nuevamente.',
                    ], 502);
                }

                // 6. RESTAURACIÓN DE DATOS (Des-enmascaramiento)
                $informeFinal = str_replace(
                    ['[ESTUDIANTE]', '[ALUMNO_1]', '[RUN]', '[CURSO]'],
                    [$nombreReal, $nombreReal, $runReal, $cursoTexto],
                    $informeTokenizado
                );

                return response()->json([
                    'success' => true,
                    'informe' => $informeFinal,
                    'modelo' => $credenciales['model'],
                    'proveedor' => $credenciales['proveedor_nombre'],
                ])->header('Cache-Control', 'no-store');
            }

            Log::warning(
                'El proveedor rechazó el informe.',
                ProveedorIAAdapter::metadatosErrorSeguro($response, $proveedor, (string) $credenciales['model'])
            );

            return response()->json([
                'error' => ProveedorIAAdapter::mensajeErrorSeguro($response, (string) ($credenciales['proveedor_nombre'] ?? 'IA'), (string) $credenciales['model']),
            ], $response->status() === 429 ? 429 : 502);

        } catch (ValidationException $e) {
            throw $e;
        } catch (ConnectionException) {
            Log::warning('No fue posible conectar con el proveedor de informes.');

            return response()->json([
                'error' => 'No fue posible conectar con el proveedor de IA.',
                'codigo' => 'IA_PROVEEDOR_SIN_CONEXION',
            ], 503);
        } catch (\Throwable $e) {
            Log::error('No se pudo generar el informe.', ['tipo' => $e::class]);

            return response()->json([
                'error' => 'No se pudo generar el informe. Intenta nuevamente.',
            ], 500);
        }
    }
}
