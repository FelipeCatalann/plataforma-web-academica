import React from 'react';
import { router } from '@inertiajs/react';

export default function SelectorAnioEscolar({
    temporadaActual,
    aniosDisponibles = [],
    rutaDestino,
    etiqueta = 'Año escolar',
    compacto = false,
}) {
    if (!temporadaActual || !Array.isArray(aniosDisponibles) || aniosDisponibles.length === 0) {
        return null;
    }

    const anioActual = temporadaActual.anio;

    const manejarCambio = (e) => {
        const nuevoAnio = Number(e.target.value);
        if (!nuevoAnio || nuevoAnio === anioActual) return;
        router.get(rutaDestino, { anio: nuevoAnio }, { preserveScroll: true });
    };

    const badgeEstado = temporadaActual.es_cerrado
        ? { texto: 'Histórico', clases: 'bg-amber-50 text-amber-800 border-amber-200' }
        : temporadaActual.es_actual
          ? { texto: 'Activo', clases: 'bg-emerald-50 text-emerald-700 border-emerald-200' }
          : { texto: 'Abierto', clases: 'bg-blue-50 text-blue-700 border-blue-200' };

    return (
        <div
            className={`rounded-xl border border-slate-200 bg-slate-50 ${
                compacto ? 'p-2.5 space-y-1.5' : 'p-3.5 space-y-2'
            }`}
        >
            <div className="flex items-center justify-between gap-2">
                <label
                    htmlFor={`selector-anio-${rutaDestino}`}
                    className="text-[11px] font-extrabold text-slate-600 uppercase tracking-wider"
                >
                    {etiqueta}
                </label>
                <span
                    className={`px-2 py-0.5 rounded-full text-[10px] font-extrabold border ${badgeEstado.clases}`}
                >
                    {badgeEstado.texto}
                </span>
            </div>

            {aniosDisponibles.length > 1 ? (
                <select
                    id={`selector-anio-${rutaDestino}`}
                    value={anioActual}
                    onChange={manejarCambio}
                    className="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs sm:text-sm font-bold text-slate-900 tabular-nums focus:border-sape-burdeo focus:ring-sape-burdeo/20"
                >
                    {aniosDisponibles.map((item) => {
                        const sufijo = item.es_cerrado
                            ? 'Histórico'
                            : item.es_actual
                              ? 'Año actual'
                              : 'Abierto';
                        return (
                            <option key={item.anio} value={item.anio}>
                                {item.anio} · {sufijo}
                            </option>
                        );
                    })}
                </select>
            ) : (
                <div className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs sm:text-sm font-extrabold text-slate-900 tabular-nums">
                    Temporada {anioActual}
                </div>
            )}
        </div>
    );
}
