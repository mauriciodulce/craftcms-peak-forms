import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
   addField,
   canMove,
   describePosition,
   moveField,
   placeBeside,
   placeInNewRow,
   removeField,
   toHandle,
   uniqueHandle,
   updateField,
} from '../../resources/js/layout.js';

function state(...rows) {
   const fields = Object.fromEntries(rows.flat().map((uid) => [uid, { type: 'text', handle: uid, name: uid }]));

   return { fields, layout: rows };
}

test('makes a handle from a label', () => {
   assert.equal(toHandle('Full name'), 'fullName');
   assert.equal(toHandle('Teléfono (móvil)'), 'telefonoMovil');
   assert.equal(toHandle('2nd phone'), 'field2ndPhone');
   assert.equal(toHandle('¿?'), 'field');
});

test('makes a handle unique without regard to case', () => {
   const form = { fields: { a: { handle: 'Email' }, b: { handle: 'email2' } }, layout: [] };

   assert.equal(uniqueHandle(form, 'email'), 'email3');
   assert.equal(uniqueHandle(form, 'email', 'a'), 'email');
});

test('adds, updates and removes a field', () => {
   const added = addField(state(['a']), 'b', 'email', 'Email');
   assert.deepEqual(added.layout, [['a'], ['b']]);
   assert.deepEqual(added.fields.b, { type: 'email', handle: 'email', name: 'Email', required: false });

   assert.equal(updateField(added, 'b', { name: 'Mail' }).fields.b.name, 'Mail');

   const removed = removeField(added, 'a');
   assert.deepEqual(removed.layout, [['b']]);
   assert.deepEqual(Object.keys(removed.fields), ['b']);
});

test('drops a field in a new row', () => {
   assert.deepEqual(placeInNewRow(state(['a'], ['b'], ['c']), 'a', 3).layout, [['b'], ['c'], ['a']]);
   assert.deepEqual(placeInNewRow(state(['a', 'b'], ['c']), 'b', 0).layout, [['b'], ['a'], ['c']]);
   assert.deepEqual(placeInNewRow(state(['a'], ['b']), 'a', 1).layout, [['a'], ['b']]);
});

test('drops a field beside another one', () => {
   assert.deepEqual(placeBeside(state(['a'], ['b']), 'b', 'a', 'before').layout, [['b', 'a']]);
   assert.deepEqual(placeBeside(state(['a', 'b', 'c']), 'a', 'c', 'after').layout, [['b', 'c', 'a']]);
});

test('never puts more than four fields in a row', () => {
   const full = state(['a', 'b', 'c', 'd'], ['e']);

   assert.equal(placeBeside(full, 'e', 'a', 'after'), full);
   assert.equal(canMove(full, 'e', 'left'), false);
   assert.deepEqual(placeBeside(full, 'a', 'd', 'after').layout[0], ['b', 'c', 'd', 'a']);
});

test('moves a field that is alone in its row', () => {
   const form = state(['a'], ['b'], ['c']);

   assert.deepEqual(moveField(form, 'b', 'up').layout, [['b'], ['a'], ['c']]);
   assert.deepEqual(moveField(form, 'b', 'down').layout, [['a'], ['c'], ['b']]);
   assert.deepEqual(moveField(form, 'b', 'left').layout, [['a', 'b'], ['c']]);
   assert.deepEqual(moveField(form, 'b', 'right').layout, [['a'], ['b', 'c']]);
});

test('moves a field that shares its row', () => {
   const form = state(['a', 'b', 'c']);

   assert.deepEqual(moveField(form, 'b', 'left').layout, [['b', 'a', 'c']]);
   assert.deepEqual(moveField(form, 'b', 'right').layout, [['a', 'c', 'b']]);
   assert.deepEqual(moveField(form, 'b', 'up').layout, [['b'], ['a', 'c']]);
   assert.deepEqual(moveField(form, 'b', 'down').layout, [['a', 'c'], ['b']]);
});

test('stops at the edges', () => {
   const form = state(['a'], ['b', 'c']);

   assert.equal(canMove(form, 'a', 'up'), false);
   assert.equal(canMove(form, 'a', 'left'), false);
   assert.equal(canMove(form, 'b', 'left'), false);
   assert.equal(canMove(form, 'c', 'right'), false);
   assert.equal(canMove(form, 'c', 'down'), true);
});

test('describes where a field is', () => {
   assert.equal(describePosition(state(['a'], ['b', 'c']), 'c'), 'row 2 of 2, position 2 of 2');
});
