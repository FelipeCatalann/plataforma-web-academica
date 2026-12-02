import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';

export default function TraspasoProfesoresTemporada({
    temporadaActual = null,
    aniosDisponibles = [],
    cursosCount = 0,
    onIrAImportar = null,
}) {
    const anioDestino = Number(temporadaActual?.anio || temporadaActual?.anio_activo || new Date().getFullYear());
    const esCerrado = Boolean(temporadaActual?.es_cerrado);

    // Solo temporadas anteriores a la temporada visualizada que tengan al menos 1 curso cargado
    const temporadasAnteriores = useMemo(
        () =>
            aniosDisponibles.filter(
                (item) => Number(item.anio) < anioDestino && Number(item.cursos_count || 0) > 0
            ),
        [aniosDisponibles, anioDestino]
    );

    const [anioOrigen, setAnioOrigen] = useState(temporadasAnteriores[0]?.anio ?? '');
    const [mostrarConfirmacion, setMostrarConfirmacion] = useState(false);
    const [procesando, setProcesando] = useState(false);

    useEffect(() => {
        if (
            temporadasAnteriores.length > 0 &&
            !temporadasAnteriores.some((item) => Number(item.anio) === Number(anioOrigen))
        ) {
            setAnioOrigen(temporadasAnteriores[0].anio);
        }
    }, [temporadasAnteriores, anioOrigen]);

    useEffect(() => {
        if (!mostrarConfirmacion) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !procesando) {
                setMostrarConfirmacion(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [mostrarConfirmacion, procesando]);

    if (esCerrado || temporadasAnteriores.length === 0) {
        return null;
    }

    const origenElegido = Number(anioOrigen || temporadasAnteriores[0]?.anio);

    const ejecutarTraspaso = () => {
        if (procesando || !origenElegido) return;
        setProcesando(true);
        router.post(
            route('admin.temporadas.clonar', anioDestino),
            {
                anio_origen: origenElegido,
                sobrescribir: false,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setProcesando(false);
                    setMostrarConfirmacion(false);
                },
            }
        );
    };

    return (
        <>
            <div className="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 sm:p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div className="flex items-start gap-3.5">
                    <span className="w-10 h-10 rounded-xl bg-sape-burdeo text-sape-amarillo flex items-center justify-center shrink-0 mt-0.5">
                        <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                strokeWidth="2"
                                d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"
                            />
                        </svg>
                    </span>
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="text-base font-extrabold text-slate-900">
                                Traspasar profesores de la temporada anterior
                            </h2>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200 tabular-nums">
                                {origenElegido} → {anioDestino}
                            </span>
                        </div>
                        <p className="text-xs text-slate-600 leading-relaxed">
                            {cursosCount > 0
                                ? `Copia jefaturas y asignaturas vacantes hacia los ${cursosCount} cursos cargados de ${anioDestino} sin sobrescribir cambios manuales.`
                                : `Sube primero las planillas Excel de ${anioDestino} para poder traspasar jefaturas y asignaturas desde ${origenElegido} en un clic.`}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                    {temporadasAnteriores.length > 1 && (
                        <select
                            value={origenElegido}
                            onChange={(e) => setAnioOrigen(Number(e.target.value))}
                            aria-label="Temporada anterior de origen"
                            className="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-900 tabular-nums"
                        >
                            {temporadasAnteriores.map((item) => (
                                <option key={item.anio} value={item.anio}>
                                    Desde {item.anio}
                                </option>
                            ))}
                        </select>
                    )}

                    {cursosCount > 0 ? (
                        <button
                            type="button"
                            disabled={procesando}
                            onClick={() => setMostrarConfirmacion(true)}
                            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-sape-burdeo text-sape-amarillo hover:bg-sape-burdeo-hover shadow-sm transition-colors disabled:opacity-50"
                        >
                            <span>Traspasar desde {origenElegido}</span>
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </button>
                    ) : (
                        onIrAImportar && (
                            <button
                                type="button"
                                onClick={onIrAImportar}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-100 transition-colors"
                            >
                                <span>Subir planillas de {anioDestino}</span>
                            </button>
                        )
                    )}
                </div>
            </div>

            <AnimatePresence>
                {mostrarConfirmacion && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
                        onClick={(e) => {
                            if (e.target === e.currentTarget && !procesando) {
                                setMostrarConfirmacion(false);
                            }
                        }}
                    >
                        <motion.div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="modal-traspaso-titulo"
                            initial={{ opacity: 0, scale: 0.96, y: 8 }}
                            animate={{ opacity: 1, scale: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 0.96, y: 8 }}
                            transition={{ duration: 0.18 }}
                            className="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border border-slate-200"
                        >
                            <div className="bg-sape-burdeo px-6 py-4 flex items-center justify-between gap-3">
                                <div>
                                    <h3 id="modal-traspaso-titulo" className="text-white font-extrabold text-base">
                                        ¿Traspasar profesores de {origenElegido} a {anioDestino}?
                                    </h3>
                                    <p className="text-xs text-sape-amarillo font-semibold mt-0.5">
                                        Solo completa cursos y asignaturas vacantes
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    disabled={procesando}
                                    onClick={() => setMostrarConfirmacion(false)}
                                    aria-label="Cerrar confirmación"
                                    className="text-white/80 hover:text-white p-1 rounded-lg transition-colors"
                                >
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div className="p-6">
                                <ul className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-1.5 text-xs text-slate-700 list-disc list-inside leading-relaxed">
                                    <li>
                                        Se copiarán jefaturas y asignaturas hacia los cursos coincidentes de <strong className="tabular-nums">{anioDestino}</strong>.
                                    </li>
                                    <li>
                                        No se sobrescribirá ningún profesor que ya hayas asignado en <strong className="tabular-nums">{anioDestino}</strong>.
                                    </li>
                                    <li>
                                        El historial de <strong className="tabular-nums">{origenElegido}</strong> permanece intacto y la copia queda en bitácora.
                                    </li>
                                </ul>
                            </div>

                            <div className="bg-slate-50 px-6 py-4 flex justify-end gap-3 border-t border-slate-200">
                                <button
                                    type="button"
                                    disabled={procesando}
                                    onClick={() => setMostrarConfirmacion(false)}
                                    className="px-4 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 font-bold text-xs hover:bg-slate-100 transition-colors"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="button"
                                    disabled={procesando}
                                    onClick={ejecutarTraspaso}
                                    className="px-4 py-2 rounded-xl bg-sape-burdeo text-sape-amarillo font-bold text-xs hover:bg-sape-burdeo-hover shadow-sm transition-colors disabled:opacity-50"
                                >
                                    {procesando ? 'Traspasando…' : `Sí, traspasar a ${anioDestino}`}
                                </button>
                            </div>
                        </motion.div>
                    </div>
                )}
            </AnimatePresence>
        </>
    );
}
