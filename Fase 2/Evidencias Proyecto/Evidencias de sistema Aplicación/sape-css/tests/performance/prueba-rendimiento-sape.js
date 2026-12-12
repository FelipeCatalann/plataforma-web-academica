import { check, fail, sleep } from 'k6';
import encoding from 'k6/encoding';
import http from 'k6/http';
import secrets from 'k6/secrets';
import { Trend } from 'k6/metrics';

// Edita este bloque si pegas el archivo en el editor web de Grafana.
const demo = {
    url: 'https://tu-sape.example',
    correoPanel: '',
    rutaPanel: '/panel-asignatura',
    correoDireccion: '',
    usuariosPanel: 1,
    importarExcel: false,
    probarChat: false,
    cursoChatId: '',
    probarInforme: false,
    cursoInformeId: '',
    estudianteInformeId: '',
    probarDireccion: false,
    cursoDireccion: '2° Medio C',
    anioEscolar: 2026,
    confirmarDireccion: false,
};

const base = (__ENV.SAPE_URL || demo.url).trim().replace(/\/+$/, '');
const rutaPanel = __ENV.SAPE_PANEL_PATH || demo.rutaPanel;
const correoPanel = __ENV.SAPE_PANEL_EMAIL || demo.correoPanel;
const correoDireccion = __ENV.SAPE_ADMIN_EMAIL || demo.correoDireccion;
const usuariosPanel = Number(__ENV.SAPE_PANEL_USERS || demo.usuariosPanel);
const importarExcel = (__ENV.SAPE_IMPORT || String(Number(demo.importarExcel))) === '1';
const probarChat = (__ENV.SAPE_CHAT || String(Number(demo.probarChat))) === '1';
const cursoChatId = __ENV.SAPE_CHAT_COURSE || demo.cursoChatId;
const probarInforme = (__ENV.SAPE_REPORT || String(Number(demo.probarInforme))) === '1';
const cursoInformeId = __ENV.SAPE_REPORT_COURSE || demo.cursoInformeId;
const estudianteInformeId = __ENV.SAPE_REPORT_STUDENT || demo.estudianteInformeId;
const probarDireccion = (__ENV.SAPE_DIRECTOR || String(Number(demo.probarDireccion))) === '1';
const cursoDireccion = __ENV.SAPE_DIRECTOR_COURSE || demo.cursoDireccion;
const anioEscolar = Number(__ENV.SAPE_YEAR || demo.anioEscolar);
const confirmarDireccion = (__ENV.SAPE_DIRECTOR_CONFIRM || String(Number(demo.confirmarDireccion))) === '1';
const rutaImportacion = '/admin/importar';
const rutaDireccion = '/admin/asignacion-ia';

const duracionPanel = new Trend('sape_panel_ms', true);
const duracionVistaPrevia = new Trend('sape_excel_vista_previa_ms', true);
const duracionConfirmacion = new Trend('sape_excel_confirmacion_ms', true);
const duracionChat = new Trend('sape_chat_ms', true);
const duracionInforme = new Trend('sape_informe_ia_ms', true);
const duracionIdentidad = new Trend('sape_direccion_identidad_ms', true);
const duracionPropuesta = new Trend('sape_direccion_propuesta_ms', true);
const duracionGuardar = new Trend('sape_direccion_confirmacion_ms', true);

export const options = {
    cloud: {
        projectID: 8510658,
        distribution: {
            ashburn: { loadZone: 'amazon:us:ashburn', percent: 100 },
        },
    },
    noCookiesReset: true,
    summaryTrendStats: ['avg', 'med', 'p(95)', 'max'],
    scenarios: {
        ...(usuariosPanel > 0 ? {
            panel: {
                executor: 'constant-vus',
                exec: 'navegarPanel',
                vus: usuariosPanel,
                duration: __ENV.SAPE_DURATION || (importarExcel ? '2m' : '45s'),
            },
        } : {}),
        ...(importarExcel ? {
            excel: {
                executor: 'shared-iterations',
                exec: 'importarPlanilla',
                vus: 1,
                iterations: 1,
                startTime: '5s',
                maxDuration: '3m',
            },
        } : {}),
        ...(probarChat ? {
            chat: { executor: 'shared-iterations', exec: 'medirChat', vus: 1, iterations: 1, maxDuration: '3m' },
        } : {}),
        ...(probarInforme ? {
            informe: { executor: 'shared-iterations', exec: 'medirInforme', vus: 1, iterations: 1, maxDuration: '3m' },
        } : {}),
        ...(probarDireccion ? {
            direccion: { executor: 'shared-iterations', exec: 'medirDireccion', vus: 1, iterations: 1, maxDuration: '3m' },
        } : {}),
    },
    thresholds: {
        checks: ['rate==1'],
        http_req_failed: ['rate==0'],
        ...(usuariosPanel > 0 ? { sape_panel_ms: [`p(95)<${Number(__ENV.SAPE_PANEL_P95_MS || 4000)}`] } : {}),
    },
};

export function setup() {
    const httpLocal = __ENV.SAPE_LOCAL_HTTP === '1';
    if (base.includes('.example') || !(base.startsWith('https://') || (httpLocal && base.startsWith('http://')))) {
        fail('Configura la URL HTTPS de tu instancia de SAPE.');
    }
    if (!['/panel-asignatura', '/panel-jefe', '/panel-director'].includes(rutaPanel)) {
        fail('Elige la ruta del panel que corresponde al rol de la cuenta de prueba.');
    }
    if (((usuariosPanel > 0 || probarChat || probarInforme) && !correoPanel) || ((importarExcel || probarDireccion) && !correoDireccion)) {
        fail('Indica el correo de la cuenta correspondiente a cada escenario activo.');
    }
    if (probarChat && !/^[a-f0-9-]{36}$/i.test(cursoChatId)) {
        fail('Indica el identificador UUID de un curso de prueba que la cuenta del chat pueda consultar.');
    }
    if (probarInforme && ![cursoInformeId, estudianteInformeId].every((id) => /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(id))) {
        fail('Indica los UUID del curso y del estudiante ficticio para el informe.');
    }
    if (probarDireccion && !cursoDireccion.trim()) {
        fail('Indica un curso de prueba ya cargado para el asistente de Dirección.');
    }
}

let panelAutenticado = false;

export async function navegarPanel() {
    if (!panelAutenticado) {
        const password = __ENV.SAPE_PANEL_PASSWORD || await secrets.get('SAPE_PANEL_PASSWORD');
        iniciarSesion(correoPanel, password);
        panelAutenticado = true;
    }

    const respuesta = http.get(base + rutaPanel, parametros('panel'));
    duracionPanel.add(respuesta.timings.duration);
    check(respuesta, { 'el panel autenticado responde': (r) => r.status === 200 && r.body.includes('data-page=') });
    sleep(2);
}

export async function importarPlanilla() {
    const password = __ENV.SAPE_ADMIN_PASSWORD || await secrets.get('SAPE_ADMIN_PASSWORD');
    iniciarSesion(correoDireccion, password);

    const archivo = encoding.b64decode(planillaSintetica);
    const formulario = () => ({
        archivo_excel: http.file(archivo, 'sape-ensayo-2Z.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
    });
    const urlImportar = base + rutaImportacion;
    const vista = http.post(urlImportar + '/revisar', formulario(), parametros('vista_previa', {
        'Accept': 'application/json',
        'Referer': urlImportar,
        'X-XSRF-TOKEN': tokenCsrf(),
    }));
    duracionVistaPrevia.add(vista.timings.duration);
    if (!check(vista, { 'vista previa aprobada': (r) => r.status === 200 && Boolean(r.json('resumen')) })) {
        fail(`La vista previa del Excel falló con HTTP ${vista.status}.`);
    }

    const confirmacion = http.post(urlImportar, formulario(), parametros('confirmacion', {
        'Accept': 'text/html',
        'Referer': urlImportar,
        'X-XSRF-TOKEN': tokenCsrf(),
    }));
    duracionConfirmacion.add(confirmacion.timings.duration);
    if (!check(confirmacion, { 'confirmación redirige': (r) => r.status === 302 || r.status === 303 })) {
        fail(`La confirmación del Excel falló con HTTP ${confirmacion.status}.`);
    }

    const resultado = http.get(urlImportar, parametros('resultado_importacion'));
    const pagina = resultado.html().find('[data-page]').attr('data-page');
    const flash = pagina ? JSON.parse(pagina).props?.flash : null;
    check(flash, { 'la aplicación confirma el guardado': (f) => Boolean(f?.success) && !f?.error });
}

export async function medirChat() {
    const password = __ENV.SAPE_PANEL_PASSWORD || await secrets.get('SAPE_PANEL_PASSWORD');
    iniciarSesion(correoPanel, password);

    const mensajes = [
        'En una frase, sugiere una actividad breve para una clase.',
        'Da un ejemplo concreto de esa actividad en dos frases.',
        'Resume el propósito y cómo verificarlo en dos puntos.',
    ];
    let sesion;
    for (const mensaje of mensajes) {
        const respuesta = enviarJson('/chat-pedagogico', {
            curso_id: cursoChatId, sesion_id: sesion, mensaje, extension_ia: 'breve',
        }, 'chat');
        duracionChat.add(respuesta.timings.duration);
        const datos = leerJson(respuesta);
        if (!check(datos, {
            'el chat responde con texto y conserva el hilo': (d) => respuesta.status === 200
                && Boolean(d.respuesta?.trim()) && Boolean(d.sesion_id) && (!sesion || d.sesion_id === sesion),
        })) {
            fail(`El chat falló con HTTP ${respuesta.status}. Motivo: ${datos.motivo || 'sin detalle'}.`);
        }
        sesion = datos.sesion_id;
        sleep(1);
    }
}

export async function medirInforme() {
    const password = __ENV.SAPE_PANEL_PASSWORD || await secrets.get('SAPE_PANEL_PASSWORD');
    iniciarSesion(correoPanel, password);

    const respuesta = enviarJson('/generar-informe-ia', {
        curso_id: cursoInformeId,
        estudiante_id: estudianteInformeId,
        modo: 'informe',
        destinatario: 'Apoderado',
        extension_ia: 'equilibrada',
    }, 'informe_ia');
    duracionInforme.add(respuesta.timings.duration);
    const datos = leerJson(respuesta);
    if (!check(datos, {
        'la IA genera un borrador de informe': (d) => respuesta.status === 200 && d.success === true
            && typeof d.informe === 'string' && d.informe.trim() !== '',
    })) {
        const motivo = respuesta.status === 429 ? 'límite de solicitudes'
            : respuesta.status === 200 ? 'SAPE no devolvió texto en el informe' : 'error en el flujo de generación';
        fail(`El informe falló con HTTP ${respuesta.status} (${motivo}).`);
    }
}

export async function medirDireccion() {
    const password = __ENV.SAPE_ADMIN_PASSWORD || await secrets.get('SAPE_ADMIN_PASSWORD');
    iniciarSesion(correoDireccion, password);

    const identidad = { nombre: 'Camila', primer_apellido: 'Ensayokseis' };
    const instrucciones = `Crea un profesor de asignatura para ${cursoDireccion} y asígnale Matemática.`;
    const consulta = { instrucciones, anio_escolar: anioEscolar };
    const faltante = enviarJson(rutaDireccion + '/analizar', consulta, 'direccion_identidad', 422);
    duracionIdentidad.add(faltante.timings.duration);
    if (!check(faltante, {
        'Dirección solicita el nombre y apellido': (r) => r.status === 422 && leerJson(r).codigo === 'IDENTIDAD_DOCENTE_REQUERIDA',
    })) fail(`No se pudo verificar la solicitud de identidad: HTTP ${faltante.status}.`);

    const respuesta = enviarJson(rutaDireccion + '/analizar', { ...consulta, docente_nuevo: identidad }, 'direccion_propuesta');
    duracionPropuesta.add(respuesta.timings.duration);
    const propuesta = leerJson(respuesta);
    const docente = (propuesta.docentes_nuevos || []).find((d) => d.nombre === identidad.nombre && d.primer_apellido === identidad.primer_apellido);
    const carga = (propuesta.asignaciones || []).find((a) => docente && esCarga(a, docente.temp_id, 'Matemática'));
    if (!check(propuesta, {
        'Dirección propone el alta y la asignación pedida': () => respuesta.status === 200 && Boolean(docente && carga),
    })) fail(`La propuesta quedó incompleta o falló con HTTP ${respuesta.status}.`);

    if (!confirmarDireccion) return;

    const guardado = confirmarLote({ docentes_nuevos: [docente], asignaciones: [carga] }, 1);
    const docenteId = guardado.credenciales_creadas?.[0]?.id;
    if (!docenteId) fail('La confirmación no devolvió el identificador del docente ficticio.');
    const segunda = enviarJson(rutaDireccion + '/analizar', {
        instrucciones: `Asigna Lengua y Literatura de ${cursoDireccion} a la docente existente ${identidad.nombre} ${identidad.primer_apellido}. No crees otra cuenta.`,
        anio_escolar: anioEscolar,
    }, 'direccion_propuesta_existente');
    duracionPropuesta.add(segunda.timings.duration);
    const segundaPropuesta = leerJson(segunda);
    const segundaCarga = (segundaPropuesta.asignaciones || []).find((a) => esCarga(a, docenteId, 'Lengua y Literatura'));
    if (!check(segundaPropuesta, {
        'Dirección propone la segunda carga para la cuenta existente': () => segunda.status === 200 && Boolean(segundaCarga)
            && (segundaPropuesta.docentes_nuevos || []).length === 0,
    })) fail(`La asignación al docente existente quedó incompleta o falló con HTTP ${segunda.status}.`);

    confirmarLote({ asignaciones: [segundaCarga] }, 0);
}

function esCarga(carga, docenteId, materia) {
    return String(carga.profesor_ref) === String(docenteId) && carga.tipo_rol === 'asignatura'
        && carga.asignatura_nombre === materia && normalizarCurso(carga.curso_etiqueta) === normalizarCurso(cursoDireccion);
}

function normalizarCurso(curso) {
    return String(curso || '').toLowerCase().replace(/medio|[^a-z0-9]/g, '');
}

function confirmarLote(lote, altas) {
    const respuesta = enviarJson(rutaDireccion + '/confirmar', lote, 'direccion_confirmacion');
    duracionGuardar.add(respuesta.timings.duration);
    const datos = leerJson(respuesta);
    if (!check(datos, {
        'Dirección guarda solo la carga y las altas pedidas': (d) => respuesta.status === 200 && d.ok === true
            && d.resumen?.docentes_creados === altas && d.resumen?.asignaciones_aplicadas === 1,
    })) fail(`Dirección no confirmó los cambios del ensayo: HTTP ${respuesta.status}.`);
    return datos;
}

function leerJson(respuesta) {
    try {
        return respuesta.json() || {};
    } catch {
        return {};
    }
}

function enviarJson(ruta, datos, paso, esperado = 200) {
    return http.post(base + ruta, JSON.stringify(datos), {
        ...parametros(paso, { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': tokenCsrf() }),
        responseCallback: http.expectedStatuses(esperado),
    });
}

function iniciarSesion(email, password) {
    const login = base + '/login';
    const pagina = http.get(login, parametros('abrir_login'));
    if (!check(pagina, { 'formulario de ingreso disponible': (r) => r.status === 200 })) {
        fail(`No se pudo abrir el ingreso: HTTP ${pagina.status}.`);
    }
    const respuesta = http.post(login, { email, password }, parametros('iniciar_sesion', {
        'Accept': 'application/json',
        'X-XSRF-TOKEN': tokenCsrf(),
    }));
    if (!check(respuesta, {
        'sesión iniciada': (r) => [302, 303].includes(r.status) && /\/dashboard\/?$/.test(r.headers.Location || ''),
    })) {
        fail(`Laravel no inició la sesión: HTTP ${respuesta.status}. Revisa la cuenta de ensayo.`);
    }
}

function tokenCsrf() {
    const token = http.cookieJar().cookiesForURL(base + '/login')['XSRF-TOKEN']?.[0];
    if (!token) fail('Laravel no entregó la cookie XSRF-TOKEN.');
    return decodeURIComponent(token);
}

function parametros(paso, headers = {}) {
    return { tags: { name: paso }, headers, redirects: 0, timeout: '90s' };
}

// Planilla generada con datos ficticios para 2° Medio Z, año escolar 2026.
// Va incorporada para que el editor de Grafana pueda ejecutar este único archivo.
const planillaSintetica = [
    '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',
    'VmbUJlOFAdpfUxWGaLAZgGgLzaM2maAnSmgBIFrdJYChXmZPL7NnktkzyOxpZfbaZKowRPtrCiBKYgYg2kLzXptM0BMXIABxAVJh',
    '11CA+nqZfZPMvkFmXyuz3yZThV1cgADEBQhAXID6bTJBT1yAAMQFCEBDARroZQ5MMgcGmQOtzEGbTBV2cQECEBcgAHEBGrTJVGGE',
    'CxCAuAABaChAnmt463dNOk/k2ue5C37Xd9uMAhrhMgQprkOQ4kIEx8VWYV9ciiDFtQhSQzHyTMcpzyjWM4n19GK9VrHgPIRLEqA9',
    'XJMAvXr3hONeiQWRPSwWUB+LBTRAYh3lyFrytBDPZfN5xtp8HcHXJKvkGfzS8krF6Vwuj7wl2dB/CN+ksk9G15K4Hfn05scDdHMt',
    'WNlcydeNFROC5ee7bXOWr+/kO/KaMXG+OcWVA+1KqyQl5a/pH9qcphlPaSGab0hj+3Ril5siJvUHEs+Vu2idijd2OcGf7v9NE7Ft',
    'buvAz7wZN2GH4m1Li+c95c13gsuHssn/UEsDBBQAAAgIAPkdhF1+49BqyEQAAB9zAgAYAAQAeGwvd29ya3NoZWV0cy9zaGVldDIu',
    'eG1sU1YAAI3d27Kc53Wl6fO+CgbPS1xzkzuFpIq2VbJUxQ5X2K7qY4hcFBEmCTYISXZdfS+AhM25Ge+nI4uc/oHvH1ybHJk58/nV',
    'f/23b7/55C/Pb394/ea7X39qv3j69JPn77548+Xr7/7060//17/87r/cP/3kh3evvvvy1Tdvvnv+9af//vzDp//1N//Xr/765u2/',
    '/vD18/O7T17+gO9++PWnX7979/0vP/vshy++fv721Q+/ePP983cvk6/evP321buXf3z7p89++P7t86svP1z07Tef+dPT9bNvX73+',
    '7tMf/4Rfvv1b/ow3X331+ovn37754s/fPn/37sc/5O3zN6/evRz/h69ff//Dxz/t3778m/68L9+++uvLrX48z8+O+NsfJ//x51mO',
    'P+/b11+8ffPDm6/e/eKLN9/+dLR5l4/PHuU+/+3bv+0Pev63L56XmL794m+5r29fvf3XP3//X17+uO9fsvnj629ev/v3D3/Wp598',
    '+8Uv//Cn7968ffXHb17+e77c16svfnaTr+Yf/7ff5suf9Jtfffh3//Ptb3715s/vvnn93fP/fPvJD3/+9uVA//53z9+8+evLF9mn',
    'H//FP73+09fv3v+Lz37zq8/+47ovX7/8t33/9fjJ2+evfv3p/22//Pzy9PT+/+fD/8v/fv381x9+9r8/effqj//8/M3zF++ev/z1',
    'py9fv++/NP/45s2/vh/+4cd/9cPXb/76D29ff/n5y3levlbfvf3z84//8p/e/PXv33zz+5dbefkWeH+Slz/4w5/1/q9/9fJ//vL8',
    '98/ffPP+FC8X/H8/Heg/z/v+7/j5//54sN99+G/xcutfPn/16s/fvHv5e37//NPd5i/y009+Cufz5788f/NP71N5qv/u5VTv/93H',
    'm/7tq3evfvOrt2/++snbHwP8/tX7bzr7pfnLkb94/2/fn/Dlj//h5Z//8punX332l5dzffHT7O9+PrM6+/ufz7zOfvvzWdTZf/v5',
    'LOvsdz+f3drwH8rwUoe/L8NrHf6hDG91+N/L8F6H/6MMH3X4+c+H9/+M7rOXvP8jdN9D9x9je/J21L/7cRDW/kv8va85+8//+7Th',
    'fyvD9l/hdz8f3tt/2n8ow/bH/r4M2x/7hzJs/wE/9/Z1VIKKPahQQYUIKtaggoIKCiooqKCggoIqw/bF/HlQULkHlSqoFEHlGlRS',
    'UElBJQWVFFRSUGXY7u3zpKAue1AXFdRFBHVZg7pQUBcK6kJBXSioCwV1oaAuFNR1D+qqgrqKoK5rUFcK6kpBXSmoKwV1paDKsP02',
    '+PxKQd32oG4qqJsI6rYGdaOgbhTUjYK6UVA3CupGP8z7PZSg7ntQdxXUXQR1X4O6U1B3CupOQd0pqDsFdacf5v0eSlCPPaiHCuoh',
    'gnqsQT0oqAcF9fPhvT0o+ocybA+Kfv+goH4+fLR7+PxB33r2JB69PqmofprMrD5e0h+zPlFaddrjKtORV532wOq0J1amj/Yl+/lP',
    't6IyU4/4TWZmKjPbMzPMzDAzw8wMMzPMzOjL7KdbUZmJB+wmH7Gbeshu+2N2wwftho/ay3Rm5pgZPnAv04f3zPChu4nH7iYfvJt6',
    '9P7xkp4ZPn43fABfpjOzwMzwMXyZPqJnho/iTTyMN/k43tQDedsfyRs+lDd8LF+mM7PEzPDhfJk++oOKcSs1M/GI3uRDelOP6W1/',
    'UG/4qN7wYX2ZzswumBk+si/TR398MW6lZiYe3Jt8dG/q4b3tj+8NH+AbPsIv05nZFTPDB/ll+uh1aNxKzUw8zjf5QN/UI33bH+ob',
    'PtY3fLBfpo9bz6xM7z0zfLxv+ID/p1tRP8/EQ36Tj/lNPei3/VG/4cN+w8f9ZTozu2Nm+NC/Tkdmd8xMPPo3+fDf1ON/2wuAYQMw',
    'rABlOjN7YGbYAuq141lV7AEueoDLHuCqB/jeAxx7gGMPKNORWZ32zBx7QL22Z+bYA1z0AJc9wFUP8L0HOPYAxx5QpjMzw8ywB9Rr',
    'R2bYA1w9ca+fuZdP3Yvn7vnJe3723jEzx8z4Cfzy9z718uRYBFwUAZdFwFUR+HhJDw2LgGMRKNMZWmBoWATq3/vUW/q4lxqaaAIu',
    'm4CrJuB7E3BsAo5NoExnaImhYROo0/487LiVmploAi6bgKsm4HsTcGwCjk2gTp+8h1bH0VPDLtAuHt+f+ES/izLgsgy4KgO+lwHH',
    'MuBYBup0xnbl2LAOlOl4esPxWX8XdcBlHXBVB3yvA451wLEO1OlM7capYSFoF4/Xc7ERuGgELhuBq0bgeyNwbASOjaBOZ2x3jg07',
    'Qbu4F3bHUuCiFLgsBa5Kge+lwLEUOJaCOp2xPTg2rAVlOp4acqwFIWpByFoQqhbEXgsCa0FgLajTkVob99QCi0G7uD/TEdgMQjSD',
    'kM0gVDOIvRkENoPAZlCnMzbj2LAbtIv7w49xNzU2UQ5CloNQ5SD2chBYDgLLQZ3O2Jxjw3rQLr732Prd1NjUe3xkPQhVDz5e0mPj',
    '9/nwG32CYwuOjd/tUy/uj9rG3dTYREEIWRBCFYTYC0JgQQgsCHX69OixlXE/0O8DK0L7s8c3Kb79J0RHCNkRQnWE2DtCYEcI7Ah1',
    'OmO7cGzYEeq0/yINrAghKkLIihCqIsReEQIrQmBFqNOZ2pVTw4rQ/uwRG3aEEB0hZEcI1RFi7wiBHSGwI9TpjO3GsWFHaBf35z4C',
    'O0KIjhCyI4TqCLF3hMCOENgR6nTGdufYsCOU6SikgRUhREUIWRFCVYTYK0JgRQisCHU6U3twalgR2sUjNuwIKTpCyo6QqiPk3hES',
    'O0JiR6jTEVsdj9gSO0K7uMc27qbGJjpCyo6QqiPk3hESO0JiR6jTGZtxbNgR2sUjNuwIKTpCyo6QqiPk3hESO0JiR6jTPv6HNs4e',
    'G3aEdnF/+iPxJYQUHSFlR0jVET5e0mPDjpDYEep0xhYcG3aEdvF4q3tgbGorQK8FyL0AsRjAmwG8GpAcW3JsvB9QL+4dIbEjpOgI',
    'KTtCqo6Qe0dI7AiJHaFOZ2wXjg07Qru4F/nEkpCiJKQsCalKQu4lIbEkJJaEOp2xXTk2LAnt4v6acmJJSFESUpaEVCUh95KQWBIS',
    'S0KdzthuHBuWhHau/vzHuJsamygJKUtCqpKQe0lILAmJJaFOZ2x3jg1LQjtX71bjbmpsoiWkbAmpWkLuLSGxJSS2hHZtf7atjfuz',
    'bW3cUv3vbTwegWBNuIiacJE14aJqwmWvCResCResCe3anlsb99zauOfWxj23cTs1N9ETLrInXFRPuOw94YI9oUz798rvynRu3ZXp',
    'WLvDlnDhVxIu+Daji2gJF9kSLqolXPaWcMGWUKYzNNwSrtMRGnaEdqqxrogd4SI6wkV2hIvqCB8v6aFhRyjTGRpuDNfpCA0bQjvV',
    '+ErDhnARDeEiG8JFNYTL3hAu2BDKdIaG28N1OkLDflBPNZ6fvPAKsdoh1kvEcotYrBHzHvEFQ+NNYl4l5l3ieqreDi7YDi6iHVxk',
    'O7iodnDZ28EF20GZztBwq7hOR2jYDdqpeje4YDe4iG5wkd3gorrBZe8GF+wGZTpDww3jOh2hYTOopxqFatxLDU00g4tsBhfVDC57',
    'M7hgMyjTGRpuG9fpCA17QTtVr1PjXmpoohdcZC+4qF5w2XvBBXtBmc7QHhjaA0PD1w7qqeZXWr+X+hEJohRcZSm4qlJw3UvBFUtB',
    'mY7QynSsUdVpX6O64isH9VTjnc1XfHfRVTSCq2wEV9UIrnsjuGIjuGIjKNMZGu4fX7ER1FPN0LARXEUjuMpGcFWN4Lo3gis2gis2',
    'gjKdoeEC8hUbQT3VDA0bwVU0gqtsBFfVCD5e0kPDRnDFRlCmMzTcQL5iI7jy4sEVG8FVNIKrbARX1QiueyO4YiO4YiMo0xkariBf',
    'sRHUU83QsBFcRSO4ykZwVY3gujeCKzaCKzaCMp2h4Q7yFRtBPdUMjT9gSH3CkP6IIfkZQ+JDhvhThrARlOkMDZeQr9gIynR8eMe4',
    'lZqZKARXWQiuqhBc90JwxUJwxUJQpjOzG2aGhaBMZ2bYB66iD1xlH7iqPnDd+8AV+8AV+0CZzszumBn2gTKdmWEduIo6cJV14Krq',
    'wHWvA1esA1esA2U61s/qtK+fXbEOtFONzwHD1whuog7cZB24qTpw2+vADevADetAmY7Q6rSHdsM6UKf9WdsbtoGbaAM32QZuqg3c',
    '9jZwwzZwwzZQpjMz3EK+YRuo0/ExalgGbqIM3GQZuKkycNvLwA3LwA3LQJnOzHAL+YZloE5HZtgFbqIL3GQXuKku8PGSnhl2gRt2',
    'gTKdmeES8g27QD3VeKL7hl3gJrrATXaBm+oCt70L3LAL3LALlOkMDZeQb9gF6nR8oeES8k1UgZusAjdVBW57FbhhFbhhFSjTmdkF',
    'M8MqUE81XvAc91JDE1XgJqvATVWB214FblgFblgFynSGdsXQsAq0U43QsAvc1AeP6k8elR89Kj57lD98FLtAvXYsTrVxf0vCDdtA',
    'nY7vT1wuuIk2cJNt4KbawG1vAzdsAzdsA/XamRovIN+wD9SLxxuXb7hdcBOF4CYLwU0VgtteCG5YCG5YCOq1MzZeQL5hJSjTsYB8',
    'w0ZwF43gLhvBXTWC+94I7tgI7tgI6rUjtTbuqd2xE9SLo78YdcdScBel4C5LwV2VgvteCu5YCu5YCuq1MzZeQL5jLSjT8QF1d6wF',
    'd1EL7rIW3FUtuO+14I614I61oF47U+P94zsWgzIda1N3LAZ3UQzushjcVTH4eElPDYvBHYtBvXamxuvHd6wGZTqeHxo3U1MTzeAu',
    'm8FdNYP73gzu2Azu2AzqtTO15NSwG9z5dYJxNzU2UQ7ushzcVTm47+XgjuXgjuWgXjtj408oumM9aBeP3wdYD+6iHtxlPbirenDf',
    '68Ed68Ed60G9diyb1fFYNrtjQWjnGr8Q8N1Dd1EQ7rIg3FVBuO8F4Y4F4Y4FoV47Y+P14zsWhHpxjG9SbAh35RRoqEBKBYIqYKsA',
    'G0K9dsbG68d3bAhlOj4a8Y4F4S4Kwl0WhLsqCPe9INyxINyxINRrZ2q8fnzHgtDONWLDhvAQDeEhG8JDNYTH3hAe2BAe2BDqtSO2',
    'Oh6xPbAhtHP15z4e2BAeoiE8ZEN4qIbw2BvCAxvCAxtCvXbGxuvHD2wI7Vz9TbjjbmpsoiI8ZEV4qIrw2CvCAyvCAytCvXbG5hwb',
    'VoR28YgNP6LoITrCQ3aEh+oIHy/psWFHeGBHqNfO2IJjw45Qp/3Jj3EzNTXRER6yIzxUR3jsHeGBHeGBHaFeOzb02rhv6D2wI9SL',
    'oxfSB76X6CE6wkN2hIfqCI+9IzywIzywI9RrZ2y8ffzAjlAvjuix4buJHqIjPGRHeKiO8Ng7wgM7wgM7Qr12xsbbxw/sCPXiGN+k',
    '2BEeoiM8ZEd4qI7w2DvCAzvCAztCvXbGxtvHD+wI9eIZG3aEh+gID9kRHqojPPaO8MCO8MCOUK+dsfH28QM7Qru4b4M+sCQ8lGym',
    'aTNpmwncjHUzLAn12hnbg2Nj46zuPY/YcM/AnqRzBtCZls4UdXawzrAqtKtHen3e46vzRTyrLygMu2XcVEtQqWdPmj17ku7Z094Z',
    'PvwtlCC2hn51f/6tz/sTcH3e97j7fJBBT2ygPSkE7UkraE+SQXva+8OHv4UixAbRr54R+iFCP0RYPz+pl9Z5Vy1CZaI9ySbxcbRF',
    'uHeJD38LRVjaxG1EiJvKbdyXrdp4fheX1xwG8vLTHcmvQMWjPWkf7UkCaU97qfjwt1B8yfHhznIbz/iYSavj+TMQi4U9KSntSVNp',
    'T9JKe9rLxYe/heK7cHy4vdzGMz4W0+p4xocFw54Umvak1bQnyaY97SXjw99C8V05PtxjbuMZH+Np7Wjzuxebhj0pQO1JC2pPklB7',
    '2tvGh7+F8rtxfrjS3MYzP4bUnvhViY+3JPNTmNqT1tSeJKf2tNeOD38L5Xfn/HC7uY1nfoyqtaPNX7640mBPClZ70rLak6TVnvb+',
    '8eFvofwenB8uOrfxzI+BtXq05euPS4jElkFb1tyy8pYP4HIZz/wO5PLBXD6gy0177s8h28ldlvAyyMuaXlb28gFfNs7vwC8f/OUD',
    'wFze3DS+/A4EszSYAWHWCrNimA8Ocxkv8bHEfKCYDxZzQ6Dnlx++z8mkxwwgsxaZFcl8MJmNu8dBZT6wzAeXuYHQ4+HLgWaWNjPg',
    'zFpnVjzzwWc2Lh8HoflANB+M5nq0nII6tw/pNAPUrKVmRTUfrGbj9nHQmg9c88FrNn4L1Lyllp+qH4A2a7VZsc0Ht9m4fhzk5gPd',
    'fLCb69Fy/v5gvln6zQA4a8FZEc4Hw9m4flRreeaHG9R2cJwbID1//uEWtUnLGTBnrTkrzvngORvXj4PofCCdD6ZzPdr4qCA7sM7S',
    'dQbYWcvOinY+2M7G9eOgOx9454Pv3I42f/7hG6VMGc+mkWeTyrMJ5tnYea7jmR9Lz8bUs7H13I82Hv8x92zKezYNPpsUn02Qz8bm',
    'cx0v+eG+tTH7bOw+t6PN+sv0syn72TT+bFJ/NsE/G/vPdbzkh7vXxgS0sQHdjjZ//rECbYqBNu1Am4SgTUjQxhR0HS/54R62sQZt',
    'zEG38Xj22bl+KBDatAhtkoQ2YUIbo9B1vMSHG9nGLrQxDN3G/e0a845afKp9aBzapA5tgoc29qHreIkPl7PbeMbH7aMdbTx5Om6p',
    '5afah1aiTTLRJpxoYyi6jpf8mIru8/HiL2PR/fLx8jl70abAaNNitEky2oQZbYxG1/GSIC9t9/lMkBvIQY42pqNN2dGm8WiTerQJ',
    'PtrYj67jJUFe4O7zmSB3kAMibaxIm2KkTTvSJiFpE5K0MSVdx0uCvMvd5zNBbiHt8vkokFuIIqVNm9ImUWkTqrQxK13HM8EDLN3n',
    'I0GmpfvhxuNAxqVN6dKmeWmTvrQJYNpYmK7jJUFe8e7zmSA3kQZcjyYc3EQUNG1amjZJTZuwpo2x6TpeEuR17z6fCXIXqePxYIbF',
    'aVPktGlz2iQ6bUKdNman63gJkDe/+3wGyGWkjOdrcWxPm8KnTevTJvlpE/60MUBdx0uAvATe5zNAriP18vls9LiplqDqIxqiNilR',
    'm6CojS3qOl4SZI3aDhy1sUfdDzcKMZPUpkxq0yi1SZXaBEtt7FLX8ZIgr4bbgaY2tqnbeAbIhUTp1KZ5apM+tQmg2lioruMlQF4S',
    'twNSbaxU98PN3yNcSBRUbVqqNklVm7CqjbHqOl4S5H1xO3jVxmB1/+NnglxIFFptWq02yVabcKuN4eo6XhLk3XE72NXGeHW/fDyt',
    'z3y1Kb/aNGBtUrA2QVgbG9Z1PBM8KNZ2YKyNHet+uJFgciFRlLVpy9okZm1CszbmrOt4SZA3yu0gWhuT1nU835bPprUp1Nq0am2S',
    'tTbhWhvD1nW8BMi75W2+BMh9JA+vjYybagmqQqKBa5PCtQni2ti4ruMlQVau+3zsd7Fz3Q83v4n55RFFXZu2rk1i1ya0a2Puuo6X',
    'BHnlvM9ngtxI2uXza5Dfn6XUa9PstUn32gR8bSxf1/GSIG+f9/lMkBtJu3w8mGH/2hSAbVrANklgmzCwjRHsOl4S5EX0Pp8JciNp',
    'l8/vYq4kysI2jWGb1LBNcNjGHnYdLwnyTnqfzwS5krTDjecVkiuJYrFNu9gmYWwTMrYxjV3HS4K8nt7nM0GuJO1w82uQK4kSsk0T',
    '2SaNbBNItrGSXcdLgryp3uczQa4k7fL5m4QXRZSVbRrLNqllm+Cyjb3sOp4J1qtngm0+ErxwJWmHG79JGM02pWabZrNNutkm4Gxj',
    'ObuOlwTtkKAdEuRKUi+f+/7jplqCqpNoQ9skom1C0TZmtOt4SfCwrN7m4xnqNh/L6ohtf27MaZvytE2D2iZFbROktrGpXcdLgnFI',
    'MA4JxiHBOh8vt4+7ahGqUqJ5bZO+tglg21jYruP+oUq/Mza2jZFtY2W7HW18xo6xs20K2jYtbZuktk1Y28bYdh0v+fHCOnvbxuB2',
    'O1r6yI8LiTK3TaPbJtVtE+y2sbtdx0t+vLHO9Laxvd2ONgsd69um+G3T/rZJgNuEwG1McNfxkh9vrLPCbcxwt6ONTy36eEsyP1VG',
    'NMVt0uI2gXEba9x1vOTHG+sMchuL3O1oOX8FcxVRKLdpldsky23C5TaGuet4yY831tnmNsa529GW/LiIKJ/bNNBtUug2QXQbG911',
    'PPOr0vbIr45Hfux0t6PN/MYttfxUDdFWt0ms24TWbcx11/GSn3F+xvlxCalHm49fxi21/FQJ0Wy3SbfbBNxtLHfX8ZIfr6wz3m2s',
    'd7ejzZUb9rtNAd6mBW+ThLcJw9sY8a7jJT9eWWfH2xjybuPx65clb1OUt2nL2yTmbULzNua863iJjzfWWfQ2Jr3b0cZnVRqj3qZU',
    'b9Ost0nX2wTsbSx71/GSH2+sM+5trHu38YyP24fyvU0D3yaFbxPEt7HxXcdLfLywzsy3sfPdxjM+Lh+K+jZtfZvEvk1o38bcdx0v',
    '8fG+OovfxuR3O9qgSz/eksxPlQ/tfpuEv03I38b0dx0v+SH+bax/G/Pf7WjLTz/+uCxFgJs2wE0i4CYUcGMGvI6X/B6c34Pz4/Jx',
    'PbwKMm6p5qc0cNMcuEkP3AQIbiyC1/HMr8rdI786HvmxCt6ONp98GbfU8lPlQ9PgJm1wEzi4sQ5ex0t+vK/OQLixEN6ONl8BYSTc',
    'lBJumgk36YSbgMKNpfA6XvLjfXXGwo218Ha0+eQpg+GmxHDTZLhJM9wEGm6shtfxkh/vqzMcbiyHt6MtX3/cPhQebloPN8mHm/DD',
    'jQHxOl7y44V1NsSNEfF2tOXrj9uHgsRNS+ImKXETlrgxJl7HS368sc6euDEo3o42n3y5cf1QprhpVNykKm6CFTd2xet4yQ9lcWNa',
    '3NgWb0dbvn/587IUL27aFzcJjJsQxo2J8Tpe8rtxfjfOj/tHPZrN/PjzshQ0bloaN0mNm7DGjbHxOl7y48/LquOZH/ePerTl64/7',
    'hxLHTZPjJs1xE+i4sTpex0t+h131AzxuLI+3yweIZIyPm9LHTfPjJv1xEwC5sUBexzPBg0He5yNBVsjb5bMDs0NuCiI3LZGbpMhN',
    'WOTGGHkdLwkedtUPHrkxSN4un9/FbJKbQslNq+QmWXITLrkxTF7HS4KHXfWDTW6Mk/fDjW1/9slNAeWmhXKTRLkJo9wYKa/jJcHD',
    'svrBKTeGytvl8zfxnZuIwspNa+UmuXITXrkxWF7HS4KHbfWDWW6MlvfDza9B3lZXbrlpuNykXG6CLje2y+t4SZD18j6fCXIbqZcP',
    '03HeVEtQtRFtmJtEzE0o5saMeR0vCR4+P6vNZ4LcRw6W+byplqDqI5ozN+mZmwDNjUXzOl4SPKyrH1BzY9W8XZ6jEbNrbgo2Ny2b',
    'm6TNTdjmxrh5HS8JHtbVD765MXDeLp9viGHj3BRyblo5N8mcm3DOjaHzOl4SPKyrH6xzY+y8XT6f1WLu3JR3bho8NymemyDPjc3z',
    'Op4JHtRzO7Dnxu55u3y2OpbPTdHnpu1zk/i5Cf3cmD+v4yXBw7r6QUA3JtD75eM3yYM7iVLQTTPoJh10ExC6sYRex0uCh331A4Zu',
    'rKH3y2eC3EkUiG5aRDdJopsw0Y1R9DpeEmQW3Q4uujGM3i6fPwfZRjeFo5vW0U3y6CZ8dGMgvY6XBPOQYB4S5E7SlPTx3My4qZag',
    '6iQaSjcppZug0o2t9DpeEjzsqx+4dEMv/X+0y3MmyK+QKDLdtJluEk03oaYbs+l1vCR42Fc/yOnGdHq7fD4eHDfVElSdRPPpJv10',
    'E4C6saBex0uCh331A6JurKi3y5cE+VUSBambltRNUuomLHVjTL2OlwTr1aMXt/noxW0+tgwRXP/cmFQ3ZaqbRtVNquomWHVjV72O',
    'lwQfhwQfhwQfhwTrCyXjrUbMq7vi1V3z6i55dRe8ujOvXsdd5/ldHY89hzbuew7OuHo/Wn968OMtiS9BV7i6a1zdJa7uAld3xtXr',
    'eMkP90TaeOaHhaSOx+dnOcPqrmB117C6S1jdBazuDKvX8RKfc3zO8WEbaeP+MObjHcn4RBlxjaq7RNVdoOrOqHodL/Ehqu6Mqjuj',
    '6v1o/Y3Szqq6K1XdtaruUlV3oao7q+p1vOSHW+rOqrqzqt7G/VlVZ1XdlaruWlV3qaq7UNWdVfU6XuLDJXVnVd1ZVW9HG5/55Myq',
    'u2LVXbPqLll1F6y6M6tex0t+uKTuzKo7s+r9aPPbFzuIK1bdNavuklV3wao7s+p1vOSHS+rOrLozq97G/amseUctPlFAXKvqLlV1',
    'F6q6s6pex0t8uKPurKo7q+rtaGPNYd5Sy0/UD9equktV3YWq7qyq1/GSH66JtHFfc3BW1du4V4+Pd6R++ilU3TWq7hJVd4GqO6Pq',
    'dTzjY1TdGVV3RtXb0YaK64yqu0LVXaPqLlF1F6i6M6pex0t+iKo7o+rOqHo7Wj/b586quitV3bWq/nG05Se6B6vqdbzkhyvqbTzz',
    '4+7RjjZ+/LGq7kpVd62qu1TVXajqzqp6HS/54Yq6s6rurKrX8WN++XH3UKi6a1TdJaruAlV3RtXreIkPV9SdUXVnVL0dbSy5OqPq',
    'rlB116i6S1TdBarujKrX8ZIfrqg7o+rOqHobjwd/bKq7MtVdm+ouTXUXprqzqV7HS3y4ou5sqjub6u1oQ0Obt9TyU91Dm+ouTXUX',
    'prqzqV7HS364o+5sqjub6u1oy29fLh/KVHdtqrs01V2Y6s6meh0v+eGOiLOp7myq96PNrz987cOVqe7aVHdpqrsw1Z1N9Tpe8kNT',
    '3dlUdzbV+9Fmftw+lKnu2lR3aaq7MNWdTfU6nvmxqe5sqjub6u1o87krNtVdmequTXWXproLU93ZVK/jJT/cUXc21Z1N9Xa0+fCF',
    'TXVXprprU92lqe7CVHc21et4yQ931J1NdWdTvR1tyY/bhzLVXZvqLk11F6a6s6lex0t+uKPubKo7m+r9aDM/rh8KVXeNqrtE1V2g',
    '6s6oeh0v+eGOujOq7oyq96ONx8+sqrtS1V2r6i5VdRequrOqXsdLfrij7qyqO6vq/WgzP+4fSlV3raq7VNVdqOrOqnodL/nxVkif',
    '9/duOKvqbTyePmVU3RWq7hpVd4mqu0DVnVH1Ol4CZFS9z2eAXEHqeLx6yaa6K1Pdtanu0lR3Yao7m+p1vATIpnqfzwC5g9Tx/Bbm',
    'CqJIddekuktS3QWp7kyq1/ESIK+p9/kMkEtIO9z8HuYSokh116S6S1LdBanuTKrX8UzwQKr3+UiQSfV+uJEgk+quSHXXpLpLUt0F',
    'qe5MqtfxkiCvqff5TJCLSLt8/BgcN9USVEVEk+ouSXUXpLozqV7HS4K8pt7nM0GuIvXy8Vm986ZagqqKaFPdpanuwlR3NtXreEmQ',
    '19T7fCbIZaQdbn4X95tqCaoyolF1l6i6C1TdGVWv4yVBXglp87ES4oyq98PNBPnVEIWqu0bVXaLqLlB1Z1S9jpcEGVX3A6rujKrX',
    '8XwnKpvqrkx116a6S1PdhanubKrX8RIgm+p+MNWdTfV++fwxyIVEoequUXWXqLoLVN0ZVa/jJUHeUvcDqu6MqvfDjXd0MKruClV3',
    'jaq7RNVdoOrOqHodLwnylrofUHVnVL1fPr+LuZIoVN01qu4SVXeBqjuj6nW8JMhb6n5A1Z1R9X64mSBXEoWqu0bVXaLqLlB1Z1S9',
    'jmeCB1TdD6i6M6reDze+i8dNtQRVJdGouktU3QWq7oyq1/GSIG+p+wFVd0bV23g8r8CouitU3TWq7hJVd4GqO6PqdbwEyEvqfkDV',
    'nVH1fvnYC2FU3RWq7hpVd4mqu0DVnVH1Ol4SZFS9z/typjOq3i4fHzXhjKq7QtVdo+ouUXUXqLozql7HS4KMqvf5TJAbSb18SZAb',
    'iULVXaPqLlF1F6i6M6pex0uCvKTe5zNBbiT18rEg7Iyqu0LVXaPqLlF1F6i6M6pex0uCvKTe5zNBriT18uVrkCuJQtVdo+ouUXUX',
    'qLozql7HS4K8pN7nM0GuJO3y+buYK4lC1V2j6i5RdReoujOqXsdLgoyq9/lMkCtJvXz5GuRKolB116i6S1TdBarujKrX8ZIgo+p9',
    'PhPkSlIvHx93Mm+qJqhQddeouktU3QWq7oyq1/FM8ICq9/lIkFH1dvn4CMZ5Uy1BVUk0qu4SVXeBqjuj6nW8JMioep/PBLmS1Mvn',
    '72JG1V2h6q5RdZeougtU3RlVr+MlQUbV+3w8x39A1dt8fNSEs6ruSlV3raq7VNVdqOrOqnodLxGyqt7nM0JW1dt8iZBfJ1GqumtV',
    '3aWq7kJVd1bV67h/8tLvnFV1Z1XdWVWv47lyw6i6K1TdNaruElV3gao7o+p1vMTH++qMqjuj6m08fg+zqe7KVHdtqrs01V2Y6s6m',
    'eh0v8fG6OpvqzqZ6P9p4apVNdVemumtT3aWp7sJUdzbV63jJj9fV2VR3NtXb0Z7GW87ZVHdlqrs21V2a6i5MdWdTvY6X/HhfnU11',
    'Z1O9jee3LxcRRaq7JtVdkuouSHVnUr2Ol/iQVHcm1Z1J9Xa05cuPa4gi1V2T6i5JdRekujOpXsczPybVnUl1Z1K9jucvXxbVXYnq',
    'rkV1l6K6C1HdWVSv4yU+/qQsFtWdRfV+tPHbg0V1V6K6a1HdpajuQlR3FtXreMmP19VZVHcW1dvR+mP3z51FdVeiumtR3aWo7kJU',
    'dxbV63jJj9fVWVR3FtXr+DHe3cGiuitR3bWo7lJUdyGqO4vqdbzEx+vqLKo7i+rtaDFeFWZR3ZWo7lpUdymquxDVnUX1Ol7y43V1',
    'FtWdRfV2tBxPRDOp7opUd02quyTVXZDqzqR6HS/58b46k+rOpHo72tN49MemuitT3bWp7tJUd2GqO5vqdbzkx/vqbKo7m+rtaEt+',
    'vK+uTHXXprpLU92Fqe5sqtfxkh+a6s6murOpXsfLoz/+rCxFqrsm1V2S6i5IdWdSvY6X+PizsphUdybV29HmxyUwqe6KVHdNqrsk',
    '1V2Q6s6keh3P/Mp4rhvW8Vg3ZFK9H208+rvxnogi1V2T6i5JdRekujOpXsdLfryuzqS6M6nejjY/7oRJdVekumtS3SWp7oJUdybV',
    '63jJj9fVmVR3JtXb0eb3L5Pqrkh116S6S1LdBanuTKrX8ZIfr6szqe5Mqrfx+O3LororUd21qO5SVHchqjuL6nW8xMfb6iyqO4vq',
    'bTzj4/KhQHXXoLpLUN0FqO4MqtfxEh8vqzOo7gyqt6Mt3728rK5AddeguktQ3QWo7gyq1/GSH4LqzqC6M6jejpbztwd/WJYC1V2D',
    '6i5BdRegujOoXsdLfodd9TYfL/0yqd4vH08f3Pi1D0WquybVXZLqLkh1Z1K9jpcED8vqbT4T5ALSLp8J8ssfClV3jaq7RNVdoOrO',
    'qHodLwkettUPqLozqt4uX76LeTVEoequUXWXqLoLVN0ZVa/jmeABVe/zkSCj6v3y8TXIqLorVN01qu4SVXeBqjuj6nW8JHjYVj+g',
    '6s6oehuPN8Cwqe7KVHdtqrs01V2Y6s6meh0vAR6W1Q+murOp3i8fz6Oyqe7KVHdtqrs01V2Y6s6meh0vCR6W1Q+murOpXsfzhZBx',
    'Ty1AVUU0qe6SVHdBqjuT6nW8BMikep/PALmM1PH8HuZPzlKiumtR3aWo7kJUdxbV63gJ8LCqXudzvYtF9TaeAfJLIQpUdw2quwTV',
    'XYDqzqB6HS8BHlbV63wJkPvI/dBH7vxiiALVXYPqLkF1F6C6M6hex0uCh1X1A6juDKq38XhCgT11V566a0/dpafuwlN39tTreAnw',
    'sKl+8NSdPfU6nq+HMKfuilN3zam75NRdcOrOnHodLwEeFtUPnLozp94uX76HuY0oTt01p+6SU3fBqTtz6nU8Ezxw6n7g1J059Tqe',
    'X4LjnlqAqoxoTd2lpu5CU3fW1Ot4CfCwp37Q1J019f7Hjy/BcVMtQdVGtKbuUlN3oak7a+p1vCR4WFQ/aOrOmnr/40chHjfVElRt',
    'RGvqLjV1F5q6s6Zex0uCh0X1Nh+LSayp98ONPvfgV0aUpu5aU3epqbvQ1J019TpeEjwsqrf5TJDrSLt8vK/3wS+OKE3dtabuUlN3',
    'oak7a+p1vCR4WFQ/aOqOmvof2uVzxZU1dVeaumtN3aWm7kJTd9bU63hJ8LCoftDUnTX1fvmodA8uJEpTd62pu9TUXWjqzpp6HS8J',
    'HhbVD5q6s6beL58JciNRmrprTd2lpu5CU3fW1Ot4SfCwqN7mM0FuJO1w83cxv0VLaequNXWXmroLTd1ZU6/jJcHDonqbzwS5kjRM',
    'ff4cxDdphcLUQ2PqITH1EJh6MKZexyPBfnV/arDP+1ODfd43XAO59c+DOfVQnHpoTj0kpx6CUw/m1Ot4SdAOCdohQTskWOf9qZl5',
    'Vy1CUUpCk+ohSfUQpHowqV7HFxsRIqkeTKoHk+p1PD4HNJhUD0WqhybVQ5LqIUj1YFK9jpf4kFQPJtWDSfU6XuLDOhJKVA8tqocU',
    '1UOI6sGieh0v8eGGerCoHiyqt6ONT+MOJtVDkeqhSfWQpHoIUj2YVK/jJT9cUQ8m1YNJ9TbujwKDRfVQonpoUT2kqB5CVA8W1et4',
    'iQ9X1INF9WBRvR9tfvtiDwklqocW1UOK6iFE9WBRvY6X/HBFPVhUDxbV29HGZyB/vCWZn2ghoUn1kKR6CFI9mFSv4yU/XFEPJtWD',
    'SfU2nj/9sIKEEtVDi+ohRfUQonqwqF7HS3y4ot7GMz4sIP1o/amseUs1P0WqhybVQ5LqIUj1YFK9jmd+TKoHk+rBpHo72ljyCibV',
    'Q5HqoUn1kKR6CFI9mFSv4yU/JNWDSfVgUr0dbbwmF0yqhyLVQ5PqH0dbfqJ7MKlex0t+uKPexjM/7h71aGNH/eMtyfxU+dCkekhS',
    'PQSpHkyq1/GSH+6oB5PqwaR6O9ry/cvtQ5nqoU31kKZ6CFM92FSv4yU/XFIPNtWDTfU6foxnX5hUD0WqhybVQ5LqIUj1YFK9jpf4',
    'cEc9mFQPJtXb0cbrwfOWWn6qfWhTPaSpHsJUDzbV63jJD3fUg031YFO9HS3Gwxc21UOZ6qFN9ZCmeghTPdhUr+MlP9xRDzbVg031',
    'drTsz+DPW2r5qfahTfWQpnoIUz3YVK/jJT801YNN9WBTvR1tvBsh2FQPZaqHNtVDmuohTPVgU72Ol/zQVA821YNN9Xa0+eQVm+qh',
    'TPXQpnpIUz2EqR5sqtfxzI9N9WBTPdhUb0cba4bBpnooUz20qR7SVA9hqgeb6nW85IdL6sGmerCpHgdTPdhUD2WqhzbVQ5rqIUz1',
    'YFO9jpf8cEk92FQPNtXbeHz7MqkeilQPTaqHJNVDkOrBpHodL/HhjnowqR5MqrejzR9/TKqHItVDk+ohSfUQpHowqV7HS364pB5M',
    'qgeT6u1oy48/XAwJRaqHJtVDkuohSPVgUr2Ol/xwSz2YVA8m1fvR+lsB5y21/FT90KR6SFI9BKkeTKrX8ZIfk+p9Pl48Z1K9Xz4K',
    'CJvqoUz10KZ6SFM9hKkebKrX8ZIg76n3+UyQK0i7fDyEZlQ9FKoeGlUPiaqHQNWDUfU6XhLkPfU+nwlyCWmXj5cwWVUPpaqHVtVD',
    'quohVPVgVb2OlwR5T73PZ4JcQ8p47DUEo+qhUPXQqHpIVD0Eqh6MqtfxDPCAqvf5CJBR9X75+CZmVD0Uqh4aVQ+JqodA1YNR9Tpe',
    'EuQ19T6fCXITicMLIcFNRKHqoVH1kKh6CFQ9GFWv4yVB3lPv85kgd5F2+fgxyKh6KFQ9NKoeElUPgaoHo+p1vCTIe+p9PhPkOhKH',
    'OsKoeihUPTSqHhJVD4GqB6PqdbwkyKh6HFD1YFS9//Hj4SCj6qFQ9dCoekhUPQSqHoyq1/GSIG+qxwFVD0bV+x8/v4v5/VhKVQ+t',
    'qodU1UOo6sGqeh0vCfKqehxU9WBVvR9uJsiVRKnqoVX1kKp6CFU9WFWv4yVBXlWPg6oerKq38fwxyI1EoeqhUfWQqHoIVD0YVa/j',
    'JUBeVY8Dqh6Mqvc/fn4JciNRqHpoVD0kqh4CVQ9G1et4SZB31eOAqgej6v3y8b6OcVM1QYWqh0bVQ6LqIVD1YFS9jmeCB1Q9Dqh6',
    'MKre//jxNcioeihUPTSqHhJVD4GqB6PqdbwkyIJhn/flpGBUvV0eo5IkVxKlqodW1UOq6iFU9WBVvY6XBP2QoB8S5ErSLh/fxcmv',
    'jyhVPbSqHlJVD6GqB6vqdbwkyMvqfT4T5ErSDje/BvkVEqWqh1bVQ6rqIVT1YFW9jpcEeVm9z2eCXEmaqj4T5EqiVPXQqnpIVT2E',
    'qh6sqtfxkiAvq/f5TJArSbt8fhdzJVGqemhVPaSqHkJVD1bV63hJkJfV+3wmyJWkHW48PciqeihVPbSqHlJVD6GqB6vqdbwkyMvq',
    'fT4T5ErSDjcfzfAbtZSqHlpVD6mqh1DVg1X1Ol4S5GX1Pp8Jcidpl4+nZsZNtQRVJ9GqekhVPYSqHqyq1/GSIC+r9/lMkDtJHnZF',
    'WFUPpaqHVtVDquohVPVgVb2OZ4Lt6vEEa5uPJ1jbfKxat/l4u/mFXydRrHpoVj0kqx6CVQ9m1et4ifCwrd7mM8LDtnqbzwh5W125',
    '6qFd9ZCueghXPdhVr+PLbUTI2+p1PDa+LtxJ2tHG72JG1UOh6qFR9ZCoeghUPRhVr+MlP15Xr+OZHzeSdrTxm/jCjUSJ6qFF9ZCi',
    'eghRPVhUr+MlP95XZ1E9WFRvR4vx7CqT6qFI9dCkekhSPQSpHkyq1/GSH++rM6keTKq3o802wqZ6KFM9tKke0lQPYaoHm+p1vOTH',
    'C+tsqgeb6v1o4z1vbKqHMtVDm+ohTfUQpnqwqV7HS368sM6merCp3o82f3/wqyPKVA9tqoc01UOY6sGmeh0v+fHCOpvqwaZ6O9ry',
    '8497iELVQ6PqIVH1EKh6MKpex0t+vLHOqHowqt6OluPNWoyqh0LVQ6PqIVH1EKh6MKpexzO/yqKPla86HitfjKq38fjyu3IDUah6',
    'aFQ9JKoeAlUPRtXreImPF9breMbHL4rU8YyPXxNRpnpoUz2kqR7CVA821et4iY/31dlUDzbV+9HGb1821UOZ6qFN9ZCmeghTPdhU',
    'r+MlP95XZ1M92FTvRxvP5jOqHgpVD42qh0TVQ6Dqwah6HS/58b46o+rBqHo/2nj0zKh6KFQ9NKoeElUPgaoHo+p1vOTHC+uMqgej',
    '6m08v325fChTPbSpHtJUD2GqB5vqdbzEx/vqbKoHm+rtaDaevBq31PJT5UOb6iFN9RCmerCpXsdLfryvzqZ6sKnejjZfzGRTPZSp',
    'HtpUD2mqhzDVg031Ol7y4331Oh4LX2yqt6ONzzz+eEvy+1eVD42qh0TVQ6Dqwah6HS/58b56Hc/8uHzUo8X8/uVNEYWqh0bVQ6Lq',
    'IVD1YFS9jmd+jKoHo+rBqHo72vz5x6h6KFQ9NKoeElUPgaoHo+p1vOTH++qMqgej6v1o4+cfo+qhUPXQqHpIVD0Eqh6Mqtfxkh/v',
    'qzOqHoyq96ONxy+MqodC1UOj6iFR9RCoejCqXsdLfrywzqh6MKrejrZ8//Zbavmp+qFV9ZCqeghVPVhVr+MlP15YZ1U9WFVvR5u/',
    'f8cttfxU/dCsekhWPQSrHsyq1/GSHy+sM6sezKq3oy358cK6YtVDs+ohWfUQrHowq17HS36HhfU2H6+fM6zeDzfexHHjlz8UrB4a',
    'Vg8Jq4eA1YNh9TpeEjwsrB9g9WBYvV2+/AzkF0AUrB4aVg8Jq4eA1YNh9TpeEjwsrB9g9WBYvV2+JMgtRMHqoWH1kLB6CFg9GFav',
    '4yXBw8L6AVYPhtXb5cvPQe4hClYPDauHhNVDwOrBsHodzwQPsHqfjwQZVu+HGwkyrB4KVg8Nq4eE1UPA6sGweh0vCR421g+wejCs',
    '3g83fpOwrB5KVg8tq4eU1UPI6sGyeh0vCR421g+yerCs3g83vwZ5Y13J6qFl9ZCyeghZPVhWr+MlwcPG+kFWD5bV2+Ux+hzT6qFo',
    '9dC0ekhaPQStHkyr1/GSINPqfT4T5EZSL4/xcjrb6qFs9dC2ekhbPYStHmyr1/GS4GFj/WCrB9vq7fL5nCDj6qFw9dC4ekhcPQSu',
    'Hoyr1/GS4GFj/YCrB+Pq7fL5lg7G1UPh6qFx9ZC4eghcPRhXr+MlwcPG+gFXD8bV++Hmz0HuJEpXD62rh9TVQ+jqwbp6HS8JHlbW',
    'D7p6sK7eDzeeWWVePRSvHppXD8mrh+DVg3n1Ol4SPKysH3j1YF69H268MZB59VC8emhePSSvHoJXD+bV63gmeODV48CrB/Pq/XDj',
    'a/DBnUT56qF99ZC+eghfPdhXr+MlQfbV4+CrB/vq7fL5aIZ99VC+emhfPaSvHsJXD/bV63hJkH31OPjqwb56uzyH6MC+eihfPbSv',
    'HtJXD+GrB/vqdbwkeFhZP/jqwb56u3xJMPi7WHUS7auH9NVD+OrBvnodLwkeVtYPvnqwr94uXxLkN2kpXz20rx7SVw/hqwf76nW8',
    'JHhYWT/46sG+ert8SZA7ifLVQ/vqIX31EL56sK9ex0uCh5X1g68e7Ku3y5cEuZMoXz20rx7SVw/hqwf76nW8JHhYWT/46sG+ert8',
    'SZA7ifLVQ/vqIX31EL56sK9ex0uCh5X1g68e7Ku3y5cEeVVE+eqhffWQvnoIXz3YV6/jJcHDyvrBVw/21dvlS4K4LJLKV0/tq6f0',
    '1VP46sm+eh2PBNvVI8E+7wkm+ul/aJePBOdNtQRFJ0ntq6f01VP46sm+eh0vCfLGep/3Z1j7vG+s93l/gvDjXYkfhKl89dS+ekpf',
    'PYWvnuyr1/ESoR8i9EOEfojQDxFiK0llrKc21lMa6ymM9WRjvY6vMSLEpfVkYz3ZWG9Hs/78YDKyngpZT42sp0TWUyDrych6HS/5',
    '4dJ6MrKejKy3o40Pj0lG1lMh66mR9ZTIegpkPRlZr+MlP1xaT0bWk5H1drTltwj2kVTKemplPaWynkJZT1bW63jJD5fWk5X1ZGW9',
    'H21+/2IbSaWsp1bWUyrrKZT1ZGW9jpf8cGk9WVlPVtbb0cb7ZZKV9VTKemplPaWynkJZT1bW63jJD5fWk5X1ZGW9HW28zj5vqeUn',
    'mkhqZj0ls56CWU9m1ut4yQ+X1pOZ9WRmvR0t5s8/7iGKWU/NrKdk1lMw68nMeh3P/JhZT2bWk5n1frS+tpnMrKdi1lMz6ymZ9RTM',
    'ejKzXsdLfri1nsysJzPr7WhDdkhm1lMx66mZ9Y+jLT9RQZhZr+MlP1xbb+OZH74q0o625Id7I6mY9dTMekpmPQWznsys1/GSH66t',
    'JzPrycx6O9qSH/cPxaynZtZTMuspmPVkZr2Ol/xwbT2ZWU9m1vvRxu9fdtZTOeupnfWUznoKZz3ZWa/jJT9cW0921pOd9Xa0sTc8',
    'b6nlp/qHdtZTOuspnPVkZ72Ol/xwbz3ZWU921tt4fvvi2noqZj01s56SWU/BrCcz63W8xPfz8VhbauO+tpTMrLejzacPjOuHYtZT',
    'M+spmfUUzHoys17HS364tp7MrCcz6+1oS3745qxUzHpqZj0ls56CWU9m1ut4yQ/X1pOZ9WRmvR1tPv3CzHoqZj01s56SWU/BrCcz',
    '63U882NmPZlZT2bW+9HGrw9m1lMx66mZ9ZTMegpmPZlZr+MlP1xbT2bWk5n1frTx8IWZ9VTMempmPSWznoJZT2bW63jJD9fWk5n1',
    'ZGa9HW0+/cLOeipnPbWzntJZT+GsJzvrdbzkh2vryc56srPejrbk12+p5afqh3bWUzrrKZz1ZGe9jpf8cG092VlPdtbb0ebLR+ys',
    'p3LWUzvrKZ31FM56srNex0t+dUlkvILZ5uMVTJbW++FmgvwCiJLWU0vrKaX1FNJ6srRex0uCvLje5zNBriD1cpu/g/klECWtp5bW',
    'U0rrKaT1ZGm9jpcEeXG9z2eC3EL80EJYWk8lraeW1lNK6ymk9WRpvY6XBHlxvc9ngtxD2uH6ikOytJ5KWk8traeU1lNI68nSeh0v',
    'CfLiep/PBLmJ1MvH6n8ytZ6KWk9Nraek1lNQ68nUeh3PBA/Uep+PBJla74cbv0mYWk9Fraem1lNS6ymo9WRqvY6XBHlxvc9ngtxG',
    '6uXz0cy4qZagaiOaWk9Jraeg1pOp9TpeEuTF9T6fCXIfqZePNZt5Uy1B1Uc0tZ6SWk9BrSdT63W8JFhfsehrNm0+1mySqfV2+fgU',
    '+I83Jb+LVSPR1HpKaj0FtZ5MrdfxkiBT63mg1pOp9X75+E3C1Hoqaj01tZ6SWk9BrSdT63W8JMiL63mg1pOp9X75/DnInURR66mp',
    '9ZTUegpqPZlar+MlQV5czwO1nkytt8vn8wpMraei1lNT6ymp9RTUejK1XsdLgry4ngdqPZlab5ePD09IttZTWeuprfWU1noKaz3Z',
    'Wq/jJUFeXM+DtZ5srbfLc/4m4bdmKWs9tbWe0lpPYa0nW+t1vCTIi+t5sNaTrfV++XhzIFvrqaz11NZ6Sms9hbWebK3X8UwwD0si',
    'eVgSYWu9XT6/i5M7ibLWU1vrKa31FNZ6srVex0uCbK33+UyQO0m9fL5Cx9Z6Kms9tbWe0lpPYa0nW+t1vCTI1nqfzwS5k9TLl69B',
    'fo1EWeuprfWU1noKaz3ZWq/jJUFeXO/zmSB3knr5kiB3EmWtp7bWU1rrKaz1ZGu9jpcEeXG9z2eC3Enq5ct3MXcSZa2nttZTWusp',
    'rPVka72OlwR5cb3PZ4LcSfKwKMLWeiprPbW1ntJaT2GtJ1vrdbwkyIvrfT4T5E5SL18S5PdqKWs9tbWe0lpPYa0nW+t1vCTIi+t9',
    'PhPkTlIvXxJEZCSVtZ7aWk9praew1pOt9TpeEuTF9T6fCXInqZcvCXInUdZ6ams9pbWewlpPttbreEmwXj2eYW3z8Qxrm4+N1zaf',
    'v4z5hRKFrafG1lNi6ymw9WRsvY5nhAdsvc9HhAdsvc9HhOOuWoSqlWhsPSW2ngJbT8bW6/j6GBGWVjGWlup4LC1duJNcDq+TXLiT',
    'KGk9tbSeUlpPIa0nS+t1vOSH0nqytJ4srbejzdfbWVpPJa2nltZTSusppPVkab2Ol/x4aZ2l9WRpvR9tvNrO0noqaT21tJ5SWk8h',
    'rSdL63W85MdL6yytJ0vr/WjjHTMsraeS1lNL6yml9RTSerK0XsdLfry0ztJ6srTejjZfo2NpPZW0nlpaTymtp5DWk6X1Ol7y46V1',
    'ltaTpfV2tPkK3billp9qIlpaTymtp5DWk6X1Ol7y46V1ltaTpfV2tOX3B/cQJa2nltZTSusppPVkab2Ol/x4aZ2l9WRpvR3NxtIw',
    'S+uppPXU0npKaT2FtJ4srdfxkl95ZWMsfdXxWPpiab0dLebvX64gSlpPLa2nlNZTSOvJ0nodz/xYWk+W1pOl9TYeP/5YWk8lraeW',
    '1lNK6ymk9WRpvY6X+HhnnaX1ZGm9jcerciytp5LWU0vrKaX1FNJ6srRex0t8vLLO0nqytF7Hj/EWLYbWU0HrqaH1lNB6Cmg9GVqv',
    '4yU+3lhnaD0ZWm9H62f7PBlaTwWtp4bWU0LrKaD1ZGi9jpf8eGOdofVkaL2N53cvdw/lrKd21lM66ymc9WRnvY6X+HhhnZ31ZGc9',
    '2Vmfd9TiU9VDO+spnfUUznqys17HS3y8r87OerKz3o72NKovO+upnPXUznpKZz2Fs57srNfxkh8vrNfxWPhiZ70fbebHb8tSznpq',
    'Zz2ls57CWU921ut4yY8X1tlZT3bW29HmU6fsrKdy1lM76ymd9RTOerKzXsdLfrywzs56srPejjbfksXOeipnPbWzntJZT+GsJzvr',
    'dTzzY2c92VlPdtbb0ebnjbGznspZT+2sp3TWUzjryc56HS/58cI6O+vJzno/2vj5x856Kmc9tbOe0llP4awnO+t1vOTHC+vsrCc7',
    '6/1oMz9uH8pZT+2sp3TWUzjryc56HS/58cI6O+vJzno72nzqj531VM56amc9pbOewllPdtbreMmPF9bZWU921vvRxu9fdtZTOeup',
    'nfWUznoKZz3ZWa/jJT901pOd9WRnvR1tiHzzllp+qn9oZz2ls57CWU921ut4ye+wrn5w1pOd9Xb5fPKZnfVUznpqZz2ls57CWU92',
    '1ut4SfCwrn5w1pOd9X75ePmNnfVUznpqZz2ls57CWU921ut4SfCwrn5w1pOd9TYeD6KZWU/FrKdm1lMy6ymY9WRmvY6XAA/b6gdm',
    'PZlZ75fPL0GuIYpZT82sp2TWUzDrycx6Hc8ED8x6n48EmVlvl88fg8ysp2LWUzPrKZn1FMx6MrNex0uCh231A7OezKy3y5cEeVtd',
    'MeupmfWUzHoKZj2ZWa/jJcHDtvqBWU9m1tt4PBZkZT2Vsp5aWU+prKdQ1pOV9TpeAmRlvc9ngNxG6ni8kMnIeipkPTWynhJZT4Gs',
    'JyPrdbwEeNhVr/O5YcjIej/cqMN3fjVEIeupkfWUyHoKZD0ZWa/jJcHDrvoBWU9G1vvhRiFmZD0Vsp4aWU+JrKdA1pOR9TpeEjzs',
    'qh+Q9WRkvV0+94QZWU+FrKdG1lMi6ymQ9WRkvY6XBA+76gdkPRlZ75fPXyRcSBSynhpZT4msp0DWk5H1Ol4SPOyqH5D1ZGS9Xz4f',
    'y3AjUch6amQ9JbKeAllPRtbreEnwsKt+QNaTkfV2+fJdzLvqCllPjaynRNZTIOvJyHodzwQPyHoekPVkZL0fbryrbdxUS1A1Eo2s',
    'p0TWUyDrych6HS8JMrKeB2Q9GVnvl4/vYkbWUyHrqZH1lMh6CmQ9GVmv4yXBw656m4/9OEbW84Csf7wp9XNQIeupkfWUyHoKZD0Z',
    'Wa/jJcHDrvoBWU9G1vvl43cxI+upkPXUyHpKZD0Fsp6MrNfxkuBhV/2ArCcj63lA1pOR9VTIempkPSWyngJZT0bW63hJ8LCrfkDW',
    'k5H1fvn8GuROopD11Mh6SmQ9BbKejKzX8ZLgYVf9gKwnI+vt8vlohpH1VMh6amQ9JbKeAllPRtbreEnwsKt+QNaTkfU8IOvzplqC',
    'qpNoZD0lsp4CWU9G1ut4SfCwq35A1pOR9Xb5/NQTRtZTIeupkfWUyHoKZD0ZWa/jJcHDrnqbj6cH23wsWtd5jBeaHvgyyUUp6xet',
    'rF+ksn4RyvqFlfU6HhH2q3uEfd4j7PMeYZuPCOdd/RjhZz98/fz87rev3r36za++f/v6u3f/+P2712++++GTP719/eXnr797fsn0',
    'q1ff/PD86X/+m39+fvmL3r398/Onn71c9OpPz//Pq7d/ev1yzTfPX71Mnn7x8iPl7es/ff3xf7978/2H//Xy2+6Pb969e/Ptx3/6',
    '+vnVl89v3//Ty4Oxr968effxH376c1/+oj9//8n3r75/fvvPr//P88t/3U8/efP29fN37169P+SvP/3y+atXf/7m3ct//S9effN+',
    '/j6Fr16/+5c3v3/+8QD20z//v6+/fPf1h398/wf/49sPf++Xb/763b98/fzdP/7l+e37v/Ozv755+68fAvnN/w9QSwMEFAAACAgA',
    '+R2EXc1LUiJ4AAAAjQAAACMABAB4bC93b3Jrc2hlZXRzL19yZWxzL3NoZWV0MS54bWwucmVsc1NWAABNjDEOAiEQAHtfQbb3QAtj',
    'zHHX+QCjD9hwKxBhISwx+nspLSeTmXn95KTe1CQWtnCYDChiV7bI3sLjft2fQUlH3jAVJgtfEliX3XyjhH00EmIVNSYsFkLv9aK1',
    'uEAZZSqVeJhnaRn7wOZ1RfdCT/pozEm3/wfo5QdQSwMEFAAACAgA+R2EXc1LUiJ4AAAAjQAAACMABAB4bC93b3Jrc2hlZXRzL19y',
    'ZWxzL3NoZWV0Mi54bWwucmVsc1NWAABNjDEOAiEQAHtfQbb3QAtjzHHX+QCjD9hwKxBhISwx+nspLSeTmXn95KTe1CQWtnCYDChi',
    'V7bI3sLjft2fQUlH3jAVJgtfEliX3XyjhH00EmIVNSYsFkLv9aK1uEAZZSqVeJhnaRn7wOZ1RfdCT/pozEm3/wfo5QdQSwECAwYU',
    'AAAICAD5HYRdatIMY18BAAB4BQAAEwAAAAAAAAAAACAAAAAAAAAAW0NvbnRlbnRfVHlwZXNdLnhtbFBLAQIDBhQAAAgIAPkdhF0X',
    'tjc46QAAAEsCAAALAAAAAAAAAAAAIAAAAJQBAABfcmVscy8ucmVsc1BLAQIDBhQAAAgIAPkdhF3+vpGS8QAAAEYDAAAaAAAAAAAA',
    'AAAAIAAAAKoCAAB4bC9fcmVscy93b3JrYm9vay54bWwucmVsc1BLAQIDBhQAAAgIAPkdhF3cfN8omwEAAGUDAAAQAAAAAAAAAAAA',
    'IAAAANcDAABkb2NQcm9wcy9hcHAueG1sUEsBAgMGFAAACAgA+R2EXez3TVFwAQAAEQMAABEAAAAAAAAAAAAgAAAApAUAAGRvY1By',
    'b3BzL2NvcmUueG1sUEsBAgMGFAAACAgA+R2EXXORe1m7BQAAphsAABMAAAAAAAAAAAAgAAAARwcAAHhsL3RoZW1lL3RoZW1lMS54',
    'bWxQSwECAwYUAAAICAD5HYRdwwfSnzoEAADHDwAAFAAAAAAAAAAAACAAAAA3DQAAeGwvc2hhcmVkU3RyaW5ncy54bWxQSwECAwYU',
    'AAAICAD5HYRdr4YzorcBAADYAwAADQAAAAAAAAAAACAAAACnEQAAeGwvc3R5bGVzLnhtbFBLAQIDBhQAAAgIAPkdhF0/1gAbvQEA',
    'ABMDAAAPAAAAAAAAAAAAIAAAAI0TAAB4bC93b3JrYm9vay54bWxQSwECAwYUAAAICAD5HYRdJqGpPHYEAABsEwAAGAAAAAAAAAAA',
    'ACAAAAB7FQAAeGwvd29ya3NoZWV0cy9zaGVldDEueG1sUEsBAgMGFAAACAgA+R2EXX7j0GrIRAAAH3MCABgAAAAAAAAAAAAgAAAA',
    'KxoAAHhsL3dvcmtzaGVldHMvc2hlZXQyLnhtbFBLAQIDBhQAAAgIAPkdhF3NS1IieAAAAI0AAAAjAAAAAAAAAAAAIAAAAC1fAAB4',
    'bC93b3Jrc2hlZXRzL19yZWxzL3NoZWV0MS54bWwucmVsc1BLAQIDBhQAAAgIAPkdhF3NS1IieAAAAI0AAAAjAAAAAAAAAAAAIAAA',
    'AOpfAAB4bC93b3Jrc2hlZXRzL19yZWxzL3NoZWV0Mi54bWwucmVsc1BLBQYAAAAADQANAGgDAACnYAAAAAA=',
].join('');
