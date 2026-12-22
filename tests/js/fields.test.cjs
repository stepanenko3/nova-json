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
  computed: { readonly() { return !!this.field.readonly; } },
  data() { return { value: this.field.value }; },
  methods: { fill(fd) { fd.append(this.field.attribute, this.value); } },
  template: '<input class="child" :data-attr="field.attribute" :readonly="readonly" :value="value" @input="value = $event.target.value; $emit(\'change\')">',
};

// Like Nova's Boolean: its Checkbox toggles the value with no native "change" event,
// so the repeatable's @change never records the key in the row.
const FormBooleanField = {
  props: ['field'],
  data() { return { value: !!this.field.value }; },
  methods: { fill(fd) { fd.append(this.field.attribute, +this.value); } },
  template: '<span class="bool" @click="value = !value"></span>',
};

async function mount(componentName, field, props = {}) {
  const root = win.document.createElement('div'); win.document.body.appendChild(root);
  const app = Vue.createApp({ components: { F: registered[componentName] }, data: () => ({ field }), template: '<F ref="f" :field="field" resource-name="posts" mode="form" :index="0" :resource="{}" resource-id="1" />' });
  app.component('DefaultField', { template: '<div><slot name="field"></slot></div>' });
  app.component('form-text-field', FormTextField);
  app.component('form-boolean-field', FormBooleanField);
  app.component('form-nova-json-repeatable-field', registered['form-nova-json-repeatable-field']);
  app.component('form-nova-json-array-field', registered['form-nova-json-array-field']);
  app.component('PanelItem', { props: ['field'], template: '<div><slot name="value"></slot></div>' });
  app.component('detail-text-field', { props: ['field'], template: '<span class="detail">{{ field.value }}</span>' });
  const vmRoot = app.mount(root);
  await Vue.nextTick();
  return { root, f: vmRoot.$refs.f };
}
const values = (root) => [...root.querySelectorAll('input.child')].map((i) => i.value);
const addRowLinks = (root) => [...root.querySelectorAll('div.border-dashed')].filter((d) => d.textContent.trim() === 'Add Row');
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

  // #35: a new row starts with each child field's default() (sent as rowDefault), and
  // fields the user did not touch are still submitted (fill used to walk the row's own
  // keys, so an untouched new row sent nothing).
  const def = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items', value: [],
    fields: [{ attribute: 'name', component: 'text-field', rowDefault: 'My default value' },
      { attribute: 'note', component: 'text-field', rowDefault: null }],
  });
  def.f.addRow(); await Vue.nextTick();
  assert.deepStrictEqual(values(def.root), ['My default value', ''], 'new row shows the defaults');
  const d3 = fd(); def.f.fill(d3);
  assert.deepStrictEqual(d3.out, [['items[0][name]', 'My default value'], ['items[0][note]', '']], 'untouched new row is submitted');

  // #36 workaround: ->default([[], [], []]) on the repeatable opens three empty rows.
  const three = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items', value: [[], [], []],
    fields: [{ attribute: 'name', component: 'text-field' }],
  });
  assert.strictEqual(values(three.root).length, 3, 'three rows');
  const d4 = fd(); three.f.fill(d4);
  assert.deepStrictEqual(d4.out.map((x) => x[0]), ['items[0][name]', 'items[1][name]', 'items[2][name]']);

  // #23: child fields with arrow notation (attributes->name) show their stored value.
  const arrow = await mount('form-nova-json-repeatable-field', {
    attribute: 'emails', validationKey: 'emails',
    value: [{ attributes: { name: 'test', value: 'hola' } }, { 'attributes->name': 'flat' }],
    fields: [{ attribute: 'attributes->name', component: 'text-field' }, { attribute: 'attributes->value', component: 'text-field' }],
  });
  assert.deepStrictEqual(values(arrow.root), ['test', 'hola', 'flat', ''], 'arrow notation resolves nested keys');
  const d5 = fd(); arrow.f.fill(d5);
  assert.deepStrictEqual(d5.out[0], ['emails[0][attributes->name]', 'test'], 'and submits them back');

  // #22: a readonly repeatable / array hides "Add Row" and the delete buttons and makes
  // its rows' fields readonly.
  const ro = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items', readonly: true, value: [{ name: 'a' }],
    fields: [{ attribute: 'name', component: 'text-field' }],
  });
  assert.strictEqual(ro.root.querySelectorAll('button.del').length, 0, 'no delete button');
  assert.strictEqual(addRowLinks(ro.root).length, 0, 'no Add Row');
  assert.ok(ro.root.querySelector('input.child').readOnly, 'row fields are readonly');
  const roArr = await mount('form-nova-json-array-field', {
    attribute: 'tags', validationKey: 'tags', readonly: true, value: ['x'],
    field: { attribute: 'tag', component: 'text-field' },
  });
  assert.strictEqual(roArr.root.querySelectorAll('button.del').length, 0);
  assert.strictEqual(addRowLinks(roArr.root).length, 0);
  assert.ok(roArr.root.querySelector('input.child').readOnly);
  assert.strictEqual(addRowLinks(rep.root).length, 1, 'editable field still has Add Row');

  // JsonArray: a new value starts with the field's default.
  const arrDef = await mount('form-nova-json-array-field', {
    attribute: 'tags', validationKey: 'tags', value: [],
    field: { attribute: 'tag', component: 'text-field', rowDefault: 'new' },
  });
  arrDef.f.addRow(); await Vue.nextTick();
  assert.deepStrictEqual(values(arrDef.root), ['new']);

  // PR #27: a JsonRepeatable nested in a JsonRepeatable renders and submits its rows
  // under the outer row's name.
  const nested = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items',
    value: [{ title: 'One', links: [{ url: '/1' }, { url: '/2' }] }],
    fields: [{ attribute: 'title', component: 'text-field' },
      { attribute: 'links', validationKey: 'links', component: 'nova-json-repeatable-field', fields: [{ attribute: 'url', component: 'text-field' }] }],
  });
  assert.deepStrictEqual(values(nested.root), ['One', '/1', '/2']);
  const d6 = fd(); nested.f.fill(d6);
  assert.deepStrictEqual(d6.out, [['items[0][title]', 'One'], ['items[0][links][0][url]', '/1'], ['items[0][links][1][url]', '/2']]);

  // Detail view resolves arrow notation too.
  const det = await mount('detail-nova-json-repeatable-field', {
    attribute: 'emails', value: [{ attributes: { name: 'test' } }],
    fields: [{ attribute: 'attributes->name', component: 'text-field' }],
  });
  assert.deepStrictEqual([...det.root.querySelectorAll('span.detail')].map((s) => s.textContent), ['test']);

  // Reported on Nova 5.12.3: a Boolean ticked in a row was not saved, because fill()
  // only walked the row's own keys and the checkbox never added "active".
  const bool = await mount('form-nova-json-repeatable-field', {
    attribute: 'countries', validationKey: 'countries', value: [{ country: 'UA' }],
    fields: [{ attribute: 'country', component: 'text-field' }, { attribute: 'active', component: 'boolean-field' }],
  });
  bool.root.querySelector('span.bool').click(); await Vue.nextTick();
  const d7 = fd(); bool.f.fill(d7);
  assert.deepStrictEqual(d7.out, [['countries[0][country]', 'UA'], ['countries[0][active]', 1]], 'ticked Boolean is submitted');

  // #24: row fields are stacked, full width and compact, so nested rows keep usable inputs.
  const layout = ({ stacked, fullWidth, compact }) => ({ stacked, fullWidth, compact });
  assert.deepStrictEqual(layout(bool.f.rows[0].fields[0]), { stacked: true, fullWidth: true, compact: true });
  assert.deepStrictEqual(layout(arr.f.rows[0]), { stacked: true, fullWidth: true, compact: true });

  console.log('OK: bundle registers 6 components; JsonArray/JsonRepeatable add/delete/fill, defaults, arrow keys, readonly, nesting and detail behave');
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
