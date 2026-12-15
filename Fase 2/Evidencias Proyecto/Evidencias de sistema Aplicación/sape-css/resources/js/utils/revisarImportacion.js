import axios from 'axios';

export function revisarImportacion(archivo, { onUploadProgress } = {}) {
    const datos = new FormData();
    datos.append('archivo_excel', archivo);
    return axios.post(route('admin.importar.revisar'), datos, {
        headers: { Accept: 'application/json' },
        onUploadProgress,
    });
}

export async function subirImportacion(archivo, { revisionToken = null, onUploadProgress } = {}) {
    const headers = {
        Accept: 'application/json',
        'X-SAPE-Import-Async': '1',
    };

    if (revisionToken) {
        try {
            const respuesta = await axios.post(
                route('admin.importar.store'),
                { revision_token: revisionToken },
                { headers }
            );
            onUploadProgress?.({ loaded: 1, total: 1 });
            return respuesta;
        } catch (error) {
            if (error?.response?.status !== 409 || error?.response?.data?.code !== 'temporal_expirado' || !archivo) {
                throw error;
            }
        }
    }

    const datos = new FormData();
    datos.append('archivo_excel', archivo);
    return axios.post(route('admin.importar.store'), datos, {
        headers,
        onUploadProgress,
    });
}

export function formatearDuracion(ms) {
    if (typeof ms !== 'number' || Number.isNaN(ms) || ms < 0) {
        return null;
    }
    const segundosTotales = ms / 1000;
    if (segundosTotales < 60) {
        return `${segundosTotales.toFixed(1)} s`;
    }
    const minutos = Math.floor(segundosTotales / 60);
    const segundosRestantes = (segundosTotales % 60).toFixed(1);
    return `${minutos} min ${segundosRestantes} s`;
}

export function mensajeRevision(error) {
    if (!error?.response) {
        return 'No fue posible conectar con el servidor. Verifica tu conexión e intenta nuevamente.';
    }
    if (error.response.status === 429) {
        return 'Realizaste varias revisiones seguidas. Espera unos segundos e intenta nuevamente.';
    }
    return error.response?.data?.errors?.archivo_excel?.[0]
        || error.response?.data?.message
        || 'No se pudo revisar la planilla.';
}

export function mensajeSubida(error) {
    if (!error?.response) {
        return 'No se recibió confirmación del servidor. Verifica si la planilla se cargó o intenta nuevamente.';
    }
    if (error.response.status === 429) {
        return 'Demasiadas solicitudes seguidas. Espera unos segundos e intenta nuevamente.';
    }
    return error.response?.data?.errors?.archivo_excel?.[0]
        || error.response?.data?.errors?.curso?.[0]
        || error.response?.data?.message
        || 'No se pudo subir la planilla. Revisa el formato e intenta nuevamente.';
}
