import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

// The barrel promises "import me and nothing happens". This walks every module
// it reaches through relative imports and fails on a top-level statement that
// does something: adds a listener, touches document/window, calls a function,
// or imports a module only for its side effects.
//
// lib/htmx.js is allowed: it shares one HTMX instance on window.htmx, and HTMX
// is a peer dependency the runtime can't work without.

const SRC = resolve(dirname(fileURLToPath(import.meta.url)), '../src');
const ALLOWED = new Set([resolve(SRC, 'lib/htmx.js')]);

function relativeImports(code) {
    return [...code.matchAll(/^(?:import|export)[^'"\n]*?(?:from\s*)?['"](\.{1,2}\/[^'"]+)['"]/gm)].map((m) => m[1]);
}

function reachable(entry) {
    const seen = new Set();
    const queue = [entry];
    while (queue.length) {
        const file = queue.pop();
        if (seen.has(file) || !existsSync(file)) continue;
        seen.add(file);
        for (const spec of relativeImports(readFileSync(file, 'utf8'))) {
            queue.push(resolve(dirname(file), spec));
        }
    }
    return [...seen];
}

const SIDE_EFFECT = [
    { re: /^(document|window|globalThis)\b/, why: 'touches document/window at import' },
    { re: /^import\s+['"]/, why: 'imports a module only for its side effects' },
    { re: /^[A-Za-z_$][\w$.]*\s*\(/, why: 'calls a function at import' },
];

test('importing the barrel has no side effects', () => {
    const files = reachable(resolve(SRC, 'index.js'));
    assert.ok(files.length > 10, `expected to walk the barrel's modules, found ${files.length}`);

    const problems = [];
    for (const file of files) {
        if (ALLOWED.has(file)) continue;
        readFileSync(file, 'utf8').split('\n').forEach((line, i) => {
            for (const { re, why } of SIDE_EFFECT) {
                if (re.test(line)) problems.push(`${file.slice(SRC.length + 1)}:${i + 1} ${why}: ${line.trim()}`);
            }
        });
    }

    assert.deepEqual(problems, []);
});
