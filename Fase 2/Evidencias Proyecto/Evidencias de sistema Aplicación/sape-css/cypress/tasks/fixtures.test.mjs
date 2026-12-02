import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { test } from 'node:test';

function reset(env) {
    return spawnSync('php', ['cypress/tasks/fixtures.php', 'reset'], {
        env: { ...process.env, ...env },
        encoding: 'utf8',
    });
}

function assertRejected(result, reason) {
    assert.ifError(result.error);
    assert.equal(result.status, 1);
    assert.match(result.stderr, reason);
}

test('rechaza el reinicio cuando el modo E2E está desactivado', () => {
    const result = reset({ APP_ENV: 'testing', E2E_ENABLED: 'false' });
    assertRejected(result, /modo E2E|base de ensayo/i);
});

test('rechaza el reinicio para una base ajena al worker de ensayo', () => {
    const result = reset({
        APP_ENV: 'testing',
        E2E_ENABLED: 'true',
        E2E_WORKER: '1',
        E2E_CYPRESS_RUN: '0123456789abcdef0123456789abcdef',
        DB_CONNECTION: 'pgsql',
        DB_URL: '(null)',
        DB_HOST: '127.0.0.1',
        DB_PORT: '5432',
        DB_DATABASE: 'postgres',
    });
    assertRejected(result, /base de ensayo|base.*E2E/i);
});

test('rechaza el reinicio con una marca de ejecución distinta', {
    skip: process.env.E2E_ENABLED !== 'true' || !/^[0-9a-f]{32}$/.test(process.env.E2E_CYPRESS_RUN || ''),
}, () => {
    const currentMark = process.env.E2E_CYPRESS_RUN;
    const wrongMark = (currentMark[0] === '0' ? '1' : '0') + currentMark.slice(1);
    assertRejected(reset({ E2E_CYPRESS_RUN: wrongMark }), /marca de ejecución/i);
});
