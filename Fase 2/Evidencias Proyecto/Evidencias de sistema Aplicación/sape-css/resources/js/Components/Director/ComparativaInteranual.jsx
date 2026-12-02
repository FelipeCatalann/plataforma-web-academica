import React from 'react';
import {
    BarChart,
    Bar,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
    ReferenceLine,
    LabelList,
    Cell,
} from 'recharts';

export default function ComparativaInteranual({
    comparativaAnual = [],
    anioSeleccionado,
    onSeleccionarAnio,
}) {
    if (!Array.isArray(comparativaAnual) || comparativaAnual.length === 0) {
        return null;
    }

    const datosGrafico = comparativaAnual
        .filter((item) => item.promedio_institucional !== null)
        .map((item) => ({
            ...item,
            etiqueta: String(item.anio),
        }));

    return (
        <div className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 space-y-5">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 className="text-lg font-extrabold text-slate-900">
                        Evolución entre Años Escolares
                    </h2>
                    <p className="text-xs text-slate-600 mt-0.5">
                        Comparativa histórica de promedio institucional, matrícula y riesgo académico por temporada.
                    </p>
                </div>
                <span className="inline-flex items-center px-3 py-1 rounded-full text-xs font-extrabold bg-slate-100 text-slate-700 border border-slate-200 tabular-nums self-start sm:self-auto">
                    {comparativaAnual.length} {comparativaAnual.length === 1 ? 'año registrado' : 'años registrados'}
                </span>
            </div>

            {datosGrafico.length >= 2 && (
                <div className="h-60 w-full">
                    <ResponsiveContainer width="100%" height="100%">
                        <BarChart
                            data={datosGrafico}
                            margin={{ top: 20, right: 24, left: 0, bottom: 4 }}
                            barSize={48}
                        >
                            <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#E2E8F0" />
                            <XAxis
                                dataKey="etiqueta"
                                tick={{ fontSize: 12, fontWeight: 700 }}
                                axisLine={{ stroke: '#CBD5E1' }}
                                tickLine={false}
                            />
                            <YAxis
                                domain={[1, 7]}
                                ticks={[1, 2, 3, 4, 5, 6, 7]}
                                tick={{ fontSize: 11, fontWeight: 600 }}
                                axisLine={false}
                                tickLine={false}
                                width={34}
                            />
                            <ReferenceLine
                                y={4.0}
                                stroke="#DC2626"
                                strokeDasharray="4 4"
                                strokeWidth={1.5}
                                label={{
                                    value: 'Mín. 4.0',
                                    position: 'insideTopRight',
                                    fill: '#DC2626',
                                    fontSize: 11,
                                    fontWeight: 700,
                                    className: 'sape-chart-ref-min',
                                }}
                            />
                            <Tooltip
                                formatter={(value) => [`${Number(value).toFixed(1)}`, 'Promedio institucional']}
                                contentStyle={{
                                    borderRadius: '12px',
                                    border: '1px solid #CBD5E1',
                                    fontSize: '12px',
                                    fontWeight: 700,
                                }}
                            />
                            <Bar dataKey="promedio_institucional" radius={[10, 10, 0, 0]}>
                                {datosGrafico.map((entry) => (
                                    <Cell
                                        key={`anio-${entry.anio}`}
                                        fill={entry.anio === anioSeleccionado ? '#6E1710' : '#64748B'}
                                    />
                                ))}
                                <LabelList
                                    dataKey="promedio_institucional"
                                    position="top"
                                    formatter={(v) => (v !== null ? Number(v).toFixed(1) : '')}
                                    className="sape-chart-value"
                                    style={{ fontSize: '12px', fontWeight: 800 }}
                                />
                            </Bar>
                        </BarChart>
                    </ResponsiveContainer>
                </div>
            )}

            <div className="overflow-x-auto">
                <table className="min-w-full text-xs sm:text-sm text-left tabular-nums">
                    <thead className="text-[11px] uppercase font-extrabold text-slate-600 bg-slate-50 border-y border-slate-200">
                        <tr>
                            <th className="px-4 py-3">Año</th>
                            <th className="px-4 py-3">Estado</th>
                            <th className="px-4 py-3 text-right">Cursos</th>
                            <th className="px-4 py-3 text-right">Estudiantes</th>
                            <th className="px-4 py-3 text-right">Promedio</th>
                            <th className="px-4 py-3 text-right">En riesgo</th>
                            <th className="px-4 py-3 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200">
                        {[...comparativaAnual].reverse().map((item) => {
                            const seleccionado = item.anio === anioSeleccionado;
                            const prom = item.promedio_institucional;
                            const estadoNota =
                                prom === null
                                    ? null
                                    : prom < 4.0
                                      ? 'critico'
                                      : prom < 5.0
                                        ? 'atencion'
                                        : 'optimo';

                            return (
                                <tr
                                    key={item.anio}
                                    className={seleccionado ? 'bg-slate-50' : 'hover:bg-slate-50'}
                                >
                                    <td className="px-4 py-3 font-extrabold text-slate-900">
                                        {item.anio}
                                    </td>
                                    <td className="px-4 py-3">
                                        {item.estado === 'cerrado' ? (
                                            <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                                Histórico
                                            </span>
                                        ) : item.es_actual ? (
                                            <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                Año actual
                                            </span>
                                        ) : (
                                            <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                                Abierto
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold text-slate-700">
                                        {item.cursos_count}
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold text-slate-700">
                                        {item.estudiantes_count}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {estadoNota ? (
                                            <span className="sape-nota-inline" data-estado={estadoNota}>
                                                {Number(prom).toFixed(1)}
                                            </span>
                                        ) : (
                                            <span className="text-slate-400">-</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right font-bold text-slate-700">
                                        {item.estudiantes_count > 0 ? (
                                            <span className={item.alumnos_riesgo > 0 ? 'text-red-700' : 'text-emerald-700'}>
                                                {item.alumnos_riesgo} ({item.porcentaje_riesgo}%)
                                            </span>
                                        ) : (
                                            <span className="text-slate-400">-</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {seleccionado ? (
                                            <span className="text-xs font-extrabold text-sape-burdeo">
                                                Viendo ahora
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => onSeleccionarAnio?.(item.anio)}
                                                className="px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-100 transition-colors"
                                            >
                                                Ver {item.anio}
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            {comparativaAnual.length < 2 && (
                <p className="text-xs text-slate-500">
                    Al abrir la siguiente temporada y subir planillas de otro año, aquí aparecerá el gráfico comparativo automático entre años.
                </p>
            )}
        </div>
    );
}
