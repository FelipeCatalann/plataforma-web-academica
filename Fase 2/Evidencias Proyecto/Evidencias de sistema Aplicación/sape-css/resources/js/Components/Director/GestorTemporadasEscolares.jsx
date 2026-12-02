import React, { useEffect, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';

export default function GestorTemporadasEscolares({
    aniosDisponibles = [],
    temporadaActual = null,
}) {
    const anioActivo = Number(temporadaActual?.anio_activo || temporadaActual?.anio || new Date().getFullYear());
    const anioSiguiente = anioActivo + 1;
    const anioAnterior = anioActivo - 1;

    const infoActivo = useMemo(
        () => aniosDisponibles.find((item) => Number(item.anio) === anioActivo) || null,
        [aniosDisponibles, anioActivo]
    );

    const infoAnterior = useMemo(
        () => aniosDisponibles.find((item) => Number(item.anio) === anioAnterior) || null,
        [aniosDisponibles, anioAnterior]
    );

    const puedeDeshacer = Boolean(infoAnterior && Number(infoActivo?.cursos_count || 0) === 0);

    // Solo mostramos en la línea de tiempo el año actual y los años históricos anteriores (nunca saltos futuros).
    const historialAnios = useMemo(
        () =>
            aniosDisponibles.filter((item) => Number(item.anio) <= anioActivo),
        [aniosDisponibles, anioActivo]
    );

    const [confirmacion, setConfirmacion] = useState(null); // { tipo: 'avanzar'|'deshacer'|'reabrir'|'cerrar', anio }
    const [textoConfirmacion, setTextoConfirmacion] = useState('');
    const [mostrarAyudaEstados, setMostrarAyudaEstados] = useState(false);
    const [procesando, setProcesando] = useState(false);

    useEffect(() => {
        if (!confirmacion) return undefined;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !procesando) {
                setConfirmacion(null);
                setTextoConfirmacion('');
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [confirmacion, procesando]);

    const cerrarModal = () => {
        if (procesando) return;
        setConfirmacion(null);
        setTextoConfirmacion('');
    };

    const confirmacionEscritaValida = useMemo(() => {
        if (!confirmacion) return false;
        if (confirmacion.tipo === 'avanzar') {
            return textoConfirmacion.trim() === String(anioSiguiente);
        }
        if (confirmacion.tipo === 'deshacer') {
            return textoConfirmacion.trim().toLowerCase() === 'confirmar';
        }
        return true;
    }, [confirmacion, textoConfirmacion, anioSiguiente]);

    const ejecutarConfirmacion = () => {
        if (!confirmacion || procesando || !confirmacionEscritaValida) return;
        setProcesando(true);

        const opciones = {
            preserveScroll: true,
            onFinish: () => {
                setProcesando(false);
                setConfirmacion(null);
                setTextoConfirmacion('');
            },
        };

        if (confirmacion.tipo === 'avanzar') {
            router.post(
                route('admin.temporadas.abrir'),
                {
                    anio: anioSiguiente,
                    confirmacion_anio: textoConfirmacion.trim(),
                },
                opciones
            );
            return;
        }

        if (confirmacion.tipo === 'deshacer') {
            router.post(
                route('admin.temporadas.deshacer'),
                {
                    confirmacion_texto: textoConfirmacion.trim().toLowerCase(),
                },
                opciones
            );
            return;
        }

        if (confirmacion.tipo === 'reabrir') {
            router.patch(route('admin.temporadas.estado', confirmacion.anio), { estado: 'activo' }, opciones);
            return;
        }

        if (confirmacion.tipo === 'cerrar') {
            router.patch(route('admin.temporadas.estado', confirmacion.anio), { estado: 'cerrado' }, opciones);
        }
    };

    const contenidoModal = useMemo(() => {
        if (!confirmacion) return null;

        if (confirmacion.tipo === 'avanzar') {
            return {
                titulo: `¿Pasar el sistema al año ${anioSiguiente}?`,
                subtitulo: `Cambio de temporada: ${anioActivo} → ${anioSiguiente}`,
                impactos: [
                    `${anioSiguiente} será el año actual en Dirección, paneles docentes, directorio de correos y Asistente IA.`,
                    `${anioActivo} se cerrará automáticamente en modo histórico (solo lectura) para proteger sus notas y evitar cambios por error.`,
                    `No se borra ningún dato de ${anioActivo}: todo seguirá visible desde el selector de año y comparativas.`,
                    `Al entrar a Asignar Profesores en ${anioSiguiente}, podrás traspasar los docentes desde ${anioActivo} en un clic.`,
                ],
                campoConfirmacion: {
                    valorEsperado: String(anioSiguiente),
                    soloDigitos: true,
                    placeholder: String(anioSiguiente),
                    maxLength: 4,
                },
                textoConfirmar: `Confirmar paso a ${anioSiguiente}`,
            };
        }

        if (confirmacion.tipo === 'deshacer') {
            return {
                titulo: `¿Deshacer el paso a ${anioActivo} y volver a ${anioAnterior}?`,
                subtitulo: `Disponible solo mientras ${anioActivo} no tenga cursos cargados`,
                impactos: [
                    `Se eliminará la temporada vacía ${anioActivo} (0 cursos cargados).`,
                    `${anioAnterior} volverá a quedar como el año actual abierto y editable del colegio.`,
                    `Todos los cursos, notas y profesores de ${anioAnterior} seguirán intactos y la acción queda registrada en bitácora.`,
                ],
                campoConfirmacion: {
                    valorEsperado: 'confirmar',
                    soloDigitos: false,
                    placeholder: 'confirmar',
                    maxLength: 20,
                },
                textoConfirmar: `Confirmar vuelta a ${anioAnterior}`,
            };
        }

        if (confirmacion.tipo === 'reabrir') {
            return {
                titulo: `¿Reabrir ${confirmacion.anio} solo para corregir?`,
                subtitulo: `El año actual (${anioActivo}) no cambia`,
                impactos: [
                    `Se habilitarán temporalmente las planillas y profesores de ${confirmacion.anio} para realizar correcciones puntuales.`,
                    `${anioActivo} seguirá siendo el año actual del colegio para todos los usuarios.`,
                    `La reapertura queda registrada en la bitácora; al terminar, presiona "Volver a cerrar".`,
                ],
                requiereEscribirAnio: false,
                textoConfirmar: `Sí, reabrir ${confirmacion.anio}`,
            };
        }

        if (confirmacion.tipo === 'cerrar') {
            return {
                titulo: `¿Volver a cerrar ${confirmacion.anio} en modo histórico?`,
                subtitulo: 'Restaura protección de solo lectura',
                impactos: [
                    `Se bloquearán nuevamente subidas, borrados y cambios de profesores en ${confirmacion.anio}.`,
                    `Todos los cursos, notas y gráficos de ${confirmacion.anio} seguirán visibles en solo lectura.`,
                ],
                requiereEscribirAnio: false,
                textoConfirmar: `Sí, volver a cerrar ${confirmacion.anio}`,
            };
        }

        return null;
    }, [confirmacion, anioActivo, anioSiguiente, anioAnterior]);

    return (
        <div className="space-y-6">
            {/* Cabecera institucional */}
            <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 className="text-2xl font-extrabold text-slate-900 tracking-tight">
                        Temporadas Escolares
                    </h2>
                    <p className="text-slate-600 text-sm mt-1">
                        Avanza al siguiente año escolar cuando cierre la temporada actual y consulta los años históricos.
                    </p>
                </div>
                <Link
                    href={route('admin.director', { anio: anioActivo })}
                    className="bg-sape-burdeo hover:bg-sape-burdeo-hover text-sape-amarillo font-bold text-xs px-4 py-2.5 rounded-xl transition-colors shrink-0 self-start sm:self-auto"
                >
                    Ir al Panel de Dirección
                </Link>
            </div>

            {/* Bloque principal: Año actual + único botón de avance al año siguiente */}
            <div className="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-5">
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <span className="text-3xl font-extrabold text-slate-900 tabular-nums tracking-tight">
                                Temporada {anioActivo}
                            </span>
                            <span className="px-2.5 py-1 rounded-full text-xs font-extrabold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                Año actual
                            </span>
                        </div>
                        <p className="text-sm text-slate-600 tabular-nums">
                            {infoActivo
                                ? `${infoActivo.cursos_count} cursos cargados · ${infoActivo.estudiantes_count} estudiantes registrados`
                                : 'Temporada escolar en curso'}
                        </p>
                    </div>

                    <div className="flex flex-col sm:items-end gap-1.5 shrink-0">
                        <button
                            type="button"
                            disabled={procesando}
                            onClick={() => {
                                setTextoConfirmacion('');
                                setConfirmacion({ tipo: 'avanzar', anio: anioSiguiente });
                            }}
                            className="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-bold bg-sape-burdeo text-sape-amarillo hover:bg-sape-burdeo-hover shadow-sm transition-colors disabled:opacity-50"
                        >
                            <span>Pasar al año {anioSiguiente}</span>
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </button>
                        <span className="text-[11px] text-slate-500">
                            Cierra {anioActivo} automáticamente · Pedirá escribir {anioSiguiente}
                        </span>
                    </div>
                </div>

                {puedeDeshacer ? (
                    <div className="bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs text-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div className="flex items-start gap-2.5">
                            <svg className="w-4 h-4 text-sape-burdeo shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                            </svg>
                            <span>
                                ¿Pasaste a <strong className="tabular-nums">{anioActivo}</strong> por error? Como aún no tiene cursos cargados, puedes deshacer el cambio y volver a <strong className="tabular-nums">{anioAnterior}</strong>.
                            </span>
                        </div>
                        <button
                            type="button"
                            disabled={procesando}
                            onClick={() => {
                                setTextoConfirmacion('');
                                setConfirmacion({ tipo: 'deshacer', anio: anioAnterior });
                            }}
                            className="px-3.5 py-2 rounded-xl text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-100 transition-colors shrink-0 self-start sm:self-auto disabled:opacity-50"
                        >
                            Deshacer y volver a {anioAnterior}
                        </button>
                    </div>
                ) : (
                    <div className="bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs text-slate-700 flex items-start gap-2.5">
                        <svg className="w-4 h-4 text-sape-burdeo shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>
                            Al pasar a <strong className="tabular-nums">{anioSiguiente}</strong>, la temporada <strong className="tabular-nums">{anioActivo}</strong> pasa automáticamente a solo lectura y en <strong>Asignar Profesores</strong> aparecerá la opción para traspasar tus docentes.
                        </span>
                    </div>
                )}
            </div>

            {/* Historial lineal de temporadas */}
            <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div className="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-2">
                            <h3 className="text-base font-extrabold text-slate-900">
                                Historial de Años
                            </h3>
                            <button
                                type="button"
                                onClick={() => setMostrarAyudaEstados((prev) => !prev)}
                                aria-expanded={mostrarAyudaEstados}
                                aria-controls="ayuda-estados-temporada"
                                aria-label="¿Qué significa Histórico y Reabrir para corregir?"
                                title="¿Qué significa Histórico y Reabrir para corregir?"
                                className={`w-6 h-6 rounded-full inline-flex items-center justify-center border transition-colors ${
                                    mostrarAyudaEstados
                                        ? 'bg-sape-burdeo text-sape-amarillo border-sape-burdeo'
                                        : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-100 hover:text-sape-burdeo'
                                }`}
                            >
                                <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        strokeWidth="2.4"
                                        d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01"
                                    />
                                </svg>
                            </button>
                        </div>
                        <p className="text-xs text-slate-600 mt-0.5">
                            Consulta los años registrados. Los años anteriores quedan protegidos en solo lectura.
                        </p>
                    </div>
                    <span className="px-2.5 py-1 rounded-full text-xs font-extrabold bg-slate-100 text-slate-700 border border-slate-200 tabular-nums shrink-0">
                        {historialAnios.length} {historialAnios.length === 1 ? 'año' : 'años'}
                    </span>
                </div>

                <AnimatePresence initial={false}>
                    {mostrarAyudaEstados && (
                        <motion.div
                            id="ayuda-estados-temporada"
                            initial={{ opacity: 0, height: 0 }}
                            animate={{ opacity: 1, height: 'auto' }}
                            exit={{ opacity: 0, height: 0 }}
                            transition={{ duration: 0.16 }}
                            className="overflow-hidden border-b border-slate-200 bg-slate-50"
                        >
                            <div className="px-6 py-4 space-y-3">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-xs font-extrabold text-slate-900">
                                        ¿Cómo funcionan los años históricos?
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => setMostrarAyudaEstados(false)}
                                        aria-label="Ocultar explicación"
                                        className="text-xs font-bold text-slate-500 hover:text-slate-900 transition-colors"
                                    >
                                        Ocultar
                                    </button>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="bg-white rounded-xl border border-slate-200 p-3.5 flex items-start gap-2.5">
                                        <span className="w-7 h-7 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 flex items-center justify-center shrink-0 mt-0.5">
                                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                            </svg>
                                        </span>
                                        <div>
                                            <p className="text-xs font-extrabold text-slate-900">Histórico (solo lectura)</p>
                                            <p className="text-xs text-slate-600 mt-0.5 leading-relaxed">
                                                Se activa solo al avanzar de año. Bloquea cambios accidentales, pero notas y gráficos siguen visibles.
                                            </p>
                                        </div>
                                    </div>
                                    <div className="bg-white rounded-xl border border-slate-200 p-3.5 flex items-start gap-2.5">
                                        <span className="w-7 h-7 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 flex items-center justify-center shrink-0 mt-0.5">
                                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                                            </svg>
                                        </span>
                                        <div>
                                            <p className="text-xs font-extrabold text-slate-900">Reabrir para corregir</p>
                                            <p className="text-xs text-slate-600 mt-0.5 leading-relaxed">
                                                Permite corregir una nota o planilla atrasada en un año pasado sin cambiar el año actual. Queda en bitácora.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </motion.div>
                    )}
                </AnimatePresence>

                <div className="divide-y divide-slate-200">
                    {historialAnios.map((item) => {
                        const esActual = Boolean(item.es_actual) || Number(item.anio) === anioActivo;
                        const esPasado = Number(item.anio) < anioActivo;

                        return (
                            <div
                                key={item.anio}
                                className="px-6 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                            >
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <span className="text-lg font-extrabold text-slate-900 tabular-nums">
                                        {item.anio}
                                    </span>
                                    {esActual ? (
                                        <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Año actual
                                        </span>
                                    ) : item.es_cerrado ? (
                                        <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            Histórico (solo lectura)
                                        </span>
                                    ) : (
                                        <span className="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                            Abierto para corrección
                                        </span>
                                    )}
                                    <span className="text-xs text-slate-600 tabular-nums">
                                        {item.cursos_count} cursos · {item.estudiantes_count} estudiantes
                                    </span>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={route('admin.director', { anio: item.anio })}
                                        className="px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-800 hover:bg-slate-100 transition-colors"
                                    >
                                        Ver panel
                                    </Link>
                                    {esPasado && item.es_cerrado && (
                                        <button
                                            type="button"
                                            disabled={procesando}
                                            onClick={() => setConfirmacion({ tipo: 'reabrir', anio: item.anio })}
                                            className="px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 transition-colors disabled:opacity-50"
                                        >
                                            Reabrir para corregir
                                        </button>
                                    )}
                                    {esPasado && !item.es_cerrado && (
                                        <button
                                            type="button"
                                            disabled={procesando}
                                            onClick={() => setConfirmacion({ tipo: 'cerrar', anio: item.anio })}
                                            className="px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 transition-colors disabled:opacity-50"
                                        >
                                            Volver a cerrar
                                        </button>
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>

            {/* Modal de prevención y confirmación escrita */}
            <AnimatePresence>
                {confirmacion && contenidoModal && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
                        onClick={(e) => {
                            if (e.target === e.currentTarget) {
                                cerrarModal();
                            }
                        }}
                    >
                        <motion.div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="modal-temporada-titulo"
                            initial={{ opacity: 0, scale: 0.96, y: 8 }}
                            animate={{ opacity: 1, scale: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 0.96, y: 8 }}
                            transition={{ duration: 0.18 }}
                            className="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden border border-slate-200"
                        >
                            <div className="bg-sape-burdeo px-6 py-4 flex items-start justify-between gap-3">
                                <div className="flex items-start gap-3">
                                    <span className="w-9 h-9 rounded-xl bg-sape-burdeo-hover text-sape-amarillo flex items-center justify-center shrink-0 mt-0.5">
                                        <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                    </span>
                                    <div>
                                        <h3 id="modal-temporada-titulo" className="text-white font-extrabold text-base sm:text-lg leading-snug">
                                            {contenidoModal.titulo}
                                        </h3>
                                        <p className="text-xs text-sape-amarillo font-semibold mt-0.5">
                                            {contenidoModal.subtitulo}
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    disabled={procesando}
                                    onClick={cerrarModal}
                                    aria-label="Cerrar aviso"
                                    className="text-white/80 hover:text-white p-1 rounded-lg transition-colors disabled:opacity-50"
                                >
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div className="p-6 space-y-4">
                                <div className="bg-amber-50 border border-amber-200 rounded-xl p-4 space-y-2">
                                    <p className="text-xs font-extrabold text-amber-900">
                                        Revisa qué genera este cambio en el sistema:
                                    </p>
                                    <ul className="space-y-1.5 text-xs text-amber-900 list-disc list-inside leading-relaxed">
                                        {contenidoModal.impactos.map((linea) => (
                                            <li key={linea}>{linea}</li>
                                        ))}
                                    </ul>
                                </div>

                                {contenidoModal.campoConfirmacion && (
                                    <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-2">
                                        <label
                                            htmlFor="confirmacion-escrita-temporada"
                                            className="block text-xs font-extrabold text-slate-900"
                                        >
                                            Para confirmar, escribe{' '}
                                            <span className="tabular-nums text-sape-burdeo">
                                                {contenidoModal.campoConfirmacion.valorEsperado}
                                            </span>
                                        </label>
                                        <input
                                            id="confirmacion-escrita-temporada"
                                            type="text"
                                            inputMode={contenidoModal.campoConfirmacion.soloDigitos ? 'numeric' : 'text'}
                                            autoComplete="off"
                                            autoFocus
                                            maxLength={contenidoModal.campoConfirmacion.maxLength}
                                            value={textoConfirmacion}
                                            onChange={(e) =>
                                                setTextoConfirmacion(
                                                    contenidoModal.campoConfirmacion.soloDigitos
                                                        ? e.target.value.replace(/\D/g, '')
                                                        : e.target.value
                                                )
                                            }
                                            placeholder={contenidoModal.campoConfirmacion.placeholder}
                                            className="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-extrabold text-slate-900 tabular-nums focus:border-sape-burdeo focus:ring-sape-burdeo"
                                        />
                                    </div>
                                )}
                            </div>

                            <div className="bg-slate-50 px-6 py-4 flex justify-end gap-3 border-t border-slate-200">
                                <button
                                    type="button"
                                    disabled={procesando}
                                    onClick={cerrarModal}
                                    className="px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-700 font-bold text-sm hover:bg-slate-100 transition-colors disabled:opacity-50"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="button"
                                    disabled={procesando || !confirmacionEscritaValida}
                                    onClick={ejecutarConfirmacion}
                                    className="px-5 py-2.5 rounded-xl bg-sape-burdeo text-sape-amarillo font-bold text-sm hover:bg-sape-burdeo-hover shadow-sm transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                                >
                                    {procesando ? 'Aplicando cambio…' : contenidoModal.textoConfirmar}
                                </button>
                            </div>
                        </motion.div>
                    </div>
                )}
            </AnimatePresence>
        </div>
    );
}
