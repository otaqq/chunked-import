import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mount, run, step } from '../src/progress.js';

const state = (phase, position, running) => ({ phase, position, total: 250, running });
const ok = (body) => ({ ok: true, status: 200, text: async () => (typeof body === 'string' ? body : JSON.stringify(body)) });
const error = (status) => ({ ok: false, status });

/** Answers in order; an Error is thrown like a lost connection */
function server(...answers) {
    const waits = [];
    const calls = [];
    return {
        waits,
        calls,
        wait: async (ms) => waits.push(ms),
        fetch: async (url, init) => {
            calls.push([url, init]);
            const answer = answers.shift();
            if (answer instanceof Error) throw answer;
            return answer;
        },
    };
}

test('a step is a POST with the CSRF token', async () => {
    const io = server(ok(state('checking', 100, true)));
    assert.deepEqual(await step('/step', 'abc', io), state('checking', 100, true));
    const [url, init] = io.calls[0];
    assert.equal(url, '/step');
    assert.equal(init.method, 'POST');
    assert.equal(init.headers['X-CSRF-TOKEN'], 'abc');
});

test('lost connections, 5xx, 408 and 429 are retried', async () => {
    for (const failure of [new TypeError('network'), error(502), error(408), error(429)]) {
        const io = server(failure, failure, ok(state('saving', 100, true)));
        assert.equal((await step('/step', '', io)).position, 100);
        assert.deepEqual(io.waits, [0, 2000, 5000]);
    }
});

test('a body cut halfway is retried', async () => {
    const cut = { ok: true, status: 200, text: async () => Promise.reject(new TypeError('terminated')) };
    assert.equal((await step('/step', '', server(cut, ok(state('saving', 100, true))))).position, 100);
});

test('gives up after three tries', async () => {
    const io = server(error(500), error(500), error(500));
    assert.equal(await step('/step', '', io), null);
    assert.equal(io.calls.length, 3);
});

test('other 4xx and answers that are not a state are not retried', async () => {
    for (const answer of [error(410), error(419), ok('<html></html>'), ok('null'), ok({})]) {
        const io = server(answer);
        assert.equal(await step('/step', '', io), false);
        assert.equal(io.calls.length, 1);
    }
});

test('runs until the phase ends', async () => {
    const seen = [];
    const io = server(ok(state('checking', 200, true)), ok(state('checked', 250, false)));
    const result = await run(state('checking', 100, true), { url: '/step', onState: (value) => seen.push(value.position), ...io });
    assert.equal(result, 'next');
    assert.deepEqual(seen, [200, 250]);
});

test('completes when every row is saved, also when it already was', async () => {
    assert.equal(await run(state('saving', 200, true), { url: '/step', ...server(ok(state('saved', 250, false))) }), 'complete');
    assert.equal(await run(state('saved', 250, false), { url: '/step', ...server() }), 'complete');
});

test('an import that is gone opens the next page, but only after a step has worked', async () => {
    assert.equal(await run(state('saving', 0, true), { url: '/step', ...server(ok(state('saving', 100, true)), error(410)) }), 'next');
    assert.equal(await run(state('saving', 0, true), { url: '/step', ...server(error(404)) }), 'interrupted');
});

function element(initial) {
    const parts = {};
    for (const name of ['label', 'count', 'bar', 'running', 'interrupted', 'resume', 'complete']) {
        parts[name] = { hidden: false, submitted: 0, submit() { this.submitted += 1; }, addEventListener(_, listener) { this.click = listener; } };
    }
    const opened = [];
    return {
        parts,
        opened,
        dataset: { ciProgress: JSON.stringify({ step: '/step', next: '/next', csrf: '', state: initial, labels: { saving: 'Saving', saved: 'Saved' }, count: ':position / :total' }) },
        querySelector: (selector) => parts[selector.match(/data-ci-(\w+)/)[1]],
        ownerDocument: { documentElement: { lang: 'en' }, defaultView: { location: { replace: (url) => opened.push(url) } } },
    };
}

test('the element shows the progress and submits the form at the end', async () => {
    const root = element(state('saving', 100, true));
    await mount(root, server(ok({ phase: 'saved', position: 1250, total: 1250, running: false })));
    assert.equal(root.parts.label.textContent, 'Saved');
    assert.equal(root.parts.count.textContent, '1,250 / 1,250');
    assert.equal(root.parts.bar.value, 1250);
    assert.equal(root.parts.complete.submitted, 1);
    assert.deepEqual(root.opened, []);
});

test('the element can be resumed after an interruption', async () => {
    const root = element(state('saving', 100, true));
    await mount(root, server(ok(state('saving', 200, true)), error(502), error(502), error(502), ok(state('saved', 250, false))));
    assert.equal(root.parts.interrupted.hidden, false);
    assert.equal(root.parts.running.hidden, true);
    assert.equal(root.parts.complete.submitted, 0);
    await root.parts.resume.click();
    assert.equal(root.parts.interrupted.hidden, true);
    assert.equal(root.parts.complete.submitted, 1);
});

test('the element opens the next page when a phase ends', async () => {
    const root = element(state('checking', 200, true));
    await mount(root, server(ok(state('failed', 250, false))));
    assert.deepEqual(root.opened, ['/next']);
});
