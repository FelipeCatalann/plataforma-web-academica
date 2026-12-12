import React, { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import axios from 'axios';
import IconoGmail from '@/Components/IconoGmail';

const EVENTO_REMITENTE = 'sape:gmail-remitente-actualizado';

export function useCuentaRemitenteGmail() {
    const { auth } = usePage().props;
    const correoInicial = auth?.user?.correo_gmail_remitente || '';
    const correoSape = auth?.user?.email || '';
    const [correoRemitente, setCorreoRemitente] = useState(correoInicial);

    useEffect(() => {
        setCorreoRemitente(auth?.user?.correo_gmail_remitente || '');
    }, [auth?.user?.correo_gmail_remitente]);

    useEffect(() => {
        const onCambio = (event) => {
            setCorreoRemitente(event.detail || '');
        };
        window.addEventListener(EVENTO_REMITENTE, onCambio);
        return () => window.removeEventListener(EVENTO_REMITENTE, onCambio);
    }, []);

    const actualizarRemitente = (nuevoCorreo) => {
        const limpio = nuevoCorreo || '';
        setCorreoRemitente(limpio);
        window.dispatchEvent(new CustomEvent(EVENTO_REMITENTE, { detail: limpio }));
    };

    return { correoRemitente, correoSape, actualizarRemitente };
}

export default function CuentaRemitenteGmail({
    correoRemitente,
    correoSape = '',
    onChange,
    compact = false,
}) {
    const [editando, setEditando] = useState(false);
    const [borrador, setBorrador] = useState(correoRemitente || '');
    const [guardando, setGuardando] = useState(false);
    const [error, setError] = useState('');
    const [aviso, setAviso] = useState('');

    useEffect(() => {
        if (!editando) {
            setBorrador(correoRemitente || '');
        }
    }, [correoRemitente, editando]);

    const guardarEnSistema = async (valorObjetivo) => {
        const limpio = (valorObjetivo || '').trim().toLowerCase();
        if (limpio !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(limpio)) {
            setError('Ingresa un correo electrónico válido.');
            return;
        }

        setGuardando(true);
        setError('');
        setAviso('');

        try {
            const { data } = await axios.post('/correos-gmail/remitente', {
                correo_gmail_remitente: limpio || null,
            });
            const guardado = data?.correo_gmail_remitente || '';
            onChange(guardado);
            setBorrador(guardado);
            setEditando(false);
            setAviso(guardado ? 'Cuenta guardada' : 'Selector libre activo');
        } catch (err) {
            setError(
                err.response?.data?.errors?.correo_gmail_remitente?.[0] ||
                    err.response?.data?.message ||
                    'No se pudo guardar la cuenta.'
            );
        } finally {
            setGuardando(false);
        }
    };

    return (
        <div
            className={`bg-white border border-slate-200 rounded-xl shadow-sm ${
                compact ? 'p-3' : 'p-3.5'
            }`}
        >
            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <div className="flex items-center gap-2.5 min-w-0">
                    <span className="w-8 h-8 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center shrink-0">
                        <IconoGmail className="w-4 h-4" />
                    </span>
                    <div className="min-w-0">
                        <span className="block text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            Desde (cuenta Google)
                        </span>
                        <div className="flex flex-wrap items-center gap-1.5 mt-0.5">
                            {correoRemitente ? (
                                <>
                                    <span className="text-xs sm:text-sm font-bold text-slate-900 break-all">
                                        {correoRemitente}
                                    </span>
                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        Guardada
                                    </span>
                                </>
                            ) : (
                                <span className="text-xs sm:text-sm font-semibold text-slate-600">
                                    Elegir al abrir en Google
                                </span>
                            )}
                            {aviso && !editando && (
                                <span className="text-[11px] font-semibold text-emerald-700">
                                    · {aviso}
                                </span>
                            )}
                        </div>
                    </div>
                </div>

                {!editando && (
                    <button
                        type="button"
                        onClick={() => {
                            setBorrador(correoRemitente || '');
                            setError('');
                            setAviso('');
                            setEditando(true);
                        }}
                        className="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 transition-colors shrink-0"
                    >
                        {correoRemitente ? 'Cambiar' : 'Definir cuenta'}
                    </button>
                )}
            </div>

            {editando && (
                <div className="mt-3 pt-3 border-t border-slate-200 space-y-2.5">
                    <div className="flex flex-col sm:flex-row gap-2">
                        <input
                            type="email"
                            value={borrador}
                            onChange={(e) => {
                                setBorrador(e.target.value);
                                if (error) setError('');
                            }}
                            placeholder="tu.correo@gmail.com"
                            aria-label="Cuenta Google de envío"
                            disabled={guardando}
                            className="flex-1 rounded-lg border-slate-300 bg-white text-sm text-slate-900 focus:border-sape-burdeo focus:ring-sape-burdeo"
                        />
                        <div className="flex flex-wrap items-center gap-1.5 shrink-0">
                            <button
                                type="button"
                                disabled={guardando}
                                onClick={() => guardarEnSistema(borrador)}
                                className="px-3.5 py-2 rounded-lg text-xs font-bold bg-sape-burdeo hover:bg-sape-burdeo-hover text-sape-amarillo disabled:opacity-50 transition-colors"
                            >
                                {guardando ? 'Guardando...' : 'Guardar'}
                            </button>
                            {correoRemitente && (
                                <button
                                    type="button"
                                    disabled={guardando}
                                    onClick={() => guardarEnSistema('')}
                                    className="px-3 py-2 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 disabled:opacity-50 transition-colors"
                                >
                                    Sin cuenta fija
                                </button>
                            )}
                            <button
                                type="button"
                                disabled={guardando}
                                onClick={() => {
                                    setEditando(false);
                                    setError('');
                                }}
                                className="px-3 py-2 rounded-lg text-xs font-bold bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 disabled:opacity-50 transition-colors"
                            >
                                Cancelar
                            </button>
                        </div>
                    </div>

                    {correoSape && correoSape.toLowerCase() !== borrador.trim().toLowerCase() && (
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                disabled={guardando}
                                onClick={() => setBorrador(correoSape)}
                                className="text-[11px] font-bold text-sape-burdeo hover:underline"
                            >
                                Usar mi correo ({correoSape})
                            </button>
                        </div>
                    )}

                    {error && (
                        <p role="alert" className="text-xs font-semibold text-red-700">
                            {error}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
