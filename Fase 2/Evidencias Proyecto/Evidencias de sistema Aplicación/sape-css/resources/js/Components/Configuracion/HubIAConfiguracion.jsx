import { useEffect, useState } from 'react';
import axios from 'axios';

const nivelesGasto = { bajo: 'Bajo', medio: 'Medio', alto: 'Alto' };
const formatoGasto = new Intl.NumberFormat('es-CL', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 3,
});

const botonPrincipal = 'rounded-xl bg-sape-burdeo px-4 py-2.5 text-sm font-semibold text-sape-amarillo hover:brightness-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sape-burdeo disabled:cursor-not-allowed disabled:opacity-50';
const botonSecundario = 'rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sape-burdeo';

function IconoModelo({ autor }) {
    if (autor === 'OpenAI') {
        return (
            <span className="size-6 shrink-0" aria-hidden="true">
                <img src="/images/modelos-ia/openai-claro.svg" alt="" className="size-6 object-contain [html[data-theme=dark]_&]:hidden" />
                <img src="/images/modelos-ia/openai-oscuro.svg" alt="" className="hidden size-6 object-contain [html[data-theme=dark]_&]:block" />
            </span>
        );
    }

    return autor === 'DeepSeek' ? (
        <img src="/images/modelos-ia/deepseek.svg" alt="" className="size-6 shrink-0 object-contain" />
    ) : null;
}

export default function HubIAConfiguracion({
    esAdministrador,
    configuracionInstitucional,
    onServidorActualizado,
    onNotificar,
}) {
    const [clave, setClave] = useState('');
    const [editandoClave, setEditandoClave] = useState(false);
    const [guardando, setGuardando] = useState('');
    const [errorClave, setErrorClave] = useState('');
    const [errorModelo, setErrorModelo] = useState('');
    const [eleccion, setEleccion] = useState(null);
    const [revision, setRevision] = useState(0);
    const [catalogo, setCatalogo] = useState({ estado: 'inicial', modelos: [] });

    const conectada = configuracionInstitucional?.proveedor === 'openrouter'
        && configuracionInstitucional.configurada;
    const modeloActivo = conectada ? configuracionInstitucional.modelo_chat : null;
    const nombreActivo = conectada ? configuracionInstitucional.modelo_nombre : null;
    const modeloSeleccionado = eleccion ?? modeloActivo;
    const seleccionDisponible = catalogo.modelos.some((modelo) => modelo.id === modeloSeleccionado);
    const mostrarFormularioClave = !conectada || editandoClave;

    useEffect(() => {
        if (!esAdministrador || !conectada) return undefined;

        const controlador = new AbortController();
        setCatalogo({ estado: 'cargando', modelos: [] });
        axios.get('/configuracion/ia/catalogo', { signal: controlador.signal })
            .then(({ data }) => {
                setCatalogo({ estado: 'listo', modelos: data.modelos });
            })
            .catch(() => {
                if (!controlador.signal.aborted) {
                    setCatalogo({ estado: 'error', modelos: [] });
                }
            });

        return () => controlador.abort();
    }, [esAdministrador, conectada, revision]);

    async function guardarClave(evento) {
        evento.preventDefault();
        if (guardando || !clave.trim()) return;

        setGuardando('clave');
        setErrorClave('');
        try {
            const { data } = await axios.post('/configuracion/ia', {
                accion: 'guardar_institucional',
                api_key: clave.trim(),
            });
            setClave('');
            setEditandoClave(false);
            setEleccion(null);
            onServidorActualizado(data.configuracionIA, data.configuracionInstitucional);
            onNotificar('Clave guardada.');
            if (conectada) setRevision((actual) => actual + 1);
        } catch (error) {
            setErrorClave(error.response?.data?.errors?.api_key?.[0] || 'No pudimos guardar la clave. Intenta nuevamente.');
        } finally {
            setGuardando('');
        }
    }

    async function guardarModelo(evento) {
        evento.preventDefault();
        if (guardando || !seleccionDisponible || modeloSeleccionado === modeloActivo) return;

        setGuardando('modelo');
        setErrorModelo('');
        try {
            const { data } = await axios.post('/configuracion/ia', {
                accion: 'guardar_modelo_institucional',
                modelo_id: modeloSeleccionado,
            });
            onServidorActualizado(data.configuracionIA, data.configuracionInstitucional);
            setEleccion(null);
            onNotificar('Modelo del colegio actualizado.');
        } catch (error) {
            setErrorModelo(error.response?.data?.errors?.modelo_id?.[0]
                || error.response?.data?.message || 'No pudimos guardar el modelo. Intenta nuevamente.');
            if (error.response?.status === 422) setRevision((actual) => actual + 1);
        } finally {
            setGuardando('');
        }
    }

    return (
        <section aria-labelledby="modelo-ia-institucional" className="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
            <div>
                <h3 id="modelo-ia-institucional" className="text-lg font-bold text-slate-900">Modelo del colegio</h3>
                {nombreActivo ? (
                    <p className="mt-2 flex items-center gap-2 text-sm text-slate-600">
                        <IconoModelo autor={configuracionInstitucional.modelo_autor} />
                        <span>
                            Activo · <strong className="text-slate-900">{configuracionInstitucional.modelo_nombre_tecnico || nombreActivo}</strong>
                            {configuracionInstitucional.modelo_nombre_tecnico && <> · {nombreActivo}</>}
                        </span>
                    </p>
                ) : <p className="mt-1 text-sm text-slate-600">Conexión pendiente</p>}
                {!esAdministrador && (
                    <p className="mt-3 text-sm text-slate-600">Dirección configura el modelo para el chat, los informes y las asignaciones.</p>
                )}
            </div>

            {esAdministrador && (
                <div className="space-y-5 border-t border-slate-200 pt-5">
                    {mostrarFormularioClave ? (
                        <form onSubmit={guardarClave} className="space-y-2">
                            <label className="block text-sm font-semibold text-slate-900" htmlFor="clave-ia-institucional">Clave API</label>
                            <div className="flex flex-col gap-2 sm:flex-row">
                                <input
                                    id="clave-ia-institucional"
                                    type="password"
                                    autoComplete="new-password"
                                    required
                                    minLength={6}
                                    maxLength={300}
                                    value={clave}
                                    aria-invalid={Boolean(errorClave)}
                                    aria-describedby={errorClave ? 'error-clave-ia' : undefined}
                                    onChange={(evento) => {
                                        setClave(evento.target.value);
                                        setErrorClave('');
                                    }}
                                    className="min-w-0 flex-1 rounded-xl border-slate-300 bg-white text-sm text-slate-900 focus:border-sape-burdeo focus:ring-sape-burdeo"
                                />
                                <button type="submit" disabled={Boolean(guardando) || !clave.trim()} className={botonPrincipal}>
                                    {guardando === 'clave' ? 'Guardando…' : 'Guardar clave'}
                                </button>
                                {conectada && (
                                    <button type="button" disabled={Boolean(guardando)} onClick={() => {
                                        setClave('');
                                        setErrorClave('');
                                        setEditandoClave(false);
                                    }} className={botonSecundario}>Cancelar</button>
                                )}
                            </div>
                            {errorClave && <p id="error-clave-ia" role="alert" className="text-sm text-red-700">{errorClave}</p>}
                        </form>
                    ) : (
                        <button type="button" disabled={Boolean(guardando)} onClick={() => setEditandoClave(true)} className={botonSecundario}>Cambiar clave</button>
                    )}

                    {conectada && ['inicial', 'cargando'].includes(catalogo.estado) && (
                        <p role="status" className="text-sm text-slate-600">Cargando modelos…</p>
                    )}
                    {conectada && catalogo.estado === 'error' && (
                        <div className="space-y-2">
                            <p role="alert" className="text-sm text-red-700">No pudimos cargar los modelos de IA.</p>
                            <button type="button" onClick={() => setRevision((actual) => actual + 1)} className={botonSecundario}>Volver a intentar</button>
                        </div>
                    )}
                    {conectada && catalogo.estado === 'listo' && (
                        catalogo.modelos.length > 0 ? (
                            <form onSubmit={guardarModelo} className="space-y-4">
                                <fieldset disabled={Boolean(guardando)} className="space-y-2">
                                    <legend className="mb-2 text-sm font-semibold text-slate-900">Elegir modelo</legend>
                                    <p className="text-sm text-slate-600">Costo estimado por 100 consultas</p>
                                    <div className="divide-y divide-slate-200 border-y border-slate-200">
                                        {catalogo.modelos.map((modelo) => (
                                            <label key={modelo.id} className="grid cursor-pointer grid-cols-[auto,1fr] items-center gap-x-3 gap-y-1 p-3 hover:bg-slate-50 sm:grid-cols-[auto,1fr,auto]">
                                                <input
                                                    type="radio"
                                                    name="modelo-institucional"
                                                    value={modelo.id}
                                                    checked={modeloSeleccionado === modelo.id}
                                                    onChange={() => {
                                                        setEleccion(modelo.id);
                                                        setErrorModelo('');
                                                    }}
                                                    className="text-sape-burdeo focus:ring-sape-burdeo"
                                                />
                                                <span className="flex min-w-0 items-center gap-3">
                                                    <IconoModelo autor={modelo.autor} />
                                                    <span className="min-w-0">
                                                        <span className="block text-sm font-semibold text-slate-900">
                                                            {modelo.nombre_tecnico}{modelo.autor === 'Z.ai' && <> · Z.ai</>}
                                                        </span>
                                                        <span className="block text-sm text-slate-600">{modelo.nombre} · {modelo.descripcion}</span>
                                                    </span>
                                                </span>
                                                <span className="col-start-2 text-sm text-slate-600 sm:col-start-3 sm:text-right">
                                                    Nivel de gasto {nivelesGasto[modelo.nivel_gasto]} · <strong className="tabular-nums text-slate-900">US${formatoGasto.format(modelo.costo_estimado_usd_100)}</strong>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                                <button type="submit" disabled={Boolean(guardando) || !seleccionDisponible || modeloSeleccionado === modeloActivo} className={botonPrincipal}>
                                    {guardando === 'modelo' ? 'Guardando…' : 'Guardar modelo'}
                                </button>
                            </form>
                        ) : <p role="status" className="text-sm text-slate-600">Por ahora no hay modelos que cumplan los requisitos del colegio.</p>
                    )}
                    {errorModelo && <p role="alert" className="text-sm text-red-700">{errorModelo}</p>}
                </div>
            )}
        </section>
    );
}
