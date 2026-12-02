<?php

namespace App\Services;

use App\Models\AnioEscolar;
use App\Models\RegistroBitacora;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TemporadaEscolarService
{
    public const ANIO_MINIMO = 2020;

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_CERRADO = 'cerrado';

    public function tablaDisponible(): bool
    {
        return Schema::hasTable('anios_escolares');
    }

    /**
     * Rango operativo válido para aceptar planillas y abrir temporadas.
     *
     * @return array{min: int, max: int}
     */
    public function rangoAniosPermitidos(): array
    {
        $referencia = max((int) now()->year, $this->anioActivo());

        return [
            'min' => self::ANIO_MINIMO,
            'max' => $referencia + 2,
        ];
    }

    /**
     * Sincroniza cualquier año presente en `cursos` que aún no exista en `anios_escolares`
     * y garantiza que siempre exista un único año marcado como actual.
     */
    public function sincronizarDesdeCursos(): void
    {
        if (! $this->tablaDisponible()) {
            return;
        }

        $aniosEnCursos = DB::table('cursos')
            ->select('anioEscolar')
            ->distinct()
            ->pluck('anioEscolar')
            ->map(static fn ($a) => (int) $a)
            ->filter(static fn (int $a) => $a >= 2000 && $a <= 2100)
            ->unique()
            ->values();

        $registrados = AnioEscolar::query()->pluck('anio')->map(static fn ($a) => (int) $a)->all();
        $mapaRegistrados = array_flip($registrados);
        $now = now();

        foreach ($aniosEnCursos as $anio) {
            if (! isset($mapaRegistrados[$anio])) {
                DB::table('anios_escolares')->insertOrIgnore([
                    'anio' => $anio,
                    'estado' => self::ESTADO_ACTIVO,
                    'es_actual' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $mapaRegistrados[$anio] = true;
            }
        }

        if ($mapaRegistrados === []) {
            $anioCalendario = (int) $now->year;
            DB::table('anios_escolares')->insertOrIgnore([
                'anio' => $anioCalendario,
                'estado' => self::ESTADO_ACTIVO,
                'es_actual' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        $actualExiste = AnioEscolar::query()->where('es_actual', true)->exists();
        if (! $actualExiste) {
            $candidato = AnioEscolar::query()
                ->where('estado', self::ESTADO_ACTIVO)
                ->orderByDesc('anio')
                ->first()
                ?? AnioEscolar::query()->orderByDesc('anio')->first();

            if ($candidato) {
                $candidato->es_actual = true;
                $candidato->save();
            }
        }
    }

    public function anioActivo(): int
    {
        if (! $this->tablaDisponible()) {
            $mayor = DB::table('cursos')->max('anioEscolar');

            return $mayor ? (int) $mayor : (int) now()->year;
        }

        $actual = AnioEscolar::query()->where('es_actual', true)->value('anio');
        if ($actual !== null) {
            return (int) $actual;
        }

        $this->sincronizarDesdeCursos();
        $actual = AnioEscolar::query()->where('es_actual', true)->value('anio');

        return $actual !== null ? (int) $actual : (int) now()->year;
    }

    public function esCerrado(int $anio): bool
    {
        if (! $this->tablaDisponible()) {
            return false;
        }

        return AnioEscolar::query()
            ->where('anio', $anio)
            ->where('estado', self::ESTADO_CERRADO)
            ->exists();
    }

    /**
     * Valida que la temporada exista registrada en `anios_escolares` y esté abierta para importación.
     * Quien invoque este método dentro de una transacción de importación debe llamar antes a
     * `sincronizarDesdeCursos()` fuera de la transacción para no registrar años no autorizados.
     */
    public function validarTemporadaHabilitadaParaImportacion(int $anio): void
    {
        if (! $this->tablaDisponible()) {
            return;
        }

        $temporada = AnioEscolar::query()->find($anio);

        if (! $temporada) {
            $anioActivo = $this->anioActivo();
            $anioSiguiente = $anioActivo + 1;

            if ($anio === $anioSiguiente) {
                throw ValidationException::withMessages([
                    'archivo_excel' => "La temporada {$anio} aún no está activa. Primero presiona \"Pasar al año {$anio}\" en Configuración → Temporadas Escolares.",
                ]);
            }

            throw ValidationException::withMessages([
                'archivo_excel' => "No puedes subir planillas del año {$anio} mientras la temporada actual es {$anioActivo}. Solo se aceptan archivos del año actual o de un año histórico reabierto para corrección.",
            ]);
        }

        if ($temporada->esCerrado()) {
            throw ValidationException::withMessages([
                'archivo_excel' => "La temporada escolar {$anio} está cerrada (modo histórico). Reábrela en Configuración → Temporadas Escolares antes de importar archivos de ese año.",
            ]);
        }
    }

    public function asegurarAnioRegistrado(int $anio): ?AnioEscolar
    {
        if (! $this->tablaDisponible()) {
            return null;
        }

        $this->sincronizarDesdeCursos();

        $existente = AnioEscolar::query()->find($anio);
        if ($existente) {
            return $existente;
        }

        $hayActual = AnioEscolar::query()->where('es_actual', true)->exists();

        return AnioEscolar::create([
            'anio' => $anio,
            'estado' => self::ESTADO_ACTIVO,
            'es_actual' => ! $hayActual,
        ]);
    }

    /**
     * Lista de temporadas disponibles ordenadas descendentemente con conteos reales.
     *
     * @param  ?list<int>  $soloAnios
     * @return list<array{anio: int, estado: string, es_actual: bool, es_cerrado: bool, cerrado_en: ?string, cursos_count: int, estudiantes_count: int}>
     */
    public function aniosDisponibles(?array $soloAnios = null): array
    {
        $this->sincronizarDesdeCursos();

        $cursosStats = DB::table('cursos')
            ->leftJoin('matriculas', 'matriculas.curso_id', '=', 'cursos.id')
            ->select(
                'cursos.anioEscolar as anio',
                DB::raw('COUNT(DISTINCT cursos.id) as cursos_count'),
                DB::raw('COUNT(matriculas.id) as estudiantes_count')
            )
            ->groupBy('cursos.anioEscolar')
            ->get()
            ->keyBy(static fn ($row) => (int) $row->anio);

        if (! $this->tablaDisponible()) {
            $anios = $cursosStats->keys()->map(static fn ($a) => (int) $a)->all();
            if ($anios === []) {
                $anios = [(int) now()->year];
            }
            if ($soloAnios !== null) {
                $anios = array_values(array_intersect($anios, $soloAnios));
            }
            rsort($anios);
            $activo = $anios[0] ?? (int) now()->year;

            return array_map(static function (int $anio) use ($activo, $cursosStats): array {
                $stat = $cursosStats->get($anio);

                return [
                    'anio' => $anio,
                    'estado' => self::ESTADO_ACTIVO,
                    'es_actual' => $anio === $activo,
                    'es_cerrado' => false,
                    'cerrado_en' => null,
                    'cursos_count' => (int) ($stat->cursos_count ?? 0),
                    'estudiantes_count' => (int) ($stat->estudiantes_count ?? 0),
                ];
            }, $anios);
        }

        $query = AnioEscolar::query()->orderByDesc('anio');
        if ($soloAnios !== null) {
            if ($soloAnios === []) {
                return [];
            }
            $query->whereIn('anio', array_values(array_unique(array_map('intval', $soloAnios))));
        }

        return $query->get()->map(static function (AnioEscolar $item) use ($cursosStats): array {
            $stat = $cursosStats->get((int) $item->anio);

            return [
                'anio' => (int) $item->anio,
                'estado' => (string) $item->estado,
                'es_actual' => (bool) $item->es_actual,
                'es_cerrado' => $item->esCerrado(),
                'cerrado_en' => $item->cerrado_en?->toIso8601String(),
                'cursos_count' => (int) ($stat->cursos_count ?? 0),
                'estudiantes_count' => (int) ($stat->estudiantes_count ?? 0),
            ];
        })->values()->all();
    }

    /**
     * Resuelve el año escolar a visualizar en un panel, garantizando siempre una temporada válida.
     *
     * @param  ?list<int>  $soloAnios
     * @return array{
     *     anio: int,
     *     anio_activo: int,
     *     estado: string,
     *     es_actual: bool,
     *     es_cerrado: bool,
     *     es_historico: bool,
     *     anios_disponibles: list<array<string, mixed>>
     * }
     */
    public function resolverTemporada(?int $anioSolicitado = null, ?array $soloAnios = null): array
    {
        $anioActivo = $this->anioActivo();
        $disponibles = $this->aniosDisponibles($soloAnios);
        $mapa = [];
        foreach ($disponibles as $item) {
            $mapa[$item['anio']] = $item;
        }

        $elegido = null;
        if ($anioSolicitado !== null && isset($mapa[$anioSolicitado])) {
            $elegido = $mapa[$anioSolicitado];
        } elseif (isset($mapa[$anioActivo])) {
            $elegido = $mapa[$anioActivo];
        } elseif ($disponibles !== []) {
            $elegido = $disponibles[0];
        }

        if ($elegido === null) {
            return [
                'anio' => $anioActivo,
                'anio_activo' => $anioActivo,
                'estado' => self::ESTADO_ACTIVO,
                'es_actual' => true,
                'es_cerrado' => false,
                'es_historico' => false,
                'anios_disponibles' => [],
            ];
        }

        $esCerrado = (bool) $elegido['es_cerrado'];

        return [
            'anio' => (int) $elegido['anio'],
            'anio_activo' => $anioActivo,
            'estado' => (string) $elegido['estado'],
            'es_actual' => (bool) $elegido['es_actual'],
            'es_cerrado' => $esCerrado,
            'es_historico' => $esCerrado,
            'anios_disponibles' => $disponibles,
        ];
    }

    public function abrirTemporada(
        User $admin,
        int $anio
    ): AnioEscolar {
        $this->sincronizarDesdeCursos();

        $anioActual = $this->anioActivo();
        $anioSiguiente = $anioActual + 1;

        if ($anio !== $anioSiguiente) {
            throw ValidationException::withMessages([
                'anio' => "Desde la temporada actual {$anioActual} solo puedes pasar al año escolar siguiente ({$anioSiguiente}).",
            ]);
        }

        return DB::transaction(function () use ($admin, $anio, $anioActual): AnioEscolar {
            $temporada = AnioEscolar::query()->lockForUpdate()->find($anio);

            if (! $temporada) {
                $temporada = AnioEscolar::create([
                    'anio' => $anio,
                    'estado' => self::ESTADO_ACTIVO,
                    'es_actual' => false,
                ]);
            } else {
                $temporada->estado = self::ESTADO_ACTIVO;
                $temporada->cerrado_en = null;
                $temporada->cerrado_por = null;
            }

            AnioEscolar::query()->where('anio', '!=', $anio)->update(['es_actual' => false]);
            $temporada->es_actual = true;
            $temporada->save();

            // Al avanzar al siguiente año escolar, el año anterior se cierra automáticamente en modo histórico.
            $anterior = AnioEscolar::query()->lockForUpdate()->find($anioActual);
            $cerroAnterior = false;
            if ($anterior && ! $anterior->esCerrado()) {
                $anterior->estado = self::ESTADO_CERRADO;
                $anterior->cerrado_en = now();
                $anterior->cerrado_por = $admin->id;
                $anterior->save();
                $cerroAnterior = true;
            }

            $this->registrarBitacora($admin, 'AVANZAR_TEMPORADA_ESCOLAR', [
                'anio_anterior' => $anioActual,
                'anio' => $anio,
                'cerro_anterior' => $cerroAnterior,
            ]);

            return $temporada->fresh();
        });
    }

    /**
     * Revierte el último paso de temporada (ej. 2027 → 2026) únicamente si la temporada actual
     * todavía no tiene ningún curso cargado y existe la temporada inmediatamente anterior.
     */
    public function deshacerUltimoAvance(User $admin): AnioEscolar
    {
        $this->sincronizarDesdeCursos();

        return DB::transaction(function () use ($admin): AnioEscolar {
            $anioActual = $this->anioActivo();
            $anioAnterior = $anioActual - 1;

            $actual = AnioEscolar::query()->lockForUpdate()->find($anioActual);
            $anterior = AnioEscolar::query()->lockForUpdate()->find($anioAnterior);

            if (! $actual || ! $anterior) {
                throw ValidationException::withMessages([
                    'anio' => "No existe una temporada anterior ({$anioAnterior}) disponible para deshacer el cambio.",
                ]);
            }

            $cursosActual = DB::table('cursos')->where('anioEscolar', $anioActual)->count();
            if ($cursosActual > 0) {
                throw ValidationException::withMessages([
                    'anio' => "No puedes deshacer el paso a {$anioActual} porque ya tiene {$cursosActual} curso(s) cargado(s).",
                ]);
            }

            if (AnioEscolar::query()->where('anio', '>', $anioActual)->exists()) {
                throw ValidationException::withMessages([
                    'anio' => "No puedes deshacer el año {$anioActual} porque existen temporadas posteriores registradas.",
                ]);
            }

            $actual->delete();

            AnioEscolar::query()->where('anio', '!=', $anioAnterior)->update(['es_actual' => false]);
            $anterior->estado = self::ESTADO_ACTIVO;
            $anterior->es_actual = true;
            $anterior->cerrado_en = null;
            $anterior->cerrado_por = null;
            $anterior->save();

            $this->registrarBitacora($admin, 'DESHACER_AVANCE_TEMPORADA', [
                'anio_revertido' => $anioActual,
                'anio_restaurado' => $anioAnterior,
            ]);

            return $anterior->fresh();
        });
    }

    public function cambiarEstado(User $admin, int $anio, string $nuevoEstado): AnioEscolar
    {
        if (! in_array($nuevoEstado, [self::ESTADO_ACTIVO, self::ESTADO_CERRADO], true)) {
            throw ValidationException::withMessages([
                'estado' => 'Estado de temporada no válido.',
            ]);
        }

        return DB::transaction(function () use ($admin, $anio, $nuevoEstado): AnioEscolar {
            $this->sincronizarDesdeCursos();
            $anioActual = $this->anioActivo();

            $temporada = AnioEscolar::query()->lockForUpdate()->find($anio);
            if (! $temporada) {
                throw ValidationException::withMessages([
                    'anio' => "La temporada {$anio} no existe en el sistema.",
                ]);
            }

            if ($temporada->es_actual || $anio >= $anioActual) {
                throw ValidationException::withMessages([
                    'estado' => "El año actual ({$anioActual}) no se cierra manualmente; se cerrará automáticamente cuando pases al año siguiente.",
                ]);
            }

            if ($nuevoEstado === self::ESTADO_CERRADO) {
                $temporada->estado = self::ESTADO_CERRADO;
                $temporada->cerrado_en = now();
                $temporada->cerrado_por = $admin->id;
                $temporada->save();

                $this->registrarBitacora($admin, 'CERRAR_TEMPORADA_ESCOLAR', [
                    'anio' => $anio,
                ]);
            } else {
                $temporada->estado = self::ESTADO_ACTIVO;
                $temporada->cerrado_en = null;
                $temporada->cerrado_por = null;
                $temporada->save();

                $this->registrarBitacora($admin, 'REABRIR_TEMPORADA_ESCOLAR', [
                    'anio' => $anio,
                ]);
            }

            return $temporada->fresh();
        });
    }

    private function registrarBitacora(User $admin, string $accion, array $metadatos): void
    {
        $now = now();
        RegistroBitacora::create([
            'id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'accion' => $accion,
            'recursoTipo' => 'AnioEscolar',
            'recursoId' => (string) Str::uuid(),
            'metadatos' => $metadatos,
            'hashIntegridad' => hash('sha256', (json_encode($metadatos, JSON_UNESCAPED_UNICODE) ?: '{}').'|'.$now->toIso8601String()),
            'creadoEn' => $now,
        ]);
    }
}
