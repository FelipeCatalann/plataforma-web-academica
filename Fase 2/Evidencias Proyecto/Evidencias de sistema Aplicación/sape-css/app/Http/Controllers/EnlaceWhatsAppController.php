<?php

namespace App\Http\Controllers;

use App\Models\Apoderado;
use App\Models\Curso;
use App\Models\EnlaceWhatsApp;
use App\Models\Matricula;
use App\Models\RegistroBitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class EnlaceWhatsAppController extends Controller
{
    /**
     * INDG-19 / HUF-05: Prepara y registra un enlace Click-to-Chat (wa.me) con mensaje
     * revisado y preestructurado por el Profesor Jefe para envío personal sin costo de API/bot.
     */
    public function prepararEnlace(Request $request): JsonResponse
    {
        abort_unless(
            config('sape.whatsapp_habilitado', false),
            410,
            'El canal de WhatsApp se encuentra desactivado. Utiliza Correo Gmail.'
        );

        $validated = $request->validate([
            'estudiante_id' => 'required|uuid',
            'curso_id' => 'required|uuid',
            'telefono' => 'required|string|min:8|max:25',
            'mensaje' => 'required|string|min:10|max:2000',
            'criterio' => 'nullable|string|max:100',
        ]);

        $telefonoNormalizado = EnlaceWhatsApp::normalizarTelefono($validated['telefono']);

        if (strlen($telefonoNormalizado) < 11 || strlen($telefonoNormalizado) > 15) {
            return response()->json([
                'message' => 'El número telefónico del apoderado no es válido. Use el formato +569XXXXXXXX.',
                'errors' => [
                    'telefono' => ['El número telefónico debe incluir código de país y 9 dígitos móviles (ej. +56912345678).'],
                ],
            ], 422);
        }

        return DB::transaction(fn () => $this->registrarEnlace($request, $validated, $telefonoNormalizado));
    }

    public function confirmarContacto(Request $request, EnlaceWhatsApp $enlace): JsonResponse
    {
        abort_unless(config('sape.whatsapp_habilitado', false), 410);
        abort_unless((string) $enlace->user_id === (string) $request->user()->id, 403);

        return DB::transaction(function () use ($request, $enlace): JsonResponse {
            $matricula = $enlace->matricula()->firstOrFail();
            $curso = Curso::query()->lockForUpdate()->findOrFail($matricula->curso_id);
            Gate::authorize('verCursoCompleto', $curso);
            $matricula = Matricula::where('vigente', true)->lockForUpdate()->findOrFail($matricula->id);
            $enlace = EnlaceWhatsApp::where('matricula_id', $matricula->id)->lockForUpdate()->findOrFail($enlace->id);

            if ($enlace->estado !== 'CONTACTO_CONFIRMADO') {
                $ahora = now();
                $metadatos = ['curso_id' => $curso->id, 'matricula_id' => $matricula->id];
                $enlace->update(['estado' => 'CONTACTO_CONFIRMADO']);
                RegistroBitacora::create([
                    'id' => (string) Str::uuid(),
                    'user_id' => $request->user()->id,
                    'accion' => 'CONFIRMAR_CONTACTO_WHATSAPP',
                    'recursoTipo' => 'EnlaceWhatsApp',
                    'recursoId' => $enlace->id,
                    'metadatos' => $metadatos,
                    'hashIntegridad' => hash('sha256', json_encode($metadatos).'|'.$ahora->toIso8601String()),
                    'creadoEn' => $ahora,
                ]);
            }

            return response()->json(['estado' => $enlace->estado])->header('Cache-Control', 'no-store');
        });
    }

    private function registrarEnlace(Request $request, array $validated, string $telefonoNormalizado): JsonResponse
    {
        $curso = Curso::query()->lockForUpdate()->find($validated['curso_id']);
        abort_if(! $curso, 404, 'El curso ya no está disponible.');
        Gate::authorize('verCursoCompleto', $curso);
        $matricula = Matricula::where('estudiante_id', $validated['estudiante_id'])
            ->where('curso_id', $validated['curso_id'])
            ->where('vigente', true)
            ->lockForUpdate()
            ->first();

        if (! $matricula) {
            return response()->json([
                'message' => 'No se encontró una matrícula activa para el estudiante en este curso.',
            ], 404);
        }

        $telefonoConMas = '+'.$telefonoNormalizado;

        $apoderado = $matricula->apoderado()->lockForUpdate()->first();
        $contactoCompartido = $apoderado && Matricula::where('apoderado_id', $apoderado->id)
            ->where('id', '!=', $matricula->id)->exists();

        if ($apoderado && ! $contactoCompartido) {
            $apoderado->update([
                'telefono' => $telefonoConMas,
                'telefonoVigente' => true,
            ]);
        } elseif (! $apoderado || $apoderado->telefono !== $telefonoConMas || ! $apoderado->telefonoVigente) {
            $apoderado = Apoderado::create([
                'id' => (string) Str::uuid(),
                'nombre' => $apoderado?->nombre ?? 'Apoderado registrado por docente',
                'telefono' => $telefonoConMas,
                'telefonoVigente' => true,
            ]);
            $matricula->update(['apoderado_id' => $apoderado->id]);
        }

        $mensajeLimpio = trim($validated['mensaje']);
        $urlCompleta = EnlaceWhatsApp::construirUrl($telefonoNormalizado, $mensajeLimpio);

        $now = now();
        $enlaceId = (string) Str::uuid();

        $enlace = EnlaceWhatsApp::create([
            'id' => $enlaceId,
            'user_id' => $request->user()->id,
            'matricula_id' => $matricula->id,
            // La columna url tiene límite varchar(500) en migración; truncamos solo el espejo en BD si excede
            'url' => Str::limit($urlCompleta, 495, ''),
            'mensajePrellenado' => $mensajeLimpio,
            'telefonoDestinoSnapshot' => $telefonoConMas,
            'estado' => 'PREPARADO',
            'generadoEn' => $now,
        ]);

        $metadatos = [
            'criterio' => $validated['criterio'] ?? 'seguimiento_general',
            'curso_id' => $validated['curso_id'],
            'estudiante_id' => $validated['estudiante_id'],
            'matricula_id' => $matricula->id,
            'telefono_destino' => $telefonoConMas,
        ];

        RegistroBitacora::create([
            'id' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'accion' => 'PREPARAR_ENLACE_WHATSAPP',
            'recursoTipo' => 'EnlaceWhatsApp',
            'recursoId' => $enlace->id,
            'metadatos' => $metadatos,
            'hashIntegridad' => hash('sha256', json_encode($metadatos).'|'.$now->toIso8601String()),
            'creadoEn' => $now,
        ]);

        return response()->json([
            'success' => true,
            'url' => $urlCompleta,
            'enlace' => [
                'id' => $enlace->id,
                'estado' => $enlace->estado,
                'confirmable' => true,
                'telefonoDestinoSnapshot' => $enlace->telefonoDestinoSnapshot,
                'mensajePrellenado' => $enlace->mensajePrellenado,
                'generadoEn' => $enlace->generadoEn?->toIso8601String(),
                'criterio' => $metadatos['criterio'],
            ],
        ]);
    }
}
