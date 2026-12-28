const DELAYS = [0, 2000, 5000];

// Client errors that can pass on their own: timeout, too many requests
const TEMPORARY = [408, 429];

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * POST one step, retrying failures that can pass on their own. Sending a step again is safe: the server continues from the
 * position it has committed.
 * Returns the new state, false when trying again is pointless (expired, logged out), or null when every try failed.
 */
export async function step(url, csrf, { fetch = globalThis.fetch, wait = sleep } = {}) {
    for (const delay of DELAYS) {
        await wait(delay);
        try {
            const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
            if (response.ok) {
                return parse(await response.text());
            }
            if (response.status < 500 && !TEMPORARY.includes(response.status)) {
                return false;
            }
        } catch {
            // The connection was lost
        }
    }
    return null;
}

/**
 * Step until the phase ends. onState receives every new state.
 * Resolves to 'complete' (every row is saved), 'next' (the page to open knows what to show) or 'interrupted' (can be resumed).
 */
export async function run(state, { url, csrf, onState = () => {}, ...io }) {
    let answered = false;
    while (state.running) {
        const result = await step(url, csrf, io);
        if (!result) {
            // The next page may be this one, so a step that never works must not reload it forever
            return result === false && answered ? 'next' : 'interrupted';
        }
        answered = true;
        state = result;
        onState(state);
    }
    return state.phase === 'saved' ? 'complete' : 'next';
}

/**
 * Connect a progress element: data-ci-progress holds the settings as JSON, the other data-ci-* attributes mark its parts.
 */
export function mount(root, io = {}) {
    const { step: url, next, csrf, state: initial, labels, count } = JSON.parse(root.dataset.ciProgress);
    const part = (name) => root.querySelector(`[data-ci-${name}]`);
    const number = new Intl.NumberFormat(root.ownerDocument.documentElement.lang || undefined);
    let state = initial;

    const show = () => {
        part('label').textContent = labels[state.phase];
        part('count').textContent = count.replace(':position', number.format(state.position)).replace(':total', number.format(state.total));
        part('bar').max = Math.max(1, state.total);
        part('bar').value = state.position;
    };
    const interrupted = (value) => {
        part('interrupted').hidden = !value;
        part('running').hidden = value;
    };
    const start = async () => {
        interrupted(false);
        const result = await run(state, {
            url,
            csrf,
            onState: (value) => {
                state = value;
                show();
            },
            ...io,
        });
        if (result === 'complete') {
            part('complete').submit();
        } else if (result === 'next') {
            root.ownerDocument.defaultView.location.replace(next);
        } else {
            interrupted(true);
        }
    };

    part('resume').addEventListener('click', start);
    show();
    return start();
}

function parse(text) {
    try {
        const state = JSON.parse(text);
        return typeof state?.running === 'boolean' ? state : false;
    } catch {
        // Not a step response, e.g. the login page after a redirect
        return false;
    }
}
