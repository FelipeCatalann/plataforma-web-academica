<?php

namespace App\Imports;

use App\Services\TemporadaEscolarService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IdentidadSyscol
{
    /**
     * @param  array{min: int, max: int}|null  $rangoPermitido
     */
    public static function datos(Collection $fila, string $hoja, int $numero, ?array $rangoPermitido = null): array
    {
        $anio = trim((string) ($fila['ano'] ?? ''));
        $nivel = trim((string) ($fila['grado'] ?? ''));
        $letra = strtoupper(trim((string) ($fila['curso'] ?? '')));
        $run = trim((string) ($fila['run_token'] ?? ''));

        if (! preg_match('/^20\d{2}$/D', $anio) || ! preg_match('/^[1-8]$/D', $nivel)
            || ! preg_match('/^[A-Z]$/D', $letra) || $run === '' || mb_strlen($run) > 32) {
            self::rechazar($hoja, $numero, 'Revisa año, grado, letra e identificador del estudiante.');
        }

        $anioInt = (int) $anio;
        $rango = $rangoPermitido ?? app(TemporadaEscolarService::class)->rangoAniosPermitidos();
        if ($anioInt < $rango['min'] || $anioInt > $rango['max']) {
            self::rechazar(
                $hoja,
                $numero,
                "El año escolar {$anioInt} está fuera del rango permitido ({$rango['min']}–{$rango['max']})."
            );
        }

        return [
            'curso' => ['anioEscolar' => $anioInt, 'nivel' => $nivel, 'letra' => $letra],
            'run' => $run,
        ];
    }

    /**
     * @param  array{anioEscolar: int, nivel: string, letra: string}  $curso
     */
    public static function claveCurso(array $curso): string
    {
        return $curso['anioEscolar'].':'.$curso['nivel'].':'.$curso['letra'];
    }

    public static function curso(array $identidad, string $hoja, int $numero): ?object
    {
        $cursos = DB::table('cursos')->where($identidad)->limit(2)->get();
        if ($cursos->count() > 1) {
            self::rechazar($hoja, $numero, 'El año, grado y letra coinciden con más de un curso.');
        }

        return $cursos->first();
    }

    public static function rechazar(string $hoja, int $numero, string $motivo): never
    {
        throw ValidationException::withMessages([
            'archivo_excel' => "Hoja {$hoja}, fila {$numero}. {$motivo}",
        ]);
    }
}
