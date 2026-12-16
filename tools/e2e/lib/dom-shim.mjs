/**
 * Horse Tools E2E — Zero-dependency DOM, jQuery, Web API & WP Global Shim (Node v26.13.0).
 */

const VOID_TAGS = new Set([
  'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
  'link', 'meta', 'param', 'source', 'track', 'wbr',
]);

const RAW_TEXT_TAGS = new Set(['script', 'style', 'textarea']);

export const NodeFilter = {
  SHOW_ALL: -1,
  SHOW_ELEMENT: 1,
  SHOW_TEXT: 4,
  SHOW_COMMENT: 128,
  FILTER_ACCEPT: 1,
  FILTER_REJECT: 2,
  FILTER_SKIP: 3,
};

function decodeEntities(str) {
  return String(str)
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    .replace(/&#0*39;|&apos;/g, "'")
    .replace(/&nbsp;/g, '\u00a0')
    .replace(/&amp;/g, '&');
}

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function escapeAttr(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

function kebabToCamel(s) {
  return s.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
}

function camelToKebab(s) {
  return s.replace(/[A-Z]/g, (m) => '-' + m.toLowerCase());
}

export class Event {
  constructor(type, init = {}) {
    this.type = String(type);
    this.bubbles = Boolean(init.bubbles);
    this.cancelable = Boolean(init.cancelable);
    this.detail = init.detail !== undefined ? init.detail : null;
    this.target = null;
    this.currentTarget = null;
    this.defaultPrevented = false;
    this.cancelBubble = false;
    this._stopImmediate = false;
    this.timeStamp = Date.now();
  }
  preventDefault() {
    if (this.cancelable) this.defaultPrevented = true;
  }
  stopPropagation() {
    this.cancelBubble = true;
  }
  stopImmediatePropagation() {
    this.cancelBubble = true;
    this._stopImmediate = true;
  }
}

export class CustomEvent extends Event {
  constructor(type, init = {}) {
    super(type, init);
    this.detail = init.detail !== undefined ? init.detail : null;
  }
}

export class MouseEvent extends Event {
  constructor(type, init = {}) {
    super(type, { bubbles: true, cancelable: true, ...init });
    this.button = init.button ?? 0;
    this.clientX = init.clientX ?? 0;
    this.clientY = init.clientY ?? 0;
  }
}

export class KeyboardEvent extends Event {
  constructor(type, init = {}) {
    super(type, { bubbles: true, cancelable: true, ...init });
    this.key = init.key ?? '';
    this.code = init.code ?? '';
    this.keyCode = init.keyCode ?? 0;
  }
}

class Node {
  constructor(nodeType, ownerDocument) {
    this.nodeType = nodeType;
    this.ownerDocument = ownerDocument;
    this.parentNode = null;
    this.childNodes = [];
    this._listeners = new Map();
  }

  get parentElement() {
    return this.parentNode && this.parentNode.nodeType === 1 ? this.parentNode : null;
  }

  get firstChild() {
    return this.childNodes[0] || null;
  }

  get lastChild() {
    return this.childNodes[this.childNodes.length - 1] || null;
  }

  get previousSibling() {
    if (!this.parentNode) return null;
    const idx = this.parentNode.childNodes.indexOf(this);
    return idx > 0 ? this.parentNode.childNodes[idx - 1] : null;
  }

  get nextSibling() {
    if (!this.parentNode) return null;
    const idx = this.parentNode.childNodes.indexOf(this);
    return idx >= 0 && idx < this.parentNode.childNodes.length - 1 ? this.parentNode.childNodes[idx + 1] : null;
  }

  get previousElementSibling() {
    let cur = this.previousSibling;
    while (cur) {
      if (cur.nodeType === 1) return cur;
      cur = cur.previousSibling;
    }
    return null;
  }

  get nextElementSibling() {
    let cur = this.nextSibling;
    while (cur) {
      if (cur.nodeType === 1) return cur;
      cur = cur.nextSibling;
    }
    return null;
  }

  contains(other) {
    let cur = other;
    while (cur) {
      if (cur === this) return true;
      cur = cur.parentNode;
    }
    return false;
  }

  appendChild(node) {
    if (!node) return node;
    if (node.nodeType === 11) {
      const kids = [...node.childNodes];
      for (const k of kids) this.appendChild(k);
      return node;
    }
    if (node.parentNode) node.parentNode.removeChild(node);
    node.parentNode = this;
    node.ownerDocument = this.ownerDocument || (this.nodeType === 9 ? this : null);
    this.childNodes.push(node);
    this.ownerDocument?._env?._notifyMutation({ type: 'childList', target: this, addedNodes: [node], removedNodes: [] });
    return node;
  }

  insertBefore(newNode, refNode) {
    if (!refNode) return this.appendChild(newNode);
    if (newNode.nodeType === 11) {
      const kids = [...newNode.childNodes];
      for (const k of kids) this.insertBefore(k, refNode);
      return newNode;
    }
    const idx = this.childNodes.indexOf(refNode);
    if (idx === -1) return this.appendChild(newNode);
    if (newNode.parentNode) newNode.parentNode.removeChild(newNode);
    newNode.parentNode = this;
    newNode.ownerDocument = this.ownerDocument || (this.nodeType === 9 ? this : null);
    this.childNodes.splice(idx, 0, newNode);
    this.ownerDocument?._env?._notifyMutation({ type: 'childList', target: this, addedNodes: [newNode], removedNodes: [] });
    return newNode;
  }

  removeChild(child) {
    const idx = this.childNodes.indexOf(child);
    if (idx === -1) return child;
    this.childNodes.splice(idx, 1);
    child.parentNode = null;
    this.ownerDocument?._env?._notifyMutation({ type: 'childList', target: this, addedNodes: [], removedNodes: [child] });
    return child;
  }

  replaceChild(newChild, oldChild) {
    this.insertBefore(newChild, oldChild);
    return this.removeChild(oldChild);
  }

  remove() {
    if (this.parentNode) this.parentNode.removeChild(this);
  }

  addEventListener(type, fn, opts = false) {
    if (typeof fn !== 'function') return;
    const once = typeof opts === 'object' && opts ? Boolean(opts.once) : false;
    if (!this._listeners.has(type)) this._listeners.set(type, []);
    const list = this._listeners.get(type);
    if (!list.some((l) => l.fn === fn)) list.push({ fn, once });
  }

  removeEventListener(type, fn) {
    const list = this._listeners.get(type);
    if (!list) return;
    this._listeners.set(type, list.filter((l) => l.fn !== fn));
  }

  dispatchEvent(ev) {
    if (!ev.target) ev.target = this;
    const path = [];
    let cur = this;
    while (cur) {
      path.push(cur);
      cur = cur.parentNode;
    }
    if (this.ownerDocument && path[path.length - 1] !== this.ownerDocument) {
      path.push(this.ownerDocument);
    }
    if (this.ownerDocument?._env?.window && this !== this.ownerDocument._env.window) {
      path.push(this.ownerDocument._env.window);
    }

    for (let i = 0; i < path.length; i++) {
      const target = path[i];
      if (i > 0 && (!ev.bubbles || ev.cancelBubble)) break;
      ev.currentTarget = target;
      const list = target._listeners?.get(ev.type);
      if (list && list.length > 0) {
        for (const entry of [...list]) {
          if (entry.once) target.removeEventListener(ev.type, entry.fn);
          entry.fn.call(target, ev);
          if (ev._stopImmediate) break;
        }
      }
      // Inline onclick="..." attribute when click event reaches an Element
      if (ev.type === 'click' && target.nodeType === 1) {
        const inline = target.getAttribute('onclick');
        if (inline) {
          const ret = this.ownerDocument?._env?._invokeInlineHandler(target, inline, ev);
          if (ret === false) ev.preventDefault();
        }
      }
      if (ev._stopImmediate || ev.cancelBubble) break;
    }
    return !ev.defaultPrevented;
  }
}

class TextNode extends Node {
  constructor(text, ownerDocument) {
    super(3, ownerDocument);
    this.nodeName = '#text';
    this.data = String(text ?? '');
  }
  get textContent() { return this.data; }
  set textContent(v) { this.data = String(v ?? ''); }
  get nodeValue() { return this.data; }
  set nodeValue(v) { this.data = String(v ?? ''); }
  cloneNode() { return new TextNode(this.data, this.ownerDocument); }
}

class CommentNode extends Node {
  constructor(text, ownerDocument) {
    super(8, ownerDocument);
    this.nodeName = '#comment';
    this.data = String(text ?? '');
  }
  get textContent() { return ''; }
  cloneNode() { return new CommentNode(this.data, this.ownerDocument); }
}

class DocumentFragment extends Node {
  constructor(ownerDocument) {
    super(11, ownerDocument);
    this.nodeName = '#document-fragment';
  }
  get children() { return this.childNodes.filter((c) => c.nodeType === 1); }
  get textContent() { return this.childNodes.map((c) => c.textContent).join(''); }
  querySelector(sel) { return querySelectorAllIn(this, sel)[0] || null; }
  querySelectorAll(sel) { return querySelectorAllIn(this, sel); }
  cloneNode(deep = false) {
    const f = new DocumentFragment(this.ownerDocument);
    if (deep) for (const c of this.childNodes) f.appendChild(c.cloneNode(true));
    return f;
  }
}

class ClassList {
  constructor(el) { this.el = el; }
  _list() {
    const raw = this.el.getAttribute('class') || '';
    return raw.trim() ? raw.trim().split(/\s+/) : [];
  }
  _save(arr) {
    const unique = [...new Set(arr.filter(Boolean))];
    if (unique.length) this.el.setAttribute('class', unique.join(' '));
    else this.el.removeAttribute('class');
  }
  get length() { return this._list().length; }
  item(i) { return this._list()[i] ?? null; }
  contains(c) { return this._list().includes(c); }
  add(...classes) { this._save([...this._list(), ...classes]); }
  remove(...classes) { const rem = new Set(classes); this._save(this._list().filter((c) => !rem.has(c))); }
  replace(oldC, newC) {
    const arr = this._list();
    const idx = arr.indexOf(oldC);
    if (idx === -1) return false;
    arr[idx] = newC;
    this._save(arr);
    return true;
  }
  toggle(c, force) {
    const has = this.contains(c);
    const shouldAdd = force === undefined ? !has : Boolean(force);
    if (shouldAdd && !has) this.add(c);
    else if (!shouldAdd && has) this.remove(c);
    return shouldAdd;
  }
  toString() { return this.el.getAttribute('class') || ''; }
}

function parseStyleString(cssText) {
  const map = new Map();
  if (!cssText) return map;
  for (const decl of String(cssText).split(';')) {
    const idx = decl.indexOf(':');
    if (idx === -1) continue;
    const prop = decl.slice(0, idx).trim().toLowerCase();
    const val = decl.slice(idx + 1).trim();
    if (prop) map.set(prop, val);
  }
  return map;
}

function serializeStyleMap(map) {
  const parts = [];
  for (const [k, v] of map.entries()) {
    if (v !== '' && v != null) parts.push(`${k}: ${v}`);
  }
  return parts.join('; ');
}

function createStyleProxy(el) {
  let styleMap = parseStyleString(el._attrs.get('style') || '');
  const syncFromAttr = () => {
    styleMap = parseStyleString(el._attrs.get('style') || '');
  };
  const syncToAttr = () => {
    const text = serializeStyleMap(styleMap);
    const oldVal = el._attrs.get('style') ?? null;
    if (text) el._attrs.set('style', text);
    else el._attrs.delete('style');
    el.ownerDocument?._env?._notifyMutation({
      type: 'attributes',
      target: el,
      attributeName: 'style',
      oldValue: oldVal,
    });
  };
  el._syncStyleFromAttr = syncFromAttr;

  return new Proxy({}, {
    get(_, prop) {
      if (prop === 'cssText') return serializeStyleMap(styleMap);
      if (prop === 'getPropertyValue') return (p) => styleMap.get(String(p).toLowerCase()) || '';
      if (prop === 'setProperty') return (p, v) => {
        const key = String(p).toLowerCase();
        if (v === '' || v == null) styleMap.delete(key);
        else styleMap.set(key, String(v));
        syncToAttr();
      };
      if (prop === 'removeProperty') return (p) => {
        const key = String(p).toLowerCase();
        const prev = styleMap.get(key) || '';
        styleMap.delete(key);
        syncToAttr();
        return prev;
      };
      if (typeof prop !== 'string') return undefined;
      return styleMap.get(camelToKebab(prop).toLowerCase()) || '';
    },
    set(_, prop, val) {
      if (prop === 'cssText') {
        styleMap = parseStyleString(val);
        syncToAttr();
        return true;
      }
      if (typeof prop !== 'string') return true;
      const key = camelToKebab(prop).toLowerCase();
      if (val === '' || val == null) styleMap.delete(key);
      else styleMap.set(key, String(val));
      syncToAttr();
      return true;
    },
  });
}

class Element extends Node {
  constructor(tagName, ownerDocument) {
    super(1, ownerDocument);
    this.tagName = String(tagName).toUpperCase();
    this.nodeName = this.tagName;
    this._attrs = new Map();
    this._value = undefined;
    this._checked = undefined;
    this._selected = undefined;
    this._submitted = false;
    this._submittedData = null;
    this._scrollTop = 0;
    this._syncStyleFromAttr = null;
    this.classList = new ClassList(this);
    this.style = createStyleProxy(this);
    this.dataset = new Proxy({}, {
      get: (_, prop) => {
        if (typeof prop !== 'string') return undefined;
        return this.getAttribute('data-' + camelToKebab(prop));
      },
      set: (_, prop, val) => {
        if (typeof prop === 'string') this.setAttribute('data-' + camelToKebab(prop), String(val));
        return true;
      },
      deleteProperty: (_, prop) => {
        if (typeof prop === 'string') this.removeAttribute('data-' + camelToKebab(prop));
        return true;
      },
      has: (_, prop) => typeof prop === 'string' && this.hasAttribute('data-' + camelToKebab(prop)),
      ownKeys: () => {
        const keys = [];
        for (const k of this._attrs.keys()) {
          if (k.startsWith('data-')) keys.push(kebabToCamel(k.slice(5)));
        }
        return keys;
      },
      getOwnPropertyDescriptor: (_, prop) => {
        if (typeof prop === 'string' && this.hasAttribute('data-' + camelToKebab(prop))) {
          return { enumerable: true, configurable: true, value: this.getAttribute('data-' + camelToKebab(prop)) };
        }
        return undefined;
      },
    });

    if (this.tagName === 'IFRAME') {
      const subDoc = createSubDocument(ownerDocument?._env);
      this.contentWindow = {
        document: subDoc,
        focus() {},
        print() {},
      };
    }
  }

  get children() { return this.childNodes.filter((c) => c.nodeType === 1); }
  get firstElementChild() { return this.children[0] || null; }
  get lastElementChild() { const c = this.children; return c[c.length - 1] || null; }

  get id() { return this.getAttribute('id') || ''; }
  set id(v) { this.setAttribute('id', String(v)); }

  get className() { return this.getAttribute('class') || ''; }
  set className(v) {
    if (v === '' || v == null) this.removeAttribute('class');
    else this.setAttribute('class', String(v));
  }

  get name() { return this.getAttribute('name') || ''; }
  set name(v) { this.setAttribute('name', String(v)); }

  get type() {
    if (this.hasAttribute('type')) return this.getAttribute('type').toLowerCase();
    if (this.tagName === 'INPUT') return 'text';
    if (this.tagName === 'BUTTON') return 'submit';
    return '';
  }
  set type(v) { this.setAttribute('type', String(v)); }

  get placeholder() { return this.getAttribute('placeholder') || ''; }
  set placeholder(v) { this.setAttribute('placeholder', String(v)); }

  get hidden() { return this.hasAttribute('hidden'); }
  set hidden(v) {
    if (v) this.setAttribute('hidden', '');
    else this.removeAttribute('hidden');
  }

  get disabled() { return this.hasAttribute('disabled'); }
  set disabled(v) {
    if (v) this.setAttribute('disabled', '');
    else this.removeAttribute('disabled');
  }

  get checked() {
    if (this._checked !== undefined) return this._checked;
    return this.hasAttribute('checked');
  }
  set checked(v) {
    this._checked = Boolean(v);
    if (this._checked) this._attrs.set('checked', '');
    else this._attrs.delete('checked');
  }

  get selected() {
    if (this._selected !== undefined) return this._selected;
    return this.hasAttribute('selected');
  }
  set selected(v) { this._selected = Boolean(v); }

  get value() {
    if (this.tagName === 'SELECT') {
      if (this._value !== undefined) return this._value;
      const opts = this.options;
      const sel = opts.find((o) => o.selected);
      return sel ? sel.value : (opts[0] ? opts[0].value : '');
    }
    if (this.tagName === 'OPTION') {
      return this.hasAttribute('value') ? this.getAttribute('value') : this.textContent;
    }
    if (this.tagName === 'TEXTAREA') {
      return this._value !== undefined ? this._value : this.textContent;
    }
    if (this._value !== undefined) return this._value;
    return this.hasAttribute('value') ? this.getAttribute('value') : '';
  }
  set value(v) {
    const s = v == null ? '' : String(v);
    this._value = s;
    if (this.tagName === 'TEXTAREA') {
      this.textContent = s;
    } else if (this.tagName === 'SELECT') {
      for (const opt of this.options) {
        opt.selected = (opt.value === s);
      }
    }
  }

  get options() {
    if (this.tagName !== 'SELECT') return [];
    return this.querySelectorAll('option');
  }

  get href() { return this.getAttribute('href') || ''; }
  set href(v) { this.setAttribute('href', String(v)); }

  get hostname() {
    const raw = this.getAttribute('href');
    if (!raw) return '';
    try {
      const base = this.ownerDocument?._env?.location?.href || 'https://example.test/';
      return new URL(raw, base).hostname;
    } catch {
      return '';
    }
  }

  get target() { return this.getAttribute('target') || ''; }
  set target(v) { this.setAttribute('target', String(v)); }

  get rel() { return this.getAttribute('rel') || ''; }
  set rel(v) { this.setAttribute('rel', String(v)); }

  get colSpan() { return parseInt(this.getAttribute('colspan') || '1', 10) || 1; }
  set colSpan(v) { this.setAttribute('colspan', String(v)); }
  get colspan() { return this.colSpan; }
  set colspan(v) { this.colSpan = v; }

  get rows() {
    if (this.tagName === 'TABLE' || this.tagName === 'THEAD' || this.tagName === 'TBODY' || this.tagName === 'TFOOT') {
      return this.querySelectorAll('tr');
    }
    return [];
  }

  get cells() {
    if (this.tagName === 'TR') {
      return this.children.filter((c) => c.tagName === 'TD' || c.tagName === 'TH');
    }
    return [];
  }

  get offsetWidth() { return (this.hidden || this.style.display === 'none') ? 0 : 100; }
  get offsetHeight() { return (this.hidden || this.style.display === 'none') ? 0 : 40; }
  get scrollTop() { return this._scrollTop; }
  set scrollTop(v) { this._scrollTop = Number(v) || 0; }
  get scrollHeight() { return 1000; }

  getAttribute(name) {
    const k = String(name).toLowerCase();
    return this._attrs.has(k) ? this._attrs.get(k) : null;
  }

  setAttribute(name, value) {
    const k = String(name).toLowerCase();
    const oldVal = this._attrs.has(k) ? this._attrs.get(k) : null;
    this._attrs.set(k, String(value));
    if (k === 'style' && this._syncStyleFromAttr) this._syncStyleFromAttr();
    if (k === 'value' && this.tagName !== 'SELECT' && this._value === undefined) {
      // attribute serves as default value
    }
    this.ownerDocument?._env?._notifyMutation({
      type: 'attributes',
      target: this,
      attributeName: k,
      oldValue: oldVal,
    });
  }

  removeAttribute(name) {
    const k = String(name).toLowerCase();
    if (!this._attrs.has(k)) return;
    const oldVal = this._attrs.get(k);
    this._attrs.delete(k);
    if (k === 'style' && this._syncStyleFromAttr) this._syncStyleFromAttr();
    this.ownerDocument?._env?._notifyMutation({
      type: 'attributes',
      target: this,
      attributeName: k,
      oldValue: oldVal,
    });
  }

  hasAttribute(name) {
    return this._attrs.has(String(name).toLowerCase());
  }

  get textContent() {
    return this.childNodes.map((c) => c.textContent).join('');
  }
  set textContent(v) {
    this.childNodes = [];
    const s = String(v ?? '');
    if (s !== '') this.appendChild(new TextNode(s, this.ownerDocument));
  }

  get innerText() { return this.textContent; }
  set innerText(v) { this.textContent = v; }

  get innerHTML() {
    return this.childNodes.map(serializeNode).join('');
  }
  set innerHTML(html) {
    this.childNodes = [];
    const frag = parseHtmlFragment(String(html ?? ''), this.ownerDocument);
    for (const c of [...frag.childNodes]) this.appendChild(c);
  }

  get outerHTML() {
    return serializeNode(this);
  }

  prepend(...nodes) {
    const first = this.firstChild;
    for (const n of nodes) {
      const node = typeof n === 'string' ? new TextNode(n, this.ownerDocument) : n;
      this.insertBefore(node, first);
    }
  }

  append(...nodes) {
    for (const n of nodes) {
      const node = typeof n === 'string' ? new TextNode(n, this.ownerDocument) : n;
      this.appendChild(node);
    }
  }

  insertAdjacentHTML(position, html) {
    const frag = parseHtmlFragment(String(html ?? ''), this.ownerDocument);
    const pos = String(position).toLowerCase();
    if (pos === 'beforeend') {
      this.appendChild(frag);
    } else if (pos === 'afterbegin') {
      this.insertBefore(frag, this.firstChild);
    } else if (pos === 'beforebegin' && this.parentNode) {
      this.parentNode.insertBefore(frag, this);
    } else if (pos === 'afterend' && this.parentNode) {
      this.parentNode.insertBefore(frag, this.nextSibling);
    }
  }

  insertAdjacentElement(position, el) {
    const pos = String(position).toLowerCase();
    if (pos === 'beforeend') this.appendChild(el);
    else if (pos === 'afterbegin') this.insertBefore(el, this.firstChild);
    else if (pos === 'beforebegin' && this.parentNode) this.parentNode.insertBefore(el, this);
    else if (pos === 'afterend' && this.parentNode) this.parentNode.insertBefore(el, this.nextSibling);
    return el;
  }

  querySelector(sel) { return querySelectorAllIn(this, sel)[0] || null; }
  querySelectorAll(sel) { return querySelectorAllIn(this, sel); }
  getElementsByClassName(cls) {
    const want = String(cls).trim().split(/\s+/).filter(Boolean);
    if (!want.length) return [];
    return walkElements(this).filter((el) => want.every((c) => el.classList.contains(c)));
  }
  getElementsByTagName(tag) {
    const t = String(tag).toUpperCase();
    return walkElements(this).filter((el) => t === '*' || el.tagName === t);
  }

  matches(sel) { return matchesSelectorList(this, sel); }
  closest(sel) {
    let cur = this;
    while (cur && cur.nodeType === 1) {
      if (cur.matches(sel)) return cur;
      cur = cur.parentElement;
    }
    return null;
  }

  click() {
    if (this.disabled) return;
    if (this.tagName === 'INPUT' && this.type === 'checkbox') {
      this.checked = !this.checked;
    }
    const ev = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    this.dispatchEvent(ev);
    if (this.tagName === 'INPUT' && this.type === 'checkbox' && !ev.defaultPrevented) {
      this.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  focus() {
    if (this.ownerDocument) this.ownerDocument.activeElement = this;
    this.dispatchEvent(new Event('focusin', { bubbles: true }));
  }

  select() {}
  scrollIntoView() {}
  getBoundingClientRect() { return { top: 0, left: 0, bottom: 100, right: 100, width: 100, height: 100 }; }

  submit() {
    this._submitted = true;
    const data = {};
    for (const el of this.querySelectorAll('input, select, textarea')) {
      if (!el.name || el.disabled) continue;
      if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) continue;
      data[el.name] = el.value;
    }
    this._submittedData = data;
    this.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
  }

  cloneNode(deep = false) {
    const clone = new Element(this.tagName, this.ownerDocument);
    for (const [k, v] of this._attrs.entries()) clone._attrs.set(k, v);
    if (clone._syncStyleFromAttr) clone._syncStyleFromAttr();
    clone._value = this._value;
    clone._checked = this._checked;
    if (deep) {
      for (const c of this.childNodes) clone.appendChild(c.cloneNode(true));
    }
    return clone;
  }
}

function serializeNode(node) {
  if (node.nodeType === 3) return escapeHtml(node.data);
  if (node.nodeType === 8) return `<!--${node.data}-->`;
  if (node.nodeType === 11) return node.childNodes.map(serializeNode).join('');
  if (node.nodeType !== 1) return '';
  const tag = node.tagName.toLowerCase();
  let attrs = '';
  for (const [k, v] of node._attrs.entries()) {
    attrs += v === '' ? ` ${k}` : ` ${k}="${escapeAttr(v)}"`;
  }
  if (VOID_TAGS.has(tag)) return `<${tag}${attrs}>`;
  const inner = RAW_TEXT_TAGS.has(tag)
    ? node.childNodes.map((c) => c.data ?? '').join('')
    : node.childNodes.map(serializeNode).join('');
  return `<${tag}${attrs}>${inner}</${tag}>`;
}

function parseAttributes(attrStr) {
  const attrs = new Map();
  const re = /([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
  let m;
  while ((m = re.exec(attrStr)) !== null) {
    const name = m[1].toLowerCase();
    const val = m[2] ?? m[3] ?? m[4] ?? '';
    attrs.set(name, decodeEntities(val));
  }
  return attrs;
}

function parseHtmlInto(html, root, doc) {
  let pos = 0;
  const len = html.length;
  const stack = [root];

  while (pos < len) {
    const lt = html.indexOf('<', pos);
    if (lt === -1) {
      const txt = html.slice(pos);
      if (txt) stack[stack.length - 1].appendChild(new TextNode(decodeEntities(txt), doc));
      break;
    }
    if (lt > pos) {
      const txt = html.slice(pos, lt);
      stack[stack.length - 1].appendChild(new TextNode(decodeEntities(txt), doc));
    }
    if (html.startsWith('<!--', lt)) {
      const end = html.indexOf('-->', lt + 4);
      if (end === -1) {
        stack[stack.length - 1].appendChild(new CommentNode(html.slice(lt + 4), doc));
        break;
      }
      stack[stack.length - 1].appendChild(new CommentNode(html.slice(lt + 4, end), doc));
      pos = end + 3;
      continue;
    }
    if (/^<!doctype/i.test(html.slice(lt, lt + 10))) {
      const gt = html.indexOf('>', lt);
      pos = gt === -1 ? len : gt + 1;
      continue;
    }
    if (html[lt + 1] === '/') {
      const gt = html.indexOf('>', lt);
      if (gt === -1) break;
      const closeTag = html.slice(lt + 2, gt).trim().toUpperCase();
      for (let i = stack.length - 1; i >= 1; i--) {
        if (stack[i].tagName === closeTag) {
          stack.length = i;
          break;
        }
      }
      pos = gt + 1;
      continue;
    }

    // Opening tag: find closing > outside quotes
    let gt = -1;
    let inQ = null;
    for (let i = lt + 1; i < len; i++) {
      const ch = html[i];
      if (inQ) {
        if (ch === inQ) inQ = null;
      } else if (ch === '"' || ch === "'") {
        inQ = ch;
      } else if (ch === '>') {
        gt = i;
        break;
      }
    }
    if (gt === -1) {
      stack[stack.length - 1].appendChild(new TextNode(decodeEntities(html.slice(lt)), doc));
      break;
    }

    let rawTag = html.slice(lt + 1, gt).trim();
    const selfClosing = rawTag.endsWith('/');
    if (selfClosing) rawTag = rawTag.slice(0, -1).trim();

    const sp = rawTag.search(/\s/);
    const tagName = (sp === -1 ? rawTag : rawTag.slice(0, sp)).toLowerCase();
    const attrStr = sp === -1 ? '' : rawTag.slice(sp + 1);
    if (!tagName || !/^[a-zA-Z][a-zA-Z0-9:-]*$/.test(tagName)) {
      stack[stack.length - 1].appendChild(new TextNode('<', doc));
      pos = lt + 1;
      continue;
    }

    const el = new Element(tagName, doc);
    const attrs = parseAttributes(attrStr);
    for (const [k, v] of attrs.entries()) el._attrs.set(k, v);
    if (el._syncStyleFromAttr) el._syncStyleFromAttr();
    stack[stack.length - 1].appendChild(el);
    pos = gt + 1;

    if (RAW_TEXT_TAGS.has(tagName) && !selfClosing) {
      const closeRe = new RegExp(`</${tagName}\\s*>`, 'i');
      const rest = html.slice(pos);
      const m = closeRe.exec(rest);
      if (m) {
        const inner = rest.slice(0, m.index);
        if (inner) el.appendChild(new TextNode(tagName === 'textarea' ? decodeEntities(inner) : inner, doc));
        pos += m.index + m[0].length;
      } else {
        if (rest) el.appendChild(new TextNode(rest, doc));
        pos = len;
      }
      continue;
    }

    if (!selfClosing && !VOID_TAGS.has(tagName)) {
      stack.push(el);
    }
  }
}

function parseHtmlFragment(html, doc) {
  const frag = new DocumentFragment(doc);
  parseHtmlInto(html, frag, doc);
  return frag;
}

function walkElements(root, out = []) {
  for (const child of root.childNodes || []) {
    if (child.nodeType === 1) {
      out.push(child);
      walkElements(child, out);
    }
  }
  return out;
}

/* =========================================================================
 * CSS Selector Engine
 * ========================================================================= */

function splitSelectors(sel) {
  const parts = [];
  let cur = '';
  let inBracket = 0;
  let inQ = null;
  for (let i = 0; i < sel.length; i++) {
    const c = sel[i];
    if (inQ) {
      cur += c;
      if (c === inQ && sel[i - 1] !== '\\') inQ = null;
    } else if (c === '"' || c === "'") {
      inQ = c;
      cur += c;
    } else if (c === '[') {
      inBracket++;
      cur += c;
    } else if (c === ']') {
      inBracket = Math.max(0, inBracket - 1);
      cur += c;
    } else if (c === ',' && inBracket === 0) {
      if (cur.trim()) parts.push(cur.trim());
      cur = '';
    } else {
      cur += c;
    }
  }
  if (cur.trim()) parts.push(cur.trim());
  return parts;
}

function tokenizeComplexSelector(sel) {
  const tokens = [];
  let i = 0;
  const len = sel.length;
  while (i < len) {
    if (/\s/.test(sel[i])) {
      while (i < len && /\s/.test(sel[i])) i++;
      if (i < len && sel[i] === '>') {
        tokens.push('>');
        i++;
        while (i < len && /\s/.test(sel[i])) i++;
      } else if (tokens.length > 0 && tokens[tokens.length - 1] !== '>') {
        tokens.push(' ');
      }
      continue;
    }
    if (sel[i] === '>') {
      tokens.push('>');
      i++;
      while (i < len && /\s/.test(sel[i])) i++;
      continue;
    }
    let compound = '';
    let inB = 0;
    let inQ = null;
    while (i < len) {
      const c = sel[i];
      if (inQ) {
        compound += c;
        if (c === inQ && sel[i - 1] !== '\\') inQ = null;
        i++;
      } else if (c === '"' || c === "'") {
        inQ = c;
        compound += c;
        i++;
      } else if (c === '[') {
        inB++;
        compound += c;
        i++;
      } else if (c === ']') {
        inB = Math.max(0, inB - 1);
        compound += c;
        i++;
      } else if (inB === 0 && (/\s/.test(c) || c === '>')) {
        break;
      } else {
        compound += c;
        i++;
      }
    }
    if (compound) tokens.push(compound);
  }
  return tokens;
}

function matchesCompound(el, compound) {
  if (!el || el.nodeType !== 1) return false;
  let rest = compound;

  // Tag or * at start
  const tagMatch = /^([a-zA-Z0-9_-]+|\*)/.exec(rest);
  if (tagMatch) {
    if (tagMatch[1] !== '*' && el.tagName !== tagMatch[1].toUpperCase()) return false;
    rest = rest.slice(tagMatch[0].length);
  }

  while (rest.length > 0) {
    if (rest[0] === '#') {
      const m = /^#([a-zA-Z0-9_-]+)/.exec(rest);
      if (!m || el.id !== m[1]) return false;
      rest = rest.slice(m[0].length);
    } else if (rest[0] === '.') {
      const m = /^\.([a-zA-Z0-9_-]+)/.exec(rest);
      if (!m || !el.classList.contains(m[1])) return false;
      rest = rest.slice(m[0].length);
    } else if (rest[0] === ':') {
      const m = /^:([a-zA-Z0-9_-]+)/.exec(rest);
      if (!m) return false;
      const pseudo = m[1].toLowerCase();
      if (pseudo === 'checked' && !el.checked) return false;
      else if (pseudo === 'disabled' && !el.disabled) return false;
      else if (pseudo === 'enabled' && el.disabled) return false;
      else if (pseudo === 'hidden' && !(el.hidden || el.style.display === 'none')) return false;
      else if (pseudo === 'visible' && (el.hidden || el.style.display === 'none')) return false;
      rest = rest.slice(m[0].length);
    } else if (rest[0] === '[') {
      const closeIdx = findBracketClose(rest);
      if (closeIdx === -1) return false;
      const inner = rest.slice(1, closeIdx).trim();
      rest = rest.slice(closeIdx + 1);
      const am = /^([a-zA-Z0-9_:-]+)(?:\s*(\^=|\$=|\*=|~=|=)\s*(?:"([^"]*)"|'([^']*)'|([^\]]+)))?$/.exec(inner);
      if (!am) return false;
      const attrName = am[1].toLowerCase();
      if (!el.hasAttribute(attrName)) return false;
      if (am[2]) {
        const op = am[2];
        const expected = (am[3] ?? am[4] ?? am[5] ?? '').replace(/\\"/g, '"').replace(/\\'/g, "'");
        const actual = el.getAttribute(attrName) ?? '';
        if (op === '=' && actual !== expected) return false;
        if (op === '^=' && !actual.startsWith(expected)) return false;
        if (op === '$=' && !actual.endsWith(expected)) return false;
        if (op === '*=' && !actual.includes(expected)) return false;
        if (op === '~=' && !actual.split(/\s+/).includes(expected)) return false;
      }
    } else {
      return false;
    }
  }
  return true;
}

function findBracketClose(s) {
  let inQ = null;
  for (let i = 1; i < s.length; i++) {
    const c = s[i];
    if (inQ) {
      if (c === inQ && s[i - 1] !== '\\') inQ = null;
    } else if (c === '"' || c === "'") {
      inQ = c;
    } else if (c === ']') {
      return i;
    }
  }
  return -1;
}

function matchesComplex(el, tokens, idx) {
  if (!matchesCompound(el, tokens[idx])) return false;
  if (idx === 0) return true;
  const comb = tokens[idx - 1];
  const prevIdx = idx - 2;
  if (comb === '>') {
    return el.parentElement ? matchesComplex(el.parentElement, tokens, prevIdx) : false;
  }
  let p = el.parentElement;
  while (p) {
    if (matchesComplex(p, tokens, prevIdx)) return true;
    p = p.parentElement;
  }
  return false;
}

function matchesSelectorList(el, sel) {
  if (!sel || typeof sel !== 'string') return false;
  for (const part of splitSelectors(sel)) {
    const tokens = tokenizeComplexSelector(part);
    if (tokens.length > 0 && matchesComplex(el, tokens, tokens.length - 1)) return true;
  }
  return false;
}

function querySelectorAllIn(root, sel) {
  const all = walkElements(root);
  const parts = splitSelectors(sel).map(tokenizeComplexSelector).filter((t) => t.length > 0);
  if (!parts.length) return [];
  const results = [];
  for (const el of all) {
    for (const tokens of parts) {
      if (matchesComplex(el, tokens, tokens.length - 1)) {
        results.push(el);
        break;
      }
    }
  }
  return results;
}

function createSubDocument(env) {
  const subDoc = new Node(9, null);
  subDoc.ownerDocument = subDoc;
  subDoc._env = env;
  subDoc.body = new Element('body', subDoc);
  subDoc.appendChild(subDoc.body);
  subDoc._buf = '';
  subDoc.open = () => { subDoc._buf = ''; };
  subDoc.write = (s) => { subDoc._buf += String(s ?? ''); };
  subDoc.close = () => { subDoc.body.innerHTML = subDoc._buf; };
  return subDoc;
}

/* =========================================================================
 * Storage, Fetch, Deferred, jQuery, & DOM Env Factory
 * ========================================================================= */

function makeStorage(throws, initial = {}) {
  const map = new Map(Object.entries(initial).map(([k, v]) => [String(k), String(v)]));
  const guard = () => {
    if (throws) {
      const err = new Error('The operation is insecure.');
      err.name = 'SecurityError';
      throw err;
    }
  };
  return {
    get length() { guard(); return map.size; },
    key(i) { guard(); return [...map.keys()][i] ?? null; },
    getItem(k) { guard(); return map.has(String(k)) ? map.get(String(k)) : null; },
    setItem(k, v) { guard(); map.set(String(k), String(v)); },
    removeItem(k) { guard(); map.delete(String(k)); },
    clear() { guard(); map.clear(); },
  };
}

function makeDeferred(promise) {
  const d = {
    then(onOk, onErr) { return promise.then(onOk, onErr); },
    catch(onErr) { return promise.catch(onErr); },
    done(fn) { promise.then((v) => { if (typeof fn === 'function') fn(v); }); return d; },
    fail(fn) { promise.catch((e) => { if (typeof fn === 'function') fn(e); }); return d; },
    always(fn) { promise.finally(() => { if (typeof fn === 'function') fn(); }); return d; },
  };
  return d;
}

export function createDomEnv(options = {}) {
  const {
    html = '',
    url = 'https://example.test/wp-admin/admin.php?page=horsetools-options',
    innerWidth = 1280,
    innerHeight = 800,
    screenWidth = 1280,
    userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)',
    localStorageThrows = false,
    sessionStorageThrows = false,
    localStorageData = {},
    sessionStorageData = {},
    fetchHandler = null,
    matchMediaMatches = false,
    globals = {},
  } = options;

  const env = {
    _timers: new Set(),
    _intervals: new Set(),
    _fetchCalls: [],
    _ajaxCalls: [],
    _clipboard: '',
    _observers: new Set(),
    _mutationQueue: [],
    _registeredBlocks: {},
    _qrInstances: [],
    _inlineHandlerRunner: null,
  };

  env._notifyMutation = (record) => {
    for (const obs of env._observers) {
      if (obs._matches(record)) obs._queue.push(record);
    }
  };

  env._flushMutations = () => {
    for (const obs of env._observers) {
      obs._deliver();
    }
  };

  env._invokeInlineHandler = (el, code, ev) => {
    if (typeof env._inlineHandlerRunner === 'function') {
      return env._inlineHandlerRunner(el, code, ev);
    }
    const fn = new Function('event', code);
    return fn.call(el, ev);
  };

  env._clearAllTimers = () => {
    for (const id of env._timers) clearTimeout(id);
    for (const id of env._intervals) clearInterval(id);
    env._timers.clear();
    env._intervals.clear();
  };

  const doc = new Node(9, null);
  doc.nodeName = '#document';
  doc.ownerDocument = doc;
  doc._env = env;
  doc.readyState = 'loading';
  doc.hidden = false;
  doc.visibilityState = 'visible';
  doc.title = 'Horse Tools Test';
  doc.activeElement = null;
  const cookies = new Map();

  Object.defineProperty(doc, 'cookie', {
    get() {
      return [...cookies.entries()].map(([k, v]) => `${k}=${v}`).join('; ');
    },
    set(val) {
      const first = String(val).split(';')[0];
      const eq = first.indexOf('=');
      if (eq !== -1) {
        cookies.set(first.slice(0, eq).trim(), first.slice(eq + 1).trim());
      }
    },
  });

  const wrappedHtml = /<html[\s>]/i.test(html)
    ? html
    : `<!doctype html><html><head></head><body>${html}</body></html>`;
  parseHtmlInto(wrappedHtml, doc, doc);

  const htmlEl = querySelectorAllIn(doc, 'html')[0] || (() => { const h = new Element('html', doc); doc.appendChild(h); return h; })();
  const headEl = querySelectorAllIn(htmlEl, 'head')[0] || (() => { const h = new Element('head', doc); htmlEl.insertBefore(h, htmlEl.firstChild); return h; })();
  const bodyEl = querySelectorAllIn(htmlEl, 'body')[0] || (() => { const b = new Element('body', doc); htmlEl.appendChild(b); return b; })();

  doc.documentElement = htmlEl;
  doc.head = headEl;
  doc.body = bodyEl;

  doc.createElement = (tag) => new Element(tag, doc);
  doc.createTextNode = (text) => new TextNode(text, doc);
  doc.createDocumentFragment = () => new DocumentFragment(doc);
  doc.getElementById = (id) => walkElements(doc).find((el) => el.id === String(id)) || null;
  doc.getElementsByClassName = (cls) => htmlEl.getElementsByClassName(cls);
  doc.getElementsByTagName = (tag) => htmlEl.getElementsByTagName(tag);
  doc.querySelector = (sel) => querySelectorAllIn(doc, sel)[0] || null;
  doc.querySelectorAll = (sel) => querySelectorAllIn(doc, sel);
  doc.execCommand = (cmd) => {
    if (String(cmd).toLowerCase() === 'copy') return true;
    return true;
  };
  doc.createTreeWalker = (root, whatToShow = NodeFilter.SHOW_ALL, filter = null) => {
    const nodes = [];
    const collect = (n) => {
      for (const c of n.childNodes || []) {
        let include = false;
        if (whatToShow === NodeFilter.SHOW_ALL) include = true;
        else if (c.nodeType === 1 && (whatToShow & NodeFilter.SHOW_ELEMENT)) include = true;
        else if (c.nodeType === 3 && (whatToShow & NodeFilter.SHOW_TEXT)) include = true;
        if (include && (!filter || (typeof filter === 'function' ? filter(c) : filter.acceptNode(c)) === NodeFilter.FILTER_ACCEPT)) {
          nodes.push(c);
        }
        collect(c);
      }
    };
    collect(root);
    let idx = -1;
    return {
      root,
      whatToShow,
      get currentNode() { return idx >= 0 ? nodes[idx] : root; },
      nextNode() {
        idx++;
        return idx < nodes.length ? nodes[idx] : null;
      },
    };
  };

  let parsedUrl = new URL(url);
  const locationObj = {
    get href() { return parsedUrl.href; },
    set href(v) { parsedUrl = new URL(v, parsedUrl.href); },
    get origin() { return parsedUrl.origin; },
    get protocol() { return parsedUrl.protocol; },
    get host() { return parsedUrl.host; },
    get hostname() { return parsedUrl.hostname; },
    get pathname() { return parsedUrl.pathname; },
    get search() { return parsedUrl.search; },
    get hash() { return parsedUrl.hash; },
    set hash(v) { parsedUrl.hash = v; },
    reload() { locationObj._reloaded = (locationObj._reloaded || 0) + 1; },
    assign(v) { parsedUrl = new URL(v, parsedUrl.href); },
  };

  class MutationObserverShim {
    constructor(cb) {
      this._cb = cb;
      this._targets = [];
      this._queue = [];
      this._scheduled = false;
    }
    observe(target, opts = {}) {
      this._targets.push({ target, opts });
      env._observers.add(this);
    }
    disconnect() {
      this._targets = [];
      this._queue = [];
      env._observers.delete(this);
    }
    takeRecords() {
      const q = this._queue;
      this._queue = [];
      return q;
    }
    _matches(record) {
      for (const { target, opts } of this._targets) {
        const matchTarget = record.target === target || (opts.subtree && target.contains(record.target));
        if (!matchTarget) continue;
        if (record.type === 'attributes' && opts.attributes) {
          if (!opts.attributeFilter || opts.attributeFilter.includes(record.attributeName)) {
            this._schedule();
            return true;
          }
        }
        if (record.type === 'childList' && opts.childList) {
          this._schedule();
          return true;
        }
      }
      return false;
    }
    _schedule() {
      if (this._scheduled) return;
      this._scheduled = true;
      queueMicrotask(() => this._deliver());
    }
    _deliver() {
      this._scheduled = false;
      if (this._queue.length === 0) return;
      const batch = this._queue;
      this._queue = [];
      this._cb(batch, this);
    }
  }

  async function doFetch(reqUrl, init = {}) {
    env._fetchCalls.push({ url: String(reqUrl), init });
    if (typeof fetchHandler === 'function') {
      const res = await fetchHandler(String(reqUrl), init);
      const ok = res?.ok !== undefined ? Boolean(res.ok) : ((res?.status ?? 200) >= 200 && (res?.status ?? 200) < 300);
      const status = res?.status ?? (ok ? 200 : 500);
      const textVal = res?.text !== undefined
        ? String(res.text)
        : (res?.json !== undefined ? JSON.stringify(res.json) : '');
      const jsonVal = res?.json !== undefined
        ? res.json
        : (() => { try { return JSON.parse(textVal); } catch { return {}; } })();
      return {
        ok,
        status,
        headers: new Map(Object.entries(res?.headers || {})),
        async json() { return jsonVal; },
        async text() { return textVal; },
      };
    }
    return {
      ok: true,
      status: 200,
      headers: new Map(),
      async json() { return { success: true, data: {} }; },
      async text() { return ''; },
    };
  }

  class XMLHttpRequestShim {
    constructor() {
      this.status = 0;
      this.readyState = 0;
      this.responseText = '';
      this.headers = {};
      this.onload = null;
      this.onerror = null;
    }
    open(method, reqUrl) {
      this._method = method;
      this._url = reqUrl;
      this.readyState = 1;
    }
    setRequestHeader(k, v) { this.headers[k] = v; }
    send(body = null) {
      doFetch(this._url, { method: this._method, headers: this.headers, body }).then(
        async (res) => {
          this.status = res.status;
          this.responseText = await res.text();
          this.readyState = 4;
          if (typeof this.onload === 'function') this.onload();
        },
        (err) => {
          this.readyState = 4;
          if (typeof this.onerror === 'function') this.onerror(err);
        }
      );
    }
  }

  class FileReaderShim {
    constructor() {
      this.result = null;
      this.onload = null;
      this.onerror = null;
    }
    readAsText(blob) {
      queueMicrotask(() => {
        this.result = typeof blob === 'string' ? blob : String(blob?._content ?? '');
        if (typeof this.onload === 'function') this.onload({ target: this });
      });
    }
    readAsArrayBuffer(blob) {
      queueMicrotask(() => {
        const str = typeof blob === 'string' ? blob : String(blob?._content ?? '');
        this.result = new TextEncoder().encode(str).buffer;
        if (typeof this.onload === 'function') this.onload({ target: this });
      });
    }
  }

  class BlobShim {
    constructor(parts = [], opts = {}) {
      this._content = parts.map((p) => String(p)).join('');
      this.type = opts.type || '';
      this.size = this._content.length;
    }
  }

  const winListeners = new Map();
  const windowObj = {
    document: doc,
    location: locationObj,
    navigator: {
      userAgent,
      clipboard: {
        async writeText(text) { env._clipboard = String(text); },
      },
    },
    screen: { width: screenWidth, height: 800 },
    innerWidth,
    innerHeight,
    pageYOffset: 0,
    scrollX: 0,
    scrollY: 0,
    scrollTo(xOrOpts, y) {
      if (typeof xOrOpts === 'object' && xOrOpts) {
        windowObj.pageYOffset = windowObj.scrollY = xOrOpts.top ?? 0;
      } else {
        windowObj.pageYOffset = windowObj.scrollY = Number(y ?? 0);
      }
    },
    localStorage: makeStorage(localStorageThrows, localStorageData),
    sessionStorage: makeStorage(sessionStorageThrows, sessionStorageData),
    getComputedStyle(el) {
      return {
        get display() { return el?.style?.display || 'block'; },
        getPropertyValue(prop) { return el?.style?.getPropertyValue(prop) || (prop === 'display' ? 'block' : ''); },
      };
    },
    matchMedia(query) {
      const listeners = [];
      const mql = {
        media: String(query),
        matches: typeof matchMediaMatches === 'function' ? Boolean(matchMediaMatches(query)) : Boolean(matchMediaMatches),
        addEventListener(type, fn) { if (type === 'change') listeners.push(fn); },
        removeEventListener(type, fn) { const i = listeners.indexOf(fn); if (i !== -1) listeners.splice(i, 1); },
        _trigger(nextVal) {
          mql.matches = Boolean(nextVal);
          for (const fn of [...listeners]) fn({ matches: mql.matches, media: mql.media });
        },
      };
      return mql;
    },
    addEventListener(type, fn, opts) {
      if (typeof fn !== 'function') return;
      if (!winListeners.has(type)) winListeners.set(type, []);
      winListeners.get(type).push({ fn, once: Boolean(opts?.once) });
    },
    removeEventListener(type, fn) {
      const list = winListeners.get(type);
      if (list) winListeners.set(type, list.filter((l) => l.fn !== fn));
    },
    dispatchEvent(ev) {
      if (!ev.target) ev.target = windowObj;
      ev.currentTarget = windowObj;
      const list = winListeners.get(ev.type) || [];
      for (const entry of [...list]) {
        if (entry.once) windowObj.removeEventListener(ev.type, entry.fn);
        entry.fn.call(windowObj, ev);
      }
      return !ev.defaultPrevented;
    },
    _listeners: winListeners,
    Event,
    CustomEvent,
    MouseEvent,
    KeyboardEvent,
    NodeFilter,
    MutationObserver: MutationObserverShim,
    XMLHttpRequest: XMLHttpRequestShim,
    FileReader: FileReaderShim,
    Blob: BlobShim,
    FormData,
    URL: Object.assign(URL, {
      _blobN: 0,
      createObjectURL() { return `blob:https://example.test/${++URL._blobN}`; },
      revokeObjectURL() {},
    }),
    URLSearchParams,
    Option: function OptionCtor(text = '', value = '') {
      const o = doc.createElement('option');
      o.textContent = text;
      o.value = value !== '' ? value : text;
      return o;
    },
    fetch: doFetch,
    atob: (b) => Buffer.from(String(b), 'base64').toString('binary'),
    btoa: (s) => Buffer.from(String(s), 'binary').toString('base64'),
    encodeURIComponent,
    decodeURIComponent,
    setTimeout: (fn, ms = 0, ...args) => {
      const id = setTimeout(() => { env._timers.delete(id); fn(...args); }, ms);
      env._timers.add(id);
      return id;
    },
    clearTimeout: (id) => { env._timers.delete(id); clearTimeout(id); },
    setInterval: (fn, ms = 0, ...args) => {
      const id = setInterval(() => fn(...args), ms);
      env._intervals.add(id);
      return id;
    },
    clearInterval: (id) => { env._intervals.delete(id); clearInterval(id); },
    requestAnimationFrame: (fn) => windowObj.setTimeout(() => fn(Date.now()), 0),
    cancelAnimationFrame: (id) => windowObj.clearTimeout(id),
    prompt: () => '',
    onbeforeunload: null,
    onload: null,
    onresize: null,
    console,
  };

  doc.defaultView = windowObj;

  // jQuery / $ Shim
  const dataStore = new WeakMap();
  function getElData(el) {
    if (!dataStore.has(el)) dataStore.set(el, {});
    return dataStore.get(el);
  }

  function jQuery(selectorOrEl, context) {
    if (typeof selectorOrEl === 'function') {
      if (doc.readyState !== 'loading') selectorOrEl(jQuery);
      else doc.addEventListener('DOMContentLoaded', () => selectorOrEl(jQuery));
      return jQuery(doc);
    }
    let items = [];
    if (!selectorOrEl) {
      items = [];
    } else if (selectorOrEl._isJq) {
      return selectorOrEl;
    } else if (typeof selectorOrEl === 'string') {
      const trimmed = selectorOrEl.trim();
      if (trimmed.startsWith('<')) {
        const frag = parseHtmlFragment(trimmed, doc);
        items = frag.children;
      } else {
        const root = context ? (context._isJq ? context[0] : context) : doc;
        items = root ? querySelectorAllIn(root, trimmed) : [];
      }
    } else if (Array.isArray(selectorOrEl)) {
      items = selectorOrEl.filter(Boolean);
    } else {
      items = [selectorOrEl];
    }

    const jq = {
      _isJq: true,
      length: items.length,
      each(fn) {
        items.forEach((el, idx) => fn.call(el, idx, el));
        return jq;
      },
      ready(fn) {
        if (doc.readyState !== 'loading') fn(jQuery);
        else doc.addEventListener('DOMContentLoaded', () => fn(jQuery));
        return jq;
      },
      on(events, selOrFn, maybeFn) {
        const evList = String(events).trim().split(/\s+/);
        const delegSel = typeof selOrFn === 'string' ? selOrFn : null;
        const handler = typeof selOrFn === 'function' ? selOrFn : maybeFn;
        if (typeof handler !== 'function') return jq;
        for (const el of items) {
          for (const evName of evList) {
            const baseEv = evName.split('.')[0];
            el.addEventListener(baseEv, (e) => {
              if (delegSel) {
                const match = e.target?.closest ? e.target.closest(delegSel) : null;
                if (match && el.contains(match)) handler.call(match, e);
              } else {
                handler.call(el, e);
              }
            });
          }
        }
        return jq;
      },
      off() { return jq; },
      click(fn) {
        if (typeof fn === 'function') return jq.on('click', fn);
        items.forEach((el) => { if (typeof el.click === 'function') el.click(); });
        return jq;
      },
      change(fn) {
        if (typeof fn === 'function') return jq.on('change', fn);
        items.forEach((el) => el.dispatchEvent(new Event('change', { bubbles: true })));
        return jq;
      },
      trigger(evName, detail) {
        const base = String(evName).split('.')[0];
        items.forEach((el) => el.dispatchEvent(new CustomEvent(base, { bubbles: true, detail })));
        return jq;
      },
      val(v) {
        if (v === undefined) return items[0] ? items[0].value : undefined;
        items.forEach((el) => { el.value = v; });
        return jq;
      },
      text(t) {
        if (t === undefined) return items.map((el) => el.textContent).join('');
        items.forEach((el) => { el.textContent = t; });
        return jq;
      },
      html(h) {
        if (h === undefined) return items[0] ? items[0].innerHTML : '';
        items.forEach((el) => { el.innerHTML = h; });
        return jq;
      },
      attr(k, v) {
        if (v === undefined) return items[0]?.getAttribute?.(k) ?? undefined;
        items.forEach((el) => el.setAttribute?.(k, v));
        return jq;
      },
      prop(k, v) {
        if (v === undefined) return items[0]?.[k];
        items.forEach((el) => { el[k] = v; });
        return jq;
      },
      data(k, v) {
        if (!items[0]) return v === undefined ? undefined : jq;
        if (v === undefined) {
          const store = getElData(items[0]);
          if (k in store) return store[k];
          const attrVal = items[0].getAttribute?.('data-' + camelToKebab(k));
          return attrVal ?? undefined;
        }
        items.forEach((el) => { getElData(el)[k] = v; });
        return jq;
      },
      css(kOrObj, v) {
        if (typeof kOrObj === 'string' && v === undefined) {
          return items[0]?.style?.[kOrObj] || '';
        }
        const pairs = typeof kOrObj === 'object' ? Object.entries(kOrObj) : [[kOrObj, v]];
        items.forEach((el) => {
          for (const [pk, pv] of pairs) el.style[pk] = pv;
        });
        return jq;
      },
      addClass(c) {
        const cls = String(c).trim().split(/\s+/).filter(Boolean);
        items.forEach((el) => el.classList?.add(...cls));
        return jq;
      },
      removeClass(c) {
        const cls = String(c).trim().split(/\s+/).filter(Boolean);
        items.forEach((el) => el.classList?.remove(...cls));
        return jq;
      },
      toggleClass(c, force) {
        const cls = String(c).trim().split(/\s+/).filter(Boolean);
        items.forEach((el) => cls.forEach((x) => el.classList?.toggle(x, force)));
        return jq;
      },
      hasClass(c) { return items.some((el) => el.classList?.contains(c)); },
      is(sel) {
        if (sel === ':checked') return items.some((el) => Boolean(el.checked));
        if (sel === ':visible') return items.some((el) => !el.hidden && el.style?.display !== 'none');
        return items.some((el) => el.matches?.(sel));
      },
      closest(sel) {
        const found = [];
        for (const el of items) {
          const c = el.closest?.(sel);
          if (c && !found.includes(c)) found.push(c);
        }
        return jQuery(found);
      },
      find(sel) {
        const found = [];
        for (const el of items) {
          for (const m of querySelectorAllIn(el, sel)) {
            if (!found.includes(m)) found.push(m);
          }
        }
        return jQuery(found);
      },
      parent() {
        const found = [];
        for (const el of items) {
          if (el.parentElement && !found.includes(el.parentElement)) found.push(el.parentElement);
        }
        return jQuery(found);
      },
      not(selOrJq) {
        if (typeof selOrJq === 'string') return jQuery(items.filter((el) => !el.matches?.(selOrJq)));
        const excl = new Set(selOrJq?._isJq ? [...Array(selOrJq.length)].map((_, i) => selOrJq[i]) : [selOrJq]);
        return jQuery(items.filter((el) => !excl.has(el)));
      },
      append(content) {
        items.forEach((el) => {
          if (typeof content === 'string') el.insertAdjacentHTML('beforeend', content);
          else if (content?._isJq) for (let i = 0; i < content.length; i++) el.appendChild(content[i]);
          else if (content?.nodeType) el.appendChild(content);
        });
        return jq;
      },
      prepend(content) {
        items.forEach((el) => {
          if (typeof content === 'string') el.insertAdjacentHTML('afterbegin', content);
          else if (content?._isJq) for (let i = content.length - 1; i >= 0; i--) el.insertBefore(content[i], el.firstChild);
          else if (content?.nodeType) el.insertBefore(content, el.firstChild);
        });
        return jq;
      },
      empty() { items.forEach((el) => { el.innerHTML = ''; }); return jq; },
      remove() { items.forEach((el) => el.remove?.()); return jq; },
      show() { items.forEach((el) => { if (el.style) el.style.display = 'block'; }); return jq; },
      hide() { items.forEach((el) => { if (el.style) el.style.display = 'none'; }); return jq; },
      fadeIn(dur, cb) { jq.show(); if (typeof cb === 'function') cb(); return jq; },
      fadeOut(dur, cb) { jq.hide(); if (typeof cb === 'function') cb(); return jq; },
      focus() { items[0]?.focus?.(); return jq; },
      height() { return items[0] === windowObj ? innerHeight : (items[0]?.offsetHeight ?? 0); },
      scrollTop(v) {
        if (v === undefined) return items[0]?.scrollTop ?? windowObj.pageYOffset;
        items.forEach((el) => {
          if (el === windowObj) windowObj.pageYOffset = Number(v);
          else el.scrollTop = Number(v);
        });
        return jq;
      },
      offset() { return { top: 0, left: 0 }; },
      animate(props, dur, cb) { jq.css(props); if (typeof cb === 'function') cb(); return jq; },
      serialize() {
        const form = items[0];
        if (!form || !form.querySelectorAll) return '';
        const params = new URLSearchParams();
        for (const el of form.querySelectorAll('input, select, textarea')) {
          if (!el.name || el.disabled) continue;
          if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) continue;
          params.append(el.name, el.value);
        }
        return params.toString();
      },
      modal() { return jq; },
      sortable() { return jq; },
      select2() { return jq; },
    };
    items.forEach((el, i) => { jq[i] = el; });
    return jq;
  }

  jQuery.ajax = (opts = {}) => {
    const targetUrl = opts.url || windowObj.ajaxurl || 'https://example.test/wp-admin/admin-ajax.php';
    const method = (opts.type || opts.method || 'GET').toUpperCase();
    env._ajaxCalls.push({ url: targetUrl, method, data: opts.data });
    const promise = doFetch(targetUrl, {
      method,
      body: opts.data,
      headers: opts.headers || {},
    }).then(async (res) => {
      if (!res.ok) {
        const err = { status: res.status, responseText: await res.text() };
        if (typeof opts.error === 'function') opts.error(err, 'error', String(res.status));
        if (typeof opts.complete === 'function') opts.complete(err, 'error');
        throw err;
      }
      const text = await res.text();
      let payload = text;
      if (opts.dataType === 'json' || text.trim().startsWith('{') || text.trim().startsWith('[')) {
        try { payload = JSON.parse(text); } catch { /* keep string */ }
      }
      if (typeof opts.success === 'function') opts.success(payload, 'success', res);
      if (typeof opts.complete === 'function') opts.complete(res, 'success');
      return payload;
    });
    return makeDeferred(promise);
  };

  jQuery.post = (reqUrl, data, cb, dataType) => {
    if (typeof data === 'function') {
      cb = data;
      data = undefined;
    }
    return jQuery.ajax({ url: reqUrl, method: 'POST', data, success: cb, dataType });
  };

  // WordPress & Plugin Global Stubs
  const wpStub = {
    media(opts = {}) {
      const cbs = {};
      let selected = { id: 42, url: 'https://example.test/wp-content/uploads/sample.png' };
      const frame = {
        opts,
        on(ev, fn) { cbs[ev] = fn; return frame; },
        open() { env._lastMediaFrame = frame; },
        state: () => ({ get: () => ({ first: () => ({ toJSON: () => selected }) }) }),
        _select(att) { selected = att; if (cbs.select) cbs.select(); },
      };
      return frame;
    },
    element: {
      createElement: (type, props, ...children) => ({ type, props: props || {}, children }),
      useState: (init) => [init, () => {}],
      useEffect: () => {},
      RawHTML: ({ children }) => children,
    },
    components: {
      ComboboxControl: (p) => p,
      SelectControl: (p) => p,
      TextareaControl: (p) => p,
    },
    blockEditor: {
      useBlockProps: () => ({}),
    },
    blocks: {
      registerBlockType(name, cfg) {
        env._registeredBlocks[name] = cfg;
      },
    },
  };

  const codeMirrorStub = {
    fromTextArea(ta, cfg) {
      const ed = {
        _ta: ta,
        _cfg: cfg,
        _val: ta.value || '',
        _listeners: {},
        _refreshed: 0,
        on(ev, fn) { ed._listeners[ev] = fn; },
        getTextArea() { return ed._ta; },
        getValue() { return ed._val; },
        setValue(v) { ed._val = String(v); if (ed._listeners.change) ed._listeners.change(ed); },
        refresh() { ed._refreshed++; },
      };
      return ed;
    },
  };

  function QRCodeStub(el, opts) {
    env._qrInstances.push({ el, opts });
  }
  QRCodeStub.CorrectLevel = { L: 1, M: 0, Q: 3, H: 2 };

  const darkReaderStub = {
    _on: false,
    _cfg: null,
    enable(cfg) { this._on = true; this._cfg = cfg; },
    disable() { this._on = false; },
    isEnabled() { return this._on; },
  };

  const qtagsStub = {
    _buttons: {},
    addButton(id, label, cb) { this._buttons[id] = { id, label, cb }; },
    insertContent() {},
  };

  const tinymceStub = {
    _plugins: {},
    PluginManager: { add(id, fn) { tinymceStub._plugins[id] = fn; } },
    get() { return null; },
    triggerSave() {},
  };

  Object.assign(windowObj, {
    window: windowObj,
    self: windowObj,
    globalThis: windowObj,
    jQuery,
    $: jQuery,
    ajaxurl: 'https://example.test/wp-admin/admin-ajax.php',
    wp: wpStub,
    CodeMirror: codeMirrorStub,
    QRCode: QRCodeStub,
    DarkReader: darkReaderStub,
    QTags: qtagsStub,
    tinymce: tinymceStub,
    XLSX: { read: () => ({ SheetNames: [], Sheets: {} }), utils: { sheet_to_json: () => [] } },
    ...globals,
  });

  env.window = windowObj;
  env.document = doc;
  env.jQuery = jQuery;
  env.$ = jQuery;
  return env;
}

/* =========================================================================
 * DOM Inspection Helpers
 * ========================================================================= */

export function findDuplicateIds(doc) {
  const counts = new Map();
  for (const el of doc.querySelectorAll('[id]')) {
    const id = el.getAttribute('id');
    if (!id) continue;
    counts.set(id, (counts.get(id) || 0) + 1);
  }
  const dups = [];
  for (const [id, count] of counts.entries()) {
    if (count > 1) dups.push({ id, count });
  }
  return dups;
}

export function findButtonsWithoutType(doc, formSelector = 'form') {
  const missing = [];
  for (const form of doc.querySelectorAll(formSelector)) {
    for (const btn of form.querySelectorAll('button')) {
      const explicit = btn.getAttribute('type');
      if (!explicit || !['button', 'submit', 'reset'].includes(explicit.toLowerCase())) {
        missing.push(btn);
      }
    }
  }
  return missing;
}

export function findUnclosedTabs(doc) {
  const issues = [];
  for (const btn of doc.querySelectorAll('.sotab')) {
    const onclick = btn.getAttribute('onclick') || '';
    const m = /httab\s*\(\s*event\s*,\s*['"]([^'"]+)['"]\s*\)/.exec(onclick);
    if (!m) {
      issues.push({ type: 'missing-httab-target', onclick });
      continue;
    }
    const targetId = m[1];
    const pane = doc.getElementById(targetId);
    if (!pane) {
      issues.push({ type: 'missing-tab-pane', targetId });
    }
  }
  for (const pane of doc.querySelectorAll('.sotab-box')) {
    const nested = pane.querySelector('.sotab-box');
    if (nested) {
      issues.push({ type: 'nested-sotab-box', parentId: pane.id, childId: nested.id });
    }
  }
  return issues;
}
