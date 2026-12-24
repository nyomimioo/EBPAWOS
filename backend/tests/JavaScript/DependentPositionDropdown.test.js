import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const scriptPath = resolve(
    dirname(fileURLToPath(import.meta.url)),
    '../../resources/views/requests/_dependent-position-dropdown-script.blade.php'
);

class FakeOption {
    constructor(text, value) {
        this.text = text;
        this.value = String(value);
    }
}

class FakeSelect {
    constructor(dataset = {}) {
        this.dataset = dataset;
        this.options = [];
        this.disabled = false;
        this.listeners = {};
        this._value = '';
    }

    set value(value) {
        const selected = this.options.find((option) => option.value === String(value));
        this._value = selected ? selected.value : '';
    }

    get value() {
        return this._value;
    }

    replaceChildren(...options) {
        this.options = options;
        this._value = options[0]?.value ?? '';
    }

    add(option) {
        this.options.push(option);
    }

    addEventListener(type, listener) {
        this.listeners[type] = listener;
    }

    dispatch(type) {
        return this.listeners[type]?.();
    }
}

async function createHarness() {
    const fetches = [];
    const parentSelect = new FakeSelect();
    parentSelect.replaceChildren(
        new FakeOption('Department A', '10'),
        new FakeOption('Department B', '20')
    );
    parentSelect.value = '10';
    const positionSelect = new FakeSelect({
        parentId: 'requested_department_id',
        statusId: 'position-status',
        retryId: 'position-retry',
        urlTemplate: '/requests/departments/DEPARTMENT_ID/positions',
        selectedValue: '101',
    });
    const status = { textContent: '' };
    const retryButton = { hidden: true, addEventListener() {} };
    let onReady;
    const elements = {
        requested_department_id: parentSelect,
        'position-status': status,
        'position-retry': retryButton,
    };
    const document = {
        addEventListener(type, listener) {
            if (type === 'DOMContentLoaded') onReady = listener;
        },
        getElementById(id) {
            return elements[id];
        },
        querySelectorAll() {
            return [positionSelect];
        },
    };
    const source = await readFile(scriptPath, 'utf8');
    const script = source.match(/<script>\s*([\s\S]*?)\s*<\/script>/)?.[1];
    assert.ok(script, 'The dependent position dropdown script must be present.');

    vm.runInNewContext(script, {
        AbortController,
        Array,
        encodeURIComponent,
        document,
        fetch: (url, options) => new Promise((resolve) => {
            fetches.push({ url, options, resolve });
        }),
        Option: FakeOption,
    });
    onReady();

    return { fetches, parentSelect, positionSelect, status, retryButton };
}

async function resolveFetch(fetch, positions, ok = true) {
    fetch.resolve({
        ok,
        json: async () => positions,
    });
    await new Promise((resolve) => setImmediate(resolve));
}

test('changing department clears the old position and loads only the new department options', async () => {
    const { fetches, parentSelect, positionSelect } = await createHarness();

    assert.equal(fetches[0].url, '/requests/departments/10/positions');
    await resolveFetch(fetches[0], [{ value: '101', label: 'Department A Position' }]);
    assert.equal(positionSelect.value, '101');

    parentSelect.value = '20';
    parentSelect.dispatch('change');

    assert.equal(positionSelect.value, '');
    assert.equal(positionSelect.dataset.selectedValue, '');
    assert.equal(positionSelect.disabled, true);
    assert.deepEqual(positionSelect.options.map((option) => option.value), ['']);
    assert.equal(fetches[1].url, '/requests/departments/20/positions');

    await resolveFetch(fetches[1], [{ value: '201', label: 'Department B Position' }]);

    assert.equal(positionSelect.value, '');
    assert.deepEqual(positionSelect.options.map((option) => option.value), ['', '201']);
    assert.deepEqual(positionSelect.options.map((option) => option.text), [
        'Select an active position',
        'Department B Position',
    ]);
});

test('an empty department response leaves the position selector disabled with a clear message', async () => {
    const { fetches, positionSelect, status } = await createHarness();

    await resolveFetch(fetches[0], []);

    assert.equal(positionSelect.disabled, true);
    assert.equal(positionSelect.options[0].text, 'No active positions available for this department.');
    assert.equal(status.textContent, 'No active positions available for this department.');
});

test('position lookup errors provide a retry control and clear status', async () => {
    const { fetches, positionSelect, status, retryButton } = await createHarness();

    await resolveFetch(fetches[0], [], false);

    assert.equal(positionSelect.disabled, true);
    assert.equal(positionSelect.options[0].text, 'Unable to load positions');
    assert.equal(status.textContent, 'Positions could not be loaded. Please try again.');
    assert.equal(retryButton.hidden, false);
});
