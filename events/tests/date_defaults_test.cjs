/** Event date defaults. Derek Keats <derek@dkeats.com> */
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync(require('node:path').join(__dirname, '../resources/editor.js'), 'utf8');
function fixture(end = '', close = '') {
  const field = value => ({value, validity: {valid: true}, listeners: {}, addEventListener(type, fn) { this.listeners[type] = fn; }});
  const fields = {starts_at: field(''), ends_at: field(end), closes_at: field(close)};
  const form = {querySelector: selector => fields[selector.match(/name="([^"]+)"/)?.[1]] || null, querySelectorAll: () => [], addEventListener() {}};
  vm.runInNewContext(source, {document: {querySelector: () => form, querySelectorAll: () => []}, window: {addEventListener() {}}});
  return {fields, start(value) { fields.starts_at.value = value; fields.starts_at.listeners.input(); }};
}
const f = fixture();
f.start('2026-12-20T09:30');
assert.equal(f.fields.ends_at.value, '2026-12-20T12:30');
assert.equal(f.fields.closes_at.value, '2026-12-20T08:30');
f.start('2026-12-31T23:00');
assert.equal(f.fields.ends_at.value, '2027-01-01T02:00');
f.start('2027-01-01T00:30');
assert.equal(f.fields.closes_at.value, '2026-12-31T23:30');
f.fields.ends_at.value = '2027-01-01T15:00';
f.fields.ends_at.listeners.input();
f.start('2027-01-01T10:00');
assert.equal(f.fields.ends_at.value, '2027-01-01T15:00');
assert.equal(f.fields.closes_at.value, '2027-01-01T09:00');
const restored = fixture('2026-12-20T17:00', '2026-12-19T12:00');
restored.start('2026-12-20T10:00');
assert.equal(restored.fields.ends_at.value, '2026-12-20T17:00');
assert.equal(restored.fields.closes_at.value, '2026-12-19T12:00');
f.start('');
assert.equal(f.fields.closes_at.value, '2027-01-01T09:00');
console.log('PASS: three-hour duration, one-hour booking deadline, following start changes, year rollover, manual and restored values preserved.');
