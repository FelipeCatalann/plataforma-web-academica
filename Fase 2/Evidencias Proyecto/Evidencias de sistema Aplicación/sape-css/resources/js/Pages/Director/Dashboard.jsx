import React, { useState, useRef, useEffect, useMemo } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import SearchableSelect from '@/Components/SearchableSelect';
import AsistenteAsignacionIA from '@/Components/Director/AsistenteAsignacionIA';
import SubidaExcelDirector from '@/Components/Director/SubidaExcelDirector';
import { formatearDuracion } from '@/utils/revisarImportacion';
import ComparativaInteranual from '@/Components/Director/ComparativaInteranual';
import TraspasoProfesoresTemporada from '@/Components/Director/TraspasoProfesoresTemporada';
import SelectorAnioEscolar from '@/Components/SelectorAnioEscolar';
import ModalCorreoGmail from '@/Components/ModalCorreoGmail';
import IconoGmail from '@/Components/IconoGmail';
import { Head, useForm, usePage, router } from '@inertiajs/react';
import { motion, AnimatePresence } from 'framer-motion';
import {
    BarChart,
    Bar,
    AreaChart,
    Area,
    LineChart,
    Line,
    LabelList,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    ResponsiveContainer,
    ReferenceLine,
    PieChart,
    Pie,
    Cell,
    Legend
} from 'recharts';

const PALETAS_GRAFICO_CURSOS = [
    {
        id: 'burdeo',
        nombre: 'Burdeo CSS',
        top: '#9A2319',
        bottom: '#58110B',
        stroke: '#6E1710',
        swatch: '#6E1710',
    },
    {
        id: 'semaforo',
        nombre: 'Semáforo',
        top: '#059669',
        bottom: '#047857',
        stroke: '#059669',
        swatch: 'linear-gradient(135deg, #DC2626 0%, #D97706 50%, #059669 100%)',
        porTramo: true,
    },
    {
        id: 'esmeralda',
        nombre: 'Esmeralda',
        top: '#10B981',
        bottom: '#047857',
        stroke: '#059669',
        swatch: '#059669',
    },
    {
        id: 'azul',
        nombre: 'Azul Ejecutivo',
        top: '#3B82F6',
        bottom: '#1D4ED8',
        stroke: '#2563EB',
        swatch: '#2563EB',
    },
    {
        id: 'ambar',
        nombre: 'Ámbar Dorado',
        top: '#F59E0B',
        bottom: '#B45309',
        stroke: '#D97706',
        swatch: '#D97706',
    },
    {
        id: 'pizarra',
        nombre: 'Pizarra',
        top: '#475569',
        bottom: '#1E293B',
        stroke: '#334155',
        swatch: '#334155',
    },
];

const staggerContainer = {
    hidden: { opacity: 0 },
    visible: {
        opacity: 1,
        transition: {
            staggerChildren: 0.06,
        },
    },
};

const fadeInUp = {
    hidden: { opacity: 0, y: 16 },
    visible: {
        opacity: 1,
        y: 0,
        transition: { duration: 0.35, ease: 'easeOut' },
    },
};

const PREFIJOS_PLAN_COMUN_34 = new Set(['LEN', 'MAT', 'ECI', 'FIL', 'ING', 'CCI']);
const NOMBRES_PLAN_COMUN_34 = new Set([
    'lengua y literatura',
    'matematica',
    'educacion ciudadana',
    'filosofia',
    'ingles',
    'idioma extranjero: ingles',
    'ciencias para la ciudadania',
]);
const PREFIJOS_ELECTIVO_34 = new Set(['HIS', 'ART', 'EFI', 'REL']);
const NOMBRES_ELECTIVO_34 = new Set([
    'historia, geografia y ciencias sociales',
    'artes',
    'educacion fisica y salud',
    'religion',
]);

const clasificarAsignaturaCurso = (asig, nivel) => {
    if (Number(nivel) < 3) {
        return 'plan_comun';
    }
    const prefijo = String(asig?.codigo || '').toUpperCase().split('-')[0].trim();
    const nombreNorm = String(asig?.nombre || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

    if (PREFIJOS_PLAN_COMUN_34.has(prefijo) || NOMBRES_PLAN_COMUN_34.has(nombreNorm)) {
        return 'plan_comun';
    }
    if (PREFIJOS_ELECTIVO_34.has(prefijo) || NOMBRES_ELECTIVO_34.has(nombreNorm)) {
        return 'electivo';
    }
    return 'diferenciado';
};

const identidadDeAsignatura = (nombre = '') => {
    const nombreNormalizado = nombre.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const identidades = [
        [/limites|derivadas|integrales/, 'calculo', '#1d4ed8'],
        [/probabilidades|estadistica/, 'probabilidad', '#be123c'],
        [/geometria/, 'geometria', '#6d28d9'],
        [/matemat|algebra|calculo/, 'matematica', '#2563eb'],
        [/lengua|castellano|literatura|lectura/, 'lenguaje', '#7e22ce'],
        [/comprension historica/, 'historia_actual', '#b45309'],
        [/geografia.*territorio|territorio.*geografia/, 'geografia', '#0e7490'],
        [/historia|geografia|civica/, 'historia', '#0891b2'],
        [/biologia/, 'biologia', '#15803d'],
        [/ciencias de la salud/, 'salud', '#be185d'],
        [/ciencias del ejercicio/, 'ciencias_ejercicio', '#0f766e'],
        [/estilos de vida activos|promocion.*activos/, 'habitos', '#047857'],
        [/quimica/, 'quimica', '#059669'],
        [/fisica/, 'fisica', '#0369a1'],
        [/ciencias para la ciudadania/, 'ciencias_ciudadania', '#4338ca'],
        [/ciencias naturales|laboratorio/, 'ciencias_naturales', '#16a34a'],
        [/ingles|idioma/, 'ingles', '#be185d'],
        [/educacion fisica|deporte/, 'deporte', '#0369a1'],
        [/religion/, 'religion', '#a16207'],
        [/educacion ciudadana/, 'ciudadania', '#15803d'],
        [/seminario de filosofia/, 'filosofia_seminario', '#7c3aed'],
        [/filosofia politica/, 'filosofia_politica', '#4f46e5'],
        [/filosofia/, 'filosofia', '#4338ca'],
        [/participacion y argumentacion/, 'participacion', '#c2410c'],
        [/artes visuales|audiovisuales|multimediales/, 'artes_multimedia', '#a21caf'],
        [/diseño y arquitectura/, 'arquitectura', '#9a3412'],
        [/interpretacion musical/, 'musica_interpretacion', '#c026d3'],
        [/creacion y composicion musical/, 'musica_composicion', '#db2777'],
        [/artes/, 'artes', '#9333ea'],
    ];
    const identidad = identidades.find(([patron]) => patron.test(nombreNormalizado));

    if (identidad) {
        return { icono: identidad[1], fondo: identidad[2] };
    }

    const semilla = Array.from(nombreNormalizado).reduce(
        (total, caracter) => (total * 31 + caracter.charCodeAt(0)) >>> 0,
        7
    );
    const fondos = ['#475569', '#0f766e', '#6d28d9', '#b45309', '#0369a1', '#be185d'];
    return { icono: 'personalizado', fondo: fondos[semilla % fondos.length], semilla };
};

const IconoAsignatura = ({ tipo, semilla = 0 }) => {
    const atributos = {
        className: 'h-6 w-6',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: '1.8',
        strokeLinecap: 'round',
        strokeLinejoin: 'round',
        viewBox: '0 0 24 24',
        'aria-hidden': 'true',
    };

    switch (tipo) {
        case 'calculo':
            return (
                <svg {...atributos}>
                    <path d="M12 12c-1.8-2.8-3.6-4-5.5-4a4 4 0 0 0 0 8c1.9 0 3.7-1.2 5.5-4Zm0 0c1.8 2.8 3.6 4 5.5 4a4 4 0 0 0 0-8c-1.9 0-3.7 1.2-5.5 4Z" />
                </svg>
            );
        case 'probabilidad':
            return (
                <svg {...atributos}>
                    <path d="M3 19h18" />
                    <path d="M4 19c3.5 0 4.5-14 8-14s4.5 14 8 14" />
                    <path d="M12 5v14M8 12v7M16 12v7" />
                </svg>
            );
        case 'geometria':
            return <svg {...atributos}><path d="m12 3 9 5v8l-9 5-9-5V8l9-5Z" /><path d="m3 8 9 5 9-5m-9 5v8" /></svg>;
        case 'matematica':
            return <svg {...atributos}><rect x="5" y="3" width="14" height="18" rx="2" /><path d="M8 7h8M8 11h2m4 0h2m-8 4h2m4 0h2m-8 3h2m4 0h2" /></svg>;
        case 'lenguaje':
            return <svg {...atributos}><path d="M3 5.5A2.5 2.5 0 0 1 5.5 3H12v17H5.5A2.5 2.5 0 0 0 3 22V5.5Zm18 0A2.5 2.5 0 0 0 18.5 3H12v17h6.5A2.5 2.5 0 0 1 21 22V5.5Z" /></svg>;
        case 'historia_actual':
            return <svg {...atributos}><path d="M4 6h16v14H4zM7 3v6m10-6v6M4 10h16" /><path d="M8 14h3m2 0h3m-8 3h3" /></svg>;
        case 'geografia':
            return <svg {...atributos}><path d="M3 6 9 3l6 3 6-3v15l-6 3-6-3-6 3V6Z" /><path d="M9 3v15m6-12v15" /></svg>;
        case 'historia':
            return <svg {...atributos}><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a15 15 0 0 1 0 18m0-18a15 15 0 0 0 0 18" /></svg>;
        case 'biologia':
            return (
                <svg {...atributos}>
                    <path d="M7 3c0 5.5 10 12.5 10 18M17 3c0 5.5-10 12.5-10 18" />
                    <path d="M7.5 5h9M9.2 8.5h5.6M9.2 15.5h5.6M7.5 19h9" />
                </svg>
            );
        case 'salud':
            return <svg {...atributos}><path d="M12 20s-8-4.7-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6.3-8 11-8 11Z" /><path d="M6 12h3l1.5-3 2.5 6 1.5-3H18" /></svg>;
        case 'ciencias_ejercicio':
            return <svg {...atributos}><path d="M4 10v4m3-6v8m10-8v8m3-6v4M7 12h10" /><path d="m9 5 3-2 3 2m-6 14 3 2 3-2" /></svg>;
        case 'habitos':
            return (
                <svg {...atributos}>
                    <path d="M12 7.5c-1.8-1.2-4.8-1.2-6.2 1-1.6 2.5-1.4 7 .8 10 1.1 1.5 2.4 2.5 3.9 2.5.8 0 1.1-.4 1.5-.4s.7.4 1.5.4c1.5 0 2.8-1 3.9-2.5 2.2-3 2.4-7.5.8-10-1.4-2.2-4.4-2.2-6.2-1Z" />
                    <path d="M12 7.5c0-2 .8-3.5 2-4.5" />
                    <path d="M12.3 5.5C11 3.8 9 3.3 7.5 3.8c.2 1.8 1.5 3 3.5 3" />
                </svg>
            );
        case 'quimica':
            return <svg {...atributos}><path d="M9 3h6m-5 0v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3M8 15h8" /><circle cx="10" cy="17" r=".7" /><circle cx="14" cy="18" r=".7" /></svg>;
        case 'fisica':
            return <svg {...atributos}><circle cx="12" cy="12" r="2" /><ellipse cx="12" cy="12" rx="9" ry="4" /><ellipse cx="12" cy="12" rx="9" ry="4" transform="rotate(60 12 12)" /><ellipse cx="12" cy="12" rx="9" ry="4" transform="rotate(120 12 12)" /></svg>;
        case 'ciencias_ciudadania':
            return <svg {...atributos}><path d="M12 3 4 7v5c0 5 3.5 8 8 10 4.5-2 8-5 8-10V7l-8-4Z" /><path d="M8 12h8m-4-4v8" /></svg>;
        case 'ciencias_naturales':
            return <svg {...atributos}><path d="M19 4C11 4 5 7 5 13a5 5 0 0 0 5 5c6 0 9-6 9-14Z" /><path d="M4 21c2-5 5-8 11-11" /></svg>;
        case 'ingles':
            return <svg {...atributos}><path d="M20 11.5a7.5 7.5 0 0 1-8 7.5 9 9 0 0 1-3-.5L4 21l1.5-4A7 7 0 0 1 4 12c0-4 3.6-7 8-7s8 2.5 8 6.5Z" /><path d="M8 12h.01M12 12h.01M16 12h.01" /></svg>;
        case 'deporte':
            return <svg {...atributos}><circle cx="17" cy="4.5" r="1.7" /><path d="m16 7-3 4 4 2 2-3 2 1m-4-3 2-3 3 1m-5 1-4-2-3 2m5 7-2 4-3 2m5-6 3 3 1 3M2 15h2l1.5-3 2.5 6 2-4 2 1" /></svg>;
        case 'religion':
            return <svg {...atributos}><path d="M12 3c2 2 3 3 3 5a3 3 0 1 1-6 0c0-2 1-3 3-5Z" /><path d="M7 11h10v9H7zM5 21h14" /></svg>;
        case 'ciudadania':
            return <svg {...atributos}><path d="M3 20h18M5 20V9l7-5 7 5v11M9 20v-6h6v6M3 9h18" /><path d="M11 9h2" /></svg>;
        case 'filosofia_seminario':
            return <svg {...atributos}><circle cx="8" cy="10" r="3" /><circle cx="16" cy="10" r="3" /><path d="M3 20c0-3 2-5 5-5s5 2 5 5m-2 0c0-3 2-5 5-5s5 2 5 5" /></svg>;
        case 'filosofia_politica':
            return <svg {...atributos}><path d="M12 4v15m-7 1h14M5 7h14M7 7l-3 6h6L7 7Zm10 0-3 6h6l-3-6Z" /><circle cx="12" cy="4" r="1" /></svg>;
        case 'arte':
            return <svg {...atributos}><path d="m14 4 6 6M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z" /><path d="M5 19h.01" /></svg>;
        case 'artes':
            return <svg {...atributos}><path d="M12 3a9 9 0 1 0 0 18h1.5a2 2 0 0 0 1.4-3.4 1.8 1.8 0 0 1 1.3-3.1H19a2 2 0 0 0 2-2A9 9 0 0 0 12 3Z" /><circle cx="7.5" cy="11" r="1" /><circle cx="10" cy="7.5" r="1" /><circle cx="15" cy="7.5" r="1" /></svg>;
        case 'participacion':
            return <svg {...atributos}><path d="M4 20h16M6 17h12M8 14h8M10 11h4M12 4v7m-3-4 3-3 3 3" /></svg>;
        case 'artes_multimedia':
            return (
                <svg {...atributos}>
                    <rect x="3" y="4" width="18" height="16" rx="2" />
                    <path d="M7 4v16M17 4v16M3 8h4M3 12h4M3 16h4M17 8h4M17 12h4M17 16h4" />
                    <path d="m10.5 9.5 4.5 2.5-4.5 2.5v-5Z" />
                </svg>
            );
        case 'arquitectura':
            return (
                <svg {...atributos}>
                    <path d="M4 4v16h16L4 4Z" />
                    <path d="M7.5 11.5v5h5l-5-5Z" />
                    <path d="M8 20v-1.8M11.5 20v-1.8M15 20v-1.8" />
                </svg>
            );
        case 'musica_interpretacion':
            return (
                <svg {...atributos}>
                    <rect x="9" y="3" width="6" height="11" rx="3" />
                    <path d="M5 11a7 7 0 0 0 14 0M12 18v3M8 21h8" />
                </svg>
            );
        case 'musica_composicion':
            return (
                <svg {...atributos}>
                    <path d="M9.5 18V6.5l10-2V16M9.5 10.5l10-2" />
                    <circle cx="7" cy="18" r="2.5" />
                    <circle cx="17" cy="16" r="2.5" />
                </svg>
            );
        case 'filosofia':
            return <svg {...atributos}><path d="M9 18h6m-5 3h4m-6-6a7 7 0 1 1 8 0c-.8.6-1 1.1-1 2H10c0-.9-.2-1.4-1-2Z" /><path d="M12 7v4m-2-2h4" /></svg>;
        case 'personalizado': {
            const puntos = Array.from({ length: 5 }, (_, indice) => ({
                x: 4 + ((semilla >>> (indice * 4)) % 17),
                y: 4 + ((semilla >>> (indice * 3 + 2)) % 17),
            }));
            return <svg {...atributos}>{puntos.map((punto, indice) => (
                <g key={indice}>
                    {indice > 0 && <path d={`M${puntos[indice - 1].x} ${puntos[indice - 1].y}L${punto.x} ${punto.y}`} />}
                    <circle cx={punto.x} cy={punto.y} r={indice === 0 ? 2 : 1.4} />
                </g>
            ))}</svg>;
        }
        default:
            return <svg {...atributos}><path d="M12 3 14.5 9.5 21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Z" /></svg>;
    }
};

const formatearFechaImportacion = (valor) => {
    if (!valor) return 'Sin registro';
    const texto = String(valor).trim();
    const iso = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(texto)
        ? `${texto.replace(' ', 'T')}Z`
        : texto;
    const fecha = new Date(iso);
    if (Number.isNaN(fecha.getTime())) return texto;

    return new Intl.DateTimeFormat('es-CL', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(fecha);
};

export default function PanelDirector({
    auth,
    profesores = [],
    cursos = [],
    catalogoCursos = [],
    historialImportaciones = [],
    asignaturas = [],
    temporadaActual = null,
    aniosDisponibles = [],
    comparativaAnual = [],
}) {
    const esTemporadaCerrada = Boolean(temporadaActual?.es_cerrado);
    const anioSeleccionado = temporadaActual?.anio ?? new Date().getFullYear();
    const [vistaActiva, setVistaActiva] = useState('estadisticas');
    const [estadoSubidaFondo, setEstadoSubidaFondo] = useState(null);
    const [barraSubidaDescartada, setBarraSubidaDescartada] = useState(true);

    useEffect(() => {
        const estadoActual = estadoSubidaFondo?.estado;
        if (!estadoActual) {
            return;
        }
        if (estadoActual === 'revisando' || estadoActual === 'importando') {
            setBarraSubidaDescartada(false);
            return;
        }
        if (
            vistaActiva !== 'importar' &&
            ['revisado', 'exito', 'error'].includes(estadoActual)
        ) {
            setBarraSubidaDescartada(false);
        }
    }, [estadoSubidaFondo?.estado, estadoSubidaFondo?.nombreArchivo]);

    useEffect(() => {
        if (
            vistaActiva === 'importar' &&
            estadoSubidaFondo &&
            !estadoSubidaFondo.estaCargando
        ) {
            setBarraSubidaDescartada(true);
        }
    }, [vistaActiva, estadoSubidaFondo?.estaCargando]);

    const mostrarBarraSubidaFondo =
        vistaActiva !== 'importar' &&
        !barraSubidaDescartada &&
        Boolean(
            estadoSubidaFondo &&
                ['revisando', 'importando', 'revisado', 'exito', 'error'].includes(estadoSubidaFondo.estado)
        );
    const { flash, errors: pageErrors } = usePage().props;
    const [alertaGlobal, setAlertaGlobal] = useState('');
    const [errorGlobal, setErrorGlobal] = useState('');
    const [cursoPorBorrar, setCursoPorBorrar] = useState(null);
    const [borrandoCursoId, setBorrandoCursoId] = useState(null);
    const [modalHistorialOpen, setModalHistorialOpen] = useState(false);
    const [filtroHistorialCurso, setFiltroHistorialCurso] = useState('TODOS');
    const [filtroHistorialTipo, setFiltroHistorialTipo] = useState('TODOS');
    const [cursoSugeridoImportacion, setCursoSugeridoImportacion] = useState(null);
    const [modalCorreoOpen, setModalCorreoOpen] = useState(false);
    const [destinatarioCorreoDirector, setDestinatarioCorreoDirector] = useState(null);
    const [cursoCorreoDirector, setCursoCorreoDirector] = useState(null);

    const abrirHistorialSubidas = (codigoCurso = 'TODOS') => {
        setFiltroHistorialCurso(codigoCurso || 'TODOS');
        setFiltroHistorialTipo('TODOS');
        setModalHistorialOpen(true);
    };

    useEffect(() => {
        if (!modalHistorialOpen) return undefined;
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                setModalHistorialOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [modalHistorialOpen]);

    const abrirCorreoDirector = (destinatario = null, cursoCtx = null) => {
        setDestinatarioCorreoDirector(destinatario || { tipo: 'equipo_docente' });
        setCursoCorreoDirector(cursoCtx);
        setModalCorreoOpen(true);
    };

    const [panelPersonalizarGrafico, setPanelPersonalizarGrafico] = useState(false);
    const colorDebounceRef = useRef(null);
    const colorPickerInputRef = useRef(null);
    const [configGrafico, setConfigGrafico] = useState(() => {
        const porDefecto = {
            esquemaColor: 'burdeo',
            colorPersonalizado: '#6E1710',
            tipoGrafico: 'barras',
            orden: 'nivel',
            filtroNivel: 'todos',
            mostrarValores: true,
            mostrarPromedioInst: false,
            mostrarGrilla: true,
        };
        if (typeof window === 'undefined') return porDefecto;
        try {
            const guardado = window.localStorage.getItem('sape_config_grafico_director');
            return guardado ? { ...porDefecto, ...JSON.parse(guardado) } : porDefecto;
        } catch {
            return porDefecto;
        }
    });

    const actualizarConfigGrafico = (parcial) => {
        setConfigGrafico((prev) => {
            const siguiente = { ...prev, ...parcial };
            if (typeof window !== 'undefined') {
                try {
                    window.localStorage.setItem('sape_config_grafico_director', JSON.stringify(siguiente));
                } catch {
                    // Ignorar error de almacenamiento
                }
            }
            return siguiente;
        });
    };

    const manejarCambioColorLibre = (e) => {
        const nuevoColor = e.target.value;
        if (colorDebounceRef.current) {
            clearTimeout(colorDebounceRef.current);
        }
        colorDebounceRef.current = setTimeout(() => {
            actualizarConfigGrafico({
                esquemaColor: 'custom',
                colorPersonalizado: nuevoColor,
            });
        }, 180);
    };

    useEffect(() => {
        return () => {
            if (colorDebounceRef.current) clearTimeout(colorDebounceRef.current);
        };
    }, []);

    const restablecerConfigGrafico = () => {
        const base = {
            esquemaColor: 'burdeo',
            colorPersonalizado: '#6E1710',
            tipoGrafico: 'barras',
            orden: 'nivel',
            filtroNivel: 'todos',
            mostrarValores: true,
            mostrarPromedioInst: false,
            mostrarGrilla: true,
        };
        setConfigGrafico(base);
        if (typeof window !== 'undefined') {
            try {
                window.localStorage.removeItem('sape_config_grafico_director');
            } catch {
                // Ignorar error
            }
        }
    };

    useEffect(() => {
        if (flash?.success) {
            setAlertaGlobal(flash.success);
            const timer = setTimeout(() => setAlertaGlobal(''), 6500);
            return () => clearTimeout(timer);
        }
    }, [flash]);

    useEffect(() => {
        const err =
            pageErrors?.curso ||
            pageErrors?.archivo_excel ||
            pageErrors?.anio ||
            pageErrors?.anio_origen ||
            pageErrors?.anio_destino ||
            pageErrors?.estado ||
            pageErrors?.curso_ids;
        if (err) {
            setErrorGlobal(err);
            const timer = setTimeout(() => setErrorGlobal(''), 12000);
            return () => clearTimeout(timer);
        }
    }, [pageErrors]);

    // Cerrar modal de borrado con Escape
    useEffect(() => {
        if (!cursoPorBorrar) return;
        const handleKeyDown = (e) => {
            if (e.key === 'Escape' && borrandoCursoId === null) {
                setCursoPorBorrar(null);
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [cursoPorBorrar, borrandoCursoId]);

    const fileInputRef = useRef(null);

    const [modoAsignacion, setModoAsignacion] = useState('ia');
    const [cursoEquipoId, setCursoEquipoId] = useState(() => String(cursos[0]?.id ?? ''));
    const [mostrarElectivosEquipo, setMostrarElectivosEquipo] = useState(false);
    const cursoEquipoIdActivo = cursos.some((curso) => String(curso.id) === cursoEquipoId)
        ? cursoEquipoId
        : String(cursos[0]?.id ?? '');
    const [filtroAsigMulti, setFiltroAsigMulti] = useState('');
    const { data: dataAsig, setData: setDataAsig, post: postAsig, processing: procAsig, reset: resetAsig, errors: errorsAsig } = useForm({
        profesor_id: '',
        curso_id: '',
        curso_ids: [],
        tipo_rol: 'jefe',
        asignatura_id: '',
        asignatura_nombres: [],
    });

    const [mostrarCrearProfesor, setMostrarCrearProfesor] = useState(false);
    const [mostrarPasswordNuevoProf, setMostrarPasswordNuevoProf] = useState(false);

    const {
        data: dataNuevoProf,
        setData: setDataNuevoProf,
        post: postNuevoProf,
        processing: procNuevoProf,
        reset: resetNuevoProf,
        errors: errorsNuevoProf,
        clearErrors: clearErrorsNuevoProf,
    } = useForm({
        rol_inicial: '',
        nombre: '',
        primer_apellido: '',
        segundo_apellido: '',
        email: '',
        password: '',
    });

    const limpiarSegmentoCorreo = (texto = '') =>
        (texto || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9\s]/g, '')
            .trim();

    const generarCorreoSegunRolYNombre = ({ nombre, primer_apellido, segundo_apellido, rol_inicial }) => {
        if (!rol_inicial) return '';

        const nombreLimpio = limpiarSegmentoCorreo(nombre).split(/\s+/)[0] || '';
        const apellidoPaternoLimpio = limpiarSegmentoCorreo(primer_apellido).replace(/\s+/g, '');
        const apellidoMaternoLimpio = limpiarSegmentoCorreo(segundo_apellido).replace(/\s+/g, '');

        const inicialesNombre = nombreLimpio.slice(0, 2);
        const inicialSegundoApellido = apellidoMaternoLimpio.slice(0, 1);
        const baseUsuario = `${inicialesNombre}${apellidoPaternoLimpio}${inicialSegundoApellido}`;

        if (!baseUsuario) return '';

        const esJefe = rol_inicial === 'Profesor Jefe';
        const sufijoRol = esJefe ? 'jefe' : 'asig';

        let candidato = `${baseUsuario}.${sufijoRol}@colegio.cl`;
        if (apellidoPaternoLimpio) {
            let correlativo = 2;
            while ((profesores || []).some((p) => (p.email || '').toLowerCase() === candidato)) {
                candidato = `${baseUsuario}${correlativo}.${sufijoRol}@colegio.cl`;
                correlativo += 1;
            }
        }
        return candidato;
    };

    const manejarCambioRolNuevoProf = (nuevoRol) => {
        const correoAutogenerado = generarCorreoSegunRolYNombre({
            nombre: dataNuevoProf.nombre,
            primer_apellido: dataNuevoProf.primer_apellido,
            segundo_apellido: dataNuevoProf.segundo_apellido,
            rol_inicial: nuevoRol,
        });
        setDataNuevoProf((prev) => ({
            ...prev,
            rol_inicial: nuevoRol,
            email: correoAutogenerado,
        }));
        if (errorsNuevoProf.rol_inicial) clearErrorsNuevoProf('rol_inicial');
        if (errorsNuevoProf.email) clearErrorsNuevoProf('email');
    };

    const manejarCambioCampoNombreNuevoProf = (campo, valor) => {
        const valorSoloLetras = (valor || '').replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑüÜ\s]/g, '');
        const siguienteEstado = {
            nombre: dataNuevoProf.nombre,
            primer_apellido: dataNuevoProf.primer_apellido,
            segundo_apellido: dataNuevoProf.segundo_apellido,
            rol_inicial: dataNuevoProf.rol_inicial,
            [campo]: valorSoloLetras,
        };
        const correoAutogenerado = generarCorreoSegunRolYNombre(siguienteEstado);
        setDataNuevoProf((prev) => ({
            ...prev,
            [campo]: valorSoloLetras,
            email: correoAutogenerado,
        }));
        if (errorsNuevoProf[campo]) clearErrorsNuevoProf(campo);
        if (errorsNuevoProf.email) clearErrorsNuevoProf('email');
    };

    const requisitosPasswordNuevoProf = useMemo(() => {
        const pwd = dataNuevoProf.password || '';
        return [
            { id: 'minLength', texto: 'Mínimo 6 caracteres', cumplido: pwd.length >= 6 },
            { id: 'mayuscula', texto: 'Al menos 1 mayúscula (A-Z)', cumplido: /[A-ZÁÉÍÓÚÑ]/.test(pwd) },
            { id: 'minuscula', texto: 'Al menos 1 minúscula (a-z)', cumplido: /[a-záéíóúñ]/.test(pwd) },
            { id: 'numero', texto: 'Al menos 1 número (0-9)', cumplido: /[0-9]/.test(pwd) },
            { id: 'especial', texto: 'Al menos 1 signo especial (@, #, $, ., *, !)', cumplido: /[^A-Za-z0-9\s]/.test(pwd) },
        ];
    }, [dataNuevoProf.password]);

    const passwordNuevoProfEsSegura = useMemo(
        () => requisitosPasswordNuevoProf.every((r) => r.cumplido),
        [requisitosPasswordNuevoProf]
    );

    const manejarCrearProfesor = (e) => {
        e.preventDefault();
        const correoCreado = (dataNuevoProf.email || '').trim().toLowerCase();
        const rolCreado = dataNuevoProf.rol_inicial;

        postNuevoProf('/admin/profesores', {
            preserveScroll: true,
            onSuccess: (page) => {
                resetNuevoProf();
                setMostrarPasswordNuevoProf(false);
                setMostrarCrearProfesor(false);

                const listaActualizada = page?.props?.profesores || [];
                const nuevoDocente = listaActualizada.find(
                    (p) => (p.email || '').toLowerCase() === correoCreado
                );
                if (nuevoDocente) {
                    setDataAsig((prev) => ({
                        ...prev,
                        profesor_id: nuevoDocente.id,
                        tipo_rol: rolCreado === 'Profesor Jefe' ? 'jefe' : 'asignatura',
                    }));
                }
            },
        });
    };

    const manejarAsignacion = (e) => {
        e.preventDefault();
        postAsig(route('admin.asignar.curso'), {
            preserveScroll: true,
            onSuccess: () => {
                resetAsig();
                setFiltroAsigMulti('');
            },
        });
    };

    const toggleCursoMulti = (cursoId) => {
        const idStr = String(cursoId);
        setDataAsig((prev) => {
            const actual = Array.isArray(prev.curso_ids) ? prev.curso_ids.map(String) : [];
            const existe = actual.includes(idStr);
            const siguientes = existe ? actual.filter((c) => c !== idStr) : [...actual, idStr];
            return {
                ...prev,
                curso_id: siguientes[0] || '',
                curso_ids: siguientes,
            };
        });
    };

    const toggleAsignaturaMulti = (nombreAsig) => {
        setDataAsig((prev) => {
            const actual = Array.isArray(prev.asignatura_nombres) ? prev.asignatura_nombres : [];
            const existe = actual.includes(nombreAsig);
            return {
                ...prev,
                asignatura_nombres: existe
                    ? actual.filter((n) => n !== nombreAsig)
                    : [...actual, nombreAsig],
            };
        });
    };

    useEffect(() => {
        const idsValidos = new Set((cursos || []).map((c) => String(c.id)));
        setDataAsig((prev) => {
            const cursoIdValido = prev.curso_id && idsValidos.has(String(prev.curso_id)) ? prev.curso_id : '';
            const cursoIdsValidos = (prev.curso_ids || []).filter((id) => idsValidos.has(String(id)));
            const cambioCurso = cursoIdValido !== prev.curso_id;
            const cambioMulti = cursoIdsValidos.length !== (prev.curso_ids || []).length;
            if (!cambioCurso && !cambioMulti) {
                return prev;
            }
            return {
                ...prev,
                curso_id: cursoIdValido,
                asignatura_id: cambioCurso ? '' : prev.asignatura_id,
                curso_ids: cursoIdsValidos,
                asignatura_nombres: cambioMulti ? [] : prev.asignatura_nombres,
            };
        });
    }, [cursos]);

    const profesoresMap = useMemo(() => {
        const map = new Map();
        (profesores || []).forEach((p) => {
            map.set(String(p.id), p.name);
        });
        return map;
    }, [profesores]);

    const asignaturasMultiCatalogo = useMemo(() => {
        const seleccionCursos = (dataAsig.curso_ids || []).length > 0
            ? (cursos || []).filter((c) => (dataAsig.curso_ids || []).map(String).includes(String(c.id)))
            : [];

        const mapa = new Map();
        seleccionCursos.forEach((curso) => {
            (curso.asignaturas || []).forEach((asig) => {
                const nombre = (asig.nombre || '').trim();
                if (!nombre) return;
                const clave = nombre.toLowerCase();
                if (!mapa.has(clave)) {
                    mapa.set(clave, {
                        nombre,
                        cursosCount: 0,
                        reemplazos: [],
                    });
                }
                const entry = mapa.get(clave);
                entry.cursosCount += 1;
                const profActualId = asig.pivot?.profesor_id;
                if (profActualId && String(profActualId) !== String(dataAsig.profesor_id)) {
                    entry.reemplazos.push({
                        curso: `${curso.nivel}° Medio ${curso.letra}`,
                        docente: profesoresMap.get(String(profActualId)) || 'otro docente',
                    });
                }
            });
        });

        const lista = Array.from(mapa.values()).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));
        if (!filtroAsigMulti.trim()) return lista;
        const q = filtroAsigMulti.trim().toLowerCase();
        return lista.filter((item) => item.nombre.toLowerCase().includes(q));
    }, [cursos, dataAsig.curso_ids, dataAsig.profesor_id, profesoresMap, filtroAsigMulti]);

    const reemplazosMultiResumen = useMemo(() => {
        if (dataAsig.tipo_rol !== 'asignatura') return [];
        const seleccionadas = new Set(dataAsig.asignatura_nombres || []);
        const lista = [];
        asignaturasMultiCatalogo.forEach((item) => {
            if (seleccionadas.has(item.nombre)) {
                item.reemplazos.forEach((rep) => {
                    lista.push({ ...rep, asignatura: item.nombre });
                });
            }
        });
        return lista;
    }, [dataAsig.tipo_rol, dataAsig.asignatura_nombres, asignaturasMultiCatalogo]);

    const profesoresOpciones = useMemo(() => {
        return (profesores || []).map((prof) => {
            const cursoJefatura = (cursos || []).find(
                (c) => String(c.profesor_jefe_id) === String(prof.id)
            );
            return {
                ...prof,
                email: cursoJefatura
                    ? `${prof.email} • Jefe actual de ${cursoJefatura.nivel}° Medio ${cursoJefatura.letra}`
                    : `${prof.email} • Sin jefatura asignada`,
            };
        });
    }, [profesores, cursos]);

    const cursosOpciones = useMemo(() => {
        return (cursos || []).map((curso) => ({
            id: curso.id,
            nombre: `${curso.nivel}° Medio ${curso.letra} (${curso.anioEscolar})`,
            detalle: `${curso.anioEscolar ? `Año ${curso.anioEscolar} • ` : ''}${
                curso.profesor_jefe_nombre
                    ? `Profesor Jefe: ${curso.profesor_jefe_nombre}`
                    : 'Sin Profesor Jefe asignado'
            }`,
        }));
    }, [cursos]);

    const asignaturasDisponibles = useMemo(() => {
        if (dataAsig.curso_id) {
            const cursoSeleccionado = (cursos || []).find((c) => String(c.id) === String(dataAsig.curso_id));
            if (cursoSeleccionado && Array.isArray(cursoSeleccionado.asignaturas) && cursoSeleccionado.asignaturas.length > 0) {
                return cursoSeleccionado.asignaturas.map((asig) => {
                    const profId = asig.pivot?.profesor_id;
                    const nombreDocente = profId ? profesoresMap.get(String(profId)) : null;
                    return {
                        ...asig,
                        detalle: nombreDocente
                            ? `Docente actual: ${nombreDocente}`
                            : 'Sin docente asignado en este curso',
                    };
                });
            }
        }

        const unicas = [];
        const nombresVistos = new Set();
        (asignaturas || []).forEach((asig) => {
            const nom = (asig.nombre || '').trim();
            if (nom && !nombresVistos.has(nom.toLowerCase())) {
                nombresVistos.add(nom.toLowerCase());
                unicas.push({
                    ...asig,
                    detalle: 'Selecciona primero un curso para ver su docente actual',
                });
            }
        });
        return unicas;
    }, [dataAsig.curso_id, cursos, asignaturas, profesoresMap]);

    const cursoSeleccionadoParaAsig = useMemo(() => {
        if (!dataAsig.curso_id) return null;
        return (cursos || []).find((c) => String(c.id) === String(dataAsig.curso_id)) || null;
    }, [cursos, dataAsig.curso_id]);

    const profesorSeleccionadoJefaturaActual = useMemo(() => {
        if (!dataAsig.profesor_id) return null;
        return (
            (cursos || []).find(
                (c) =>
                    String(c.profesor_jefe_id) === String(dataAsig.profesor_id) &&
                    String(c.id) !== String(dataAsig.curso_id)
            ) || null
        );
    }, [cursos, dataAsig.profesor_id, dataAsig.curso_id]);

    const asignaturaSeleccionadaActual = useMemo(() => {
        if (dataAsig.tipo_rol !== 'asignatura' || !dataAsig.asignatura_id || !cursoSeleccionadoParaAsig) {
            return null;
        }
        return (
            (cursoSeleccionadoParaAsig.asignaturas || []).find(
                (a) => String(a.id) === String(dataAsig.asignatura_id)
            ) || null
        );
    }, [dataAsig.tipo_rol, dataAsig.asignatura_id, cursoSeleccionadoParaAsig]);

    const { cursosSubidos, cursosDisponibles, metricasGlobales, datosGraficoCursos, datosDistribucion } = useMemo(() => {
        const listaCatalogo = Array.isArray(catalogoCursos) && catalogoCursos.length > 0
            ? catalogoCursos
            : (cursos || []).map((c) => ({
                codigo: `${c.nivel}° Medio ${c.letra}`,
                nivel: String(c.nivel),
                letra: String(c.letra),
                subido: true,
                curso_id: c.id,
                anioEscolar: c.anioEscolar,
                estudiantes_count: c.estudiantes?.length || c.estudiantes_count || 0,
                calificaciones_count: c.calificaciones_count || 0,
                asignaturas_count: c.asignaturas?.length || 0,
                promedio_curso: c.promedio_curso ?? null,
                profesor_jefe_nombre: c.profesor_jefe_nombre ?? null,
                archivo_excel: c.archivo_excel ?? null,
                fecha_importacion: c.fecha_importacion ?? null,
                historial_importaciones: Array.isArray(c.historial_importaciones) ? c.historial_importaciones : [],
                estudiantes: c.estudiantes || [] 
            }));

        const subidos = listaCatalogo.filter((item) => item.subido && item.curso_id);
        const disponibles = listaCatalogo.filter((item) => !item.subido);

        let totalEstudiantes = 0;
        let totalCalificaciones = 0;
        let sumaPromedios = 0;
        let cursosConPromedio = 0;
        let alumnosEnRiesgoGlobal = 0;
        
        let dist = { critico: 0, suficiente: 0, bueno: 0, excelencia: 0 };

        const grafico = [];

        subidos.forEach((c) => {
            totalEstudiantes += Number(c.estudiantes_count || 0);
            totalCalificaciones += Number(c.calificaciones_count || 0);
            
            const prom = parseFloat(c.promedio_curso);
            if (!isNaN(prom) && prom > 0) {
                sumaPromedios += prom;
                cursosConPromedio += 1;
                grafico.push({
                    nombre: `${c.nivel}° ${c.letra}`,
                    cursoCompleto: c.codigo,
                    nivel: String(c.nivel),
                    letra: String(c.letra),
                    promedio: parseFloat(prom.toFixed(1)),
                    estudiantes: Number(c.estudiantes_count || 0),
                });
            }

// CÁLCULO DE RIESGO Y DISTRIBUCIÓN (HUF-06 y HUF-08)
            const listaEstudiantes = Array.isArray(c.estudiantes) ? c.estudiantes : Object.values(c.estudiantes || {});
            
            listaEstudiantes.forEach((est) => {
                const porAsig = new Map();
                const notas = Array.isArray(est.calificaciones) ? est.calificaciones : Object.values(est.calificaciones || {});
                
                notas.forEach((cal) => {
                    const valor = parseFloat(cal.valor || cal.evaluacion || cal.evaluación);
                    
                    // Escáner dinámico de asignatura
                    let agrupador = cal.asignatura_nombre || cal.asignatura_id || cal.id_asignatura;
                    if (!agrupador && cal.asignatura) {
                        agrupador = typeof cal.asignatura === 'string' ? cal.asignatura : (cal.asignatura.nombre || cal.asignatura.id);
                    }
                    if (!agrupador) {
                        const keys = Object.keys(cal);
                        const posibleClave = keys.find(k => k.toLowerCase().includes('asig') || k.toLowerCase().includes('materia'));
                        if (posibleClave) agrupador = cal[posibleClave];
                    }
                    
                    if (!isNaN(valor) && valor > 0 && agrupador) {
                        if (!porAsig.has(agrupador)) {
                            porAsig.set(agrupador, { suma: 0, count: 0 });
                        }
                        const item = porAsig.get(agrupador);
                        item.suma += valor;
                        item.count += 1;
                    }
                });
                
                let asignaturasRojas = 0;
                let sumaPromediosAsig = 0;
                let countAsig = 0;

                // 1. Calculamos promedios por asignatura y contamos cuántas rojas tiene
                porAsig.forEach((datos) => {
                    if (datos.count > 0) {
                        const promAsig = datos.suma / datos.count;
                        sumaPromediosAsig += promAsig;
                        countAsig++;
                        
                        if (promAsig < 4.0) {
                            asignaturasRojas++;
                        }
                    }
                });
                
                // 2. Motor de Reglas de Evaluación (Colegio San Sebastián) y Gráfico de Torta
                if (countAsig > 0) {
                    const promFinal = parseFloat((sumaPromediosAsig / countAsig).toFixed(1));
                    let enRiesgo = false;

                    // Evaluamos las condiciones exactas de repitencia
                    if (asignaturasRojas >= 3) {
                        enRiesgo = true; // 3 o más rojas: Repitencia directa
                    } else if (asignaturasRojas === 2 && promFinal < 5.0) {
                        enRiesgo = true; // 2 rojas: Exige promedio 5.0 o más
                    } else if (asignaturasRojas === 1 && promFinal < 4.5) {
                        enRiesgo = true; // 1 roja: Exige promedio 4.5 o más
                    } else if (promFinal < 4.0) {
                        enRiesgo = true; // Falla de seguridad: Promedio general rojo
                    }

                    // Asignamos al alumno según su estado
                    if (enRiesgo) {
                        alumnosEnRiesgoGlobal++; // Suma a la Tarjeta de Riesgo
                        dist.critico++;          // Suma a la Torta en estado Crítico
                    } else if (promFinal < 5.0) {
                        dist.suficiente++;
                    } else if (promFinal < 6.0) {
                        dist.bueno++;
                    } else {
                        dist.excelencia++;
                    }
                }
            });
        });

        const promedioInstitucional = cursosConPromedio > 0 ? (sumaPromedios / cursosConPromedio).toFixed(1) : '-';
        const porcentajeRiesgo = totalEstudiantes > 0 ? ((alumnosEnRiesgoGlobal / totalEstudiantes) * 100).toFixed(1) : 0;

        return {
            cursosSubidos: subidos,
            cursosDisponibles: disponibles,
            metricasGlobales: {
                totalEstudiantes,
                totalCalificaciones,
                promedioInstitucional,
                totalCatalogo: listaCatalogo.length,
                alumnosEnRiesgoGlobal, 
                porcentajeRiesgo 
            },
            datosGraficoCursos: grafico,
            datosDistribucion: [
                { name: 'Crítico (< 4.0)', value: dist.critico, color: '#DC2626' },
                { name: 'Suficiente (4.0 - 4.9)', value: dist.suficiente, color: '#D97706' },
                { name: 'Bueno (5.0 - 5.9)', value: dist.bueno, color: '#059669' },
                { name: 'Excelencia (6.0 - 7.0)', value: dist.excelencia, color: '#2563EB' }
            ].filter(d => d.value > 0),
        };
    }, [catalogoCursos, cursos]);

    const historialConsolidado = useMemo(() => {
        if (Array.isArray(historialImportaciones) && historialImportaciones.length > 0) {
            return historialImportaciones.map((item) => ({
                ...item,
                tipo: item.tipo || 'subida',
            }));
        }
        return cursosSubidos
            .filter((item) => item.archivo_excel || item.fecha_importacion)
            .map((item) => ({
                id: `${item.curso_id || item.codigo}-actual`,
                tipo: 'subida',
                archivo:
                    item.archivo_excel ||
                    `nomina_calificaciones_${item.anioEscolar}_${item.nivel}M${item.letra}.xlsx`,
                fecha: item.fecha_importacion || null,
                filas_procesadas: Number(item.calificaciones_count || 0),
                cursos: [item.codigo],
                es_ultima_algun_curso: true,
            }))
            .sort((a, b) => String(b.fecha || '').localeCompare(String(a.fecha || '')));
    }, [historialImportaciones, cursosSubidos]);

    const opcionesCursosHistorial = useMemo(() => {
        const mapa = new Map();
        cursosSubidos.forEach((cursoItem) => {
            const lista = Array.isArray(cursoItem.historial_importaciones)
                ? cursoItem.historial_importaciones
                : [];
            mapa.set(cursoItem.codigo, lista.length);
        });
        historialConsolidado.forEach((item) => {
            (item.cursos || []).forEach((codigo) => {
                if (!mapa.has(codigo)) {
                    const conteo = historialConsolidado.filter(
                        (r) => Array.isArray(r.cursos) && r.cursos.includes(codigo)
                    ).length;
                    mapa.set(codigo, conteo);
                }
            });
        });

        return Array.from(mapa.entries())
            .sort(([a], [b]) => a.localeCompare(b, 'es', { numeric: true }))
            .map(([codigo, total]) => ({ codigo, total }));
    }, [cursosSubidos, historialConsolidado]);

    const registrosHistorialFiltrados = useMemo(() => {
        let base = [];

        if (filtroHistorialCurso === 'TODOS') {
            base = historialConsolidado.map((item) => ({
                ...item,
                tipo: item.tipo || 'subida',
                es_mas_reciente: (item.tipo || 'subida') === 'subida' && Boolean(item.es_ultima_algun_curso),
            }));
        } else {
            const cursoObjetivo = cursosSubidos.find((item) => item.codigo === filtroHistorialCurso);
            const historialCurso = Array.isArray(cursoObjetivo?.historial_importaciones)
                ? cursoObjetivo.historial_importaciones
                : [];

            if (historialCurso.length > 0) {
                let marcoMasReciente = false;
                base = historialCurso.map((reg) => {
                    const tipo = reg.tipo || 'subida';
                    const esReciente = tipo === 'subida' && !marcoMasReciente;
                    if (esReciente) marcoMasReciente = true;
                    return {
                        ...reg,
                        tipo,
                        cursos: [cursoObjetivo.codigo],
                        es_mas_reciente: esReciente,
                    };
                });
            } else if (cursoObjetivo && (cursoObjetivo.archivo_excel || cursoObjetivo.fecha_importacion)) {
                base = [
                    {
                        id: `${cursoObjetivo.curso_id || cursoObjetivo.codigo}-actual`,
                        tipo: 'subida',
                        archivo:
                            cursoObjetivo.archivo_excel ||
                            `nomina_calificaciones_${cursoObjetivo.anioEscolar}_${cursoObjetivo.nivel}M${cursoObjetivo.letra}.xlsx`,
                        fecha: cursoObjetivo.fecha_importacion || null,
                        filas_procesadas: Number(cursoObjetivo.calificaciones_count || 0),
                        cursos: [cursoObjetivo.codigo],
                        es_mas_reciente: true,
                    },
                ];
            } else {
                let marcoMasReciente = false;
                base = historialConsolidado
                    .filter((item) => Array.isArray(item.cursos) && item.cursos.includes(filtroHistorialCurso))
                    .map((item) => {
                        const tipo = item.tipo || 'subida';
                        const esReciente = tipo === 'subida' && !marcoMasReciente;
                        if (esReciente) marcoMasReciente = true;
                        return {
                            ...item,
                            tipo,
                            es_mas_reciente: esReciente,
                        };
                    });
            }
        }

        if (filtroHistorialTipo === 'TODOS') {
            return base;
        }
        return base.filter((item) => (item.tipo || 'subida') === filtroHistorialTipo);
    }, [filtroHistorialCurso, filtroHistorialTipo, historialConsolidado, cursosSubidos]);

    const confirmarBorradoCurso = () => {
        if (!cursoPorBorrar || !cursoPorBorrar.curso_id) return;
        const idBorrar = cursoPorBorrar.curso_id;
        setBorrandoCursoId(idBorrar);

        router.delete(route('admin.cursos.eliminarExcel', idBorrar), {
            preserveScroll: true,
            onFinish: () => {
                setBorrandoCursoId(null);
                setCursoPorBorrar(null);
            },
        });
    };

    const itemsNavegacion = [
        {
            id: 'estadisticas',
            seccion: 'Centro de Mando',
            titulo: 'Estadísticas Globales',
            icono: (
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                </svg>
            ),
        },
        {
            id: 'importar',
            seccion: 'Administración',
            titulo: 'Importar Datos',
            icono: (
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
            ),
        },
        {
            id: 'cursos',
            seccion: 'Administración',
            titulo: 'Datos de Curso',
            badge: `${cursosSubidos.length}/${metricasGlobales.totalCatalogo}`,
            icono: (
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
            ),
        },
        {
            id: 'profesores',
            seccion: 'Administración',
            titulo: 'Asignar Profesores',
            icono: (
                <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            ),
        },
    ];

    return (
        <AuthenticatedLayout user={auth.user}>
            <Head title="Panel de Dirección" />

            <AnimatePresence>
                {alertaGlobal && (
                    <div className="fixed top-20 inset-x-0 z-50 flex justify-center pointer-events-none px-4">
                        <motion.div
                            initial={{ opacity: 0, y: -20, scale: 0.95 }}
                            animate={{ opacity: 1, y: 0, scale: 1 }}
                            exit={{ opacity: 0, y: -20, scale: 0.95 }}
                            role="status"
                            aria-live="polite"
                            className="sape-toast-exito pointer-events-auto border border-emerald-400 px-5 py-3.5 rounded-2xl shadow-2xl font-bold text-sm flex items-center justify-between gap-4 max-w-2xl w-full"
                        >
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center flex-shrink-0">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="3" d="M5 13l4 4L19 7" />
                                    </svg>
                                </div>
                                <span className="break-words text-black">{alertaGlobal}</span>
                            </div>
                            <button
                                type="button"
                                onClick={() => setAlertaGlobal('')}
                                aria-label="Cerrar notificación de éxito"
                                className="sape-toast-exito-cerrar p-1 rounded-lg transition-colors shrink-0"
                            >
                                <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </motion.div>
                    </div>
                )}

                {errorGlobal && (
                    <div className="fixed top-20 inset-x-0 z-50 flex justify-center pointer-events-none px-4">
                        <motion.div
                            initial={{ opacity: 0, y: -20, scale: 0.95 }}
                            animate={{ opacity: 1, y: 0, scale: 1 }}
                            exit={{ opacity: 0, y: -20, scale: 0.95 }}
                            role="alert"
                            className="pointer-events-auto bg-red-50/95 backdrop-blur-md border border-red-400 text-red-900 px-5 py-3.5 rounded-2xl shadow-2xl font-bold text-sm flex items-center justify-between gap-4 max-w-2xl w-full"
                        >
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-8 h-8 rounded-full bg-red-600 text-white flex items-center justify-center flex-shrink-0">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <span className="break-words">{errorGlobal}</span>
                            </div>
                            <button
                                type="button"
                                onClick={() => setErrorGlobal('')}
                                aria-label="Cerrar mensaje de error"
                                className="text-red-700 hover:text-red-950 p-1 rounded-lg hover:bg-red-100 transition-colors shrink-0"
                            >
                                <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </motion.div>
                    </div>
                )}
            </AnimatePresence>

            <div className="w-full flex flex-col md:flex-row min-h-[calc(100vh-4rem)]">
                <aside className="w-full md:w-72 bg-white border-r border-slate-200/80 shadow-sm flex-shrink-0 relative z-10">
                    <div className="p-6 space-y-6">
                        <SelectorAnioEscolar
                            temporadaActual={temporadaActual}
                            aniosDisponibles={aniosDisponibles}
                            rutaDestino={route('admin.director')}
                            etiqueta="Temporada escolar"
                        />
                        {['Centro de Mando', 'Administración'].map((seccionNombre) => (
                            <div key={seccionNombre} className="flex md:block items-center gap-1.5 shrink-0">
                                <h2 className="hidden md:block text-[11px] font-extrabold text-slate-500 uppercase tracking-wider mb-3 px-3">
                                    {seccionNombre}
                                </h2>
                                <nav aria-label={seccionNombre} className="flex min-w-0 flex-wrap gap-1.5 md:flex-col md:flex-nowrap">
                                    {itemsNavegacion
                                        .filter((item) => item.seccion === seccionNombre)
                                        .map((item) => {
                                            const activo = vistaActiva === item.id;
                                            const subiendoEnFondo =
                                                item.id === 'importar' &&
                                                !activo &&
                                                Boolean(estadoSubidaFondo?.estaCargando);
                                            return (
                                                <button
                                                    key={item.id}
                                                    type="button"
                                                    onClick={() =>
                                                        item.href
                                                            ? router.visit(item.href)
                                                            : setVistaActiva(item.id)
                                                    }
                                                    className={`relative whitespace-nowrap md:whitespace-normal w-auto md:w-full text-left px-3.5 md:px-4 py-2.5 md:py-3 rounded-xl transition-colors duration-200 flex items-center justify-between gap-2.5 group overflow-hidden ${
                                                        activo
                                                            ? 'text-sape-amarillo font-bold'
                                                            : 'text-slate-600 hover:bg-slate-50 hover:text-sape-burdeo font-semibold'
                                                    }`}
                                                >
                                                    {activo && (
                                                        <motion.div
                                                            layoutId="director-sidebar-active"
                                                            transition={{ type: 'spring', stiffness: 380, damping: 32 }}
                                                            className="absolute inset-0 bg-gradient-to-r from-sape-burdeo to-[#8B1E16] rounded-xl shadow-md"
                                                        />
                                                    )}
                                                    <div className="relative z-10 flex items-center gap-2.5 md:gap-3">
                                                        {item.icono}
                                                        <span className="text-xs sm:text-sm">{item.titulo}</span>
                                                    </div>
                                                    {subiendoEnFondo ? (
                                                        <span className="relative z-10 inline-flex items-center gap-1 text-[11px] font-extrabold px-2 py-0.5 rounded-full bg-amber-50 text-amber-900 border border-amber-200 tabular-nums">
                                                            <span className="w-1.5 h-1.5 rounded-full bg-sape-burdeo animate-pulse" aria-hidden="true" />
                                                            En curso
                                                        </span>
                                                    ) : item.badge ? (
                                                        <span
                                                            className={`relative z-10 text-xs font-extrabold px-2.5 py-0.5 rounded-full transition-colors tabular-nums ${
                                                                activo
                                                                    ? 'bg-sape-amarillo text-sape-burdeo'
                                                                    : 'bg-slate-100 text-slate-600'
                                                            }`}
                                                        >
                                                            {item.badge}
                                                        </span>
                                                    ) : null}
                                                </button>
                                            );
                                        })}
                                </nav>
                            </div>
                        ))}

                        <div className="pt-4 border-t border-slate-200">
                            <button
                                type="button"
                                onClick={() => abrirCorreoDirector({ tipo: 'equipo_docente' }, null)}
                                className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 hover:border-sape-burdeo text-slate-800 font-bold text-xs sm:text-sm flex items-center gap-2.5 transition-colors shadow-sm"
                            >
                                <IconoGmail className="w-4 h-4 shrink-0" />
                                <span>Correo Gmail</span>
                            </button>
                        </div>
                    </div>
                </aside>

                <section aria-label="Área de trabajo de Dirección" className="flex-1 p-4 sm:p-6 md:p-8 bg-slate-50/70 overflow-y-auto">
                    {mostrarBarraSubidaFondo && (
                        <div
                            role="status"
                            aria-live="polite"
                            className={`mb-5 rounded-2xl border px-4 py-3 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3 ${
                                estadoSubidaFondo.estado === 'exito' || estadoSubidaFondo.estado === 'revisado'
                                    ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                                    : estadoSubidaFondo.estado === 'error'
                                      ? 'bg-red-50 border-red-200 text-red-900'
                                      : 'bg-white border-slate-200 text-slate-900'
                            }`}
                        >
                            <div className="flex items-center gap-3 min-w-0">
                                {estadoSubidaFondo.estaCargando ? (
                                    <span className="w-8 h-8 rounded-full bg-sape-burdeo text-sape-amarillo flex items-center justify-center shrink-0">
                                        <svg className="w-4 h-4 animate-spin motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle className="opacity-30" cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="3" />
                                            <path className="opacity-95" fill="currentColor" d="M4 12a8 8 0 018-8V1a11 11 0 00-11 11h3z" />
                                        </svg>
                                    </span>
                                ) : estadoSubidaFondo.estado === 'error' ? (
                                    <span className="w-8 h-8 rounded-full bg-red-600 text-white flex items-center justify-center shrink-0">
                                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </span>
                                ) : (
                                    <span className="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </span>
                                )}
                                <div className="min-w-0">
                                    <p className="text-xs sm:text-sm font-extrabold truncate">
                                        {estadoSubidaFondo.estado === 'revisando' && 'Revisando planilla en segundo plano…'}
                                        {estadoSubidaFondo.estado === 'importando' && 'Subiendo planilla en segundo plano…'}
                                        {estadoSubidaFondo.estado === 'revisado' && 'Revisión completada · lista para confirmar'}
                                        {estadoSubidaFondo.estado === 'exito' && 'Planilla subida correctamente'}
                                        {estadoSubidaFondo.estado === 'error' && 'Error al procesar la planilla'}
                                    </p>
                                    <p className="text-xs opacity-85 truncate tabular-nums">
                                        {estadoSubidaFondo.nombreArchivo}
                                        {estadoSubidaFondo.estaCargando && (
                                            <>
                                                {' · '}
                                                {String(Math.floor((estadoSubidaFondo.segundosTranscurridos || 0) / 60)).padStart(2, '0')}:
                                                {String((estadoSubidaFondo.segundosTranscurridos || 0) % 60).padStart(2, '0')}
                                                {estadoSubidaFondo.porcentajeEnvio < 100
                                                    ? ` · ${estadoSubidaFondo.porcentajeEnvio}%`
                                                    : ' · Procesando'}
                                            </>
                                        )}
                                        {estadoSubidaFondo.estado === 'revisado' && estadoSubidaFondo.duracionRevisionMs != null && (
                                            <> · Revisión: {formatearDuracion(estadoSubidaFondo.duracionRevisionMs)}</>
                                        )}
                                        {estadoSubidaFondo.estado === 'exito' && estadoSubidaFondo.duracionTotalMs != null && (
                                            <>
                                                {estadoSubidaFondo.duracionRevisionMs != null && ` · Rev. ${formatearDuracion(estadoSubidaFondo.duracionRevisionMs)}`}
                                                {estadoSubidaFondo.duracionSubidaMs != null && ` · Sub. ${formatearDuracion(estadoSubidaFondo.duracionSubidaMs)}`}
                                                {` · Total ${formatearDuracion(estadoSubidaFondo.duracionTotalMs)}`}
                                            </>
                                        )}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 shrink-0 self-end sm:self-auto">
                                <button
                                    type="button"
                                    onClick={() => setVistaActiva('importar')}
                                    className="px-3.5 py-1.5 rounded-xl text-xs font-extrabold bg-sape-burdeo text-sape-amarillo hover:bg-sape-burdeo-hover transition-colors"
                                >
                                    {estadoSubidaFondo.estado === 'revisado' ? 'Confirmar' : 'Ver'}
                                </button>
                                {!estadoSubidaFondo.estaCargando && (
                                    <button
                                        type="button"
                                        onClick={() => setBarraSubidaDescartada(true)}
                                        aria-label="Ocultar aviso de subida"
                                        className="px-2.5 py-1.5 rounded-xl text-xs font-bold bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 transition-colors"
                                    >
                                        Ocultar
                                    </button>
                                )}
                            </div>
                        </div>
                    )}
                    {esTemporadaCerrada && (
                        <div
                            role="status"
                            className="mb-6 bg-amber-50 border border-amber-200 rounded-2xl px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs sm:text-sm"
                        >
                            <div className="text-amber-900 font-semibold">
                                <strong className="font-extrabold">Modo histórico (Año {anioSeleccionado}):</strong>{' '}
                                consulta en solo lectura. Los borrados de planillas y cambios de asignación están protegidos.
                            </div>
                            {temporadaActual?.anio_activo && temporadaActual.anio_activo !== anioSeleccionado && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.get(route('admin.director'), { anio: temporadaActual.anio_activo }, { preserveScroll: true })
                                    }
                                    className="px-3.5 py-2 rounded-xl text-xs font-bold bg-sape-burdeo text-sape-amarillo hover:bg-sape-burdeo-hover transition-colors shrink-0 self-start sm:self-auto"
                                >
                                    Ir al año activo ({temporadaActual.anio_activo})
                                </button>
                            )}
                        </div>
                    )}
                    <AnimatePresence mode="wait">
                        {vistaActiva === 'estadisticas' && (
                            <motion.div
                                key="stats"
                                variants={staggerContainer}
                                initial="hidden"
                                animate="visible"
                                exit={{ opacity: 0, y: -15 }}
                                className="space-y-6"
                            >
                                <motion.div
                                    variants={fadeInUp}
                                    className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                                >
                                    <div>
                                        <h1 className="text-2xl font-extrabold text-slate-900 tracking-tight">
                                            Visión General del Establecimiento
                                        </h1>
                                        <p className="text-slate-600 text-sm mt-1">
                                            Resumen actualizado según los cursos con nómina y calificaciones activas.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setVistaActiva('cursos')}
                                        className="bg-sape-burdeo text-sape-amarillo px-4 py-2.5 rounded-xl text-sm font-bold shadow-sm hover:bg-sape-burdeo-hover transition-all hover:-translate-y-0.5 self-start sm:self-auto"
                                    >
                                        Gestionar Datos de Curso
                                    </button>
                                </motion.div>

                                <motion.div
                                    variants={staggerContainer}
                                    className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5"
                                >
                                    <motion.div
                                        variants={fadeInUp}
                                        whileHover={{ y: -3 }}
                                        className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm flex items-center gap-4 transition-shadow hover:shadow-md"
                                    >
                                        <div className="p-3.5 bg-sape-burdeo/10 text-sape-burdeo rounded-xl">
                                            <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                            </svg>
                                        </div>
                                        <div>
                                            <p className="text-xs text-slate-500 font-bold uppercase tracking-wider">Cursos Subidos</p>
                                            <p className="text-2xl font-extrabold text-slate-900">
                                                {cursosSubidos.length}{' '}
                                                <span className="text-sm font-medium text-slate-400">
                                                    / {metricasGlobales.totalCatalogo}
                                                </span>
                                            </p>
                                        </div>
                                    </motion.div>

                                    <motion.div
                                        variants={fadeInUp}
                                        whileHover={{ y: -3 }}
                                        className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm flex items-center gap-4 transition-shadow hover:shadow-md"
                                    >
                                        <div className="p-3.5 bg-blue-50 text-blue-700 rounded-xl">
                                            <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                            </svg>
                                        </div>
                                        <div>
                                            <p className="text-xs text-slate-500 font-bold uppercase tracking-wider">Total Estudiantes</p>
                                            <p className="text-2xl font-extrabold text-slate-900">{metricasGlobales.totalEstudiantes}</p>
                                        </div>
                                    </motion.div>

                                    <motion.div
                                        variants={fadeInUp}
                                        whileHover={{ y: -3 }}
                                        className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm flex items-center gap-4 transition-shadow hover:shadow-md"
                                    >
                                        <div className="p-3.5 bg-emerald-50 text-emerald-700 rounded-xl">
                                            <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                            </svg>
                                        </div>
                                        <div>
                                            <p className="text-xs text-slate-500 font-bold uppercase tracking-wider">Promedio Institucional</p>
                                            <p className="text-2xl font-extrabold text-slate-900">{metricasGlobales.promedioInstitucional}</p>
                                        </div>
                                    </motion.div>

                                    <motion.div
                                        variants={fadeInUp}
                                        whileHover={{ y: -3 }}
                                        className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm flex items-center gap-4 transition-shadow hover:shadow-md cursor-help"
                                        title="Estudiantes del colegio con al menos una asignatura bajo 4.0"
                                    >
                                        <div className="p-3.5 bg-red-50 text-red-600 rounded-xl">
                                            <svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                                            </svg>
                                        </div>
                                        <div>
                                            <p className="text-xs text-red-700 font-bold uppercase tracking-wider">Riesgo Repitencia</p>
                                            <p className="text-2xl font-extrabold text-slate-900">
                                                {metricasGlobales.alumnosEnRiesgoGlobal}
                                                <span className="text-sm font-medium text-red-500 ml-2">
                                                    ({metricasGlobales.porcentajeRiesgo}%)
                                                </span>
                                            </p>
                                        </div>
                                    </motion.div>
                                </motion.div>

                                <motion.div
                                    variants={fadeInUp}
                                    className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/80"
                                >
                                    {(() => {
                                        const paletaObj =
                                            configGrafico.esquemaColor === 'custom'
                                                ? {
                                                      id: 'custom',
                                                      nombre: 'Personalizado',
                                                      top: configGrafico.colorPersonalizado || '#6E1710',
                                                      bottom: configGrafico.colorPersonalizado || '#6E1710',
                                                      stroke: configGrafico.colorPersonalizado || '#6E1710',
                                                      swatch: configGrafico.colorPersonalizado || '#6E1710',
                                                  }
                                                : PALETAS_GRAFICO_CURSOS.find((p) => p.id === configGrafico.esquemaColor) ||
                                                  PALETAS_GRAFICO_CURSOS[0];

                                        const obtenerColorPorPromedio = (prom) => {
                                            if (prom < 4.0) return '#DC2626';
                                            if (prom < 5.0) return '#D97706';
                                            if (prom < 6.0) return '#059669';
                                            return '#2563EB';
                                        };

                                        const datosProcesadosGrafico = [...datosGraficoCursos]
                                            .filter((item) =>
                                                configGrafico.filtroNivel === 'todos'
                                                    ? true
                                                    : String(item.nivel) === String(configGrafico.filtroNivel)
                                            )
                                            .sort((a, b) => {
                                                if (configGrafico.orden === 'desc') return b.promedio - a.promedio;
                                                if (configGrafico.orden === 'asc') return a.promedio - b.promedio;
                                                return 0;
                                            });

                                        const promInstNum = parseFloat(metricasGlobales.promedioInstitucional);

                                        return (
                                            <>
                                                <div className="flex flex-col lg:flex-row lg:items-center justify-between mb-4 gap-3">
                                                    <div>
                                                        <h3 className="text-lg font-extrabold text-slate-900">
                                                            Promedio Académico por Curso Cargado
                                                        </h3>
                                                        <p className="text-xs text-slate-500">
                                                            Solo se grafican los cursos con archivo Excel activo en la base de datos.
                                                        </p>
                                                    </div>

                                                    <div className="flex flex-wrap items-center gap-2 self-start lg:self-auto">
                                                        <button
                                                            type="button"
                                                            onClick={() => setPanelPersonalizarGrafico((prev) => !prev)}
                                                            aria-expanded={panelPersonalizarGrafico}
                                                            className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors ${
                                                                panelPersonalizarGrafico
                                                                    ? 'bg-sape-burdeo text-sape-amarillo border-sape-burdeo shadow-sm'
                                                                    : 'bg-white text-slate-700 border-slate-200 hover:border-sape-burdeo hover:text-sape-burdeo'
                                                            }`}
                                                        >
                                                            <svg className="w-4 h-4" fill="none" stroke="currentColor" strokeWidth="2" viewBox="0 0 24 24">
                                                                <path strokeLinecap="round" strokeLinejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75" />
                                                            </svg>
                                                            <span>Personalizar Gráfico</span>
                                                        </button>

                                                        <span className="text-xs font-bold px-3.5 py-1.5 rounded-full bg-slate-100 text-slate-700 tabular-nums">
                                                            {metricasGlobales.totalCalificaciones.toLocaleString('es-CL')} calificaciones activas
                                                        </span>
                                                    </div>
                                                </div>

                                                <AnimatePresence>
                                                    {panelPersonalizarGrafico && (
                                                        <motion.div
                                                            initial={{ opacity: 0, height: 0 }}
                                                            animate={{ opacity: 1, height: 'auto' }}
                                                            exit={{ opacity: 0, height: 0 }}
                                                            className="overflow-hidden mb-5"
                                                        >
                                                            <div className="p-4 rounded-xl bg-slate-50/80 border border-slate-200/80 space-y-4">
                                                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                                                                    {/* 1. Tipo de gráfico */}
                                                                    <div>
                                                                        <span className="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">
                                                                            Tipo de Visualización
                                                                        </span>
                                                                        <div className="grid grid-cols-3 gap-1 bg-white p-1 rounded-xl border border-slate-200/80">
                                                                            {[
                                                                                { id: 'barras', label: 'Barras' },
                                                                                { id: 'area', label: 'Área' },
                                                                                { id: 'linea', label: 'Línea' },
                                                                            ].map((t) => (
                                                                                <button
                                                                                    key={t.id}
                                                                                    type="button"
                                                                                    onClick={() => actualizarConfigGrafico({ tipoGrafico: t.id })}
                                                                                    className={`py-1.5 px-2 rounded-lg text-xs font-bold transition-colors ${
                                                                                        configGrafico.tipoGrafico === t.id
                                                                                            ? 'bg-sape-burdeo text-sape-amarillo shadow-sm'
                                                                                            : 'text-slate-600 hover:bg-slate-100'
                                                                                    }`}
                                                                                >
                                                                                    {t.label}
                                                                                </button>
                                                                            ))}
                                                                        </div>
                                                                    </div>

                                                                    {/* 2. Ordenamiento */}
                                                                    <div>
                                                                        <span className="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">
                                                                            Ordenar Cursos
                                                                        </span>
                                                                        <div className="grid grid-cols-3 gap-1 bg-white p-1 rounded-xl border border-slate-200/80">
                                                                            {[
                                                                                { id: 'nivel', label: 'Por Nivel' },
                                                                                { id: 'desc', label: 'Mayor nota' },
                                                                                { id: 'asc', label: 'Menor nota' },
                                                                            ].map((o) => (
                                                                                <button
                                                                                    key={o.id}
                                                                                    type="button"
                                                                                    onClick={() => actualizarConfigGrafico({ orden: o.id })}
                                                                                    className={`py-1.5 px-2 rounded-lg text-xs font-bold transition-colors ${
                                                                                        configGrafico.orden === o.id
                                                                                            ? 'bg-sape-burdeo text-sape-amarillo shadow-sm'
                                                                                            : 'text-slate-600 hover:bg-slate-100'
                                                                                    }`}
                                                                                >
                                                                                    {o.label}
                                                                                </button>
                                                                            ))}
                                                                        </div>
                                                                    </div>

                                                                    {/* 3. Filtro por nivel */}
                                                                    <div>
                                                                        <span className="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">
                                                                            Filtrar Nivel
                                                                        </span>
                                                                        <div className="grid grid-cols-5 gap-1 bg-white p-1 rounded-xl border border-slate-200/80">
                                                                            {[
                                                                                { id: 'todos', label: 'Todos' },
                                                                                { id: '1', label: '1°M' },
                                                                                { id: '2', label: '2°M' },
                                                                                { id: '3', label: '3°M' },
                                                                                { id: '4', label: '4°M' },
                                                                            ].map((niv) => (
                                                                                <button
                                                                                    key={niv.id}
                                                                                    type="button"
                                                                                    onClick={() => actualizarConfigGrafico({ filtroNivel: niv.id })}
                                                                                    className={`py-1.5 px-1.5 rounded-lg text-xs font-bold transition-colors ${
                                                                                        configGrafico.filtroNivel === niv.id
                                                                                            ? 'bg-sape-burdeo text-sape-amarillo shadow-sm'
                                                                                            : 'text-slate-600 hover:bg-slate-100'
                                                                                    }`}
                                                                                >
                                                                                    {niv.label}
                                                                                </button>
                                                                            ))}
                                                                        </div>
                                                                    </div>

                                                                    {/* 4. Esquema de color con etiqueta y selector libre */}
                                                                    <div>
                                                                        <span className="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">
                                                                            Paleta Cromática
                                                                        </span>
                                                                        <div className="flex flex-wrap items-center gap-1.5 bg-white p-1.5 rounded-xl border border-slate-200/80">
                                                                            {PALETAS_GRAFICO_CURSOS.map((p) => (
                                                                                <button
                                                                                    key={p.id}
                                                                                    type="button"
                                                                                    onClick={() => actualizarConfigGrafico({ esquemaColor: p.id })}
                                                                                    className={`inline-flex items-center gap-1.5 px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors ${
                                                                                        configGrafico.esquemaColor === p.id
                                                                                            ? 'bg-slate-100 border-slate-400 text-slate-900'
                                                                                            : 'border-transparent text-slate-600 hover:bg-slate-50'
                                                                                    }`}
                                                                                >
                                                                                    <span
                                                                                        className="w-2.5 h-2.5 rounded-full shrink-0"
                                                                                        style={{ background: p.swatch }}
                                                                                    />
                                                                                    <span>{p.nombre}</span>
                                                                                </button>
                                                                            ))}

                                                                            <label
                                                                                title="Elegir color personalizado"
                                                                                className={`relative inline-flex items-center gap-1.5 px-2 py-1 rounded-lg text-[11px] font-bold border cursor-pointer transition-colors ${
                                                                                    configGrafico.esquemaColor === 'custom'
                                                                                        ? 'bg-slate-100 border-slate-400 text-slate-900'
                                                                                        : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                                                                                }`}
                                                                            >
                                                                                <svg
                                                                                    className="w-3.5 h-3.5 shrink-0"
                                                                                    fill="none"
                                                                                    stroke="currentColor"
                                                                                    strokeWidth="2"
                                                                                    viewBox="0 0 24 24"
                                                                                    aria-hidden="true"
                                                                                >
                                                                                    <path
                                                                                        strokeLinecap="round"
                                                                                        strokeLinejoin="round"
                                                                                        d="M4.098 19.902a3.75 3.75 0 0 0 5.304 0l6.401-6.402M6.75 21A3.75 3.75 0 0 1 3 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 0 0 3.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008Z"
                                                                                    />
                                                                                </svg>
                                                                                <input
                                                                                    ref={colorPickerInputRef}
                                                                                    type="color"
                                                                                    aria-label="Selector de color libre para el gráfico"
                                                                                    defaultValue={configGrafico.colorPersonalizado}
                                                                                    onChange={manejarCambioColorLibre}
                                                                                    className="opacity-0 absolute inset-0 w-full h-full cursor-pointer"
                                                                                />
                                                                                <span>Elegir color</span>
                                                                            </label>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                {/* Fila inferior: interruptores de lectura y botón restablecer */}
                                                                <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200/70">
                                                                    <div className="flex flex-wrap items-center gap-4">
                                                                        <label className="inline-flex items-center gap-2 cursor-pointer text-xs font-bold text-slate-700 select-none">
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={configGrafico.mostrarValores}
                                                                                onChange={(e) =>
                                                                                    actualizarConfigGrafico({ mostrarValores: e.target.checked })
                                                                                }
                                                                                className="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                                            />
                                                                            <span>Mostrar nota sobre cada curso</span>
                                                                        </label>

                                                                        <label className="inline-flex items-center gap-2 cursor-pointer text-xs font-bold text-slate-700 select-none">
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={configGrafico.mostrarPromedioInst}
                                                                                onChange={(e) =>
                                                                                    actualizarConfigGrafico({ mostrarPromedioInst: e.target.checked })
                                                                                }
                                                                                className="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                                                            />
                                                                            <span>Línea Promedio Institucional ({metricasGlobales.promedioInstitucional})</span>
                                                                        </label>
                                                                    </div>

                                                                    <button
                                                                        type="button"
                                                                        onClick={restablecerConfigGrafico}
                                                                        className="text-xs font-bold text-slate-500 hover:text-sape-burdeo underline transition-colors"
                                                                    >
                                                                        Restablecer valores por defecto
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </motion.div>
                                                    )}
                                                </AnimatePresence>

                                                {datosProcesadosGrafico.length > 0 ? (
                                                    <div className="h-80 w-full">
                                                        <ResponsiveContainer width="100%" height="100%">
                                                            {configGrafico.tipoGrafico === 'area' ? (
                                                                <AreaChart
                                                                    data={datosProcesadosGrafico}
                                                                    margin={{ top: 24, right: 35, left: -10, bottom: 20 }}
                                                                >
                                                                    <defs>
                                                                        <linearGradient id="customAreaGradient" x1="0" y1="0" x2="0" y2="1">
                                                                            <stop offset="0%" stopColor={paletaObj.top} stopOpacity={0.45} />
                                                                            <stop offset="100%" stopColor={paletaObj.bottom} stopOpacity={0.05} />
                                                                        </linearGradient>
                                                                    </defs>
                                                                    {configGrafico.mostrarGrilla && (
                                                                        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#E2E8F0" />
                                                                    )}
                                                                    <XAxis
                                                                        dataKey="cursoCompleto"
                                                                        axisLine={false}
                                                                        tickLine={false}
                                                                        tick={{ fill: '#334155', fontSize: 12, fontWeight: 700 }}
                                                                    />
                                                                    <YAxis
                                                                        domain={[1, 7]}
                                                                        axisLine={false}
                                                                        tickLine={false}
                                                                        tick={{ fill: '#64748B', fontSize: 12 }}
                                                                    />
                                                                    <ReferenceLine
                                                                        y={4.0}
                                                                        stroke="#EF4444"
                                                                        strokeDasharray="4 4"
                                                                        label={{
                                                                            value: 'Mín. 4.0',
                                                                            position: 'right',
                                                                            fill: '#DC2626',
                                                                            fontSize: 11,
                                                                            fontWeight: 700,
                                                                        }}
                                                                    />
                                                                    {configGrafico.mostrarPromedioInst && !isNaN(promInstNum) && (
                                                                        <ReferenceLine
                                                                            y={promInstNum}
                                                                            stroke="#2563EB"
                                                                            strokeDasharray="3 3"
                                                                            label={{
                                                                                value: `Prom. ${promInstNum.toFixed(1)}`,
                                                                                position: 'left',
                                                                                fill: '#2563EB',
                                                                                fontSize: 11,
                                                                                fontWeight: 700,
                                                                            }}
                                                                        />
                                                                    )}
                                                                    <Tooltip
                                                                        cursor={false}
                                                                        contentStyle={{
                                                                            borderRadius: '12px',
                                                                            border: '1px solid #E2E8F0',
                                                                            boxShadow: '0 10px 15px -3px rgba(0, 0, 0, 0.08)',
                                                                            fontWeight: 600,
                                                                        }}
                                                                    />
                                                                    <Area
                                                                        type="monotone"
                                                                        dataKey="promedio"
                                                                        stroke={paletaObj.stroke}
                                                                        strokeWidth={3}
                                                                        fill="url(#customAreaGradient)"
                                                                        name="Promedio General"
                                                                        dot={{ r: 5, fill: paletaObj.stroke, strokeWidth: 2, stroke: '#FFFFFF' }}
                                                                        activeDot={{ r: 7 }}
                                                                        animationDuration={700}
                                                                    >
                                                                        {configGrafico.mostrarValores && (
                                                                            <LabelList
                                                                                dataKey="promedio"
                                                                                position="top"
                                                                                offset={10}
                                                                                formatter={(v) => Number(v).toFixed(1)}
                                                                                style={{ fill: '#334155', fontSize: 12, fontWeight: 800 }}
                                                                            />
                                                                        )}
                                                                    </Area>
                                                                </AreaChart>
                                                            ) : configGrafico.tipoGrafico === 'linea' ? (
                                                                <LineChart
                                                                    data={datosProcesadosGrafico}
                                                                    margin={{ top: 24, right: 35, left: -10, bottom: 20 }}
                                                                >
                                                                    {configGrafico.mostrarGrilla && (
                                                                        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#E2E8F0" />
                                                                    )}
                                                                    <XAxis
                                                                        dataKey="cursoCompleto"
                                                                        axisLine={false}
                                                                        tickLine={false}
                                                                        tick={{ fill: '#334155', fontSize: 12, fontWeight: 700 }}
                                                                    />
                                                                    <YAxis
                                                                        domain={[1, 7]}
                                                                        axisLine={false}
                                                                        tickLine={false}
                                                                        tick={{ fill: '#64748B', fontSize: 12 }}
                                                                    />
                                                                    <ReferenceLine
                                                                        y={4.0}
                                                                        stroke="#EF4444"
                                                                        strokeDasharray="4 4"
                                                                        label={{
                                                                            value: 'Mín. 4.0',
                                                                            position: 'right',
                                                                            fill: '#DC2626',
                                                                            fontSize: 11,
                                                                            fontWeight: 700,
                                                                        }}
                                                                    />
                                                                    {configGrafico.mostrarPromedioInst && !isNaN(promInstNum) && (
                                                                        <ReferenceLine
                                                                            y={promInstNum}
                                                                            stroke="#2563EB"
                                                                            strokeDasharray="3 3"
                                                                            label={{
                                                                                value: `Prom. ${promInstNum.toFixed(1)}`,
                                                                                position: 'left',
                                                                                fill: '#2563EB',
                                                                                fontSize: 11,
                                                                                fontWeight: 700,
                                                                            }}
                                                                        />
                                                                    )}
                                                                    <Tooltip
                                                                        cursor={false}
                                                                        contentStyle={{
                                                                            borderRadius: '12px',
                                                                            border: '1px solid #E2E8F0',
                                                                            boxShadow: '0 10px 15px -3px rgba(0, 0, 0, 0.08)',
                                                                            fontWeight: 600,
                                                                        }}
                                                                    />
                                                                    <Line
                                                                        type="monotone"
                                                                        dataKey="promedio"
                                                                        stroke={paletaObj.stroke}
                                                                        strokeWidth={3}
                                                                        name="Promedio General"
                                                                        dot={{ r: 5, fill: paletaObj.stroke, strokeWidth: 2, stroke: '#FFFFFF' }}
                                                                        activeDot={{ r: 7 }}
                                                                        animationDuration={700}
                                                                    >
                                                                        {configGrafico.mostrarValores && (
                                                                            <LabelList
                                                                                dataKey="promedio"
                                                                                position="top"
                                                                                offset={10}
                                                                                formatter={(v) => Number(v).toFixed(1)}
                                                                                style={{ fill: '#334155', fontSize: 12, fontWeight: 800 }}
                                                                            />
                                                                        )}
                                                                    </Line>
                                                                </LineChart>
                                                            ) : (
                                                                <BarChart
                                                                    data={datosProcesadosGrafico}
                                                                    margin={{ top: 24, right: 35, left: -10, bottom: 20 }}
                                                                >
                                                                    <defs>
                                                                        <linearGradient id="burdeoBarGradient" x1="0" y1="0" x2="0" y2="1">
                                                                            <stop offset="0%" stopColor={paletaObj.top} stopOpacity={1} />
                                                                            <stop offset="100%" stopColor={paletaObj.bottom} stopOpacity={0.95} />
                                                                        </linearGradient>
                                                                    </defs>
                                                                    {configGrafico.mostrarGrilla && (
                                                                        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#E2E8F0" />
                                                                    )}
                                                                    <XAxis
                                                                        dataKey="cursoCompleto"
                                                                        axisLine={false}
                                                                        tickLine={false}
                                                                        tick={{ fill: '#334155', fontSize: 12, fontWeight: 700 }}
                                                                    />
                                                                    <YAxis
                                                                        domain={[1, 7]}
                                                                        axisLine={false}
                                                                        tickLine={false}
                                                                        tick={{ fill: '#64748B', fontSize: 12 }}
                                                                    />
                                                                    <ReferenceLine
                                                                        y={4.0}
                                                                        stroke="#EF4444"
                                                                        strokeDasharray="4 4"
                                                                        label={{
                                                                            value: 'Mín. 4.0',
                                                                            position: 'right',
                                                                            fill: '#DC2626',
                                                                            fontSize: 11,
                                                                            fontWeight: 700,
                                                                        }}
                                                                    />
                                                                    {configGrafico.mostrarPromedioInst && !isNaN(promInstNum) && (
                                                                        <ReferenceLine
                                                                            y={promInstNum}
                                                                            stroke="#2563EB"
                                                                            strokeDasharray="3 3"
                                                                            label={{
                                                                                value: `Prom. ${promInstNum.toFixed(1)}`,
                                                                                position: 'left',
                                                                                fill: '#2563EB',
                                                                                fontSize: 11,
                                                                                fontWeight: 700,
                                                                            }}
                                                                        />
                                                                    )}
                                                                    <Tooltip
                                                                        cursor={false}
                                                                        contentStyle={{
                                                                            borderRadius: '12px',
                                                                            border: '1px solid #E2E8F0',
                                                                            boxShadow: '0 10px 15px -3px rgba(0, 0, 0, 0.08)',
                                                                            fontWeight: 600,
                                                                        }}
                                                                    />
                                                                    <Bar
                                                                        dataKey="promedio"
                                                                        fill="url(#burdeoBarGradient)"
                                                                        radius={[8, 8, 0, 0]}
                                                                        barSize={44}
                                                                        name="Promedio General"
                                                                        animationDuration={700}
                                                                    >
                                                                        {paletaObj.porTramo &&
                                                                            datosProcesadosGrafico.map((entry, idx) => (
                                                                                <Cell
                                                                                    key={`cell-bar-${idx}`}
                                                                                    fill={obtenerColorPorPromedio(entry.promedio)}
                                                                                />
                                                                            ))}
                                                                        {configGrafico.mostrarValores && (
                                                                            <LabelList
                                                                                dataKey="promedio"
                                                                                position="top"
                                                                                offset={8}
                                                                                formatter={(v) => Number(v).toFixed(1)}
                                                                                style={{ fill: '#334155', fontSize: 12, fontWeight: 800 }}
                                                                            />
                                                                        )}
                                                                    </Bar>
                                                                </BarChart>
                                                            )}
                                                        </ResponsiveContainer>
                                                    </div>
                                                ) : (
                                                    <div className="py-14 text-center bg-slate-50/80 rounded-2xl border border-dashed border-slate-300">
                                                        <p className="text-slate-700 font-bold text-base">
                                                            No hay cursos con datos Excel cargados para el filtro seleccionado.
                                                        </p>
                                                        <p className="text-slate-400 text-sm mt-1">
                                                            Cambia el filtro de nivel o sube un archivo Excel desde la sección Importar Datos.
                                                        </p>
                                                        {configGrafico.filtroNivel !== 'todos' ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => actualizarConfigGrafico({ filtroNivel: 'todos' })}
                                                                className="mt-4 bg-sape-burdeo text-sape-amarillo px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm hover:bg-sape-burdeo-hover transition-all"
                                                            >
                                                                Mostrar todos los niveles
                                                            </button>
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                onClick={() => setVistaActiva('importar')}
                                                                className="mt-4 bg-sape-burdeo text-sape-amarillo px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm hover:bg-sape-burdeo-hover transition-all hover:-translate-y-0.5"
                                                            >
                                                                Subir Archivo Excel
                                                            </button>
                                                        )}
                                                    </div>
                                                )}
                                            </>
                                        );
                                    })()}
                                </motion.div>

                                <motion.div variants={fadeInUp} className="grid grid-cols-1 md:grid-cols-2 gap-6 mt-2">
                                    <div className="bg-white p-6 rounded-2xl shadow-sm flex flex-col justify-between">
                                        <div className="flex items-center justify-between gap-3 mb-5">
                                            <h3 className="text-lg font-extrabold text-emerald-800 flex items-center gap-2">
                                                <svg className="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" strokeWidth="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path strokeLinecap="round" strokeLinejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.503-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.007 0H9.497m5.007 0a7.454 7.454 0 0 1-.982-3.172M9.497 14.25a7.454 7.454 0 0 0 .981-3.172M5.25 4.236c-.982.143-1.954.317-2.916.52A6.003 6.003 0 0 0 7.73 9.728M5.25 4.236V4.5c0 2.108.966 3.99 2.48 5.228M5.25 4.236V2.721C7.456 2.41 9.71 2.25 12 2.25c2.291 0 4.545.16 6.75.47v1.516M7.73 9.728a6.726 6.726 0 0 0 2.748 1.35m8.272-6.842V4.5c0 2.108-.966 3.99-2.48 5.228m2.48-5.492a46.32 46.32 0 0 1 2.916.52 6.003 6.003 0 0 1-5.395 4.972m0 0a6.726 6.726 0 0 1-2.749 1.35m0 0a6.772 6.772 0 0 1-3.044 0" />
                                                </svg>
                                                <span>Top 3 Cursos Destacados</span>
                                            </h3>
                                            <span className="text-xs font-bold text-slate-500 tabular-nums">
                                                Podio Académico
                                            </span>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                            {[...datosGraficoCursos]
                                                .sort((a, b) => b.promedio - a.promedio)
                                                .slice(0, 3)
                                                .map((curso, idx) => (
                                                <div
                                                    key={idx}
                                                    className={`p-4 rounded-xl border flex flex-col justify-between gap-3 ${
                                                        idx === 0
                                                            ? 'bg-emerald-600 text-white border-emerald-500 shadow-sm'
                                                            : 'bg-slate-50 border-slate-200'
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between gap-1">
                                                        <span
                                                            className={`text-[11px] font-extrabold px-2 py-0.5 rounded-md tabular-nums ${
                                                                idx === 0
                                                                    ? 'bg-emerald-800 text-emerald-100'
                                                                    : 'bg-emerald-50 text-emerald-800 border border-emerald-200'
                                                            }`}
                                                        >
                                                            {idx + 1}° Lugar
                                                        </span>
                                                        <span
                                                            className={`text-[11px] font-semibold tabular-nums ${
                                                                idx === 0 ? 'text-emerald-100' : 'text-slate-500'
                                                            }`}
                                                        >
                                                            {curso.estudiantes} est.
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <span
                                                            className={`block text-3xl font-extrabold tabular-nums tracking-tight ${
                                                                idx === 0 ? 'text-white' : 'text-emerald-700'
                                                            }`}
                                                        >
                                                            {curso.promedio.toFixed(1)}
                                                        </span>
                                                        <span
                                                            className={`block font-bold text-sm mt-1 ${
                                                                idx === 0 ? 'text-emerald-50' : 'text-slate-900'
                                                            }`}
                                                        >
                                                            {curso.cursoCompleto}
                                                        </span>
                                                    </div>
                                                </div>
                                            ))}
                                            {datosGraficoCursos.length === 0 && (
                                                <p className="col-span-3 text-sm text-slate-500 text-center py-2">Sin datos suficientes</p>
                                            )}
                                        </div>
                                    </div>

                                    <div className="bg-white p-6 rounded-2xl shadow-sm flex flex-col justify-between">
                                        <div className="flex items-center justify-between gap-3 mb-5">
                                            <h3 className="text-lg font-extrabold text-red-800 flex items-center gap-2">
                                                <svg className="w-5 h-5 text-red-600 shrink-0" fill="none" stroke="currentColor" strokeWidth="2.2" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                                </svg>
                                                <span>Foco de Atención (Más Bajos)</span>
                                            </h3>
                                            <span className="text-xs font-bold text-slate-500 tabular-nums">
                                                Prioridad Pedagógica
                                            </span>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                            {[...datosGraficoCursos]
                                                .sort((a, b) => a.promedio - b.promedio)
                                                .slice(0, 3)
                                                .map((curso, idx) => (
                                                <div
                                                    key={idx}
                                                    className={`p-4 rounded-xl border flex flex-col justify-between gap-3 ${
                                                        idx === 0
                                                            ? 'bg-red-600 text-white border-red-500 shadow-sm'
                                                            : 'bg-slate-50 border-slate-200'
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between gap-1">
                                                        <span
                                                            className={`text-[11px] font-extrabold px-2 py-0.5 rounded-md tabular-nums ${
                                                                idx === 0
                                                                    ? 'bg-red-800 text-red-100'
                                                                    : 'bg-red-50 text-red-800 border border-red-200'
                                                            }`}
                                                        >
                                                            {idx + 1}° Foco
                                                        </span>
                                                        <span
                                                            className={`text-[11px] font-semibold tabular-nums ${
                                                                idx === 0 ? 'text-red-100' : 'text-slate-500'
                                                            }`}
                                                        >
                                                            {curso.estudiantes} est.
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <span
                                                            className={`block text-3xl font-extrabold tabular-nums tracking-tight ${
                                                                idx === 0
                                                                    ? 'text-white'
                                                                    : curso.promedio < 4.0
                                                                        ? 'text-red-700'
                                                                        : 'text-amber-700'
                                                            }`}
                                                        >
                                                            {curso.promedio.toFixed(1)}
                                                        </span>
                                                        <span
                                                            className={`block font-bold text-sm mt-1 ${
                                                                idx === 0 ? 'text-red-50' : 'text-slate-900'
                                                            }`}
                                                        >
                                                            {curso.cursoCompleto}
                                                        </span>
                                                    </div>
                                                </div>
                                            ))}
                                            {datosGraficoCursos.length === 0 && (
                                                <p className="col-span-3 text-sm text-slate-500 text-center py-2">Sin datos suficientes</p>
                                            )}
                                        </div>
                                    </div>
                                </motion.div>

                                <motion.div variants={fadeInUp} className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/80 mt-6">
                                    <h3 className="text-lg font-extrabold text-slate-900 mb-4 text-center">
                                        Distribución de Rendimiento Estudiantil (Matrícula Total)
                                    </h3>
                                    <div className="h-72 w-full">
                                        <ResponsiveContainer width="100%" height="100%">
                                            <PieChart>
                                                <Pie
                                                    data={datosDistribucion}
                                                    cx="50%"
                                                    cy="50%"
                                                    innerRadius={70}
                                                    outerRadius={100}
                                                    paddingAngle={3}
                                                    dataKey="value"
                                                >
                                                    {datosDistribucion.map((entry, index) => (
                                                        <Cell key={`cell-${index}`} fill={entry.color} />
                                                    ))}
                                                </Pie>
                                                <Tooltip 
                                                    formatter={(value) => [`${value} alumnos`, 'Cantidad']}
                                                    contentStyle={{ borderRadius: '8px', border: 'none', boxShadow: '0 4px 6px -1px rgba(0,0,0,0.1)' }}
                                                />
                                                <Legend verticalAlign="bottom" height={36} />
                                            </PieChart>
                                        </ResponsiveContainer>
                                    </div>
                                </motion.div>

                                <motion.div variants={fadeInUp}>
                                    <ComparativaInteranual
                                        comparativaAnual={comparativaAnual}
                                        anioSeleccionado={anioSeleccionado}
                                        onSeleccionarAnio={(anio) =>
                                            router.get(route('admin.director'), { anio }, { preserveScroll: true })
                                        }
                                    />
                                </motion.div>
                            </motion.div>
                        )}

                        {vistaActiva === 'profesores' && (
                            <motion.div
                                key="profesores"
                                initial={{ opacity: 0, y: 18 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: -18 }}
                                className="space-y-6"
                            >
                                <div className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 flex flex-col gap-4">
                                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                        <div>
                                            <h1 className="text-2xl font-extrabold text-slate-900 tracking-tight">
                                                Asignación de Carga Académica
                                            </h1>
                                            <p className="text-slate-600 text-sm mt-1">
                                                Usa el Agente IA para procesar planillas Excel o listas docentes con comprobación previa, o asigna manualmente múltiples cursos y asignaturas.
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2.5 self-start sm:self-auto">
                                            <span className="text-xs font-bold px-3.5 py-1.5 rounded-full bg-slate-100 text-slate-700 tabular-nums">
                                                {profesores.length} {profesores.length === 1 ? 'docente registrado' : 'docentes registrados'} • {cursos.filter((c) => c.profesor_jefe_id).length}/{cursos.length} cursos con Jefe
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setMostrarCrearProfesor((prev) => !prev);
                                                    clearErrorsNuevoProf();
                                                }}
                                                aria-expanded={mostrarCrearProfesor}
                                                className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition-all ${
                                                    mostrarCrearProfesor
                                                        ? 'bg-slate-900 text-white border-slate-900 shadow-sm'
                                                        : 'bg-sape-burdeo text-sape-amarillo border-sape-burdeo hover:bg-sape-burdeo-hover shadow-sm'
                                                }`}
                                            >
                                                <svg className="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    {mostrarCrearProfesor ? (
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                                    ) : (
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                                                    )}
                                                </svg>
                                                <span>{mostrarCrearProfesor ? 'Cerrar Registro' : 'Crear Nuevo Profesor'}</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
                                        <button
                                            type="button"
                                            onClick={() => setModoAsignacion('ia')}
                                            aria-pressed={modoAsignacion === 'ia'}
                                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition-colors ${
                                                modoAsignacion === 'ia'
                                                    ? 'bg-sape-burdeo text-sape-amarillo border-sape-burdeo shadow-sm'
                                                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                                            }`}
                                        >
                                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                            </svg>
                                            <span>Asistente IA y Excel</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setModoAsignacion('manual')}
                                            aria-pressed={modoAsignacion === 'manual'}
                                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition-colors ${
                                                modoAsignacion === 'manual'
                                                    ? 'bg-sape-burdeo text-sape-amarillo border-sape-burdeo shadow-sm'
                                                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'
                                            }`}
                                        >
                                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                            </svg>
                                            <span>Asignación Manual Múltiple</span>
                                        </button>
                                    </div>
                                </div>

                                <TraspasoProfesoresTemporada
                                    temporadaActual={temporadaActual}
                                    aniosDisponibles={aniosDisponibles}
                                    cursosCount={cursos.length}
                                    onIrAImportar={() => setVistaActiva('importar')}
                                />

                                <AnimatePresence initial={false}>
                                    {mostrarCrearProfesor && (
                                        <motion.div
                                            key="panel-crear-profesor"
                                            initial={{ opacity: 0, height: 0 }}
                                            animate={{ opacity: 1, height: 'auto' }}
                                            exit={{ opacity: 0, height: 0 }}
                                            transition={{ duration: 0.22, ease: 'easeOut' }}
                                            className="overflow-hidden"
                                        >
                                            <div className="bg-white p-6 sm:p-7 rounded-2xl border border-slate-200/80 shadow-sm">
                                                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 mb-5 border-b border-slate-100">
                                                    <div>
                                                        <h2 className="text-lg font-extrabold text-slate-900">
                                                            Registrar Nuevo Profesor en el Sistema
                                                        </h2>
                                                        <p className="text-xs text-slate-500 mt-0.5">
                                                            Crea las credenciales de acceso para el docente. Al guardar quedará seleccionado automáticamente para asignarle curso.
                                                        </p>
                                                    </div>
                                                </div>

                                                <form onSubmit={manejarCrearProfesor} noValidate className="space-y-5">
                                                    {/* PASO 1: SELECCIONAR ROL SÍ O SÍ */}
                                                    <div>
                                                        <label className="block text-xs font-extrabold text-slate-800 mb-2">
                                                            1. Selecciona primero el Rol del Profesor (Obligatorio)
                                                        </label>
                                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200">
                                                            <button
                                                                type="button"
                                                                onClick={() => manejarCambioRolNuevoProf('Profesor Jefe')}
                                                                aria-pressed={dataNuevoProf.rol_inicial === 'Profesor Jefe'}
                                                                className={`flex items-center gap-3 p-3.5 rounded-xl text-left border transition-all ${
                                                                    dataNuevoProf.rol_inicial === 'Profesor Jefe'
                                                                        ? 'bg-white border-sape-burdeo ring-2 ring-sape-burdeo/15 shadow-sm'
                                                                        : 'border-slate-200 bg-white hover:border-slate-300'
                                                                }`}
                                                            >
                                                                <span
                                                                    className={`w-4 h-4 rounded-full border flex items-center justify-center shrink-0 ${
                                                                        dataNuevoProf.rol_inicial === 'Profesor Jefe'
                                                                            ? 'border-sape-burdeo bg-sape-burdeo'
                                                                            : 'border-slate-400'
                                                                    }`}
                                                                >
                                                                    {dataNuevoProf.rol_inicial === 'Profesor Jefe' && (
                                                                        <span className="w-1.5 h-1.5 rounded-full bg-sape-amarillo" />
                                                                    )}
                                                                </span>
                                                                <span className="block font-extrabold text-sm text-slate-900">
                                                                    Profesor Jefe
                                                                </span>
                                                            </button>

                                                            <button
                                                                type="button"
                                                                onClick={() => manejarCambioRolNuevoProf('Profesor de Asignatura')}
                                                                aria-pressed={dataNuevoProf.rol_inicial === 'Profesor de Asignatura'}
                                                                className={`flex items-center gap-3 p-3.5 rounded-xl text-left border transition-all ${
                                                                    dataNuevoProf.rol_inicial === 'Profesor de Asignatura'
                                                                        ? 'bg-white border-sape-burdeo ring-2 ring-sape-burdeo/15 shadow-sm'
                                                                        : 'border-slate-200 bg-white hover:border-slate-300'
                                                                }`}
                                                            >
                                                                <span
                                                                    className={`w-4 h-4 rounded-full border flex items-center justify-center shrink-0 ${
                                                                        dataNuevoProf.rol_inicial === 'Profesor de Asignatura'
                                                                            ? 'border-sape-burdeo bg-sape-burdeo'
                                                                            : 'border-slate-400'
                                                                    }`}
                                                                >
                                                                    {dataNuevoProf.rol_inicial === 'Profesor de Asignatura' && (
                                                                        <span className="w-1.5 h-1.5 rounded-full bg-sape-amarillo" />
                                                                    )}
                                                                </span>
                                                                <span className="block font-extrabold text-sm text-slate-900">
                                                                    Profesor de Asignatura
                                                                </span>
                                                            </button>
                                                        </div>
                                                        {errorsNuevoProf.rol_inicial && (
                                                            <p className="mt-1.5 text-xs font-semibold text-red-600">{errorsNuevoProf.rol_inicial}</p>
                                                        )}
                                                    </div>

                                                    {/* PASO 2: NOMBRE Y APELLIDOS SEPARADOS */}
                                                    <div
                                                        className={`space-y-4 transition-opacity ${
                                                            !dataNuevoProf.rol_inicial ? 'opacity-55' : 'opacity-100'
                                                        }`}
                                                    >
                                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                                            <div>
                                                                <label htmlFor="nuevo-prof-nombre" className="block text-xs font-bold text-slate-700 mb-1.5">
                                                                    2. Nombre <span className="font-normal text-slate-400">(solo letras)</span>
                                                                </label>
                                                                <input
                                                                    id="nuevo-prof-nombre"
                                                                    type="text"
                                                                    disabled={!dataNuevoProf.rol_inicial}
                                                                    value={dataNuevoProf.nombre}
                                                                    onChange={(e) => manejarCambioCampoNombreNuevoProf('nombre', e.target.value)}
                                                                    placeholder={
                                                                        dataNuevoProf.rol_inicial
                                                                            ? 'Ingresa el nombre'
                                                                            : 'Elige primero el rol arriba'
                                                                    }
                                                                    required
                                                                    className={`w-full rounded-xl px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 transition-all shadow-sm disabled:cursor-not-allowed ${
                                                                        errorsNuevoProf.nombre
                                                                            ? 'border-red-400 bg-red-50/40 focus:border-red-600 focus:ring-red-600/20'
                                                                            : 'border-slate-300 bg-slate-50 focus:bg-white focus:border-sape-burdeo focus:ring-sape-burdeo/20'
                                                                    }`}
                                                                />
                                                                {errorsNuevoProf.nombre && (
                                                                    <p className="mt-1.5 text-xs font-semibold text-red-600">{errorsNuevoProf.nombre}</p>
                                                                )}
                                                            </div>

                                                            <div>
                                                                <label htmlFor="nuevo-prof-primer-apellido" className="block text-xs font-bold text-slate-700 mb-1.5">
                                                                    3. Primer Apellido <span className="font-normal text-slate-400">(solo letras)</span>
                                                                </label>
                                                                <input
                                                                    id="nuevo-prof-primer-apellido"
                                                                    type="text"
                                                                    disabled={!dataNuevoProf.rol_inicial}
                                                                    value={dataNuevoProf.primer_apellido}
                                                                    onChange={(e) => manejarCambioCampoNombreNuevoProf('primer_apellido', e.target.value)}
                                                                    placeholder={
                                                                        dataNuevoProf.rol_inicial
                                                                            ? 'Ingresa el primer apellido'
                                                                            : 'Elige primero el rol arriba'
                                                                    }
                                                                    required
                                                                    className={`w-full rounded-xl px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 transition-all shadow-sm disabled:cursor-not-allowed ${
                                                                        errorsNuevoProf.primer_apellido
                                                                            ? 'border-red-400 bg-red-50/40 focus:border-red-600 focus:ring-red-600/20'
                                                                            : 'border-slate-300 bg-slate-50 focus:bg-white focus:border-sape-burdeo focus:ring-sape-burdeo/20'
                                                                    }`}
                                                                />
                                                                {errorsNuevoProf.primer_apellido && (
                                                                    <p className="mt-1.5 text-xs font-semibold text-red-600">{errorsNuevoProf.primer_apellido}</p>
                                                                )}
                                                            </div>

                                                            <div>
                                                                <label htmlFor="nuevo-prof-segundo-apellido" className="block text-xs font-bold text-slate-700 mb-1.5">
                                                                    4. Segundo Apellido <span className="font-normal text-slate-400">(opcional)</span>
                                                                </label>
                                                                <input
                                                                    id="nuevo-prof-segundo-apellido"
                                                                    type="text"
                                                                    disabled={!dataNuevoProf.rol_inicial}
                                                                    value={dataNuevoProf.segundo_apellido}
                                                                    onChange={(e) => manejarCambioCampoNombreNuevoProf('segundo_apellido', e.target.value)}
                                                                    placeholder={
                                                                        dataNuevoProf.rol_inicial
                                                                            ? 'Opcional'
                                                                            : 'Elige primero el rol arriba'
                                                                    }
                                                                    className={`w-full rounded-xl px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 transition-all shadow-sm disabled:cursor-not-allowed ${
                                                                        errorsNuevoProf.segundo_apellido
                                                                            ? 'border-red-400 bg-red-50/40 focus:border-red-600 focus:ring-red-600/20'
                                                                            : 'border-slate-300 bg-slate-50 focus:bg-white focus:border-sape-burdeo focus:ring-sape-burdeo/20'
                                                                    }`}
                                                                />
                                                                {errorsNuevoProf.segundo_apellido && (
                                                                    <p className="mt-1.5 text-xs font-semibold text-red-600">{errorsNuevoProf.segundo_apellido}</p>
                                                                )}
                                                            </div>
                                                        </div>

                                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                                                            <div>
                                                                <div className="flex items-center justify-between gap-2 mb-1.5">
                                                                    <label htmlFor="nuevo-prof-email" className="block text-xs font-bold text-slate-700">
                                                                        5. Correo Generado Según Rol <span className="font-normal text-slate-400">(bloqueado)</span>
                                                                    </label>
                                                                    {dataNuevoProf.rol_inicial && (
                                                                        <span className="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-sape-burdeo/10 text-sape-burdeo">
                                                                            {dataNuevoProf.rol_inicial === 'Profesor Jefe' ? '.jefe@colegio.cl' : '.asig@colegio.cl'}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <div className="relative">
                                                                    <input
                                                                        id="nuevo-prof-email"
                                                                        type="email"
                                                                        readOnly
                                                                        tabIndex={-1}
                                                                        disabled={!dataNuevoProf.rol_inicial}
                                                                        value={dataNuevoProf.email}
                                                                        placeholder="Se genera automáticamente con el nombre y apellidos"
                                                                        required
                                                                        className={`w-full rounded-xl pl-3.5 pr-9 py-2.5 text-sm font-mono text-slate-700 placeholder-slate-400 bg-slate-100 border cursor-not-allowed select-all shadow-sm ${
                                                                            errorsNuevoProf.email
                                                                                ? 'border-red-400 bg-red-50/40'
                                                                                : 'border-slate-300'
                                                                        }`}
                                                                    />
                                                                    <span
                                                                        className="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 pointer-events-none"
                                                                        title="Campo generado automáticamente (no editable)"
                                                                    >
                                                                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                                                        </svg>
                                                                    </span>
                                                                </div>
                                                                <p className="mt-1.5 text-[11px] text-slate-500">
                                                                    Este correo se construye automáticamente y no puede modificarse manualmente.
                                                                </p>
                                                                {errorsNuevoProf.email && (
                                                                    <p className="mt-1 text-xs font-semibold text-red-600">{errorsNuevoProf.email}</p>
                                                                )}
                                                            </div>

                                                            <div>
                                                                <label htmlFor="nuevo-prof-password" className="block text-xs font-bold text-slate-700 mb-1.5">
                                                                    6. Contraseña Inicial Segura
                                                                </label>
                                                                <div className="relative">
                                                                    <input
                                                                        id="nuevo-prof-password"
                                                                        type={mostrarPasswordNuevoProf ? 'text' : 'password'}
                                                                        disabled={!dataNuevoProf.rol_inicial}
                                                                        value={dataNuevoProf.password}
                                                                        onChange={(e) => {
                                                                            setDataNuevoProf('password', e.target.value);
                                                                            if (errorsNuevoProf.password) clearErrorsNuevoProf('password');
                                                                        }}
                                                                        placeholder="Ingresa una contraseña segura"
                                                                        required
                                                                        className={`w-full rounded-xl pl-3.5 pr-10 py-2.5 text-sm text-slate-800 placeholder-slate-400 transition-all shadow-sm disabled:cursor-not-allowed ${
                                                                            errorsNuevoProf.password
                                                                                ? 'border-red-400 bg-red-50/40 focus:border-red-600 focus:ring-red-600/20'
                                                                                : 'border-slate-300 bg-slate-50 focus:bg-white focus:border-sape-burdeo focus:ring-sape-burdeo/20'
                                                                        }`}
                                                                    />
                                                                    <button
                                                                        type="button"
                                                                        disabled={!dataNuevoProf.rol_inicial}
                                                                        onClick={() => setMostrarPasswordNuevoProf((v) => !v)}
                                                                        aria-label={mostrarPasswordNuevoProf ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                                                                        className="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 disabled:opacity-40"
                                                                    >
                                                                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            {mostrarPasswordNuevoProf ? (
                                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                                                            ) : (
                                                                                <>
                                                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                                                </>
                                                                            )}
                                                                        </svg>
                                                                    </button>
                                                                </div>
                                                                {errorsNuevoProf.password && (
                                                                    <p className="mt-1.5 text-xs font-semibold text-red-600">{errorsNuevoProf.password}</p>
                                                                )}

                                                                {/* REQUISITOS OBLIGATORIOS DE CONTRASEÑA */}
                                                                <div className="mt-2.5 p-3 rounded-xl bg-slate-50/90 border border-slate-200/80 space-y-1.5">
                                                                    <p className="text-[11px] font-bold text-slate-700">
                                                                        Requisitos obligatorios de la contraseña:
                                                                    </p>
                                                                    <ul className="grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1">
                                                                        {requisitosPasswordNuevoProf.map((req) => (
                                                                            <li
                                                                                key={req.id}
                                                                                className={`flex items-center gap-1.5 text-[11px] font-semibold transition-colors ${
                                                                                    req.cumplido
                                                                                        ? 'text-emerald-700'
                                                                                        : 'text-slate-500'
                                                                                }`}
                                                                            >
                                                                                <svg
                                                                                    className={`w-3.5 h-3.5 shrink-0 ${
                                                                                        req.cumplido ? 'text-emerald-600' : 'text-slate-400'
                                                                                    }`}
                                                                                    fill="none"
                                                                                    stroke="currentColor"
                                                                                    viewBox="0 0 24 24"
                                                                                >
                                                                                    {req.cumplido ? (
                                                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M5 13l4 4L19 7" />
                                                                                    ) : (
                                                                                        <circle cx="12" cy="12" r="7" strokeWidth="2" />
                                                                                    )}
                                                                                </svg>
                                                                                <span>{req.texto}</span>
                                                                            </li>
                                                                        ))}
                                                                    </ul>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div className="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-end gap-2.5">
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setMostrarCrearProfesor(false);
                                                                clearErrorsNuevoProf();
                                                            }}
                                                            className="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition-colors"
                                                        >
                                                            Cancelar
                                                        </button>
                                                        <button
                                                            type="submit"
                                                            disabled={
                                                                procNuevoProf ||
                                                                !dataNuevoProf.rol_inicial ||
                                                                !dataNuevoProf.nombre.trim() ||
                                                                !dataNuevoProf.primer_apellido.trim() ||
                                                                !passwordNuevoProfEsSegura
                                                            }
                                                            className="inline-flex items-center justify-center gap-2 bg-sape-burdeo text-sape-amarillo px-6 py-2.5 rounded-xl text-xs font-bold shadow-sm hover:bg-sape-burdeo-hover transition-all disabled:opacity-50 disabled:cursor-not-allowed"
                                                        >
                                                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M5 13l4 4L19 7" />
                                                            </svg>
                                                            <span>{procNuevoProf ? 'Registrando docente...' : 'Registrar Profesor'}</span>
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </motion.div>
                                    )}
                                </AnimatePresence>

                                {modoAsignacion === 'ia' && (
                                    <AsistenteAsignacionIA
                                        key={anioSeleccionado}
                                        profesores={profesores}
                                        cursos={cursos}
                                        anioEscolar={anioSeleccionado}
                                        soloLectura={esTemporadaCerrada}
                                        onLoteAplicado={(mensaje) => {
                                            setAlertaGlobal(mensaje);
                                            setTimeout(() => setAlertaGlobal(''), 6500);
                                        }}
                                    />
                                )}

                                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                                    {/* COLUMNA IZQUIERDA: FORMULARIO MANUAL (CON SELECCIÓN MÚLTIPLE) */}
                                    {modoAsignacion === 'manual' && (
                                    <div className="lg:col-span-5 bg-white p-6 sm:p-7 rounded-2xl border border-slate-200 shadow-sm">
                                        <h2 className="text-lg font-extrabold text-slate-900 mb-1">
                                            Registrar o Actualizar Asignación
                                        </h2>
                                        <p className="text-xs text-slate-500 mb-5">
                                            En modo Profesor de Asignatura puedes marcar varios cursos y asignaturas en un solo guardado.
                                        </p>

                                        <form onSubmit={manejarAsignacion} className="space-y-5">
                                            <div>
                                                <div className="flex items-center justify-between gap-2 mb-1.5">
                                                    <label className="block text-sm font-bold text-slate-700">
                                                        1. Seleccionar Profesor
                                                    </label>
                                                    <button
                                                        type="button"
                                                        onClick={() => setMostrarCrearProfesor(true)}
                                                        className="inline-flex items-center gap-1 text-xs font-bold text-sape-burdeo hover:underline"
                                                    >
                                                        <svg className="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2.5" d="M12 4v16m8-8H4" />
                                                        </svg>
                                                        <span>Crear nuevo</span>
                                                    </button>
                                                </div>
                                                <SearchableSelect
                                                    options={profesoresOpciones}
                                                    value={dataAsig.profesor_id}
                                                    onChange={(val) => setDataAsig('profesor_id', val)}
                                                    placeholder="-- Selecciona o busca un profesor --"
                                                    searchPlaceholder="Buscar profesor por nombre o correo..."
                                                    name="profesor_id"
                                                    required
                                                    error={errorsAsig.profesor_id}
                                                />
                                            </div>

                                            <div>
                                                <label className="block text-sm font-bold text-slate-700 mb-2">
                                                    2. Tipo de Asignación (Rol)
                                                </label>
                                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200">
                                                    <label
                                                        className={`flex items-center gap-3 p-3 rounded-lg cursor-pointer border transition-all ${
                                                            dataAsig.tipo_rol === 'jefe'
                                                                ? 'bg-white border-sape-burdeo shadow-sm'
                                                                : 'border-transparent hover:bg-white'
                                                        }`}
                                                    >
                                                        <input
                                                            type="radio"
                                                            name="tipo_rol"
                                                            value="jefe"
                                                            checked={dataAsig.tipo_rol === 'jefe'}
                                                            onChange={() => {
                                                                setDataAsig((prev) => ({
                                                                    ...prev,
                                                                    tipo_rol: 'jefe',
                                                                    curso_id: prev.curso_id || prev.curso_ids?.[0] || '',
                                                                    curso_ids: [],
                                                                    asignatura_id: '',
                                                                    asignatura_nombres: [],
                                                                }));
                                                            }}
                                                            className="text-sape-burdeo focus:ring-sape-burdeo w-4 h-4"
                                                        />
                                                        <div>
                                                            <span className="block font-bold text-sm text-slate-800">Profesor Jefe</span>
                                                            <span className="block text-[11px] text-slate-500">Jefatura única</span>
                                                        </div>
                                                    </label>
                                                    <label
                                                        className={`flex items-center gap-3 p-3 rounded-lg cursor-pointer border transition-all ${
                                                            dataAsig.tipo_rol === 'asignatura'
                                                                ? 'bg-white border-sape-burdeo shadow-sm'
                                                                : 'border-transparent hover:bg-white'
                                                        }`}
                                                    >
                                                        <input
                                                            type="radio"
                                                            name="tipo_rol"
                                                            value="asignatura"
                                                            checked={dataAsig.tipo_rol === 'asignatura'}
                                                            onChange={() => {
                                                                setDataAsig((prev) => ({
                                                                    ...prev,
                                                                    tipo_rol: 'asignatura',
                                                                    curso_ids:
                                                                        (prev.curso_ids || []).length > 0
                                                                            ? prev.curso_ids
                                                                            : prev.curso_id
                                                                              ? [String(prev.curso_id)]
                                                                              : [],
                                                                }));
                                                            }}
                                                            className="text-sape-burdeo focus:ring-sape-burdeo w-4 h-4"
                                                        />
                                                        <div>
                                                            <span className="block font-bold text-sm text-slate-800">Profesor de Asignatura</span>
                                                            <span className="block text-[11px] text-slate-500">Múltiples cursos</span>
                                                        </div>
                                                    </label>
                                                </div>
                                            </div>

                                            {dataAsig.tipo_rol === 'jefe' ? (
                                                <div>
                                                    <label className="block text-sm font-bold text-slate-700 mb-1.5">
                                                        3. Seleccionar Curso (Con Excel Cargado)
                                                    </label>
                                                    <SearchableSelect
                                                        options={cursosOpciones}
                                                        value={dataAsig.curso_id}
                                                        onChange={(val) => {
                                                            setDataAsig((prev) => ({
                                                                ...prev,
                                                                curso_id: val,
                                                                curso_ids: val ? [String(val)] : [],
                                                                asignatura_id: '',
                                                            }));
                                                        }}
                                                        labelKey="nombre"
                                                        subLabelKey="detalle"
                                                        placeholder="-- Selecciona o busca un curso --"
                                                        searchPlaceholder="Buscar curso por nivel, letra o Profesor Jefe..."
                                                        name="curso_id"
                                                        required
                                                        error={errorsAsig.curso_id}
                                                        emptyTitle="No hay cursos con Excel cargado"
                                                        itemSingular="curso disponible"
                                                        itemPlural="cursos disponibles"
                                                    />
                                                </div>
                                            ) : (
                                                <div className="space-y-4">
                                                    <div>
                                                        <div className="flex items-center justify-between gap-2 mb-1.5">
                                                            <label className="block text-sm font-bold text-slate-700">
                                                                3. Seleccionar Cursos ({(dataAsig.curso_ids || []).length})
                                                            </label>
                                                            <div className="flex items-center gap-2">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setDataAsig((prev) => ({
                                                                            ...prev,
                                                                            curso_ids: cursos.map((c) => String(c.id)),
                                                                            curso_id: cursos[0]?.id ? String(cursos[0].id) : '',
                                                                        }))
                                                                    }
                                                                    className="text-xs font-bold text-sape-burdeo hover:underline"
                                                                >
                                                                    Todos
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setDataAsig((prev) => ({
                                                                            ...prev,
                                                                            curso_ids: [],
                                                                            curso_id: '',
                                                                            asignatura_nombres: [],
                                                                        }))
                                                                    }
                                                                    className="text-xs font-bold text-slate-500 hover:underline"
                                                                >
                                                                    Limpiar
                                                                </button>
                                                            </div>
                                                        </div>
                                                        <div className="grid grid-cols-3 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200 max-h-44 overflow-y-auto">
                                                            {cursos.map((curso) => {
                                                                const activo = (dataAsig.curso_ids || [])
                                                                    .map(String)
                                                                    .includes(String(curso.id));
                                                                return (
                                                                    <button
                                                                        key={curso.id}
                                                                        type="button"
                                                                        aria-pressed={activo}
                                                                        onClick={() => toggleCursoMulti(curso.id)}
                                                                        className={`px-2.5 py-2 rounded-lg text-xs font-bold border transition-colors tabular-nums ${
                                                                            activo
                                                                                ? 'bg-sape-burdeo text-sape-amarillo border-sape-burdeo'
                                                                                : 'bg-white text-slate-800 border-slate-300 hover:border-sape-burdeo'
                                                                        }`}
                                                                    >
                                                                        {curso.nivel}° {curso.letra}
                                                                    </button>
                                                                );
                                                            })}
                                                        </div>
                                                        {(errorsAsig.curso_ids || errorsAsig.curso_id) && (
                                                            <p className="mt-1.5 text-xs font-semibold text-red-600">
                                                                {errorsAsig.curso_ids || errorsAsig.curso_id}
                                                            </p>
                                                        )}
                                                    </div>

                                                    <div>
                                                        <div className="flex items-center justify-between gap-2 mb-1.5">
                                                            <label className="block text-sm font-bold text-slate-700">
                                                                4. Seleccionar Asignaturas ({(dataAsig.asignatura_nombres || []).length})
                                                            </label>
                                                            {asignaturasMultiCatalogo.length > 0 && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        setDataAsig(
                                                                            'asignatura_nombres',
                                                                            (dataAsig.asignatura_nombres || []).length === asignaturasMultiCatalogo.length
                                                                                ? []
                                                                                : asignaturasMultiCatalogo.map((a) => a.nombre)
                                                                        )
                                                                    }
                                                                    className="text-xs font-bold text-sape-burdeo hover:underline"
                                                                >
                                                                    {(dataAsig.asignatura_nombres || []).length === asignaturasMultiCatalogo.length
                                                                        ? 'Desmarcar'
                                                                        : 'Todas'}
                                                                </button>
                                                            )}
                                                        </div>

                                                        {(dataAsig.curso_ids || []).length === 0 ? (
                                                            <p className="text-xs text-slate-500 bg-slate-50 border border-slate-200 rounded-xl p-3">
                                                                Marca al menos un curso arriba para ver sus asignaturas.
                                                            </p>
                                                        ) : (
                                                            <div className="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-2">
                                                                <input
                                                                    type="text"
                                                                    value={filtroAsigMulti}
                                                                    onChange={(e) => setFiltroAsigMulti(e.target.value)}
                                                                    placeholder="Filtrar asignatura..."
                                                                    className="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 placeholder-slate-400 focus:border-sape-burdeo"
                                                                />
                                                                <div className="max-h-52 overflow-y-auto space-y-1.5 pr-1">
                                                                    {asignaturasMultiCatalogo.map((item) => {
                                                                        const marcada = (dataAsig.asignatura_nombres || []).includes(item.nombre);
                                                                        return (
                                                                            <label
                                                                                key={item.nombre}
                                                                                className={`flex items-center justify-between gap-2 p-2.5 rounded-lg border cursor-pointer transition-colors ${
                                                                                    marcada
                                                                                        ? 'bg-white border-sape-burdeo'
                                                                                        : 'bg-white border-slate-200 hover:border-slate-300'
                                                                                }`}
                                                                            >
                                                                                <span className="inline-flex items-center gap-2 min-w-0">
                                                                                    <input
                                                                                        type="checkbox"
                                                                                        checked={marcada}
                                                                                        onChange={() => toggleAsignaturaMulti(item.nombre)}
                                                                                        className="rounded border-slate-300 text-sape-burdeo focus:ring-sape-burdeo w-4 h-4 shrink-0"
                                                                                    />
                                                                                    <span className="text-xs font-bold text-slate-800 truncate">
                                                                                        {item.nombre}
                                                                                    </span>
                                                                                </span>
                                                                                <span className="text-[11px] font-semibold text-slate-500 tabular-nums shrink-0">
                                                                                    {item.cursosCount}/{(dataAsig.curso_ids || []).length} cursos
                                                                                </span>
                                                                            </label>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </div>
                                                        )}

                                                        {(errorsAsig.asignatura_ids || errorsAsig.asignatura_id) && (
                                                            <p className="mt-1.5 text-xs font-semibold text-red-600">
                                                                {errorsAsig.asignatura_ids || errorsAsig.asignatura_id}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            )}

                                            {/* AVISOS CONTEXTUALES PRE-ENVÍO */}
                                            {dataAsig.tipo_rol === 'jefe' &&
                                                cursoSeleccionadoParaAsig?.profesor_jefe_id &&
                                                String(cursoSeleccionadoParaAsig.profesor_jefe_id) !== String(dataAsig.profesor_id) && (
                                                    <div className="bg-amber-50 border border-amber-200 rounded-xl p-3.5 text-xs text-amber-900 space-y-1">
                                                        <p className="font-bold">Reemplazo de Profesor Jefe en {cursoSeleccionadoParaAsig.nivel}° Medio {cursoSeleccionadoParaAsig.letra}</p>
                                                        <p className="text-amber-800">
                                                            Este curso ya tiene asignado a <strong>{cursoSeleccionadoParaAsig.profesor_jefe_nombre}</strong>. Al confirmar se actualizará la titularidad de la jefatura.
                                                        </p>
                                                    </div>
                                                )}

                                            {dataAsig.tipo_rol === 'jefe' && profesorSeleccionadoJefaturaActual && (
                                                <div className="bg-amber-50 border border-amber-200 rounded-xl p-3.5 text-xs text-amber-900 space-y-1">
                                                    <p className="font-bold">Docente con jefatura activa en otro curso</p>
                                                    <p className="text-amber-800">
                                                        El profesor seleccionado es actualmente Profesor Jefe de <strong>{profesorSeleccionadoJefaturaActual.nivel}° Medio {profesorSeleccionadoJefaturaActual.letra}</strong>. Su curso anterior quedará sin Profesor Jefe.
                                                    </p>
                                                </div>
                                            )}

                                            {dataAsig.tipo_rol === 'asignatura' && reemplazosMultiResumen.length > 0 && (
                                                <div className="bg-amber-50 border border-amber-200 rounded-xl p-3.5 text-xs text-amber-900 space-y-1">
                                                    <p className="font-bold tabular-nums">
                                                        Se reemplazarán {reemplazosMultiResumen.length} asignaciones vigentes
                                                    </p>
                                                    <p className="text-amber-800">
                                                        {reemplazosMultiResumen
                                                            .slice(0, 3)
                                                            .map((r) => `${r.asignatura} en ${r.curso} (${r.docente})`)
                                                            .join(' · ')}
                                                        {reemplazosMultiResumen.length > 3
                                                            ? ` y ${reemplazosMultiResumen.length - 3} más.`
                                                            : '.'}
                                                    </p>
                                                </div>
                                            )}

                                            <div className="pt-4 border-t border-slate-200 flex justify-end">
                                                <button
                                                    type="submit"
                                                    disabled={
                                                        esTemporadaCerrada ||
                                                        procAsig ||
                                                        !dataAsig.profesor_id ||
                                                        (dataAsig.tipo_rol === 'jefe'
                                                            ? !dataAsig.curso_id
                                                            : (dataAsig.curso_ids || []).length === 0 ||
                                                              (dataAsig.asignatura_nombres || []).length === 0)
                                                    }
                                                    className="w-full sm:w-auto bg-sape-burdeo text-sape-amarillo px-7 py-3 rounded-xl font-bold shadow-md hover:bg-sape-burdeo-hover transition-all hover:-translate-y-0.5 disabled:opacity-50"
                                                >
                                                    {esTemporadaCerrada
                                                        ? 'Temporada cerrada'
                                                        : procAsig
                                                          ? 'Guardando...'
                                                          : 'Guardar Asignación'}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                    )}

                                    {/* COLUMNA DERECHA (O COMPLETA EN MODO IA): ESTADO ACTUAL DE CARGAS POR CURSO */}
                                    <div className={`${modoAsignacion === 'manual' ? 'lg:col-span-7' : 'lg:col-span-12'} bg-white p-6 sm:p-7 rounded-2xl border border-slate-200 shadow-sm space-y-5`}>
                                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-4">
                                            <div>
                                                <h2 className="text-lg font-extrabold text-slate-900">
                                                    Equipo docente por curso
                                                </h2>
                                                <p className="text-xs text-slate-500">
                                                    Selecciona un curso para revisar sus asignaciones.
                                                </p>
                                            </div>
                                            <span className="text-xs font-bold px-3 py-1 rounded-full bg-slate-100 text-slate-700 self-start sm:self-auto tabular-nums">
                                                {cursos.length} {cursos.length === 1 ? 'curso activo' : 'cursos activos'}
                                            </span>
                                        </div>

                                        {cursos.length > 0 ? (
                                            <>
                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                                    {Array.from(new Set(cursos.map((curso) => String(curso.nivel))))
                                                        .sort((a, b) => Number(a) - Number(b))
                                                        .map((nivel) => (
                                                            <div key={nivel} className="rounded-xl bg-slate-50 p-3">
                                                                <p className="text-xs font-bold text-slate-600 mb-2">
                                                                    {nivel}° Medio
                                                                </p>
                                                                <div className="flex flex-wrap gap-2">
                                                                    {cursos
                                                                        .filter((curso) => String(curso.nivel) === nivel)
                                                                        .sort((a, b) => String(a.letra).localeCompare(String(b.letra), 'es'))
                                                                        .map((curso) => {
                                                                            const seleccionado = String(curso.id) === cursoEquipoIdActivo;

                                                                            return (
                                                                                <button
                                                                                    key={curso.id}
                                                                                    type="button"
                                                                                    aria-label={`${curso.nivel}° Medio ${curso.letra}`}
                                                                                    aria-pressed={seleccionado}
                                                                                    onClick={() => {
                                                                                        setCursoEquipoId(String(curso.id));
                                                                                        setMostrarElectivosEquipo(false);
                                                                                    }}
                                                                                    className={`min-w-10 h-10 px-3 rounded-lg border font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sape-burdeo ${
                                                                                        seleccionado
                                                                                            ? 'bg-sape-burdeo border-sape-burdeo text-sape-amarillo'
                                                                                            : 'bg-white border-slate-200 text-slate-700 hover:border-sape-burdeo hover:text-sape-burdeo'
                                                                                    }`}
                                                                                >
                                                                                    {curso.letra}
                                                                                </button>
                                                                            );
                                                                        })}
                                                                </div>
                                                            </div>
                                                        ))}
                                                </div>

                                                <div className="space-y-4">
                                                {cursos.filter((curso) => String(curso.id) === cursoEquipoIdActivo).map((curso) => {
                                                    const asignaturasCurso = Array.isArray(curso.asignaturas) ? curso.asignaturas : [];
                                                    const asignadasCount = asignaturasCurso.filter((a) => a.pivot?.profesor_id).length;
                                                    const asignaturasPlanComun = asignaturasCurso.filter(
                                                        (a) => clasificarAsignaturaCurso(a, curso.nivel) === 'plan_comun'
                                                    );
                                                    const asignaturasElectivas = asignaturasCurso.filter(
                                                        (a) => clasificarAsignaturaCurso(a, curso.nivel) === 'electivo'
                                                    );
                                                    const asignaturasDiferenciadas = asignaturasCurso.filter(
                                                        (a) => clasificarAsignaturaCurso(a, curso.nivel) === 'diferenciado'
                                                    );
                                                    const asignaturasSecundarias = [...asignaturasElectivas, ...asignaturasDiferenciadas];
                                                    const hayElectivos = asignaturasSecundarias.length > 0;
                                                    const asignaturasPrincipales = hayElectivos ? asignaturasPlanComun : asignaturasCurso;
                                                    const electivosSinAsignar = asignaturasSecundarias.filter((a) => !a.pivot?.profesor_id).length;
                                                    const electivoSeleccionado = asignaturasSecundarias.some(
                                                        (a) =>
                                                            dataAsig.tipo_rol === 'asignatura' &&
                                                            String(dataAsig.curso_id) === String(curso.id) &&
                                                            String(dataAsig.asignatura_id) === String(a.id)
                                                    );
                                                    const electivosVisibles = mostrarElectivosEquipo || electivoSeleccionado;

                                                    const renderTarjetaAsignatura = (asig) => {
                                                        const profId = asig.pivot?.profesor_id;
                                                        const nombreDocente = profId
                                                            ? profesoresMap.get(String(profId))
                                                            : null;
                                                        const identidad = identidadDeAsignatura(asig.nombre);
                                                        const seleccionada =
                                                            dataAsig.tipo_rol === 'asignatura' &&
                                                            String(dataAsig.curso_id) === String(curso.id) &&
                                                            String(dataAsig.asignatura_id) === String(asig.id);

                                                        return (
                                                            <div
                                                                key={asig.id}
                                                                className={`flex min-w-0 items-center gap-3 rounded-xl border bg-white p-3 transition-colors ${
                                                                    seleccionada
                                                                        ? 'border-sape-burdeo ring-2 ring-sape-burdeo/15'
                                                                        : 'border-slate-200 hover:border-slate-300'
                                                                }`}
                                                            >
                                                                <div
                                                                    className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl"
                                                                    style={{ backgroundColor: identidad.fondo, color: '#ffffff' }}
                                                                >
                                                                    <IconoAsignatura tipo={identidad.icono} semilla={identidad.semilla} />
                                                                </div>
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="truncate text-sm font-bold text-slate-800" title={asig.nombre}>
                                                                        {asig.nombre}
                                                                    </p>
                                                                    <p className={`mt-0.5 truncate text-sm ${
                                                                        nombreDocente
                                                                            ? 'font-semibold text-slate-600'
                                                                            : 'font-bold text-amber-700'
                                                                    }`}>
                                                                        {nombreDocente || 'Sin profesor'}
                                                                    </p>
                                                                </div>
                                                                <button
                                                                    type="button"
                                                                    onClick={() => {
                                                                        setModoAsignacion('manual');
                                                                        setDataAsig((prev) => ({
                                                                            ...prev,
                                                                            curso_id: curso.id,
                                                                            curso_ids: [String(curso.id)],
                                                                            tipo_rol: 'asignatura',
                                                                            asignatura_id: asig.id,
                                                                            asignatura_nombres: [asig.nombre],
                                                                        }));
                                                                    }}
                                                                    className={`shrink-0 rounded-lg px-3 py-2 text-xs font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sape-burdeo ${
                                                                        nombreDocente
                                                                            ? 'text-sape-burdeo hover:bg-slate-100'
                                                                            : 'bg-sape-burdeo text-sape-amarillo hover:bg-sape-burdeo-hover'
                                                                    }`}
                                                                >
                                                                    {nombreDocente ? 'Cambiar' : 'Asignar'}
                                                                </button>
                                                            </div>
                                                        );
                                                    };

                                                    return (
                                                        <div key={curso.id} className="space-y-5">
                                                            <section className="flex flex-col gap-4 rounded-2xl bg-sape-burdeo p-5 text-white sm:flex-row sm:items-center sm:justify-between">
                                                                <div className="flex min-w-0 items-center gap-4">
                                                                    <div className="shrink-0 border-r border-white/30 pr-4">
                                                                        <h3 className="text-xl font-extrabold">
                                                                            {curso.nivel}° Medio {curso.letra}
                                                                        </h3>
                                                                        <p className="mt-1 text-xs font-semibold text-white">
                                                                            {asignadasCount} de {asignaturasCurso.length} asignaturas asignadas
                                                                        </p>
                                                                    </div>
                                                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-sape-amarillo text-sm font-extrabold text-sape-burdeo">
                                                                        {curso.profesor_jefe_nombre
                                                                            ? curso.profesor_jefe_nombre.split(/\s+/).slice(0, 2).map((parte) => parte[0]).join('').toUpperCase()
                                                                            : '—'}
                                                                    </div>
                                                                    <div className="min-w-0">
                                                                        <p className="text-xs font-bold text-sape-amarillo">Profesor jefe</p>
                                                                        <p className="truncate text-lg font-extrabold">
                                                                            {curso.profesor_jefe_nombre || 'Sin profesor jefe'}
                                                                        </p>
                                                                    </div>
                                                                </div>

                                                                <div className="flex flex-wrap items-center gap-2 sm:shrink-0">
                                                                    {curso.profesor_jefe_email && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() =>
                                                                                abrirCorreoDirector(
                                                                                    {
                                                                                        tipo: 'equipo_docente',
                                                                                        nombre: curso.profesor_jefe_nombre,
                                                                                        correo: curso.profesor_jefe_email,
                                                                                    },
                                                                                    curso
                                                                                )
                                                                            }
                                                                            title={`Escribir correo Gmail a ${curso.profesor_jefe_nombre}`}
                                                                            className="inline-flex items-center gap-1.5 rounded-lg border border-white bg-white px-3 py-2 text-xs font-bold text-sape-burdeo transition-colors hover:bg-slate-100"
                                                                        >
                                                                            <IconoGmail className="h-3.5 w-3.5" />
                                                                            <span>Gmail</span>
                                                                        </button>
                                                                    )}
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => {
                                                                            setModoAsignacion('manual');
                                                                            setDataAsig((prev) => ({
                                                                                ...prev,
                                                                                curso_id: curso.id,
                                                                                curso_ids: [String(curso.id)],
                                                                                tipo_rol: 'jefe',
                                                                                asignatura_id: '',
                                                                                asignatura_nombres: [],
                                                                            }));
                                                                        }}
                                                                        className="rounded-lg bg-sape-amarillo px-3 py-2 text-xs font-extrabold text-sape-burdeo transition-colors hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                                                    >
                                                                        {curso.profesor_jefe_nombre ? 'Cambiar jefatura' : 'Asignar jefatura'}
                                                                    </button>
                                                                </div>
                                                            </section>

                                                            <div className="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                                                                <div className="flex items-center gap-2">
                                                                    <h4 className="text-base font-extrabold text-slate-900">
                                                                        Profesores de asignatura
                                                                    </h4>
                                                                    {hayElectivos && (
                                                                        <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 tabular-nums">
                                                                            Plan común · {asignaturasPrincipales.length}
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                {asignaturasCurso.length > 0 && asignadasCount < asignaturasCurso.length && (
                                                                    <p className="text-xs font-bold text-amber-700">
                                                                        {asignaturasCurso.length - asignadasCount} sin asignar
                                                                    </p>
                                                                )}
                                                            </div>

                                                            {asignaturasCurso.length > 0 ? (
                                                                <div className="space-y-4">
                                                                    {asignaturasPrincipales.length > 0 && (
                                                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                                            {asignaturasPrincipales.map(renderTarjetaAsignatura)}
                                                                        </div>
                                                                    )}

                                                                    {hayElectivos && (
                                                                        <div className="rounded-xl border border-slate-200 bg-slate-50 overflow-hidden">
                                                                            <button
                                                                                type="button"
                                                                                aria-expanded={electivosVisibles}
                                                                                onClick={() => setMostrarElectivosEquipo((prev) => !prev)}
                                                                                className="w-full px-4 py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-100 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-sape-burdeo"
                                                                            >
                                                                                <div className="flex flex-wrap items-center gap-2 min-w-0">
                                                                                    <span className="text-xs sm:text-sm font-bold text-slate-700">
                                                                                        Electivos y diferenciados
                                                                                    </span>
                                                                                    <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-white border border-slate-200 text-slate-600 tabular-nums">
                                                                                        {asignaturasSecundarias.length}
                                                                                    </span>
                                                                                    {electivosSinAsignar > 0 && (
                                                                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-800 tabular-nums">
                                                                                            {electivosSinAsignar} sin asignar
                                                                                        </span>
                                                                                    )}
                                                                                </div>
                                                                                <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 shrink-0">
                                                                                    <span>{electivosVisibles ? 'Ocultar' : 'Ver'}</span>
                                                                                    <svg
                                                                                        className={`w-4 h-4 transition-transform duration-200 ${electivosVisibles ? 'rotate-180' : ''}`}
                                                                                        fill="none"
                                                                                        stroke="currentColor"
                                                                                        viewBox="0 0 24 24"
                                                                                        aria-hidden="true"
                                                                                    >
                                                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 9l-7 7-7-7" />
                                                                                    </svg>
                                                                                </span>
                                                                            </button>

                                                                            {electivosVisibles && (
                                                                                <div className="p-3.5 pt-1 border-t border-slate-200 space-y-4">
                                                                                    {asignaturasElectivas.length > 0 && (
                                                                                        <div className="space-y-2 pt-2">
                                                                                            <p className="text-xs font-bold text-slate-500">
                                                                                                Electivos ({asignaturasElectivas.length})
                                                                                            </p>
                                                                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                                                                {asignaturasElectivas.map(renderTarjetaAsignatura)}
                                                                                            </div>
                                                                                        </div>
                                                                                    )}

                                                                                    {asignaturasDiferenciadas.length > 0 && (
                                                                                        <div className="space-y-2 pt-1">
                                                                                            <p className="text-xs font-bold text-slate-500">
                                                                                                Diferenciados ({asignaturasDiferenciadas.length})
                                                                                            </p>
                                                                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                                                                {asignaturasDiferenciadas.map(renderTarjetaAsignatura)}
                                                                                            </div>
                                                                                        </div>
                                                                                    )}
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            ) : (
                                                                <p className="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-600">
                                                                    Este curso aún no tiene asignaturas asociadas.
                                                                </p>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                            </>
                                        ) : (
                                            <div className="py-12 text-center bg-slate-50 rounded-2xl border border-dashed border-slate-300">
                                                <p className="text-sm font-bold text-slate-700">
                                                    No hay cursos con planilla Excel cargada.
                                                </p>
                                                <p className="text-xs text-slate-500 mt-1">
                                                    Importa primero el archivo Excel de un curso para habilitar la asignación docente.
                                                </p>
                                                <button
                                                    type="button"
                                                    onClick={() => setVistaActiva('importar')}
                                                    className="mt-4 bg-sape-burdeo text-sape-amarillo px-4 py-2 rounded-xl text-xs font-bold"
                                                >
                                                    Ir a Importar Datos
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </motion.div>
                        )}

                        {vistaActiva === 'cursos' && (
                            <motion.div
                                key="datos-cursos"
                                variants={staggerContainer}
                                initial="hidden"
                                animate="visible"
                                exit={{ opacity: 0, y: -15 }}
                                className="space-y-8"
                            >
                                <motion.div
                                    variants={fadeInUp}
                                    className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                                >
                                    <div>
                                        <h1 className="text-2xl font-extrabold text-slate-900 tracking-tight">
                                            Gestión de Datos por Curso
                                        </h1>
                                        <p className="text-slate-600 text-sm mt-1">
                                            Visualiza qué cursos tienen su archivo Excel cargado actualmente, cuáles están disponibles para subir y elimina datos de cursos cuando necesites reiniciar su carga.
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2.5 self-start sm:self-auto">
                                        <button
                                            type="button"
                                            onClick={() => abrirHistorialSubidas('TODOS')}
                                            className="inline-flex items-center gap-2 bg-white border border-slate-300 text-slate-800 hover:bg-slate-100 px-4 py-2.5 rounded-xl text-sm font-bold shadow-sm transition-colors whitespace-nowrap"
                                        >
                                            <svg className="w-4 h-4 text-sape-burdeo shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <span>Historial de Subidas</span>
                                            {historialConsolidado.length > 0 && (
                                                <span className="px-1.5 py-0.5 rounded-md text-[11px] font-extrabold bg-slate-100 text-slate-700 tabular-nums">
                                                    {historialConsolidado.length}
                                                </span>
                                            )}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setCursoSugeridoImportacion(null);
                                                setVistaActiva('importar');
                                            }}
                                            className="bg-sape-burdeo text-sape-amarillo px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm hover:bg-sape-burdeo-hover transition-all hover:-translate-y-0.5 whitespace-nowrap"
                                        >
                                            Subir Nuevo Excel
                                        </button>
                                    </div>
                                </motion.div>

                                {/* BARRA DE ESTADO RÁPIDO */}
                                <motion.div variants={fadeInUp} className="grid grid-cols-1 lg:grid-cols-12 gap-4">
                                    <div className="lg:col-span-7 rounded-2xl p-6 shadow-sm flex flex-col justify-between gap-4 bg-gradient-to-br from-sape-burdeo to-[#581023] text-white">
                                        <div className="flex items-start justify-between gap-4">
                                            <div>
                                                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-sape-amarillo bg-white/10 px-2.5 py-1 rounded-lg">
                                                    Estado de Sincronización Anual
                                                </span>
                                                <div className="flex items-baseline gap-3 mt-2">
                                                    <span className="text-4xl font-extrabold tabular-nums tracking-tight">
                                                        {cursosSubidos.length} / {cursosSubidos.length + cursosDisponibles.length}
                                                    </span>
                                                    <span className="text-sm text-white/80 font-medium">
                                                        cursos con Excel cargado
                                                    </span>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setVistaActiva('importar')}
                                                className="bg-sape-amarillo hover:bg-amber-300 text-slate-950 font-extrabold text-xs px-3.5 py-2 rounded-xl transition-colors shrink-0"
                                            >
                                                Importar Planilla
                                            </button>
                                        </div>

                                        <div className="grid grid-cols-4 sm:grid-cols-6 gap-2 pt-2.5 border-t border-white/15">
                                            {[
                                                ...cursosSubidos.map((c) => ({ codigo: `${c.nivel}°${c.letra} · ${c.anioEscolar}`, ok: true })),
                                                ...cursosDisponibles.map((c) => ({ codigo: `${c.nivel}°${c.letra}`, ok: false })),
                                            ].map((item) => (
                                                <div
                                                    key={item.codigo}
                                                    className={`px-2.5 py-1.5 rounded-xl text-xs font-extrabold tabular-nums flex items-center justify-center gap-1.5 shadow-sm transition-transform ${
                                                        item.ok
                                                            ? 'bg-emerald-600 text-white border border-emerald-400/70'
                                                            : 'bg-white/10 text-white/70 border border-white/15'
                                                    }`}
                                                >
                                                    {item.ok ? (
                                                        <svg className="w-3.5 h-3.5 text-emerald-100 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="3" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    ) : (
                                                        <span className="w-1.5 h-1.5 rounded-full bg-amber-300/70 shrink-0" />
                                                    )}
                                                    <span>{item.codigo}</span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="lg:col-span-5 flex flex-col justify-between gap-4">
                                        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex items-center justify-between gap-4 flex-1">
                                            <div>
                                                <span className="text-xs font-bold text-slate-500">
                                                    Cursos Pendientes de Carga
                                                </span>
                                                <div className="flex items-baseline gap-2 mt-0.5">
                                                    <span className="text-2xl font-extrabold text-slate-900 tabular-nums">
                                                        {cursosDisponibles.length}
                                                    </span>
                                                    <span className="text-xs font-semibold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200">
                                                        Sin Excel
                                                    </span>
                                                </div>
                                            </div>
                                            <span className="text-xs text-slate-400 text-right max-w-[140px]">
                                                Selecciona un curso abajo para cargar su archivo
                                            </span>
                                        </div>

                                        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex items-center justify-between gap-4 flex-1">
                                            <div>
                                                <span className="text-xs font-bold text-slate-500">
                                                    Volumen Total en Base de Datos
                                                </span>
                                                <div className="flex items-baseline gap-2 mt-0.5">
                                                    <span className="text-2xl font-extrabold text-slate-900 tabular-nums">
                                                        {metricasGlobales.totalEstudiantes} alumnos
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="text-right">
                                                <span className="text-sm font-extrabold text-sape-burdeo tabular-nums block">
                                                    {metricasGlobales.totalCalificaciones.toLocaleString('es-CL')}
                                                </span>
                                                <span className="text-[11px] text-slate-500">
                                                    notas registradas
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </motion.div>

                                <motion.div variants={fadeInUp} className="space-y-4">
                                    <div className="flex items-center justify-between">
                                        <h2 className="text-lg font-extrabold text-slate-800">
                                            Cursos Subidos Actualmente ({cursosSubidos.length})
                                        </h2>
                                        <span className="text-xs text-slate-500">
                                            Puedes borrar el Excel de cualquier curso para limpiar sus notas y volver a subirlo.
                                        </span>
                                    </div>

                                    {cursosSubidos.length > 0 ? (
                                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                                            {cursosSubidos.map((item) => (
                                                <motion.div
                                                    key={item.curso_id || item.codigo}
                                                    whileHover={{ y: -3 }}
                                                    className="bg-white rounded-2xl border border-slate-200/80 shadow-sm hover:shadow-md transition-all overflow-hidden flex flex-col justify-between"
                                                >
                                                    <div className="p-5 space-y-4">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <div>
                                                                <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                                                    Año Escolar {item.anioEscolar}
                                                                </span>
                                                                <h3 className="text-xl font-extrabold text-sape-burdeo">
                                                                    {item.codigo}
                                                                </h3>
                                                            </div>
                                                            <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                                Excel Activo
                                                            </span>
                                                        </div>

                                                        <div className="grid grid-cols-3 gap-2 bg-slate-50 p-3 rounded-xl border border-slate-200/80 text-center tabular-nums">
                                                            <div>
                                                                <span className="block text-[10px] uppercase text-slate-500 font-bold">
                                                                    Alumnos
                                                                </span>
                                                                <span className="text-base font-extrabold text-slate-900">
                                                                    {item.estudiantes_count}
                                                                </span>
                                                            </div>
                                                            <div className="border-x border-slate-200">
                                                                <span className="block text-[10px] uppercase text-slate-500 font-bold">
                                                                    Notas
                                                                </span>
                                                                <span className="text-base font-extrabold text-slate-900">
                                                                    {item.calificaciones_count}
                                                                </span>
                                                            </div>
                                                            <div>
                                                                <span className="block text-[10px] uppercase text-slate-500 font-bold">
                                                                    Promedio
                                                                </span>
                                                                <span className="text-base font-extrabold text-sape-burdeo">
                                                                    {item.promedio_curso ?? '-'}
                                                                </span>
                                                            </div>
                                                        </div>

                                                        <div className="text-xs text-slate-600 space-y-1.5">
                                                            <p className="flex justify-between">
                                                                <span className="text-slate-400 font-semibold">Profesor Jefe:</span>
                                                                <span className="font-bold text-slate-800">
                                                                    {item.profesor_jefe_nombre || 'Sin asignar'}
                                                                </span>
                                                            </p>
                                                            <p className="flex justify-between">
                                                                <span className="text-slate-400 font-semibold">Asignaturas:</span>
                                                                <span className="font-semibold text-slate-700 tabular-nums">
                                                                    {item.asignaturas_count} subsectores
                                                                </span>
                                                            </p>
                                                            <p className="flex justify-between items-center pt-1.5 border-t border-slate-100">
                                                                <span className="text-slate-400 font-semibold">Archivo:</span>
                                                                <span
                                                                    className="font-mono text-[11px] text-slate-700 truncate max-w-[180px]"
                                                                    title={item.archivo_excel || `nomina_calificaciones_${item.anioEscolar}_${item.nivel}M${item.letra}.xlsx`}
                                                                >
                                                                    {item.archivo_excel ||
                                                                        `nomina_calificaciones_${item.anioEscolar}_${item.nivel}M${item.letra}.xlsx`}
                                                                </span>
                                                            </p>
                                                            <p className="flex justify-between items-center">
                                                                <span className="text-slate-400 font-semibold">Última subida:</span>
                                                                <span className="font-semibold text-slate-700 tabular-nums">
                                                                    {formatearFechaImportacion(item.fecha_importacion)}
                                                                </span>
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() => abrirHistorialSubidas(item.codigo)}
                                                            className="inline-flex items-center justify-center gap-1.5 bg-white border border-slate-300 text-slate-700 hover:bg-slate-100 font-bold text-xs px-3 py-2 rounded-xl transition-colors shrink-0"
                                                        >
                                                            <svg className="w-3.5 h-3.5 text-sape-burdeo shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                            </svg>
                                                            <span>
                                                                Historial
                                                                {Array.isArray(item.historial_importaciones) && item.historial_importaciones.length > 0
                                                                    ? ` (${item.historial_importaciones.length})`
                                                                    : ''}
                                                            </span>
                                                        </button>
                                                        {esTemporadaCerrada ? (
                                                            <span className="flex-1 text-right text-xs font-bold text-slate-500">
                                                                Temporada cerrada
                                                            </span>
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                onClick={() => setCursoPorBorrar(item)}
                                                                disabled={borrandoCursoId === item.curso_id}
                                                                className="flex-1 inline-flex items-center justify-center gap-2 bg-white border border-red-300 text-red-700 hover:bg-red-600 hover:text-white hover:border-red-600 font-bold text-xs px-3 py-2 rounded-xl transition-colors disabled:opacity-50"
                                                            >
                                                                <span>Borrar Excel del Curso</span>
                                                            </button>
                                                        )}
                                                    </div>
                                                </motion.div>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="bg-white p-8 rounded-2xl border border-slate-200 text-center">
                                            <p className="text-slate-600 font-bold">
                                                No hay ningún curso con archivo Excel subido en este momento.
                                            </p>
                                            <p className="text-xs text-slate-400 mt-1">
                                                Todos los cursos del establecimiento se encuentran abajo como disponibles para carga.
                                            </p>
                                        </div>
                                    )}
                                </motion.div>

                                <motion.div variants={fadeInUp} className="space-y-4 pt-2">
                                    <div className="flex items-center justify-between">
                                        <h2 className="text-lg font-extrabold text-slate-800">
                                            Cursos Disponibles para Subir ({cursosDisponibles.length})
                                        </h2>
                                        <span className="text-xs text-slate-500">
                                            Catálogo oficial 1° a 4° Medio (A, B, C) sin planilla cargada actualmente.
                                        </span>
                                    </div>

                                    {cursosDisponibles.length > 0 ? (
                                        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                            {cursosDisponibles.map((item) => (
                                                <motion.div
                                                    key={item.codigo}
                                                    whileHover={{ y: -2 }}
                                                    className="bg-white rounded-2xl border border-slate-200 p-4 flex flex-col justify-between gap-4 shadow-sm hover:border-sape-burdeo hover:shadow-md transition-all"
                                                >
                                                    <div className="flex items-start justify-between">
                                                        <div>
                                                            <span className="text-[10px] font-bold uppercase text-slate-400">
                                                                Enseñanza Media
                                                            </span>
                                                            <h3 className="text-lg font-extrabold text-slate-800">
                                                                {item.codigo}
                                                            </h3>
                                                        </div>
                                                        <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-500 border border-slate-200">
                                                            Sin Excel
                                                        </span>
                                                    </div>

                                                    <p className="text-xs text-slate-500">
                                                        Sufijo esperado:{' '}
                                                        <span className="font-mono font-bold text-slate-700">
                                                            _{item.nivel}M{item.letra}.xlsx
                                                        </span>
                                                    </p>

                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setCursoSugeridoImportacion(item);
                                                            setVistaActiva('importar');
                                                            setTimeout(() => {
                                                                fileInputRef.current?.click();
                                                            }, 120);
                                                        }}
                                                        className="w-full bg-slate-100 hover:bg-sape-burdeo hover:text-sape-amarillo text-slate-700 font-bold text-xs py-2.5 px-3 rounded-xl transition-colors"
                                                    >
                                                        Seleccionar Excel de {item.nivel}°{item.letra}
                                                    </button>
                                                </motion.div>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="bg-emerald-50 p-6 rounded-2xl border border-emerald-200 text-center text-emerald-800 font-bold text-sm">
                                            Todos los cursos del catálogo oficial tienen su archivo Excel cargado.
                                        </div>
                                    )}
                                </motion.div>
                            </motion.div>
                        )}
                    </AnimatePresence>

                    {/* Pestaña de importación siempre montada para continuar la subida en segundo plano */}
                    <div
                        className={vistaActiva === 'importar' ? 'space-y-6 max-w-3xl mx-auto' : 'hidden'}
                        aria-hidden={vistaActiva !== 'importar'}
                    >
                        <div className="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div>
                                <h1 className="text-2xl font-extrabold text-slate-900 tracking-tight">
                                    Importación de Planillas Syscol
                                </h1>
                                <p className="text-slate-600 text-sm mt-1">
                                    Sube las planillas de Nómina y Calificaciones una por una y sigue su estado en vivo.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setVistaActiva('cursos')}
                                className="text-sm font-bold text-sape-burdeo hover:underline shrink-0 tabular-nums"
                            >
                                Ver Cursos Cargados ({cursosSubidos.length})
                            </button>
                        </div>

                        <SubidaExcelDirector
                            fileInputRef={fileInputRef}
                            cursoSugerido={cursoSugeridoImportacion}
                            onQuitarCursoSugerido={() => setCursoSugeridoImportacion(null)}
                            onVerCursos={() => setVistaActiva('cursos')}
                            onEstadoProcesoChange={setEstadoSubidaFondo}
                            temporadaCerrada={esTemporadaCerrada}
                            anioSeleccionado={anioSeleccionado}
                        />

                                {/* ESTADO DE SINCRONIZACIÓN ANUAL EN TIEMPO REAL */}
                                <div className="rounded-2xl p-6 shadow-sm flex flex-col justify-between gap-4 bg-gradient-to-br from-sape-burdeo to-[#581023] text-white">
                                    <div className="flex items-start justify-between gap-4">
                                        <div>
                                            <span className="inline-flex items-center gap-1.5 text-xs font-bold text-sape-amarillo bg-sape-burdeo-hover px-2.5 py-1 rounded-lg border border-white/15">
                                                Estado de Sincronización Anual
                                            </span>
                                            <div className="flex items-baseline gap-3 mt-2">
                                                <span className="text-3xl sm:text-4xl font-extrabold tabular-nums tracking-tight">
                                                    {cursosSubidos.length} / {cursosSubidos.length + cursosDisponibles.length}
                                                </span>
                                                <span className="text-sm text-white/85 font-medium">
                                                    cursos con Excel cargado
                                                </span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => setVistaActiva('cursos')}
                                            className="bg-sape-amarillo hover:bg-amber-300 text-slate-950 font-extrabold text-xs px-3.5 py-2 rounded-xl transition-colors shrink-0"
                                        >
                                            Gestionar Cursos
                                        </button>
                                    </div>

                                    <div className="grid grid-cols-4 sm:grid-cols-6 gap-2 pt-2.5 border-t border-white/15">
                                        {[
                                            ...cursosSubidos.map((c) => ({ codigo: `${c.nivel}°${c.letra} · ${c.anioEscolar}`, ok: true, raw: c })),
                                            ...cursosDisponibles.map((c) => ({ codigo: `${c.nivel}°${c.letra}`, ok: false, raw: c })),
                                        ].map((item) =>
                                            item.ok ? (
                                                <div
                                                    key={item.codigo}
                                                    className="px-2.5 py-1.5 rounded-xl text-xs font-extrabold tabular-nums flex items-center justify-center gap-1.5 bg-emerald-600 text-white border border-emerald-400/70"
                                                >
                                                    <svg className="w-3.5 h-3.5 text-emerald-100 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="3" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                    <span>{item.codigo}</span>
                                                </div>
                                            ) : (
                                                <button
                                                    key={item.codigo}
                                                    type="button"
                                                    onClick={() => {
                                                        setCursoSugeridoImportacion(item.raw);
                                                        fileInputRef.current?.click();
                                                    }}
                                                    title={`Seleccionar Excel para ${item.raw.codigo}`}
                                                    className="px-2.5 py-1.5 rounded-xl text-xs font-extrabold tabular-nums flex items-center justify-center gap-1.5 bg-sape-burdeo-hover text-white/90 border border-white/20 hover:border-sape-amarillo hover:text-sape-amarillo transition-colors"
                                                >
                                                    <span className="w-1.5 h-1.5 rounded-full bg-amber-300 shrink-0" aria-hidden="true" />
                                                    <span>{item.codigo}</span>
                                                </button>
                                            )
                                        )}
                                    </div>
                                </div>

                                {/* REFERENCIA RÁPIDA DE PLANILLA SYSCOL */}
                                <div className="bg-white px-6 py-4 rounded-2xl border border-slate-200 shadow-sm">
                                    <h2 className="text-sm font-extrabold text-slate-900 mb-3">
                                        Requisitos de la planilla Syscol
                                    </h2>
                                    <dl className="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                                        <div>
                                            <dt className="font-bold text-slate-800">Hojas obligatorias</dt>
                                            <dd className="text-slate-600 mt-0.5">
                                                Pestañas <strong>NOMINA</strong> y <strong>CALIFICACIONES</strong> en formato .xlsx o .xls.
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="font-bold text-slate-800">Curso automático</dt>
                                            <dd className="text-slate-600 mt-0.5">
                                                Año, nivel y letra se leen directamente desde cada fila de la planilla.
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="font-bold text-slate-800">Protección ante errores</dt>
                                            <dd className="text-slate-600 mt-0.5">
                                                Si hay un error de formato o archivo repetido, nada se duplica ni sobrescribe.
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                    </div>
                </section>
            </div>

            <AnimatePresence>
                {cursoPorBorrar && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
                        onClick={(e) => {
                            if (e.target === e.currentTarget && borrandoCursoId === null) {
                                setCursoPorBorrar(null);
                            }
                        }}
                    >
                        <motion.div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="modal-borrar-curso-titulo"
                            initial={{ opacity: 0, scale: 0.95, y: 10 }}
                            animate={{ opacity: 1, scale: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 0.95, y: 10 }}
                            className="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border border-slate-200"
                        >
                            <div className="bg-red-600 px-6 py-4 flex justify-between items-center">
                                <h3 id="modal-borrar-curso-titulo" className="text-white font-bold text-lg">
                                    Confirmar Eliminación de Datos
                                </h3>
                                <button
                                    type="button"
                                    disabled={borrandoCursoId !== null}
                                    onClick={() => setCursoPorBorrar(null)}
                                    aria-label="Cerrar modal de confirmación"
                                    className="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition-colors disabled:opacity-50"
                                >
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div className="p-6 space-y-4">
                                <p className="text-slate-700 text-sm leading-relaxed">
                                    ¿Estás seguro de borrar los datos importados del curso{' '}
                                    <strong className="text-slate-900">{cursoPorBorrar.codigo}</strong>?
                                </p>

                                <div className="bg-red-50 border border-red-200 rounded-xl p-3.5 text-xs text-red-800 space-y-1">
                                    <p className="font-bold">Se eliminarán de la base de datos:</p>
                                    <ul className="list-disc list-inside space-y-0.5">
                                        <li>
                                            <strong>{cursoPorBorrar.estudiantes_count}</strong> matrículas de estudiantes del curso.
                                        </li>
                                        <li>
                                            <strong>{cursoPorBorrar.calificaciones_count}</strong> calificaciones registradas.
                                        </li>
                                        <li>
                                            El curso pasará a <strong>Cursos Disponibles</strong>, desaparecerá de los gráficos y podrás volver a subir su Excel cuando quieras.
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <div className="bg-slate-50 px-6 py-4 flex justify-end gap-3 border-t border-slate-200">
                                <button
                                    type="button"
                                    onClick={() => setCursoPorBorrar(null)}
                                    disabled={borrandoCursoId !== null}
                                    className="px-4 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 font-bold text-sm hover:bg-slate-100"
                                >
                                    Cancelar
                                </button>
                                <button
                                    type="button"
                                    onClick={confirmarBorradoCurso}
                                    disabled={borrandoCursoId !== null}
                                    className="px-5 py-2 rounded-xl bg-red-600 text-white font-bold text-sm hover:bg-red-700 shadow-sm disabled:opacity-50"
                                >
                                    {borrandoCursoId ? 'Eliminando...' : 'Sí, Borrar Excel del Curso'}
                                </button>
                            </div>
                        </motion.div>
                    </div>
                )}

                {modalHistorialOpen && (
                    <div
                        className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
                        onClick={(e) => {
                            if (e.target === e.currentTarget) {
                                setModalHistorialOpen(false);
                            }
                        }}
                    >
                        <motion.div
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="modal-historial-subidas-titulo"
                            initial={{ opacity: 0, scale: 0.96, y: 10 }}
                            animate={{ opacity: 1, scale: 1, y: 0 }}
                            exit={{ opacity: 0, scale: 0.96, y: 10 }}
                            className="bg-white w-full max-w-2xl max-h-[85vh] rounded-2xl shadow-2xl overflow-hidden border border-slate-200 flex flex-col"
                        >
                            <div className="bg-sape-burdeo px-6 py-4 flex justify-between items-center gap-4 shrink-0">
                                <div>
                                    <h3 id="modal-historial-subidas-titulo" className="text-white font-bold text-lg">
                                        Historial de Subidas
                                    </h3>
                                    <p className="text-xs text-sape-amarillo font-semibold mt-0.5">
                                        Temporada {anioSeleccionado} · Subidas y eliminaciones de planillas
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setModalHistorialOpen(false)}
                                    aria-label="Cerrar historial de subidas"
                                    className="text-white hover:text-sape-amarillo p-1.5 rounded-lg bg-sape-burdeo-hover transition-colors"
                                >
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div className="px-6 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 shrink-0">
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <label className="flex items-center gap-2 text-xs font-bold text-slate-700">
                                        <span>Curso:</span>
                                        <select
                                            value={filtroHistorialCurso}
                                            onChange={(e) => setFiltroHistorialCurso(e.target.value)}
                                            className="rounded-xl border-slate-300 bg-white text-xs font-bold text-slate-800 py-1.5 pl-3 pr-8 focus:border-sape-burdeo focus:ring-sape-burdeo"
                                        >
                                            <option value="TODOS">Todos los cursos ({historialConsolidado.length})</option>
                                            {opcionesCursosHistorial.map((op) => (
                                                <option key={op.codigo} value={op.codigo}>
                                                    {op.codigo} ({op.total})
                                                </option>
                                            ))}
                                        </select>
                                    </label>

                                    <div className="inline-flex items-center rounded-xl border border-slate-300 bg-white p-0.5">
                                        {[
                                            { id: 'TODOS', etiqueta: 'Todos' },
                                            { id: 'subida', etiqueta: 'Subidas' },
                                            { id: 'borrado', etiqueta: 'Borrados' },
                                        ].map((opcion) => (
                                            <button
                                                key={opcion.id}
                                                type="button"
                                                onClick={() => setFiltroHistorialTipo(opcion.id)}
                                                className={`px-2.5 py-1 rounded-lg text-[11px] font-bold transition-colors ${
                                                    filtroHistorialTipo === opcion.id
                                                        ? 'bg-sape-burdeo text-sape-amarillo'
                                                        : 'text-slate-600 hover:bg-slate-100'
                                                }`}
                                            >
                                                {opcion.etiqueta}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <span className="text-xs font-semibold text-slate-500 tabular-nums">
                                    {registrosHistorialFiltrados.length}{' '}
                                    {registrosHistorialFiltrados.length === 1 ? 'movimiento' : 'movimientos'}
                                </span>
                            </div>

                            <div className="p-6 overflow-y-auto flex-1 space-y-3 bg-white">
                                {registrosHistorialFiltrados.length > 0 ? (
                                    registrosHistorialFiltrados.map((registro) => {
                                        const esBorrado = (registro.tipo || 'subida') === 'borrado';
                                        return (
                                            <div
                                                key={`${registro.tipo || 'subida'}-${registro.id}-${(registro.cursos || []).join('-')}`}
                                                className={`bg-slate-50 border rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 ${
                                                    esBorrado ? 'border-red-200' : 'border-slate-200'
                                                }`}
                                            >
                                                <div className="min-w-0 space-y-1.5">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span
                                                            className={`px-2 py-0.5 rounded-full text-[11px] font-bold border ${
                                                                esBorrado
                                                                    ? 'bg-red-50 text-red-700 border-red-200'
                                                                    : registro.es_mas_reciente
                                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                                        : 'bg-slate-100 text-slate-600 border-slate-200'
                                                            }`}
                                                        >
                                                            {esBorrado
                                                                ? 'Eliminado'
                                                                : registro.es_mas_reciente
                                                                    ? 'Más reciente'
                                                                    : 'Subida anterior'}
                                                        </span>
                                                        {(registro.cursos || []).map((codigoCurso) => (
                                                            <span
                                                                key={codigoCurso}
                                                                className="px-2 py-0.5 rounded-md text-[11px] font-bold bg-white text-sape-burdeo border border-slate-200"
                                                            >
                                                                {codigoCurso}
                                                            </span>
                                                        ))}
                                                        {esBorrado ? (
                                                            <>
                                                                {Number(registro.estudiantes_afectados || 0) > 0 && (
                                                                    <span className="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white text-red-700 border border-red-200 tabular-nums">
                                                                        {Number(registro.estudiantes_afectados).toLocaleString('es-CL')} alumnos
                                                                    </span>
                                                                )}
                                                                {Number(registro.filas_procesadas || 0) > 0 && (
                                                                    <span className="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white text-red-700 border border-red-200 tabular-nums">
                                                                        -{Number(registro.filas_procesadas).toLocaleString('es-CL')} notas
                                                                    </span>
                                                                )}
                                                            </>
                                                        ) : (
                                                            Number(registro.filas_procesadas || 0) > 0 && (
                                                                <span className="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white text-slate-600 border border-slate-200 tabular-nums">
                                                                    +{Number(registro.filas_procesadas).toLocaleString('es-CL')} notas
                                                                </span>
                                                            )
                                                        )}
                                                    </div>
                                                    <p
                                                        className="font-mono text-xs font-bold text-slate-800 break-all"
                                                        title={registro.archivo}
                                                    >
                                                        {registro.archivo}
                                                    </p>
                                                    {esBorrado && registro.usuario && (
                                                        <p className="text-[11px] text-slate-500">
                                                            Eliminado por <span className="font-semibold text-slate-700">{registro.usuario}</span>
                                                        </p>
                                                    )}
                                                </div>

                                                <div className="shrink-0 sm:text-right">
                                                    <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                        Fecha y hora
                                                    </span>
                                                    <span className="text-xs font-extrabold text-slate-800 tabular-nums">
                                                        {formatearFechaImportacion(registro.fecha)}
                                                    </span>
                                                </div>
                                            </div>
                                        );
                                    })
                                ) : (
                                    <div className="bg-slate-50 border border-slate-200 rounded-xl p-8 text-center">
                                        <p className="text-sm font-bold text-slate-700">
                                            No hay movimientos registrados para esta selección.
                                        </p>
                                        <p className="text-xs text-slate-500 mt-1">
                                            Cada planilla Excel subida o eliminada aparecerá aquí con su fecha y hora exacta.
                                        </p>
                                    </div>
                                )}
                            </div>

                            <div className="bg-slate-50 px-6 py-3.5 flex justify-end border-t border-slate-200 shrink-0">
                                <button
                                    type="button"
                                    onClick={() => setModalHistorialOpen(false)}
                                    className="px-5 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 font-bold text-sm hover:bg-slate-100 transition-colors"
                                >
                                    Cerrar
                                </button>
                            </div>
                        </motion.div>
                    </div>
                )}
            </AnimatePresence>

            <ModalCorreoGmail
                isOpen={modalCorreoOpen}
                onClose={() => setModalCorreoOpen(false)}
                curso={cursoCorreoDirector}
                profesorNombre={auth?.user?.name}
                destinatarioInicial={destinatarioCorreoDirector}
            />
        </AuthenticatedLayout>
    );
}
