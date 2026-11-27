import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const blade = readFileSync(new URL('../../resources/views/filament/navigation/branch.blade.php', import.meta.url), 'utf8');
const source = blade.match(/x-data="([\s\S]*?)"/)?.[1]?.replaceAll('&amp;', '&');
function storage() {
    const values = new Map();
    return { getItem: key => values.get(key) ?? null, setItem: (key, value) => values.set(key, value) };
}
function branch(memory, key, active = false) {
    assert.ok(source);
    const instance = new Function('sessionStorage', `return (${source})`)(memory);
    instance.$el = { dataset: { branchKey: key, active: active ? '1' : '0' } };
    instance.init();
    return instance;
}

test('starts collapsed even on the current page and preserves the users explicit choice', () => {
    const memory = storage();
    const current = branch(memory, 'inicio:user1:login-a:cash-history', true);
    assert.equal(current.open, false);
    current.toggle();
    assert.equal(branch(memory, 'inicio:user1:login-a:cash-history', true).open, true);
    current.toggle();
    assert.equal(branch(memory, 'inicio:user1:login-a:cash-history', true).open, false);
});

test('starts collapsed after a new login by the same cashier or another cashier', () => {
    const memory = storage();
    branch(memory, 'inicio:user1:login-a:settings-cash').toggle();
    assert.equal(branch(memory, 'inicio:user1:login-a:settings-cash').open, true);
    assert.equal(branch(memory, 'inicio:user1:login-b:settings-cash').open, false);
    assert.equal(branch(memory, 'inicio:user2:login-c:settings-cash').open, false);
});

test('restores independent branches without sharing state across panels', () => {
    const memory = storage();
    branch(memory, 'inicio:user1:login-a:settings-cash').toggle();
    assert.equal(branch(memory, 'inicio:user1:login-a:settings-cash').open, true);
    assert.equal(branch(memory, 'inicio:user1:login-a:cash').open, false);
    assert.equal(branch(memory, 'other:user1:login-a:settings-cash').open, false);
});

test('keeps branches usable when browser storage is blocked', () => {
    const blocked = { getItem() { throw Error('blocked'); }, setItem() { throw Error('blocked'); } };
    const current = branch(blocked, 'user:login:cash', true);
    assert.equal(current.open, false);
    assert.doesNotThrow(() => current.toggle());
    assert.equal(current.open, true);
});

test('restores a branch after a click whose Alpine current element is its button', () => {
    const memory = storage();
    const key = 'inicio:user1:login-a:cash';
    const current = branch(memory, key);
    const clickScope = new Proxy(current, {
        get(target, property, receiver) {
            return property === '$el' ? { dataset: {} } : Reflect.get(target, property, receiver);
        },
    });

    clickScope.toggle();

    assert.equal(branch(memory, key).open, true);
    clickScope.toggle();
    assert.equal(branch(memory, key).open, false);
});
