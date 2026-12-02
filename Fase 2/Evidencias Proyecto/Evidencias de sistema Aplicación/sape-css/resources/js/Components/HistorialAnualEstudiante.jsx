import React from 'react';

export default function HistorialAnualEstudiante({
    historialAnios = [],
    promedioActual = null,
    anioActual = null,
}) {
    const promActualNum = promedioActual !== null ? parseFloat(promedioActual) : NaN;

    return (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-extrabold text-slate-900">
                        Historial de años anteriores
                    </h2>
                    <p className="text-xs text-slate-600 mt-0.5">
                        Trayectoria registrada del estudiante en otras temporadas escolares.
                    </p>
                </div>
                {historialAnios.length > 0 && (
                    <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-extrabold bg-slate-100 text-slate-700 border border-slate-200 tabular-nums self-start sm:self-auto">
                        {historialAnios.length} {historialAnios.length === 1 ? 'temporada' : 'temporadas'}
                    </span>
                )}
            </div>

            {historialAnios.length === 0 ? (
                <div className="px-6 py-5 text-xs text-slate-600">
                    Sin registros previos en otros años escolares{anioActual ? ` distintos a ${anioActual}` : ''}. Cuando el estudiante curse nuevas temporadas, su evolución aparecerá aquí automáticamente.
                </div>
            ) : (
                <ul className="divide-y divide-slate-200">
                    {historialAnios.map((item) => {
                        const promNum = item.promedio !== null && item.promedio !== undefined
                            ? Number(item.promedio)
                            : NaN;
                        const estadoNota = isNaN(promNum)
                            ? null
                            : promNum < 4.0
                              ? 'critico'
                              : promNum < 5.0
                                ? 'atencion'
                                : 'optimo';

                        const delta = !isNaN(promActualNum) && !isNaN(promNum)
                            ? Number((promActualNum - promNum).toFixed(1))
                            : null;

                        return (
                            <li
                                key={`${item.anio}-${item.curso}`}
                                className="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                            >
                                <div className="space-y-1 min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="px-2.5 py-0.5 rounded-lg text-xs font-extrabold bg-sape-burdeo text-sape-amarillo tabular-nums">
                                            {item.anio}
                                        </span>
                                        <span className="text-sm font-extrabold text-slate-900">
                                            {item.curso}
                                        </span>
                                        {item.estado && item.estado !== 'ACTIVO' && item.estado !== 'ACTIVA' && (
                                            <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                                {item.estado}
                                            </span>
                                        )}
                                    </div>

                                    {Array.isArray(item.asignaturas_rojas) && item.asignaturas_rojas.length > 0 ? (
                                        <p className="text-xs text-red-700 font-semibold">
                                            Asignaturas bajo 4.0: {item.asignaturas_rojas.join(', ')}
                                        </p>
                                    ) : (
                                        <p className="text-xs text-slate-500">
                                            {item.total_notas > 0
                                                ? 'Sin asignaturas reprobadas registradas'
                                                : 'Sin calificaciones numéricas registradas'}
                                        </p>
                                    )}
                                </div>

                                <div className="flex flex-wrap items-center gap-3 shrink-0 tabular-nums">
                                    {item.asistencia_anual !== undefined && item.asistencia_anual !== null && (
                                        <span
                                            className={`px-2.5 py-1 rounded-lg text-xs font-bold border ${
                                                Number(item.asistencia_anual) < 85
                                                    ? 'bg-red-50 text-red-700 border-red-200'
                                                    : 'bg-slate-50 text-slate-700 border-slate-200'
                                            }`}
                                        >
                                            Asistencia {Number(item.asistencia_anual).toFixed(1)}%
                                        </span>
                                    )}

                                    <div className="text-right">
                                        <span className="block text-[10px] font-bold uppercase text-slate-500">
                                            Promedio
                                        </span>
                                        <div className="flex items-center gap-1.5 justify-end">
                                            {estadoNota ? (
                                                <span
                                                    className="sape-nota-inline text-base"
                                                    data-estado={estadoNota}
                                                >
                                                    {promNum.toFixed(1)}
                                                </span>
                                            ) : (
                                                <span className="text-sm font-bold text-slate-500">-</span>
                                            )}
                                            {delta !== null && delta !== 0 && (
                                                <span
                                                    className={`text-[11px] font-bold px-1.5 py-0.5 rounded-md border ${
                                                        delta > 0
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                            : 'bg-red-50 text-red-700 border-red-200'
                                                    }`}
                                                    title={`Variación en ${anioActual || 'el año actual'} frente a ${item.anio}`}
                                                >
                                                    {delta > 0 ? `+${delta.toFixed(1)}` : delta.toFixed(1)}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
