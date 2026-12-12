import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

export function setupNodeEvents(on, config, profile = 'core') {
    const tasks = [
        'reset', 'clear-login-limit', 'clear-ia-limit', 'expire-session', 'grant-jefe', 'revoke-roles', 'account-status',
        'counts', 'seasons', 'assignments', 'whatsapp-count', 'dense-course',
    ];
    const privateValues = new Set(['MUESTRA_FICTICIA_IA_921']);
    if (profile === 'protected') tasks.push('verification-link', 'reset-token', 'institutional-key-protected');
    if (profile !== 'core') {
        on('after:run', () => {
            const folder = join(config.projectRoot, config.reporterOptions.mochaFile, '..');
            if (!existsSync(folder)) return;
            if (process.env.E2E_ACCOUNT_PASSWORD) privateValues.add(process.env.E2E_ACCOUNT_PASSWORD);
            if (process.env.OPENROUTER_API_KEY) privateValues.add(process.env.OPENROUTER_API_KEY);
            for (const file of readdirSync(folder).filter((name) => /^junit-.*\.xml$/.test(name))) {
                const path = join(folder, file);
                let sanitized = readFileSync(path, 'utf8');
                for (const value of privateValues) {
                    sanitized = sanitized.replaceAll(value, '[reservado]').replaceAll(encodeURIComponent(value), '[reservado]');
                }
                sanitized = sanitized.replace(/\b(?:https?:\/\/[^\s"'<>]+\/verify-email\/[^\s"'<>]+|[a-f0-9]{64})\b/gi, '[reservado]');
                writeFileSync(path, sanitized);
            }
        });
    }
    on('task', {
        'sape:live-enabled'() {
            return profile === 'live' && process.env.E2E_PROVIDER_MODE === 'live' &&
                process.env.E2E_RUN_LIVE === '1' && Boolean(process.env.OPENROUTER_API_KEY);
        },
        'sape:live-result'({ proveedor, modelo }) {
            if (profile !== 'live' || !process.env.E2E_CYPRESS_STATE ||
                !/^[\w /.-]{1,120}$/.test(proveedor) || !/^[\w /.-]{1,120}$/.test(modelo)) {
                throw new Error('Metadatos de ejecución real no válidos.');
            }
            writeFileSync(join(process.env.E2E_CYPRESS_STATE, 'proveedor-real.ndjson'),
                JSON.stringify({ proveedor, modelo, fecha: new Date().toISOString() }) + '\n', { flag: 'a' });
            return null;
        },
        'sape:provider'(mode) {
            if (!['ok', 'tools', 'foreign-tool', '429', '500', 'empty', 'truncated', 'disconnect', 'without-tools', 'slow', 'assignment', 'no-key', 'whatsapp-on',
                'chat-memory', 'recover-empty', 'recover-truncated'].includes(mode)
                || !process.env.E2E_CYPRESS_STATE || process.env.E2E_PROVIDER_MODE !== 'controlled') {
                throw new Error('Escenario de proveedor no autorizado en esta ejecución.');
            }
            writeFileSync(join(process.env.E2E_CYPRESS_STATE, 'provider-mode.txt'), mode);
            writeFileSync(join(process.env.E2E_CYPRESS_STATE, 'provider-audit.ndjson'), '');
            return null;
        },
        'sape:provider-audit'() {
            const path = join(process.env.E2E_CYPRESS_STATE, 'provider-audit.ndjson');
            return existsSync(path) ? readFileSync(path, 'utf8').split(/\r?\n/).filter(Boolean).map(JSON.parse) : [];
        },
        'sape:file'(name) {
            const files = ['nomina.xlsx', 'nomina.xls', 'invalida.csv', 'corrupta.xlsx', 'incompleta.xlsx',
                'error-fila.xlsx', 'limite.xlsx', 'superior.xlsx', 'cerrado.xlsx', 'siguiente.xlsx', 'reimportar.xlsx', 'docentes.xlsx'];
            if (!files.includes(name) || !process.env.E2E_FILES_DIR) throw new Error('Planilla sintética no preparada.');
            return readFileSync(join(process.env.E2E_FILES_DIR, name)).toString('base64');
        },
        'sape:fixture'({ action, account = '', variant = '' }) {
            if (!tasks.includes(action) || !/^[a-z_]*$/.test(account) || !['', 'expired'].includes(variant)) {
                throw new Error('Acción de ensayo no permitida en este perfil.');
            }
            try {
                const result = JSON.parse(execFileSync('php', ['cypress/tasks/fixtures.php', action, account, variant], {
                    cwd: config.projectRoot, encoding: 'utf8', timeout: 75_000, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'],
                }));
                if (profile === 'protected' && typeof result === 'string') {
                    privateValues.add(result);
                    if (action === 'verification-link') {
                        const signature = new URL(result).searchParams.get('signature');
                        if (signature) privateValues.add(signature);
                    }
                }
                return result;
            } catch {
                throw new Error(`No se pudo preparar el estado de ensayo para ${action}. Comprueba la base desechable y su marca de ejecución.`);
            }
        },
        'sape:credentials'(profile) {
            if (!['director', 'jefe', 'asignatura', 'dual', 'sin_carga', 'sin_rol', 'no_verificado', 'revocado'].includes(profile)) {
                throw new Error('Perfil sintético desconocido.');
            }
            const worker = process.env.E2E_WORKER;
            const password = process.env.E2E_ACCOUNT_PASSWORD;
            if (!/^[1-9][0-9]*$/.test(worker || '') || !password || !process.env.E2E_CYPRESS_RUN) {
                throw new Error('Faltan la base desechable y la contraseña sintética de la ejecución.');
            }
            return { email: `${profile.replaceAll('_', '-') }.${worker}@sape-e2e.test`, password };
        },
    });
    return config;
}
