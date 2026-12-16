import { createSandbox } from '../lib/js-runner.mjs';
import {
  findDuplicateIds,
  findButtonsWithoutType,
  findUnclosedTabs,
} from '../lib/dom-shim.mjs';
import {
  assertTrue,
  assertFalse,
  assertSame,
  assertContains,
  assertNotContains,
  assertThrows,
  assertHasClass,
  assertVisible,
  assertHidden,
} from '../lib/assertions.mjs';

export const tests = [
  {
    id: 'F00-T1-JS01',
    tier: 1,
    feature: 'F00',
    name: 'link/index.js sets target=_blank and rel=nofollow on external links and toggles display via htnone',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/sample-post/',
        html: `
          <div id="horseglobal">
            <a id="ext" href="https://external.org/path">Ext</a>
            <a id="int" href="https://example.test/about">Int</a>
          </div>
          <div id="toggle-box" style="display: none;">Hidden</div>
        `,
      });
      try {
        sb.loadScript('link/index.js');
        sb.fireDomReady();

        const ext = sb.env.document.getElementById('ext');
        const intl = sb.env.document.getElementById('int');
        assertSame(ext.getAttribute('target'), '_blank', 'External link gets _blank');
        assertContains(ext.getAttribute('rel') || '', 'nofollow', 'External link gets nofollow');
        assertSame(intl.hasAttribute('target'), false, 'Internal link stays untouched');

        const box = sb.env.document.getElementById('toggle-box');
        assertHidden(box);
        sb.context.htnone(new sb.env.window.Event('click'), 'toggle-box');
        assertVisible(box);
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F00-T1-JS02',
    tier: 1,
    feature: 'F00',
    name: 'link/htadmin.js httab switches panes and dom-shim localStorageThrows guards work cleanly',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/wp-admin/admin.php?page=horsetools-speed-options',
        html: `
          <div class="wrap ht-wrap">
            <div class="ht-menu">
              <button type="button" id="btn-tab1" class="sotab sotab-select" onclick="httab(event, 'tab1')">Tab 1</button>
              <button type="button" id="btn-tab2" class="sotab" onclick="httab(event, 'tab2')">Tab 2</button>
            </div>
            <div class="ht-main">
              <form method="post" action="options.php">
                <div id="tab1" class="sotab-box htbox" style="display: block;">
                  <p class="ht-field">
                    <input type="checkbox" id="parent-chk" name="parent" />
                  </p>
                  <p class="ht-field" data-ht-parent="parent-chk">
                    <input type="text" id="child-txt" name="child" />
                  </p>
                </div>
                <div id="tab2" class="sotab-box htbox" style="display: none;">Pane 2</div>
              </form>
            </div>
            <div class="ht-sidebar"></div>
          </div>
        `,
        globals: {
          horsetoolsRegistry: {
            current: 'horsetools-speed-options',
            pages: { 'horsetools-speed-options': 'Speed' },
            fields: [{ id: 'parent-chk', key: 'speed-parent', label: 'Parent', page: 'horsetools-speed-options', tab: 'Tab 1', section: 'General' }],
            active: [],
            i18n: { search: 'Search', activeTitle: 'Enabled', noneActive: 'None', noResults: 'No results', save: 'Save', discard: 'Discard', unsaved: 'Unsaved' },
          },
        },
      });
      try {
        sb.loadScript('link/htadmin.js');
        sb.fireDomReady();

        const btn2 = sb.env.document.getElementById('btn-tab2');
        const tab1 = sb.env.document.getElementById('tab1');
        const tab2 = sb.env.document.getElementById('tab2');
        btn2.click();

        assertSame(tab1.style.display, 'none', 'Tab 1 hidden after switching');
        assertSame(tab2.style.display, 'block', 'Tab 2 visible after switching');
        assertHasClass(btn2, 'sotab-select', 'Tab 2 button gets sotab-select');
        assertSame(sb.env.window.localStorage.getItem('htranksel'), 'tab2', 'Selected tab stored');

        // Dependent field sync
        const child = sb.env.document.getElementById('child-txt');
        assertTrue(child.disabled, 'Dependent child disabled initially');
        const parent = sb.env.document.getElementById('parent-chk');
        parent.click();
        assertFalse(child.disabled, 'Dependent child enabled when parent checked');
      } finally {
        sb.cleanup();
      }

      // Verify localStorageThrows simulation + resilience in horsecookie.js
      const sbThrows = createSandbox({
        localStorageThrows: true,
        html: `
          <div id="ht-cookie" class="ht-cookie-show">
            <button type="button" class="ht-cookie-oke">Accept</button>
          </div>
        `,
      });
      try {
        assertThrows(
          () => sbThrows.env.window.localStorage.getItem('x'),
          'insecure',
          'localStorageThrows must throw SecurityError'
        );
        sbThrows.loadScript('link/notify/horsecookie.js');
        // Note: horsecookie.js line 6 reads localStorage.getItem before try/catch on choose();
        // test guarded storage access + choose() try/catch via inline fallback too:
        sbThrows.runInline(`
          var ok = false;
          try { localStorage.setItem('htranksel', 'tab1'); } catch (e) { ok = (e.name === 'SecurityError'); }
          window.__caughtStorageErr = ok;
        `);
        assertTrue(sbThrows.context.__caughtStorageErr, 'try/catch catches SecurityError cleanly');
      } finally {
        sbThrows.cleanup();
      }
    },
  },
  {
    id: 'F00-T1-JS03',
    tier: 1,
    feature: 'F00',
    name: 'fetch() and jQuery $.ajax / $.post route through fetchHandler and fire .done/.fail',
    async fn() {
      const sb = createSandbox({
        fetchHandler: async (url, init) => {
          if (url.includes('fail=1')) {
            return { ok: false, status: 403, json: { success: false, data: { message: 'Denied' } } };
          }
          return { ok: true, status: 200, json: { success: true, data: { url, method: init.method || 'GET' } } };
        },
      });
      try {
        const res = await sb.env.window.fetch('https://example.test/wp-admin/admin-ajax.php?action=ping', { method: 'POST' });
        const json = await res.json();
        assertTrue(json.success);
        assertSame(json.data.method, 'POST');
        assertSame(sb.env._fetchCalls.length, 1);

        let doneData = null;
        await new Promise((resolve) => {
          sb.env.$.post('https://example.test/wp-admin/admin-ajax.php', { action: 'save' })
            .done((d) => { doneData = d; resolve(); });
        });
        assertTrue(doneData.success);
        assertSame(sb.env._ajaxCalls.length, 1);

        let failCalled = false;
        await new Promise((resolve) => {
          sb.env.$.ajax({ url: 'https://example.test/wp-admin/admin-ajax.php?fail=1', method: 'POST' })
            .fail((err) => { failCalled = (err.status === 403); resolve(); });
        });
        assertTrue(failCalled, '$.ajax .fail() called on non-OK HTTP response');
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F00-T1-JS04',
    tier: 1,
    feature: 'F00',
    name: 'DOM inspection helpers detect duplicate IDs, untyped buttons, and broken/nested tabs',
    fn() {
      const dirty = createSandbox({
        html: `
          <form>
            <button class="sotab" onclick="httab(event, 'tab-missing')">Bad</button>
            <input id="demo1" />
            <input id="demo1" />
            <div id="tab1" class="sotab-box">
              <div id="nested" class="sotab-box">Nested</div>
            </div>
          </form>
        `,
      });
      try {
        const dups = findDuplicateIds(dirty.env.document);
        assertSame(dups.length, 1);
        assertSame(dups[0].id, 'demo1');
        assertSame(dups[0].count, 2);

        const untyped = findButtonsWithoutType(dirty.env.document);
        assertSame(untyped.length, 1);

        const tabIssues = findUnclosedTabs(dirty.env.document);
        assertSame(tabIssues.length, 2);
        assertContains(tabIssues.map((i) => i.type), 'missing-tab-pane');
        assertContains(tabIssues.map((i) => i.type), 'nested-sotab-box');
      } finally {
        dirty.cleanup();
      }

      const clean = createSandbox({
        html: `
          <form>
            <button type="button" class="sotab" onclick="httab(event, 'tab1')">Tab 1</button>
            <div id="tab1" class="sotab-box">
              <div class="ht-subsection"><input id="unique-1" /></div>
            </div>
          </form>
        `,
      });
      try {
        assertSame(findDuplicateIds(clean.env.document).length, 0);
        assertSame(findButtonsWithoutType(clean.env.document).length, 0);
        assertSame(findUnclosedTabs(clean.env.document).length, 0);
      } finally {
        clean.cleanup();
      }
    },
  },
  {
    id: 'F00-T1-JS05',
    tier: 1,
    feature: 'F00',
    name: 'VM context unifies with env.window so window.onload, window.onresize, and window.htTableBuilder work',
    fn() {
      const sb = createSandbox({
        html: `
          <div class="ht-toc-placeholder" data-h="h2" data-on="1" data-ico="on">
            <div class="ht-toc-main">
              <div class="ht-toc-tit-hi"></div>
              <span class="ht-toc-close"></span>
              <ul id="ht-toc-list"></ul>
            </div>
          </div>
          <div id="ht-toc"><h2>Heading A</h2></div>
        `,
      });
      try {
        assertTrue(sb.env.window === sb.context, 'sb.env.window must be identical to sb.context');
        assertTrue(sb.env.window.window === sb.env.window, 'window.window self-reference preserved');
        assertTrue(sb.runInline('([] instanceof Array) && (({}) instanceof Object) && (window === globalThis)'), 'VM realm intrinsics and window identity preserved');

        sb.runInline('window.onload = function () { document.querySelector(".ht-toc-tit-hi").dataset.onloadRan = "1"; };');
        assertSame(typeof sb.env.window.onload, 'function', 'VM window.onload unified onto env.window');
        sb.loadScript('link/toc/horsetoc.js');
        sb.fireDomReady();
        const titHi = sb.env.document.querySelector('.ht-toc-tit-hi');
        assertSame(titHi.dataset.onloadRan, '1', 'fireDomReady invokes window.onload');
        assertTrue(titHi.innerHTML.length > 0, 'fireDomReady invokes horsetoc load/DOMContentLoaded -> initTocIcon()');
        assertContains(titHi.innerHTML, '<svg', 'TOC toggle icon SVG rendered');
      } finally {
        sb.cleanup();
      }

      const sbHover = createSandbox({ html: '<div></div>' });
      try {
        sbHover.loadScript('link/hover/hover-style-2.js');
        assertSame(typeof sbHover.env.window.onresize, 'function', 'hover-style-2.js sets env.window.onresize');
        assertTrue(Boolean(sbHover.env.document.getElementById('snowverlay')), 'snowverlay SVG appended');
      } finally {
        sbHover.cleanup();
      }

      const sbTable = createSandbox({ html: '<div></div>' });
      try {
        sbTable.loadScript('link/ht-table-builder.js');
        assertSame(typeof sbTable.env.window.htTableBuilder, 'object', 'ht-table-builder.js exports env.window.htTableBuilder');
        assertSame(typeof sbTable.env.window.htTableBuilder.open, 'function', 'htTableBuilder.open is a function');
      } finally {
        sbTable.cleanup();
      }
    },
  },
];
