import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

import { ErrorCode, readError } from '../src/core/error-codes.js';

// ── readError ──

test('readError reads code and message from an XHR', () => {
    const xhr = { responseText: '{"status":"error","code":"POLICY_DENIED","message":"Nope."}' };
    assert.deepEqual(readError(xhr), { code: 'POLICY_DENIED', message: 'Nope.' });
});

test('readError reads a parsed object or a JSON string', () => {
    assert.deepEqual(readError({ code: 'NOT_FOUND', message: 'Not found.' }), { code: 'NOT_FOUND', message: 'Not found.' });
    assert.deepEqual(readError('{"code":"ERROR"}'), { code: 'ERROR', message: null });
});

test('readError returns null when there is no JSON error body', () => {
    assert.equal(readError({ responseText: '<html>' }), null);
    assert.equal(readError({ responseText: '' }), null);
    assert.equal(readError({ status: 'success', data: [] }), null);
    assert.equal(readError(null), null);
});

test('readError keeps a message with no code (an older backend)', () => {
    assert.deepEqual(readError({ message: 'CSRF token invalid or missing.' }), { code: null, message: 'CSRF token invalid or missing.' });
});

// ── kept in sync with the backend ──

test('ErrorCode matches the backend Handlr\\Api\\ErrorCode enum', (t) => {
    const phpPath = fileURLToPath(new URL('../../backend/src/Api/ErrorCode.php', import.meta.url));
    if (!existsSync(phpPath)) {
        t.skip('backend package not next to this one');
        return;
    }

    const php = readFileSync(phpPath, 'utf8');
    const backend = [...php.matchAll(/case\s+\w+\s*=\s*'([A-Z_]+)'\s*;/g)].map((m) => m[1]).sort();
    const frontend = Object.values(ErrorCode).sort();

    assert.ok(backend.length > 0, 'found no cases in ErrorCode.php');
    assert.deepEqual(frontend, backend);
    for (const [key, value] of Object.entries(ErrorCode)) assert.equal(key, value);
});
