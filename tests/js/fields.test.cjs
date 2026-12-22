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
    props: ['field', 'resourceName', 'resourceId', 'mode', 'showHelpText', 'editMode', 'syncEndpoint'],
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

const ctx = vm.createContext({ window: win, Vue, LaravelNova, LaravelNovaUi, Nova, console, URL, URLSearchParams, globalThis: null });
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

// Like Nova's File field: on mount it puts its own fill() on the field object (the one
// Nova forms call), which appends the chosen file; its component fill() does not.
const FormFileField = {
  props: ['field'],
  mounted() { this.field.fill = (fd) => fd.append(this.field.attribute, 'FILE'); },
  methods: { fill(fd) { fd.append(this.field.attribute, 'WRONG'); } },
  template: '<span class="file" :data-thumb="field.thumbnailUrl" :data-deletable="String(field.deletable)"></span>',
};

// Records what a dependent row field gets: its dependsOn keys and syncEndpoint prop.
const FormDependentField = {
  props: ['field', 'syncEndpoint'],
  template: '<span class="dep" :data-depends="JSON.stringify(field.dependsOn)" :data-endpoint="syncEndpoint"></span>',
};

async function mount(componentName, field, props = {}) {
  const root = win.document.createElement('div'); win.document.body.appendChild(root);
  const app = Vue.createApp({ components: { F: registered[componentName] }, data: () => ({ field }), template: '<F ref="f" :field="field" resource-name="posts" mode="form" :index="0" :resource="{}" resource-id="1" />' });
  app.component('DefaultField', { template: '<div><slot name="field"></slot></div>' });
  app.component('form-text-field', FormTextField);
  app.component('form-boolean-field', FormBooleanField);
  app.component('form-file-field', FormFileField);
  app.component('form-dependent-field', FormDependentField);
  app.component('index-text-field', { props: ['field'], template: '<span class="index">{{ field.value }}</span>' });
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
// Row names use a stable row id ("items[row-3][name]"); "[*]" stands for it.
const norm = (out) => out.filter(([k]) => !k.endsWith('[__origin]')).map(([k, v]) => [k.replace(/\[row-\d+\]/g, '[*]'), v]);
const origins = (out) => out.filter(([k]) => k.endsWith('[__origin]')).map(([, v]) => v);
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
  assert.deepStrictEqual(norm(d1.out).map((x) => String(x[1])), ['a', '0', 'c', '2'], 'submits the remaining rows');
  assert.deepStrictEqual(origins(d1.out), [0, 2], 'with their index in the stored value');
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
  assert.deepStrictEqual(norm(d3.out), [['items[*][name]', 'My default value'], ['items[*][note]', '']], 'untouched new row is submitted');
  assert.deepStrictEqual(origins(d3.out), [], 'an added row has no stored index');

  // #36 workaround: ->default([[], [], []]) on the repeatable opens three empty rows.
  const three = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items', value: [[], [], []],
    fields: [{ attribute: 'name', component: 'text-field' }],
  });
  assert.strictEqual(values(three.root).length, 3, 'three rows');
  const d4 = fd(); three.f.fill(d4);
  assert.deepStrictEqual(norm(d4.out).map((x) => x[0]), ['items[*][name]', 'items[*][name]', 'items[*][name]']);

  // #23: child fields with arrow notation (attributes->name) show their stored value.
  const arrow = await mount('form-nova-json-repeatable-field', {
    attribute: 'emails', validationKey: 'emails',
    value: [{ attributes: { name: 'test', value: 'hola' } }, { 'attributes->name': 'flat' }],
    fields: [{ attribute: 'attributes->name', component: 'text-field' }, { attribute: 'attributes->value', component: 'text-field' }],
  });
  assert.deepStrictEqual(values(arrow.root), ['test', 'hola', 'flat', ''], 'arrow notation resolves nested keys');
  const d5 = fd(); arrow.f.fill(d5);
  assert.deepStrictEqual(norm(d5.out)[0], ['emails[*][attributes->name]', 'test'], 'and submits them back');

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
  assert.deepStrictEqual(norm(d6.out), [['items[*][title]', 'One'], ['items[*][links][*][url]', '/1'], ['items[*][links][*][url]', '/2']]);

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
  assert.deepStrictEqual(norm(d7.out), [['countries[*][country]', 'UA'], ['countries[*][active]', 1]], 'ticked Boolean is submitted');

  // #24: row fields are stacked, full width and compact, so nested rows keep usable inputs.
  const layout = ({ stacked, fullWidth, compact }) => ({ stacked, fullWidth, compact });
  assert.deepStrictEqual(layout(bool.f.rows[0].fields[0]), { stacked: true, fullWidth: true, compact: true });
  assert.deepStrictEqual(layout(arr.f.rows[0]), { stacked: true, fullWidth: true, compact: true });

  // #32: a file field in a row submits through the fill() it put on its field object,
  // also after the rows were re-rendered; a stored row's file shows its preview, and
  // Nova's delete/download (top-level fields only) are turned off in rows.
  const files = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items', value: [{ name: 'a', photo: 'p/a.jpg' }],
    rowOverrides: [{ photo: { thumbnailUrl: '/storage/p/a.jpg', previewUrl: '/storage/p/a.jpg' } }],
    fields: [{ attribute: 'name', component: 'text-field' },
      { attribute: 'photo', component: 'file-field', deletable: true, downloadable: true }],
  });
  const fileSpan = files.root.querySelector('span.file');
  assert.strictEqual(fileSpan.dataset.thumb, '/storage/p/a.jpg', 'stored file preview');
  assert.strictEqual(fileSpan.dataset.deletable, 'false', 'no delete in rows');
  const nameInput = files.root.querySelector('input.child');
  nameInput.value = 'b'; nameInput.dispatchEvent(new win.Event('input')); nameInput.dispatchEvent(new win.Event('change', { bubbles: true }));
  await Vue.nextTick();
  files.f.addRow(); await Vue.nextTick();
  const d8 = fd(); files.f.fill(d8);
  assert.deepStrictEqual(norm(d8.out), [['items[*][name]', 'b'], ['items[*][photo]', 'FILE'], ['items[*][name]', ''], ['items[*][photo]', 'FILE']], 'file fields fill through field.fill');
  assert.deepStrictEqual(origins(d8.out), [0], 'stored row keeps its index');

  // #19: a row field depending on a field of its own row listens to it under its form
  // name in that row, and syncs through the package's route.
  const dep = await mount('form-nova-json-repeatable-field', {
    attribute: 'countries', validationKey: 'countries', value: [{ country: 'UA' }, { country: 'PL' }],
    fields: [{ attribute: 'country', component: 'text-field' },
      { attribute: 'city', component: 'dependent-field', dependsOn: { country: null } }],
  });
  const deps = [...dep.root.querySelectorAll('span.dep')];
  const cityNames = [...dep.root.querySelectorAll('input.child')].map((i) => i.dataset.attr);
  assert.deepStrictEqual(deps.map((d) => Object.keys(JSON.parse(d.dataset.depends))), cityNames.map((n) => [n]), 'dependsOn names the same row');
  const endpoint = new URL(deps[1].dataset.endpoint, 'http://x');
  assert.strictEqual(endpoint.pathname, '/nova-vendor/stepanenko3/nova-json/posts/sync/1');
  assert.deepStrictEqual(Object.fromEntries(endpoint.searchParams), {
    jsonPath: '["countries"]', jsonField: 'city', jsonRow: cityNames[1].replace('[country]', ''),
    jsonValidationKey: 'countries.' + cityNames[1].match(/\[(row-\d+)\]/)[1] + '.city',
  });
  dep.root.querySelectorAll('button.del')[0].click(); await Vue.nextTick();
  assert.strictEqual(dep.root.querySelector('span.dep').dataset.depends, deps[1].dataset.depends, 'names stay after deleting a row above');

  // A repeatable nested in a row knows the path of repeatables to its definition.
  assert.deepStrictEqual([...nested.f.rows[0].fields[1].jsonPath], ['items', 'links']);

  // #13: ->table() shows the rows as a table: a header per field, no labels in cells.
  const table = await mount('form-nova-json-repeatable-field', {
    attribute: 'items', validationKey: 'items', table: true, value: [{ name: 'a', qty: 1 }, { name: 'b', qty: 2 }],
    fields: [{ attribute: 'name', name: 'Name', component: 'text-field' }, { attribute: 'qty', name: 'Qty', component: 'text-field' }],
  });
  assert.deepStrictEqual([...table.root.querySelectorAll('thead th')].map((th) => th.textContent.trim()), ['Name', 'Qty', '']);
  assert.deepStrictEqual([...table.root.querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('input.child')].map((i) => i.value)), [['a', '1'], ['b', '2']]);
  assert.strictEqual(table.f.rows[0].fields[0].withLabel, false, 'cells have no label');
  assert.strictEqual(table.root.querySelectorAll('tbody button.del').length, 2);
  const detTable = await mount('detail-nova-json-repeatable-field', {
    attribute: 'items', table: true, value: [{ name: 'a', qty: 1 }],
    fields: [{ attribute: 'name', name: 'Name', component: 'text-field' }, { attribute: 'qty', name: 'Qty', component: 'text-field' }],
  });
  assert.deepStrictEqual([...detTable.root.querySelectorAll('tbody span.index')].map((x) => x.textContent), ['a', '1'], 'detail table uses index cells');

  console.log('OK: bundle registers 6 components; JsonArray/JsonRepeatable add/delete/fill, defaults, arrow keys, readonly, nesting, detail, files, dependsOn and table behave');
})().catch((e) => { console.error('FAIL:', e.message); process.exit(1); });
