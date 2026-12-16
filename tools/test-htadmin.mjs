import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '..');
const htadminCode = fs.readFileSync(path.join(rootDir, 'link/htadmin.js'), 'utf8');
const indexCode = fs.readFileSync(path.join(rootDir, 'link/index.js'), 'utf8');

class FakeClassList {
  constructor(el) {
    this.el = el;
  }
  _list() {
    return (this.el.className || '').split(/\s+/).filter(Boolean);
  }
  contains(cls) {
    return this._list().includes(cls);
  }
  add(...clss) {
    const set = new Set(this._list());
    for (const c of clss) set.add(c);
    this.el.className = Array.from(set).join(' ');
  }
  remove(...clss) {
    const rm = new Set(clss);
    this.el.className = this._list().filter((c) => !rm.has(c)).join(' ');
  }
  toggle(cls, force) {
    const has = this.contains(cls);
    const shouldAdd = force !== undefined ? Boolean(force) : !has;
    if (shouldAdd) this.add(cls);
    else this.remove(cls);
    return shouldAdd;
  }
}

class FakeElement {
  constructor(tagName, attrs = {}) {
    this.tagName = tagName.toUpperCase();
    this.nodeName = this.tagName;
    this.attrs = {};
    this.children = [];
    this.parentElement = null;
    this.style = {};
    this.listeners = Object.create(null);
    this._textContent = '';
    this._value = '';
    this._checked = false;
    this.disabled = false;
    this.hidden = false;
    this.className = '';
    this.classList = new FakeClassList(this);
    this.dataset = {};
    for (const [k, v] of Object.entries(attrs)) {
      this.setAttribute(k, v);
    }
  }
  setAttribute(k, v) {
    const val = String(v);
    this.attrs[k] = val;
    if (k === 'class') this.className = val;
    else if (k === 'id') this.id = val;
    else if (k === 'name') this.name = val;
    else if (k === 'type') this.type = val;
    else if (k === 'action') this.action = val;
    else if (k === 'value') this._value = val;
    else if (k.startsWith('data-')) {
      const camel = k.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase());
      this.dataset[camel] = val;
    }
  }
  getAttribute(k) {
    if (k === 'class') return this.className;
    if (k === 'id' && this.id !== undefined) return this.id;
    if (k === 'name' && this.name !== undefined) return this.name;
    if (k === 'action' && this.action !== undefined) return this.action;
    if (k === 'value' && this._value !== undefined && this.attrs.value === undefined) return this._value;
    return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null;
  }
  hasAttribute(k) {
    return this.getAttribute(k) !== null;
  }
  get value() {
    return this._value;
  }
  set value(v) {
    this._value = String(v);
  }
  get checked() {
    return this._checked;
  }
  set checked(v) {
    this._checked = Boolean(v);
  }
  get textContent() {
    return this._textContent;
  }
  set textContent(v) {
    this._textContent = String(v);
  }
  get innerHTML() {
    return this._innerHTML || '';
  }
  set innerHTML(html) {
    this._innerHTML = String(html);
    this.children = [];
    // Minimal parser for ht-dirty-bar template
    if (this._innerHTML.includes('ht-dirty-text')) {
      const span = new FakeElement('span', { class: 'ht-dirty-text' });
      const b1 = new FakeElement('button', { type: 'button', class: 'ht-dirty-save' });
      const b2 = new FakeElement('button', { type: 'button', class: 'ht-dirty-discard' });
      this.appendChild(span);
      this.appendChild(b1);
      this.appendChild(b2);
    }
  }
  appendChild(child) {
    child.parentElement = this;
    this.children.push(child);
    return child;
  }
  prepend(child) {
    child.parentElement = this;
    this.children.unshift(child);
    return child;
  }
  remove() {
    if (this.parentElement) {
      this.parentElement.children = this.parentElement.children.filter((c) => c !== this);
      this.parentElement = null;
    }
  }
  addEventListener(type, fn) {
    if (!this.listeners[type]) this.listeners[type] = [];
    this.listeners[type].push(fn);
  }
  scrollIntoView() {}
  dispatchEvent(ev) {
    ev.target = ev.target || this;
    let cur = this;
    while (cur) {
      ev.currentTarget = cur;
      const list = cur.listeners[ev.type] || [];
      for (const fn of list) {
        fn.call(cur, ev);
      }
      if (!ev.bubbles) break;
      cur = cur.parentElement;
    }
    if (ev.bubbles && this._ownerWindow && this._ownerWindow.document) {
      this._ownerWindow.document.dispatchEvent(ev);
    }
    return true;
  }
  click() {
    if (this.getAttribute('onclick')) {
      const m = /httab\(event,\s*['"]([^'"]+)['"]\)/.exec(this.getAttribute('onclick'));
      if (m && this._ownerWindow && typeof this._ownerWindow.httab === 'function') {
        this._ownerWindow.httab({ currentTarget: this }, m[1]);
      }
    }
    this.dispatchEvent({ type: 'click', bubbles: true, preventDefault() {}, stopPropagation() {} });
  }
  closest(selector) {
    let cur = this;
    while (cur) {
      if (matchesSimpleSelector(cur, selector)) return cur;
      cur = cur.parentElement;
    }
    return null;
  }
  querySelectorAll(selector) {
    const out = [];
    const parts = selector.split(',').map((s) => s.trim()).filter(Boolean);
    const walk = (node) => {
      for (const child of node.children) {
        if (parts.some((p) => matchesSelector(child, p))) out.push(child);
        walk(child);
      }
    };
    walk(this);
    return out;
  }
  querySelector(selector) {
    return this.querySelectorAll(selector)[0] || null;
  }
}

function matchesSimpleSelector(el, sel) {
  if (!el || el.tagName === undefined) return false;
  let s = sel.trim();
  // Tag prefix
  const tagMatch = /^([a-zA-Z0-9_-]+)/.exec(s);
  if (tagMatch && !s.startsWith('.') && !s.startsWith('#') && !s.startsWith('[')) {
    if (el.tagName !== tagMatch[1].toUpperCase()) return false;
    s = s.slice(tagMatch[1].length);
  }
  // Attribute selectors [...]
  const attrRe = /\[([^\]=*~$]+)(?:([*^$]?=)["']([^"']*)["'])?\]/g;
  let m;
  let rest = s;
  while ((m = attrRe.exec(s)) !== null) {
    const [, attrName, op, expected] = m;
    const actual = el.getAttribute(attrName);
    if (!op) {
      if (actual === null) return false;
    } else if (actual === null) {
      return false;
    } else if (op === '=') {
      if (actual !== expected) return false;
    } else if (op === '*=') {
      if (!actual.includes(expected)) return false;
    } else if (op === '$=') {
      if (!actual.endsWith(expected)) return false;
    } else if (op === '^=') {
      if (!actual.startsWith(expected)) return false;
    }
    rest = rest.replace(m[0], '');
  }
  // IDs & classes
  const idMatch = /#([A-Za-z0-9_-]+)/.exec(rest);
  if (idMatch && el.id !== idMatch[1]) return false;
  const clsRe = /\.([A-Za-z0-9_-]+)/g;
  let cm;
  while ((cm = clsRe.exec(rest)) !== null) {
    if (!el.classList.contains(cm[1])) return false;
  }
  return true;
}

function matchesSelector(el, sel) {
  const tokens = sel.trim().split(/\s+/);
  if (tokens.length === 1) return matchesSimpleSelector(el, tokens[0]);
  if (!matchesSimpleSelector(el, tokens[tokens.length - 1])) return false;
  let cur = el.parentElement;
  let idx = tokens.length - 2;
  while (cur && idx >= 0) {
    if (matchesSimpleSelector(cur, tokens[idx])) idx--;
    cur = cur.parentElement;
  }
  return idx < 0;
}

function createBrowserEnv(options = {}) {
  const root = new FakeElement('html');
  const body = new FakeElement('body');
  root.appendChild(body);
  const docListeners = Object.create(null);
  const winListeners = Object.create(null);

  const document = {
    body,
    documentElement: root,
    defaultView: null,
    createElement(tag) {
      const el = new FakeElement(tag);
      el._ownerWindow = windowObj;
      return el;
    },
    getElementById(id) {
      const walk = (n) => {
        for (const c of n.children) {
          if (c.id === id) return c;
          const found = walk(c);
          if (found) return found;
        }
        return null;
      };
      return walk(root);
    },
    getElementsByClassName(cls) {
      return root.querySelectorAll('.' + cls);
    },
    querySelectorAll(sel) {
      return root.querySelectorAll(sel);
    },
    querySelector(sel) {
      return root.querySelector(sel);
    },
    addEventListener(type, fn) {
      if (!docListeners[type]) docListeners[type] = [];
      docListeners[type].push(fn);
    },
    dispatchEvent(ev) {
      for (const fn of docListeners[ev.type] || []) fn.call(document, ev);
    },
  };

  let store = Object.create(null);
  const localStorage = options.throwingStorage
    ? {
        getItem() { throw new Error('SecurityError'); },
        setItem() { throw new Error('QuotaExceededError'); },
      }
    : {
        getItem(k) { return Object.prototype.hasOwnProperty.call(store, k) ? store[k] : null; },
        setItem(k, v) { store[k] = String(v); },
      };

  const windowObj = {
    document,
    location: { hash: options.hash || '', reloadCalls: 0, reload() { this.reloadCalls++; }, href: '' },
    localStorage,
    onbeforeunload: null,
    getComputedStyle(el) {
      return { getPropertyValue(prop) { return el.style[prop] || ''; } };
    },
    addEventListener(type, fn) {
      if (!winListeners[type]) winListeners[type] = [];
      winListeners[type].push(fn);
    },
    dispatchEvent(ev) {
      for (const fn of winListeners[ev.type] || []) fn.call(windowObj, ev);
    },
    Event: class FakeEvent {
      constructor(type, init = {}) {
        this.type = type;
        this.bubbles = Boolean(init.bubbles);
      }
    },
    horsetoolsL10n: options.l10n,
    horsetoolsRegistry: options.registry,
    wp: options.wp,
  };
  document.defaultView = windowObj;
  windowObj.window = windowObj;

  // Minimal jQuery mock if enabled
  if (options.withJQuery !== false) {
    const readyQueue = [];
    const jq = function (sel) {
      if (typeof sel === 'function') {
        if (jq._domReady) sel(jq);
        else readyQueue.push(sel);
        return jq;
      }
      const els = typeof sel === 'string'
        ? document.querySelectorAll(sel)
        : (sel ? [sel] : []);
      return {
        length: els.length,
        ready(fn) {
          if (jq._domReady) fn(jq);
          else readyQueue.push(fn);
          return this;
        },
        each(cb) { els.forEach((el, idx) => cb.call(el, idx, el)); return this; },
        data(k, v) {
          if (!els[0]) return undefined;
          els[0]._jqData = els[0]._jqData || {};
          if (arguments.length === 1) {
            if (Object.prototype.hasOwnProperty.call(els[0]._jqData, k)) return els[0]._jqData[k];
            return els[0].getAttribute('data-' + k);
          }
          els[0]._jqData[k] = v;
          return this;
        },
        click(fn) { els.forEach((el) => el.addEventListener('click', (e) => fn.call(el, e))); return this; },
        change(fn) { els.forEach((el) => el.addEventListener('change', (e) => fn.call(el, e))); return this; },
        is(p) { return p === ':checked' ? Boolean(els[0] && els[0].checked) : false; },
        addClass(c) { els.forEach((el) => el.classList.add(c)); return this; },
        removeClass(c) { els.forEach((el) => el.classList.remove(c)); return this; },
        val(v) {
          if (arguments.length === 0) return els[0] ? els[0].value : undefined;
          els.forEach((el) => { el.value = v; });
          return this;
        },
        trigger(evType) {
          els.forEach((el) => el.dispatchEvent(new windowObj.Event(evType, { bubbles: false })));
          return this;
        },
      };
    };
    jq._readyQueue = readyQueue;
    jq._domReady = false;
    jq.flushReady = () => {
      jq._domReady = true;
      while (readyQueue.length) readyQueue.shift()(jq);
    };
    windowObj.jQuery = jq;
    windowObj.$ = jq;
  }

  const context = vm.createContext(windowObj);
  vm.runInContext(htadminCode, context, { filename: 'link/htadmin.js' });

  function attachElementTree(el) {
    el._ownerWindow = windowObj;
    for (const c of el.children) attachElementTree(c);
  }

  return {
    window: windowObj,
    document,
    body,
    fireDOMContentLoaded() {
      attachElementTree(body);
      if (windowObj.jQuery) windowObj.jQuery.flushReady();
      document.dispatchEvent({ type: 'DOMContentLoaded', bubbles: false });
    },
    el(tag, attrs = {}) {
      const e = new FakeElement(tag, attrs);
      e._ownerWindow = windowObj;
      return e;
    },
  };
}

test('1. Parse-time head load does not throw on empty DOM and initializes sliders on DOMContentLoaded', () => {
  const env = createBrowserEnv();
  const wrap = env.el('p', { class: 'ht-keo' });
  const slider = env.el('input', { class: 'htslide', type: 'range', 'data-index': '1', value: '45' });
  const out = env.el('span', { id: 'demo1' });
  wrap.appendChild(slider);
  wrap.appendChild(out);
  env.body.appendChild(wrap);

  env.fireDOMContentLoaded();
  assert.equal(out.textContent, '45');

  slider.value = '72';
  slider.dispatchEvent(new env.window.Event('input', { bubbles: true }));
  assert.equal(out.textContent, '72');
});

test('2. Grouped-screen colliding #demo1 sliders and data-target/.ht-slide-val stay isolated', () => {
  const env = createBrowserEnv();

  // First section (e.g., 12chat.php)
  const p1 = env.el('p', { class: 'ht-keo' });
  const s1 = env.el('input', { class: 'htslide', 'data-index': '1', value: '10' });
  const o1 = env.el('span', { id: 'demo1' });
  p1.appendChild(s1);
  p1.appendChild(o1);

  // Second section (e.g., cu-notify3.php colliding id="demo1")
  const p2 = env.el('p', { class: 'ht-keo' });
  const s2 = env.el('input', { class: 'htslide', 'data-index': '1', value: '99' });
  const o2 = env.el('span', { id: 'demo1' });
  p2.appendChild(s2);
  p2.appendChild(o2);

  // Explicit data-target slider
  const p3 = env.el('p', { class: 'ht-keo' });
  const s3 = env.el('input', { class: 'htslide', 'data-target': 'custom-out', value: '33' });
  const o3 = env.el('span', { id: 'custom-out' });
  p3.appendChild(s3);
  p3.appendChild(o3);

  // Scoped .ht-slide-val slider
  const p4 = env.el('p', { class: 'ht-keo' });
  const s4 = env.el('input', { class: 'htslide', value: '55' });
  const o4 = env.el('span', { class: 'ht-slide-val' });
  p4.appendChild(s4);
  p4.appendChild(o4);

  env.body.appendChild(p1);
  env.body.appendChild(p2);
  env.body.appendChild(p3);
  env.body.appendChild(p4);

  env.fireDOMContentLoaded();
  assert.equal(o1.textContent, '10');
  assert.equal(o2.textContent, '99');
  assert.equal(o3.textContent, '33');
  assert.equal(o4.textContent, '55');

  s2.value = '88';
  s2.dispatchEvent(new env.window.Event('input', { bubbles: true }));
  assert.equal(o1.textContent, '10', 'First #demo1 must not be overwritten by second slider');
  assert.equal(o2.textContent, '88');
});

test('3. Missing #demo<N> output does not throw', () => {
  const env = createBrowserEnv();
  const s = env.el('input', { class: 'htslide', 'data-index': '999', value: '5' });
  env.body.appendChild(s);
  assert.doesNotThrow(() => {
    env.fireDOMContentLoaded();
    s.value = '9';
    s.dispatchEvent(new env.window.Event('input', { bubbles: true }));
  });
});

test('4. initDirtyBar detects admin-post.php & options.php, ignores raw backup forms, uses requestSubmit, clears on saved/reset', () => {
  // Case A: grouped admin-post.php screen + raw backup form in .ht-wrap
  const envA = createBrowserEnv({
    registry: { fields: [], active: [], pages: {}, current: 'horsetools-tools-options', i18n: { unsaved: 'Unsaved', save: 'Save', discard: 'Discard' } },
  });
  const wrapA = envA.el('div', { class: 'ht-wrap' });
  const groupForm = envA.el('form', { action: 'https://example.test/wp-admin/admin-post.php' });
  const actionInput = envA.el('input', { type: 'hidden', name: 'action', value: 'horsetools_save' });
  const fieldInput = envA.el('input', { type: 'text', name: 'horsetools_settings[foo]', value: 'a' });
  groupForm.appendChild(actionInput);
  groupForm.appendChild(fieldInput);

  let requestedSubmit = false;
  let submitEventFired = false;
  groupForm.requestSubmit = () => {
    requestedSubmit = true;
    groupForm.dispatchEvent(new envA.window.Event('submit', { bubbles: true }));
  };
  groupForm.addEventListener('submit', () => { submitEventFired = true; });

  const rawForm = envA.el('form', { action: 'https://example.test/wp-admin/admin.php?page=horsetools-tools-options#tl-tab9' });
  const rawInput = envA.el('input', { type: 'text', name: 'horsetools_export_tool', value: '' });
  rawForm.appendChild(rawInput);

  wrapA.appendChild(groupForm);
  wrapA.appendChild(rawForm);
  envA.body.appendChild(wrapA);
  envA.fireDOMContentLoaded();

  // Changing raw backup form must NOT trigger dirty bar
  rawInput.dispatchEvent(new envA.window.Event('change', { bubbles: true }));
  assert.equal(envA.document.querySelector('.ht-dirty-bar'), null);
  assert.equal(envA.body.classList.contains('ht-is-dirty'), false);

  // Changing primary settings form DOES trigger dirty bar
  fieldInput.dispatchEvent(new envA.window.Event('change', { bubbles: true }));
  const bar = envA.document.querySelector('.ht-dirty-bar');
  assert.ok(bar);
  assert.equal(envA.body.classList.contains('ht-is-dirty'), true);
  assert.equal(bar.querySelector('.ht-dirty-text').textContent, 'Unsaved (1)');

  // Clicking save triggers requestSubmit() -> submit listeners
  bar.querySelector('.ht-dirty-save').click();
  assert.equal(requestedSubmit, true);
  assert.equal(submitEventFired, true);
  assert.equal(envA.window.onbeforeunload, null);

  // horsetools:saved clears bar & body class
  envA.document.dispatchEvent(new envA.window.Event('horsetools:saved'));
  assert.equal(envA.document.querySelector('.ht-dirty-bar'), null);
  assert.equal(envA.body.classList.contains('ht-is-dirty'), false);

  // Case B: options.php form without registry still works via i18n fallback
  const envB = createBrowserEnv();
  const wrapB = envB.el('div', { class: 'ht-wrap' });
  const optForm = envB.el('form', { action: 'options.php' });
  const optInput = envB.el('input', { type: 'text', name: 'horsetools_extend_settings[code]', value: '1' });
  optForm.appendChild(optInput);
  wrapB.appendChild(optForm);
  envB.body.appendChild(wrapB);
  envB.fireDOMContentLoaded();

  optInput.dispatchEvent(new envB.window.Event('change', { bubbles: true }));
  assert.ok(envB.document.querySelector('.ht-dirty-bar'));
  optForm.dispatchEvent(new envB.window.Event('reset', { bubbles: false }));
  assert.equal(envB.document.querySelector('.ht-dirty-bar'), null);
});

test('5. localStorage try/catch, location.hash tab activation, selector injection safety, and ftSelectedRank alias', () => {
  const env = createBrowserEnv({ throwingStorage: true, hash: '#tl-tab9' });
  const btn1 = env.el('button', { type: 'button', class: 'sotab sotab-select', onclick: "httab(event, 'tl-tab1')" });
  const btn9 = env.el('button', { type: 'button', class: 'sotab', onclick: "httab(event, 'tl-tab9')" });
  const pane1 = env.el('div', { id: 'tl-tab1', class: 'sotab-box htbox' });
  const pane9 = env.el('div', { id: 'tl-tab9', class: 'sotab-box htbox' });
  pane9.style.display = 'none';
  env.body.appendChild(btn1);
  env.body.appendChild(btn9);
  env.body.appendChild(pane1);
  env.body.appendChild(pane9);

  assert.doesNotThrow(() => env.fireDOMContentLoaded());
  assert.equal(pane9.style.display, 'block');
  assert.equal(pane1.style.display, 'none');
  assert.equal(btn9.classList.contains('sotab-select'), true);
  assert.equal(env.window.ftSelectedRank, env.window.htSelectedRank);

  // Malicious htranksel payload in non-throwing storage
  const env2 = createBrowserEnv();
  env2.window.localStorage.setItem('htranksel', 'x"])\');alert(1)//');
  env2.body.appendChild(env2.el('button', { class: 'sotab', onclick: "httab(event, 'tl-tab1')" }));
  assert.doesNotThrow(() => env2.fireDOMContentLoaded());
});

test('6. httab refreshes CodeMirror directly without re-queueing jQuery(document).ready', () => {
  const env = createBrowserEnv();
  const ta = env.el('textarea', { class: 'ht-dev' });
  const pane = env.el('div', { id: 'tl-tab3', class: 'sotab-box htbox' });
  pane.appendChild(ta);
  env.body.appendChild(pane);

  let refreshCount = 0;
  env.fireDOMContentLoaded();
  env.window.jQuery(ta).data('CodeMirrorInstance', {
    refresh() { refreshCount++; },
  });

  const beforeQueueLen = env.window.jQuery._readyQueue.length;
  env.window.httab(null, 'tl-tab3');
  env.window.httab(null, 'tl-tab3');
  assert.equal(refreshCount, 2);
  assert.equal(env.window.jQuery._readyQueue.length, beforeQueueLen);
});

test('7. htnone and getStyle null-guard missing elements & missing events in both htadmin.js and index.js', () => {
  // Test htadmin.js
  const envAdmin = createBrowserEnv();
  const box = envAdmin.el('div', { id: 'ht-smtp' });
  box.style.display = 'none';
  envAdmin.body.appendChild(box);

  assert.doesNotThrow(() => envAdmin.window.getStyle(null, 'display'));
  assert.equal(envAdmin.window.getStyle(null, 'display'), '');
  assert.doesNotThrow(() => envAdmin.window.htnone(null, 'missing-id'));
  assert.equal(envAdmin.window.htnone(null, 'ht-smtp'), false);
  assert.equal(box.style.display, 'block');
  assert.equal(envAdmin.window.htnone(undefined, 'ht-smtp'), false);
  assert.equal(box.style.display, 'none');

  // Test link/index.js
  const idxCtx = vm.createContext({
    document: {
      defaultView: null,
      getElementById(id) { return id === 'noti-message' ? idxBox : null; },
      addEventListener() {},
    },
    window: {
      getComputedStyle(el) { return { getPropertyValue(p) { return el.style[p] || ''; } }; },
    },
    location: { hostname: 'example.test' },
  });
  idxCtx.document.defaultView = idxCtx.window;
  const idxBox = { style: { display: 'block' } };
  vm.runInContext(indexCode, idxCtx, { filename: 'link/index.js' });

  assert.equal(idxCtx.getStyle(null, 'display'), '');
  assert.doesNotThrow(() => idxCtx.htnone(null, 'nonexistent'));
  assert.equal(idxCtx.htnone(null, 'noti-message'), false);
  assert.equal(idxBox.style.display, 'none');
});

test('8. Media uploader uses horsetoolsL10n with fallback and dispatches change event on selection', () => {
  let capturedOpts = null;
  let selectCb = null;
  const fakeWp = {
    media(opts) {
      capturedOpts = opts;
      return {
        on(ev, cb) { if (ev === 'select') selectCb = cb; },
        state() {
          return {
            get() {
              return {
                first() {
                  return { toJSON() { return { url: 'https://example.test/img.png' }; } };
                },
              };
            },
          };
        },
        open() {},
      };
    },
  };

  const env = createBrowserEnv({
    l10n: { mediaTitle: 'Chọn ảnh', mediaButton: 'Dùng ảnh này' },
    wp: fakeWp,
  });
  const input = env.el('input', { id: 'media-url-1', type: 'text', name: 'horsetools_settings[custom-logo1]' });
  const btn = env.el('button', { type: 'button', class: 'ht-selec', 'data-input-id': 'media-url-1' });
  let nativeChanged = false;
  input.addEventListener('change', () => { nativeChanged = true; });
  env.body.appendChild(input);
  env.body.appendChild(btn);

  env.fireDOMContentLoaded();
  btn.click();
  assert.equal(capturedOpts.title, 'Chọn ảnh');
  assert.equal(capturedOpts.button.text, 'Dùng ảnh này');

  selectCb();
  assert.equal(input.value, 'https://example.test/img.png');
  assert.equal(nativeChanged, true);

  // Fallback when horsetoolsL10n is absent
  const envFallback = createBrowserEnv({ wp: fakeWp });
  const btn2 = envFallback.el('button', { type: 'button', class: 'ht-selec', 'data-input-id': 'x' });
  envFallback.body.appendChild(btn2);
  envFallback.fireDOMContentLoaded();
  btn2.click();
  assert.equal(capturedOpts.title, 'Media');
  assert.equal(capturedOpts.button.text, 'OK');
});

test('9. Malformed percent-encoding in #ht-jump=%ZZ does not throw URIError on load, hashchange, or click', () => {
  const env = createBrowserEnv({ hash: '#ht-jump=%ZZ' });
  const badLink = env.el('a', { href: 'admin.php?page=horsetools-options#ht-jump=%ZZ' });
  const validPane = env.el('div', { id: 'tl-tab2', class: 'sotab-box htbox' });
  const validInput = env.el('input', { id: 'ht-valid-field', type: 'text' });
  let focused = false;
  validInput.focus = () => { focused = true; };
  validPane.appendChild(validInput);
  env.body.appendChild(badLink);
  env.body.appendChild(validPane);

  assert.doesNotThrow(() => env.fireDOMContentLoaded());
  assert.doesNotThrow(() => {
    env.window.location.hash = '#ht-jump=%E0%A4%A';
    env.window.dispatchEvent(new env.window.Event('hashchange'));
  });
  assert.doesNotThrow(() => badLink.click());

  // Valid encoded #ht-jump still resolves and focuses target
  env.window.location.hash = '#ht-jump=' + encodeURIComponent('ht-valid-field');
  env.window.dispatchEvent(new env.window.Event('hashchange'));
  assert.equal(focused, true);
});
