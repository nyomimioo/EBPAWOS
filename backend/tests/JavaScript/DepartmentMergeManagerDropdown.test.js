import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const viewPath = resolve(
    dirname(fileURLToPath(import.meta.url)),
    '../../resources/views/departments/index.blade.php'
);

class FakeOption {
    constructor(value, departmentId = null) {
        this.value = String(value);
        this.dataset = departmentId === null ? {} : { departmentId: String(departmentId) };
        this.hidden = false;
        this.disabled = false;
        this.selected = false;
    }
}

class FakeSelect {
    constructor(options) {
        this.options = options;
        this.value = '';
    }

    set value(value) {
        this._value = String(value);
        this.options.forEach((option) => {
            option.selected = option.value === this._value;
        });
    }

    get value() {
        return this._value;
    }

    querySelectorAll() {
        return this.options.filter((option) => option.dataset.departmentId);
    }
}

function createCheckbox(value, checked) {
    return {
        value: String(value),
        checked,
        listeners: {},
        addEventListener(type, listener) {
            this.listeners[type] = listener;
        },
        dispatch(type) {
            this.listeners[type]?.();
        },
    };
}

async function createHarness() {
    const departments = [
        createCheckbox(10, true),
        createCheckbox(20, false),
    ];
    const primaryManager = new FakeSelect([
        new FakeOption(''),
        new FakeOption(101, 10),
        new FakeOption(201, 20),
    ]);
    const backupManager = new FakeSelect([
        new FakeOption(''),
        new FakeOption(101, 10),
        new FakeOption(201, 20),
    ]);
    const elements = {
        'merge-primary-manager': primaryManager,
        'merge-backup-manager': backupManager,
    };
    const document = {
        querySelectorAll() {
            return departments;
        },
        getElementById(id) {
            return elements[id];
        },
    };
    const source = await readFile(viewPath, 'utf8');
    const script = source.match(
        /<script id="department-merge-manager-dropdown">\s*([\s\S]*?)\s*<\/script>/
    )?.[1];

    assert.ok(script, 'The department manager dropdown script must be present.');
    vm.runInNewContext(script, { Array, Set, String, document });

    return { departments, primaryManager, backupManager };
}

test('manager dropdowns show only managers from selected departments', async () => {
    const { departments, primaryManager, backupManager } = await createHarness();

    assert.equal(primaryManager.options[1].hidden, false);
    assert.equal(primaryManager.options[1].disabled, false);
    assert.equal(primaryManager.options[2].hidden, true);
    assert.equal(primaryManager.options[2].disabled, true);
    assert.equal(backupManager.options[1].hidden, false);
    assert.equal(backupManager.options[2].hidden, true);

    departments[1].checked = true;
    departments[1].dispatch('change');

    assert.equal(primaryManager.options[2].hidden, false);
    assert.equal(primaryManager.options[2].disabled, false);
    assert.equal(backupManager.options[2].hidden, false);
    assert.equal(backupManager.options[2].disabled, false);
});

test('deselecting a department clears a manager selection from that department', async () => {
    const { departments, primaryManager } = await createHarness();

    departments[1].checked = true;
    departments[1].dispatch('change');
    primaryManager.value = '201';
    departments[1].checked = false;
    departments[1].dispatch('change');

    assert.equal(primaryManager.value, '');
    assert.equal(primaryManager.options[2].hidden, true);
    assert.equal(primaryManager.options[2].disabled, true);
});
