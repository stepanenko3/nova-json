// Runs dist/js/field.js with real Vue 3 and minimal stand-ins for the globals Nova 5
// provides (LaravelNova, LaravelNovaUi, Nova). Usage: npm test (after npm run build).
const { JSDOM } = require('jsdom');
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

const dom = new JSDOM('<!doctype html><div id="app"></div>', { runScripts: 'outside-only' });
const win = dom.window;
global.window = win; global.document = win.document; global.navigator = win.navigator;
global.Element = win.Element; global.SVGElement = win.SVGElement; global.HTMLElement = win.HTMLElement;
const Vue = require('vue/dist/vue.cjs.js');

// --- stand-ins for window.LaravelNova / LaravelNovaUi (only what nova-json uses)
const LaravelNova = {
  mapProps: (names) => Object.fromEntries(names.map((n) => [n, {}])),
  HandlesValidationErrors: { props: { errors: { default: () => ({}) } } },
  DependentFormField: {
    props: ['field', 'resourceName', 'resourceId', 'mode', 'showHelpText', 'editMode'],
    emits: ['field-changed', 'file-upload-started', 'file-upload-finished'],
    data() { return { value: null, emitted: [] }; },
    created() { this.value = this.field.value; },
    computed: { currentField() { return this.field; }, fullWidthContent() { return false; } },
    methods: { emitFieldValueChange(attribute, value) { this.emitted.push([attribute, JSON.parse(JSON.stringify(value))]); } },
  },
};
const LaravelNovaUi = {
  Icon: { props: ['name'], template: '<i></i>' },
  Button: { inheritAttrs: false, emits: ['click'], template: '<button type="button" class="del" @click="$emit(\'click\')"></button>' },
};
const registered = {};
const Nova = { booting(cb) { cb({ component: (n, c) => (registered[n] = c) }, {}); } };

const ctx = vm.createContext({ window: win, Vue, LaravelNova, LaravelNovaUi, Nova, console, globalThis: null });
ctx.globalThis = ctx; ctx.self = ctx;
vm.runInContext(fs.readFileSync(process.argv[2] || require('path').join(__dirname, '../../dist/js/field.js'), 'utf8'), ctx);

const expected = ['index-nova-json-array-field', 'detail-nova-json-array-field', 'form-nova-json-array-field',
  'index-nova-json-repeatable-field', 'detail-nova-json-repeatable-field', 'form-nova-json-repeatable-field'];
assert.deepStrictEqual(Object.keys(registered).sort(), expected.sort());

// Child field stand-in: like Nova form fields, copies field.value into local state on mount.
const FormTextField = {
  props: ['field'], emits: ['change'],
  data() { return { value: this.field.value }; },
  methods: { fill(fd) { fd.append(this.field.attribute, this.value); } },
  template: '<input class="child" :data-attr="field.attribute" :value="value" @input="value = $event.target.value; $emit(\'change\')">',
};

async function mount(componentName, field) {
  const root = win.document.createElement('div'); win.document.body.appendChild(root);
  const app = Vue.createApp({ components: { F: registered[componentName] }, data: () => ({ field }), template: '<F ref="f" :field="field" resource-name="posts" mode="form" />' });
  app.component('DefaultField', { template: '<div><slot name="field"></slot></div>' });
  app.component('form-text-field', FormTextField);
  const vmRoot = app.mount(root);
  await Vue.nextTick();
  return { root, f: vmRoot.$refs.f };
}
const values = (root) => [...root.querySelectorAll('input.child')].map((i) => i.value);
const fd = () => { const out = []; return { append: (k, v) => out.push([k, v]), out }; };

(async () => {
  // JsonRepeatable: delete the middle row and check the right row disappears.
  const rep = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items',
    value: [{ name: 'a', qty: 0 }, { name: 'b', qty: 1 }, { name: 'c', qty: 2 }],
    fields: [{ attribute: 'name', component: 'text-field' }, { attribute: 'qty', component: 'text-field' }],
  });
  assert.deepStrictEqual(values(rep.root), ['a', '0', 'b', '1', 'c', '2'], 'renders rows; 0 is kept, not turned into ""');
  rep.root.querySelectorAll('button.del')[1].click(); await Vue.nextTick();
  assert.deepStrictEqual(values(rep.root), ['a', '0', 'c', '2'], 'middle row removed');
  const d1 = fd(); rep.f.fill(d1);
  assert.deepStrictEqual(d1.out.map((x) => String(x[1])), ['a', '0', 'c', '2'], 'submits the remaining rows');
  rep.f.addRow(); await Vue.nextTick();
  assert.strictEqual(values(rep.root).length, 6, 'row added');

  // JsonArray: same check.
  const arr = await mount('form-nova-json-array-field', {
    attribute: 'tags', validationKey: 'tags', value: ['x', 'y', 'z'],
    field: { attribute: 'tag', component: 'text-field' },
  });
  assert.deepStrictEqual(values(arr.root), ['x', 'y', 'z']);
  arr.root.querySelectorAll('button.del')[1].click(); await Vue.nextTick();
  assert.deepStrictEqual(values(arr.root), ['x', 'z'], 'middle row removed');
  const d2 = fd(); arr.f.fill(d2);
  assert.deepStrictEqual(d2.out.map((x) => String(x[1])), ['x', 'z']);

  console.log('OK: bundle registers 6 components; JsonArray/JsonRepeatable add/delete/fill behave');
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
