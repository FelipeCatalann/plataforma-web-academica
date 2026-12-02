import { execFileSync } from 'node:child_process';

function runPhp(script, argument) {
    try {
        return JSON.parse(execFileSync('php', [script, argument], {
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'pipe'],
        }));
    } catch (error) {
        throw new Error(error.stderr?.trim() || 'No se pudo preparar el estado de ensayo.');
    }
}

export function setupNodeEvents(on, config) {
    let accounts = {};
    const workbooks = new Map();

    on('task', {
        'sape:fixture'(action) {
            if (action !== 'reset') throw new Error('Acción de ensayo no disponible.');
            accounts = {};
            accounts = runPhp('cypress/tasks/fixtures.php', 'reset');
            return null;
        },
        'sape:credentials'(profile) {
            if (!Object.hasOwn(accounts, profile) || !process.env.E2E_ACCOUNT_PASSWORD) {
                throw new Error('La cuenta sintética solicitada no está preparada.');
            }
            return { email: accounts[profile], password: process.env.E2E_ACCOUNT_PASSWORD };
        },
        'sape:academico'() {
            return runPhp('cypress/tasks/fixtures.php', 'academico');
        },
        'sape:conteos'() {
            return runPhp('cypress/tasks/fixtures.php', 'conteos');
        },
        'sape:planilla'(format) {
            if (!['xls', 'xlsx'].includes(format)) throw new Error('Formato de planilla de ensayo no disponible.');
            if (!workbooks.has(format)) workbooks.set(format, runPhp('cypress/tasks/imports.php', format));
            return workbooks.get(format);
        },
        async 'sape:ia'() {
            const url = new URL('/up', config.baseUrl);
            if (url.protocol !== 'http:' || !['127.0.0.1', 'localhost'].includes(url.hostname)) return false;
            const response = await fetch(url, { redirect: 'error', signal: AbortSignal.timeout(5_000) });
            return response.ok && response.headers.get('x-sape-e2e-provider') === 'simulated';
        },
    });
}
