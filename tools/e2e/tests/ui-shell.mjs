import fs from 'node:fs';
import path from 'node:path';
import { createSandbox, REPO_ROOT } from '../lib/js-runner.mjs';
import {
  findDuplicateIds,
  findButtonsWithoutType,
  findUnclosedTabs,
} from '../lib/dom-shim.mjs';
import {
  AssertionError,
  assertTrue,
  assertFalse,
  assertSame,
  assertContains,
  assertNotContains,
  assertHasClass,
  assertVisible,
  assertHidden,
} from '../lib/assertions.mjs';

const VENDOR_JS_EXCLUDE = new Set([
  'select2.js',
  'xlsx.mini.min.js',
  'instantpage.js',
  'jquery-modal.js',
  'smooth-scroll.min.js',
]);

const VENDOR_DIR_PREFIXES = [
  'link/google-api/',
  'link/svg-sanitize/',
  'link/tinyMCE/',
  'link/codeline/',
  'link/glightbox/',
  'link/photoswipe/',
  'link/color/',
  'link/tabler/',
];

function walkFiles(dir, exts, out = []) {
  if (!fs.existsSync(dir)) return out;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      walkFiles(full, exts, out);
    } else if (entry.isFile() && exts.includes(path.extname(entry.name).toLowerCase())) {
      out.push(full);
    }
  }
  return out;
}

function collectNonVendorScripts() {
  const linkFiles = walkFiles(path.join(REPO_ROOT, 'link'), ['.js', '.mjs'])
    .map((f) => path.relative(REPO_ROOT, f).replace(/\\/g, '/'))
    .filter((rel) => {
      if (VENDOR_DIR_PREFIXES.some((p) => rel.startsWith(p))) return false;
      if (VENDOR_JS_EXCLUDE.has(path.basename(rel))) return false;
      if (rel === 'link/shortcode/qrcode.min.js') return false;
      return true;
    });

  const e2eFiles = walkFiles(path.join(REPO_ROOT, 'tools', 'e2e'), ['.js', '.mjs'])
    .map((f) => path.relative(REPO_ROOT, f).replace(/\\/g, '/'));

  return [...new Set([...linkFiles, ...e2eFiles])].sort();
}

export const tests = [
  // =========================================================================
  // TIER 1 — HAPPY-PATH FUNCTIONAL E2E
  // =========================================================================
  {
    id: 'F18-T1-JS01',
    tier: 1,
    feature: 'F18',
    name: 'node --check (syntaxCheck) passes on all non-vendor JS/MJS files in link/ and tools/e2e/',
    fn() {
      const files = collectNonVendorScripts();
      assertTrue(files.length >= 25, `Expected >= 25 non-vendor JS/MJS files, found ${files.length}`);
      const sb = createSandbox();
      try {
        for (const rel of files) {
          assertTrue(sb.syntaxCheck(rel), `Syntax check failed for ${rel}`);
        }
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F18-T1-JS02',
    tier: 1,
    feature: 'F18',
    name: 'htadmin.js dirty bar works on both admin-post.php?action=horsetools_save and options.php, plus dependent fields',
    fn() {
      for (const formMode of ['admin-post', 'options']) {
        const formTag = formMode === 'admin-post'
          ? '<form id="ht-form" method="post" action="https://example.test/wp-admin/admin-post.php"><input type="hidden" name="action" value="horsetools_save">'
          : '<form id="ht-form" method="post" action="https://example.test/wp-admin/options.php">';

        const sb = createSandbox({
          url: 'https://example.test/wp-admin/admin.php?page=horsetools-speed-options',
          html: `
            <div class="wrap ht-wrap">
              <div class="ht-menu">
                <button type="button" class="sotab sotab-select" onclick="httab(event, 'sp-tab1')">Tab 1</button>
              </div>
              <div class="ht-main">
                ${formTag}
                  <div id="sp-tab1" class="sotab-box htbox">
                    <p class="ht-field">
                      <input type="checkbox" id="speed-master" name="horsetools_settings[speed-master]" value="1" />
                    </p>
                    <p class="ht-field" id="dep-wrap" data-ht-parent="speed-master">
                      <input type="text" id="speed-child" name="horsetools_settings[speed-child]" value="10" />
                    </p>
                  </div>
                </form>
              </div>
              <div class="ht-sidebar"></div>
            </div>
          `,
        });
        try {
          sb.loadScript('link/htadmin.js');
          sb.fireDomReady();

          const master = sb.env.document.getElementById('speed-master');
          const child = sb.env.document.getElementById('speed-child');
          const depWrap = sb.env.document.getElementById('dep-wrap');

          assertTrue(child.disabled, `${formMode}: dependent input starts disabled`);
          assertHasClass(depWrap, 'ht-dep-off');

          // Change master -> enables child and shows dirty bar (count = 1).
          master.checked = true;
          master.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
          assertFalse(child.disabled, `${formMode}: dependent input enabled when parent checked`);
          assertFalse(depWrap.classList.contains('ht-dep-off'));
          assertHasClass(sb.env.document.body, 'ht-is-dirty');
          const bar = sb.env.document.querySelector('.ht-dirty-bar');
          assertTrue(Boolean(bar), `${formMode}: dirty bar rendered`);
          assertContains(bar.querySelector('.ht-dirty-text').textContent, '(1)');

          // Change same field again -> distinct field count remains (1).
          master.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
          assertContains(bar.querySelector('.ht-dirty-text').textContent, '(1)');

          // Change child -> distinct field count becomes (2).
          child.value = '20';
          child.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
          assertContains(bar.querySelector('.ht-dirty-text').textContent, '(2)');

          // horsetools:saved CustomEvent clears dirty bar.
          sb.env.document.dispatchEvent(new sb.env.window.CustomEvent('horsetools:saved', { bubbles: true }));
          assertFalse(sb.env.document.body.classList.contains('ht-is-dirty'));
          assertSame(sb.env.document.querySelector('.ht-dirty-bar'), null);

          // Change again and test Discard -> location.reload() + Save -> form.submit().
          child.value = '30';
          child.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
          const bar2 = sb.env.document.querySelector('.ht-dirty-bar');
          bar2.querySelector('.ht-dirty-discard').click();
          assertSame(sb.env.window.location._reloaded, 1, `${formMode}: Discard reloads page`);

          bar2.querySelector('.ht-dirty-save').click();
          const form = sb.env.document.getElementById('ht-form');
          assertTrue(form._submitted, `${formMode}: Save submits form`);
          assertSame(sb.env.window.onbeforeunload, null, 'Save clears beforeunload warning');
        } finally {
          sb.cleanup();
        }
      }
    },
  },
  {
    id: 'F18-T1-JS03',
    tier: 1,
    feature: 'F18',
    name: 'htadmin.js httab, htSelectedRank, Vietnamese normText sidebar search, and #ht-jump deep-linking work',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/wp-admin/admin.php?page=horsetools-speed-options#ht-jump=sec-target',
        localStorageData: { htranksel: 'tab1' },
        html: `
          <div class="wrap ht-wrap">
            <div class="ht-menu">
              <button type="button" id="b-tab1" class="sotab sotab-select" onclick="httab(event, 'tab1')">Tab 1</button>
              <button type="button" id="b-tab2" class="sotab" onclick="httab(event, 'tab2')">Tab 2</button>
            </div>
            <div class="ht-main">
              <form method="post" action="https://example.test/wp-admin/admin-post.php?action=horsetools_save">
                <input type="hidden" name="action" value="horsetools_save">
                <div id="tab1" class="sotab-box htbox" style="display:block">
                  <textarea class="ht-dev">body{}</textarea>
                </div>
                <div id="tab2" class="sotab-box htbox" style="display:none">
                  <p class="ht-field" id="row-target">
                    <input type="checkbox" id="sec-target" name="horsetools_settings[sec-target]" />
                  </p>
                </div>
              </form>
            </div>
            <div class="ht-sidebar"></div>
          </div>
        `,
        globals: {
          horsetoolsRegistry: {
            current: 'horsetools-speed-options',
            pages: {
              'horsetools-speed-options': 'Tốc độ',
              'horsetools-seo-options': 'SEO',
              'horsetools-content-options': 'Bảng biểu',
            },
            fields: [
              { id: 'sec-target', key: 'sec-target', label: 'Bảo mật đăng nhập', page: 'horsetools-speed-options', tab: 'Tab 2', section: 'General' },
              { id: 'remote-opt', key: 'remote-opt', label: 'Đường dẫn thân thiện', page: 'horsetools-seo-options', tab: 'Tab 1', section: 'SEO' },
            ],
            active: ['sec-target'],
            i18n: { search: 'Search...', activeTitle: 'Enabled', noneActive: 'None', noResults: 'No results', save: 'Save', discard: 'Discard', unsaved: 'Unsaved' },
          },
        },
      });
      try {
        sb.loadScript('link/htadmin.js');
        sb.fireDomReady();

        // #ht-jump=sec-target should override htranksel=tab1, reveal tab2, flash row, and focus target.
        const tab1 = sb.env.document.getElementById('tab1');
        const tab2 = sb.env.document.getElementById('tab2');
        const target = sb.env.document.getElementById('sec-target');
        const row = sb.env.document.getElementById('row-target');
        assertSame(tab1.style.display, 'none', 'Tab 1 hidden after #ht-jump to tab2 control');
        assertSame(tab2.style.display, 'block', 'Tab 2 visible after #ht-jump');
        assertHasClass(row, 'ht-flash');
        assertSame(sb.env.document.activeElement, target);

        // CodeMirror instance attached & refreshed on tab switch.
        const cm = sb.env.$('.ht-dev').data('CodeMirrorInstance');
        assertTrue(Boolean(cm) && cm._refreshed >= 1, 'CodeMirror refreshed on httab');

        // Sidebar Vietnamese diacritic-insensitive search: "bao mat" -> "Bảo mật đăng nhập".
        const searchInp = sb.env.document.querySelector('.ht-side-search');
        assertTrue(Boolean(searchInp));
        searchInp.value = 'bao mat';
        searchInp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        const hits = sb.env.document.querySelectorAll('.ht-side-list')[0].querySelectorAll('li button');
        assertSame(hits.length, 1);
        assertContains(hits[0].textContent, 'Bảo mật đăng nhập');

        // Page entry search: "bang bieu" -> "Bảng biểu" and clicking navigates to admin.php?page=...
        searchInp.value = 'bang bieu';
        searchInp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        const pageHits = sb.env.document.querySelectorAll('.ht-side-list')[0].querySelectorAll('li button');
        assertSame(pageHits.length, 1);
        assertContains(pageHits[0].textContent, 'Bảng biểu');
        pageHits[0].click();
        assertContains(sb.env.window.location.href, 'admin.php?page=horsetools-content-options');
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F18-T1-JS04',
    tier: 1,
    feature: 'F18',
    name: 'link/index.js external nofollow idempotency + htnone, and upload-avatar.js wp.media + reset',
    fn() {
      const sbIdx = createSandbox({
        url: 'https://example.test/post-1/',
        html: `
          <div id="horseglobal">
            <a id="ext1" href="https://partner.example.org/x">Ext1</a>
            <a id="ext2" href="https://other.example.org/y" target="_self" rel="noopener nofollow">Ext2</a>
            <a id="int1" href="https://example.test/contact">Int1</a>
          </div>
          <div id="panel1" style="display:none">Secret</div>
        `,
      });
      try {
        sbIdx.loadScript('link/index.js');
        sbIdx.fireDomReady();

        const ext1 = sbIdx.env.document.getElementById('ext1');
        const ext2 = sbIdx.env.document.getElementById('ext2');
        const int1 = sbIdx.env.document.getElementById('int1');
        assertSame(ext1.getAttribute('target'), '_blank');
        assertContains(ext1.getAttribute('rel') || '', 'nofollow');
        assertSame(ext2.getAttribute('target'), '_self', 'Existing target preserved');
        assertSame(ext2.getAttribute('rel'), 'noopener nofollow', 'Existing rel with nofollow not duplicated');
        assertSame(int1.hasAttribute('target'), false);

        const panel = sbIdx.env.document.getElementById('panel1');
        assertHidden(panel);
        sbIdx.context.htnone(new sbIdx.env.window.Event('click'), 'panel1');
        assertVisible(panel);
        sbIdx.context.htnone(new sbIdx.env.window.Event('click'), 'panel1');
        assertHidden(panel);
      } finally {
        sbIdx.cleanup();
      }

      const sbAv = createSandbox({
        html: `
          <input type="hidden" id="horsetools_image_id" value="" />
          <img id="horsetools-img" src="" style="display:none" />
          <button type="button" class="horsetools-image">Upload</button>
          <button type="button" id="reset-hinh-anh">Reset</button>
        `,
      });
      try {
        sbAv.loadScript('link/upload-avatar.js');
        sbAv.fireDomReady();

        sbAv.env.document.querySelector('.horsetools-image').click();
        assertTrue(Boolean(sbAv.env._lastMediaFrame), 'wp.media frame opened');
        sbAv.env._lastMediaFrame._select({ id: 777, url: 'https://example.test/wp-content/uploads/avatar777.webp' });

        const idInput = sbAv.env.document.getElementById('horsetools_image_id');
        const img = sbAv.env.document.getElementById('horsetools-img');
        assertSame(idInput.value, '777');
        assertSame(img.getAttribute('src'), 'https://example.test/wp-content/uploads/avatar777.webp');
        assertVisible(img);

        sbAv.env.document.getElementById('reset-hinh-anh').click();
        assertSame(idInput.value, '');
        assertSame(img.getAttribute('src'), '');
        assertHidden(img);
      } finally {
        sbAv.cleanup();
      }
    },
  },
  {
    id: 'F18-T1-JS05',
    tier: 1,
    feature: 'F18',
    name: 'horsetoc.js ItemList JSON-LD + toggle and ht-table-fx.js sorting, search highlight, pagination & CSV export',
    fn() {
      const sbToc = createSandbox({
        url: 'https://example.test/bai-viet/',
        html: `
          <div class="ht-toc-placeholder" data-h="h2,h3" data-on="on" data-ico="on">
            <div class="ht-toc-main">
              <div class="ht-toc-tit-hi"></div>
              <span class="ht-toc-close"></span>
              <ul id="ht-toc-list"></ul>
            </div>
          </div>
          <article id="ht-toc">
            <h2>Giới thiệu</h2>
            <h3>Chi tiết</h3>
          </article>
        `,
      });
      try {
        sbToc.loadScript('link/toc/horsetoc.js');
        sbToc.fireDomReady();
        const items = sbToc.env.document.querySelectorAll('#ht-toc-list li a');
        assertSame(items.length, 2);
        assertSame(items[0].textContent, '1. Giới thiệu');
        assertSame(items[1].textContent, '1.1. Chi tiết');

        const ld = sbToc.env.document.querySelector('script[type="application/ld+json"]');
        assertTrue(Boolean(ld));
        const parsed = JSON.parse(ld.textContent);
        assertSame(parsed['@type'], 'ItemList');
        assertSame(parsed.itemListElement.length, 2);
        assertSame(parsed.itemListElement[0].item, 'https://example.test/bai-viet/#gioi-thieu');

        // Toggle visibility on .ht-toc-tit-hi click.
        const titHi = sbToc.env.document.querySelector('.ht-toc-tit-hi');
        const list = sbToc.env.document.getElementById('ht-toc-list');
        titHi.click();
        assertSame(list.style.display, 'none');
        titHi.click();
        assertSame(list.style.display, 'block');
      } finally {
        sbToc.cleanup();
      }

      const sbTbl = createSandbox({
        html: `
          <div class="ht-table" data-ht-sort="1" data-ht-search="1" data-ht-page="2" data-ht-index="1" data-ht-tools="1">
            <table>
              <thead><tr><th>Sản phẩm</th><th>Giá</th></tr></thead>
              <tbody>
                <tr><td>Chuột không dây</td><td>1.790.000</td></tr>
                <tr><td>Bàn phím cơ</td><td>500.000</td></tr>
                <tr><td>Tai nghe</td><td>900.000</td></tr>
              </tbody>
              <tfoot><tr><td colspan="2">Tổng</td></tr></tfoot>
            </table>
          </div>
        `,
      });
      try {
        sbTbl.loadScript('link/ht-table-fx.js');
        sbTbl.fireDomReady();
        const thPrice = sbTbl.env.document.querySelectorAll('thead th')[2];
        thPrice.click(); // sort ascending by numeric VN price
        const firstRowCells = sbTbl.env.document.querySelectorAll('tbody tr')[0].querySelectorAll('td');
        assertSame(firstRowCells[1].textContent, 'Bàn phím cơ');
        assertSame(firstRowCells[2].textContent, '500.000');

        // Pagination renders page info 1–2 / 3.
        assertContains(sbTbl.env.document.querySelector('.ht-t-pageinfo').textContent, '1–2 / 3');

        // Diacritic-insensitive search: "chuot" highlights "Chuột".
        const search = sbTbl.env.document.querySelector('.ht-t-search');
        search.value = 'chuot';
        search.dispatchEvent(new sbTbl.env.window.Event('input', { bubbles: true }));
        const marks = sbTbl.env.document.querySelectorAll('tbody mark.ht-t-hl');
        assertSame(marks.length, 1);
        assertSame(marks[0].textContent, 'Chuột');

        // Hide column narrows tfoot colspan from 3 (with index) -> 2 without hiding Total cell.
        const colCheckboxes = sbTbl.env.document.querySelectorAll('.ht-t-colpanel input[type="checkbox"]');
        colCheckboxes[0].checked = false;
        colCheckboxes[0].dispatchEvent(new sbTbl.env.window.Event('change', { bubbles: true }));
        const tfootCells = sbTbl.env.document.querySelectorAll('tfoot td');
        assertSame(tfootCells[1].getAttribute('colspan'), '1');

        // CSV export invokes URL.createObjectURL cleanly.
        const csvBtn = sbTbl.env.document.querySelectorAll('.ht-t-btn')[1];
        const beforeBlobN = sbTbl.env.window.URL._blobN;
        csvBtn.click();
        assertTrue(sbTbl.env.window.URL._blobN > beforeBlobN, 'CSV export created Blob URL');
      } finally {
        sbTbl.cleanup();
      }
    },
  },
  {
    id: 'F18-T1-JS06',
    tier: 1,
    feature: 'F18',
    name: 'horsecookie.js consent, horsepopup.js load/dismiss, and horsetrack.js gtag dispatch work end-to-end',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/shop/',
        html: `
          <div id="ht-cookie">
            <button type="button" class="ht-cookie-oke">Accept</button>
          </div>
          <div id="ht-popup-root" data-time="24" data-trig="load" data-trigval="0" style="display:none">
            <button type="button" data-ht-popup-close>Close</button>
          </div>
          <div class="ht-chaton">
            <a id="zalo-link" href="https://zalo.me/0909123456" target="_blank">Chat Zalo</a>
          </div>
        `,
        globals: {
          gtag: function (...args) {
            sb.env._gtagCalls = sb.env._gtagCalls || [];
            sb.env._gtagCalls.push(args);
          },
        },
      });
      try {
        sb.loadScript('link/notify/horsecookie.js');
        sb.loadScript('link/notify/horsepopup.js');
        sb.loadScript('link/chat/horsetrack.js');
        sb.fireDomReady();

        // Cookie bar shown and persists accepted choice.
        const cookieBar = sb.env.document.getElementById('ht-cookie');
        assertHasClass(cookieBar, 'ht-cookie-show');
        cookieBar.querySelector('.ht-cookie-oke').click();
        assertFalse(cookieBar.classList.contains('ht-cookie-show'));
        assertSame(sb.env.window.localStorage.getItem('htcookie'), 'accepted');
        assertContains(sb.env.document.cookie, 'ht_cookie_consent=accepted');

        // Popup shown on load and closes on [data-ht-popup-close] click.
        const popup = sb.env.document.getElementById('ht-popup-root');
        assertHasClass(popup, 'show');
        popup.querySelector('[data-ht-popup-close]').click();
        assertFalse(popup.classList.contains('show'));
        assertTrue(Number(sb.env.window.localStorage.getItem('htpopup')) > 0);

        // Track Zalo click via gtag.
        sb.env.document.getElementById('zalo-link').click();
        assertSame(sb.env._gtagCalls.length, 1);
        assertSame(sb.env._gtagCalls[0][0], 'event');
        assertSame(sb.env._gtagCalls[0][1], 'contact_zalo');
        assertSame(sb.env._gtagCalls[0][2].placement, 'floating');
      } finally {
        sb.cleanup();
      }
    },
  },

  // =========================================================================
  // TIER 2 — BOUNDARY, CORNER CASE, SECURITY & CONTRACT FIDELITY
  // =========================================================================
  {
    id: 'F18-T2-JS01',
    tier: 2,
    feature: 'F18',
    name: 'htadmin.js survives localStorageThrows, malformed #ht-jump=%E0%A4%A, and missing CodeMirror/wp.media',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/wp-admin/admin.php?page=horsetools-tools-options#ht-jump=%E0%A4%A',
        localStorageThrows: true,
        html: `
          <div class="wrap ht-wrap">
            <div class="ht-menu">
              <button type="button" id="b1" class="sotab sotab-select" onclick="httab(event, 't1')">T1</button>
              <button type="button" id="b2" class="sotab" onclick="httab(event, 't2')">T2</button>
            </div>
            <div class="ht-main">
              <form method="post" action="https://example.test/wp-admin/admin-post.php?action=horsetools_save">
                <input type="hidden" name="action" value="horsetools_save">
                <div id="t1" class="sotab-box htbox" style="display:block">
                  <textarea class="ht-dev">x</textarea>
                  <button type="button" class="ht-selec" data-input-id="img1">Pick</button>
                  <input id="img1" type="text" />
                </div>
                <div id="t2" class="sotab-box htbox" style="display:none">Pane 2</div>
              </form>
            </div>
            <div class="ht-sidebar"></div>
          </div>
        `,
        globals: {
          CodeMirror: undefined,
          wp: undefined,
        },
      });
      try {
        sb.loadScript('link/htadmin.js');
        sb.fireDomReady();

        // Tab switching works even when localStorage throws and CodeMirror is missing.
        sb.env.document.getElementById('b2').click();
        assertSame(sb.env.document.getElementById('t1').style.display, 'none');
        assertSame(sb.env.document.getElementById('t2').style.display, 'block');

        // Clicking .ht-selec when wp.media is undefined does not throw.
        sb.env.document.querySelector('.ht-selec').click();

        // Malformed hashchange does not throw.
        sb.env.window.location.hash = '#ht-jump=%ZZ';
        sb.env.window.dispatchEvent(new sb.env.window.Event('hashchange'));
        assertTrue(true, 'htadmin.js handled blocked storage, malformed hash, and missing globals safely');
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F18-T2-JS02',
    tier: 2,
    feature: 'F18',
    name: 'htadmin.js .htslide scopes #demo1/#demo2 per .ht-keo and DOM audit helpers catch grouped shell defects',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/wp-admin/admin.php?page=horsetools-customers-options',
        html: `
          <div class="wrap ht-wrap">
            <div class="ht-menu">
              <button type="button" class="sotab sotab-select" onclick="httab(event, 'cu-tab1')">Chat</button>
            </div>
            <div class="ht-main">
              <form method="post" action="https://example.test/wp-admin/admin-post.php?action=horsetools_save">
                <input type="hidden" name="action" value="horsetools_save">
                <div id="cu-tab1" class="sotab-box htbox">
                  <div class="ht-keo" id="wrap-a">
                    <input id="sl-a" type="range" class="htslide" data-index="1" value="5" />
                    <span id="demo1"></span>
                  </div>
                  <div class="ht-keo" id="wrap-b">
                    <input id="sl-b" type="range" class="htslide" data-index="1" value="9" />
                    <span id="demo1"></span>
                  </div>
                  <div class="ht-keo" id="wrap-c">
                    <input id="sl-c" type="range" class="htslide" data-target="out-c" value="15" />
                    <span id="out-c"></span>
                  </div>
                  <button type="button" class="ht-selec">Media</button>
                </div>
              </form>
            </div>
            <div class="ht-sidebar"></div>
          </div>
        `,
      });
      try {
        sb.loadScript('link/htadmin.js');
        sb.fireDomReady();

        const demoA = sb.env.document.querySelector('#wrap-a span');
        const demoB = sb.env.document.querySelector('#wrap-b span');
        const outC = sb.env.document.getElementById('out-c');
        assertSame(demoA.textContent, '5');
        assertSame(demoB.textContent, '9');
        assertSame(outC.textContent, '15');

        const slB = sb.env.document.getElementById('sl-b');
        slB.value = '42';
        slB.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        assertSame(demoB.textContent, '42', 'Scoped #demo1 inside wrap-b updated');
        assertSame(demoA.textContent, '5', 'Sibling wrap-a #demo1 remained untouched');

        // Verify DOM audit helpers detect colliding IDs vs clean shell.
        const dups = findDuplicateIds(sb.env.document);
        assertSame(dups.length, 1);
        assertSame(dups[0].id, 'demo1');
        assertSame(findButtonsWithoutType(sb.env.document).length, 0);
        assertSame(findUnclosedTabs(sb.env.document).length, 0);
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F18-T2-JS03',
    tier: 2,
    feature: 'F18',
    name: 'horsesearch.js performs Vietnamese search, escapes XSS in title/url/taxonomy, and survives regex metacharacters',
    async fn() {
      const payload = [
        {
          title: 'Bảo mật web cơ bản',
          url: 'https://example.test/bao-mat/',
          type: 'post',
          taxonomy: 'Security',
          thum: '',
          price: '',
        },
        {
          title: '<img src=x onerror="window.__ht_xss=1">Hack',
          url: 'javascript:alert(1)',
          type: 'post',
          taxonomy: '<script>window.__ht_tax_xss=1</script>',
          thum: '',
          price: '',
        },
        {
          title: 'Item [a(b* test',
          url: 'https://example.test/regex-item/',
          type: 'post',
          taxonomy: 'Cat',
          thum: '',
          price: '',
        },
      ];
      const jsonB64 = Buffer.from(JSON.stringify(payload), 'utf8').toString('base64');

      const sb = createSandbox({
        url: 'https://example.test/',
        html: `
          <button type="button" class="htopensearch">Open</button>
          <input name="s" value="" />
          <div id="ht-sbox" style="display:none">
            <input id="ht-sinput" type="search" />
            <button type="button" id="ht-sclose">Close</button>
            <div id="ht-staxo"></div>
            <ul id="ht-show" data-types="post" data-labels="Posts" data-json="${jsonB64}" data-full="10" data-none="Không tìm thấy"></ul>
          </div>
        `,
        fetchHandler: async () => ({ ok: true, status: 200, json: payload }),
      });

      const timerErrors = [];
      const origSetTimeout = sb.context.setTimeout;
      sb.context.setTimeout = (fn, ms = 0, ...args) => origSetTimeout((...a) => {
        try {
          return fn(...a);
        } catch (err) {
          timerErrors.push(err);
        }
      }, ms, ...args);

      try {
        sb.loadScript('link/search/horsesearch.js');
        sb.fireDomReady();

        sb.env.document.querySelector('.htopensearch').click();
        await sb.flushMicrotasks();

        const inp = sb.env.document.getElementById('ht-sinput');
        const showEl = sb.env.document.getElementById('ht-show');
        const failures = [];
        const check = (fn) => {
          try {
            fn();
          } catch (err) {
            failures.push(err.message);
          }
        };

        // 1. Vietnamese search ("bao mat" -> "Bảo mật web cơ bản").
        timerErrors.length = 0;
        inp.value = 'bao mat';
        inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 150));
        check(() => assertSame(timerErrors.length, 0, `Timer threw on normal search: ${timerErrors[0]?.message || ''}`));
        check(() => assertContains(showEl.textContent, 'Bảo mật web cơ bản'));

        // 2. XSS escaping for title / url / taxonomy.
        timerErrors.length = 0;
        inp.value = 'Hack';
        inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 150));
        check(() => assertSame(timerErrors.length, 0, `Timer threw on XSS payload: ${timerErrors[0]?.message || ''}`));
        check(() => assertSame(showEl.querySelectorAll('img[onerror]').length, 0, 'XSS <img> must not be parsed into DOM'));
        check(() => assertSame(showEl.querySelectorAll('script').length, 0, 'XSS <script> in taxonomy must not be parsed into DOM'));
        check(() => {
          for (const a of showEl.querySelectorAll('a')) {
            assertFalse((a.getAttribute('href') || '').trim().toLowerCase().startsWith('javascript:'), 'javascript: URL must be rejected');
          }
        });

        // 3. Regex metacharacters in query ("[a(b*") must not throw SyntaxError and must render matching item.
        timerErrors.length = 0;
        inp.value = '[a(b*';
        inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 150));
        check(() => assertSame(timerErrors.length, 0, `Regex metacharacters threw: ${timerErrors[0]?.message || ''}`));
        check(() => assertContains(showEl.textContent, 'Item [a(b* test', 'Regex metacharacter query must match and render item'));

        if (failures.length > 0) {
          throw new AssertionError(failures.join(' | '));
        }
      } finally {
        sb.cleanup();
      }
    },
  },
  {
    id: 'F18-T2-JS04',
    tier: 2,
    feature: 'F18',
    name: 'horsecookie.js and horsepopup.js handle localStorageThrows: true cleanly and enforce popup cooldown',
    fn() {
      // 1. Cooldown enforcement when localStorage works.
      const recent = String(Date.now() - 1000);
      const sbCool = createSandbox({
        localStorageData: { htpopup: recent },
        html: `
          <div id="ht-popup-root" data-time="24" data-trig="load" data-trigval="0" style="display:none">
            <button type="button" data-ht-popup-close>Close</button>
          </div>
        `,
      });
      try {
        sbCool.loadScript('link/notify/horsepopup.js');
        sbCool.fireDomReady();
        assertFalse(sbCool.env.document.getElementById('ht-popup-root').classList.contains('show'), 'Popup stays hidden within cooldown');
      } finally {
        sbCool.cleanup();
      }

      // 2. Escape key dismisses popup.
      const sbEsc = createSandbox({
        html: `
          <div id="ht-popup-root" data-time="0" data-trig="load" data-trigval="0" style="display:none">
            <button type="button" data-ht-popup-close>Close</button>
          </div>
        `,
      });
      try {
        sbEsc.loadScript('link/notify/horsepopup.js');
        sbEsc.fireDomReady();
        const root = sbEsc.env.document.getElementById('ht-popup-root');
        assertHasClass(root, 'show');
        sbEsc.env.document.dispatchEvent(new sbEsc.env.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
        assertFalse(root.classList.contains('show'), 'Escape key closes popup');
      } finally {
        sbEsc.cleanup();
      }

      // 3. localStorageThrows: true must NOT throw uncaught SecurityError in horsecookie.js or horsepopup.js.
      const sbBlocked = createSandbox({
        localStorageThrows: true,
        html: `
          <div id="ht-cookie">
            <button type="button" class="ht-cookie-oke">Accept</button>
            <button type="button" class="ht-cookie-no">Decline</button>
          </div>
          <div id="ht-popup-root" data-time="24" data-trig="load" data-trigval="0" style="display:none">
            <button type="button" data-ht-popup-close>Close</button>
          </div>
        `,
      });
      try {
        sbBlocked.loadScript('link/notify/horsecookie.js');
        sbBlocked.loadScript('link/notify/horsepopup.js');
        sbBlocked.fireDomReady();
        const cookieBar = sbBlocked.env.document.getElementById('ht-cookie');
        const popupRoot = sbBlocked.env.document.getElementById('ht-popup-root');
        assertHasClass(cookieBar, 'ht-cookie-show');
        assertHasClass(popupRoot, 'show');

        cookieBar.querySelector('.ht-cookie-oke').click();
        assertFalse(cookieBar.classList.contains('ht-cookie-show'), 'Cookie bar closes on accept when localStorage throws');
        assertContains(sbBlocked.env.document.cookie, 'ht_cookie_consent=accepted');

        cookieBar.querySelector('.ht-cookie-no').click();
        assertFalse(cookieBar.classList.contains('ht-cookie-show'), 'Cookie bar stays closed on decline when localStorage throws');
        assertContains(sbBlocked.env.document.cookie, 'ht_cookie_consent=declined');

        popupRoot.querySelector('[data-ht-popup-close]').click();
        assertFalse(popupRoot.classList.contains('show'), 'Popup closes cleanly on click when localStorage throws');
      } finally {
        sbBlocked.cleanup();
      }
    },
  },
  {
    id: 'F18-T2-JS05',
    tier: 2,
    feature: 'F18',
    name: 'horsetrack.js prevents double-dispatch between gtag and dataLayer and handles blocked storage',
    fn() {
      // When BOTH gtag and dataLayer exist, only gtag receives the event (no double counting).
      const gtagCalls = [];
      const dataLayerArr = [];
      const sbBoth = createSandbox({
        url: 'https://example.test/',
        localStorageThrows: true,
        sessionStorageThrows: true,
        html: `
          <div class="ht-navi">
            <a id="tg-btn" href="https://t.me/horsetools" target="_blank">Telegram</a>
          </div>
        `,
        globals: {
          gtag: (...args) => gtagCalls.push(args),
          dataLayer: dataLayerArr,
        },
      });
      try {
        sbBoth.loadScript('link/chat/horsetrack.js');
        sbBoth.env.document.getElementById('tg-btn').click();
        assertSame(gtagCalls.length, 1, 'gtag called once');
        assertSame(gtagCalls[0][1], 'contact_telegram');
        assertSame(gtagCalls[0][2].placement, 'navbar');
        assertSame(dataLayerArr.length, 0, 'dataLayer must NOT receive duplicate push when gtag exists');
      } finally {
        sbBoth.cleanup();
      }

      // When gtag is absent, dataLayer receives the push cleanly.
      const dlOnly = [];
      const sbDl = createSandbox({
        url: 'https://example.test/',
        sessionStorageThrows: true,
        html: `
          <div class="ht-tw-pane">
            <a id="wa-btn" href="https://wa.me/84909123456" target="_blank">WhatsApp</a>
          </div>
        `,
        globals: {
          dataLayer: dlOnly,
        },
      });
      try {
        sbDl.loadScript('link/chat/horsetrack.js');
        sbDl.env.document.getElementById('wa-btn').click();
        assertSame(dlOnly.length, 1);
        assertSame(dlOnly[0].event, 'contact_whatsapp');
        assertSame(dlOnly[0].contact_placement, 'services');
      } finally {
        sbDl.cleanup();
      }
    },
  },
  {
    id: 'F18-T2-JS06',
    tier: 2,
    feature: 'F18',
    name: 'horsetoc.js Vietnamese Đ/đ + dedup/CJK fallback and horsegget.js javascript:/data: URL rejection',
    async fn() {
      const sbToc = createSandbox({
        url: 'https://example.test/post/',
        html: `
          <div class="ht-toc-placeholder" data-h="h2" data-on="off" data-ico="on">
            <div class="ht-toc-main">
              <div class="ht-toc-tit-hi"></div>
              <span class="ht-toc-close"></span>
              <ul id="ht-toc-list"></ul>
            </div>
          </div>
          <article id="ht-toc">
            <h2>Đường dẫn 1</h2>
            <h2>Đường dẫn 1</h2>
            <h2>日本語タイトル</h2>
          </article>
        `,
      });
      try {
        sbToc.loadScript('link/toc/horsetoc.js');
        sbToc.fireDomReady();

        const h2s = sbToc.env.document.querySelectorAll('#ht-toc h2');
        assertSame(h2s[0].id, 'duong-dan-1', 'Đ/đ mapped to d and digits preserved');
        assertSame(h2s[1].id, 'duong-dan-1-1', 'Duplicate slug gets numeric suffix');
        assertSame(h2s[2].id, 'toc-2', 'Non-Latin heading falls back to toc-<index>');
      } finally {
        sbToc.cleanup();
      }

      // horsegget.js blocks javascript: and data: links while rendering safe https: links via textContent.
      const jsPayload = Buffer.from('javascript:alert(1)', 'utf8').toString('base64');
      const dataPayload = Buffer.from('data:text/html,<script>alert(1)</script>', 'utf8').toString('base64');
      const okPayload = Buffer.from('https://example.test/files/pkg.zip?a=1&b=<b>', 'utf8').toString('base64');

      const sbGget = createSandbox({
        url: 'https://example.test/download/',
        html: `
          <div class="horseggetpro" data-secon="Wait" data-next="Resume"></div>
          <div id="btn-js" class="horsegget" data-timer="0" data-window="true" data-link="${jsPayload}">DL1</div>
          <div id="btn-data" class="horsegget" data-timer="0" data-window="true" data-link="${dataPayload}">DL2</div>
          <div id="btn-ok" class="horsegget" data-timer="0" data-window="true" data-link="${okPayload}">DL3</div>
        `,
      });
      // Speed up 1000ms interval in horsegget.js to 10ms for deterministic test execution.
      const realSetInterval = sbGget.context.setInterval;
      sbGget.context.setInterval = (fn, _ms, ...args) => realSetInterval(fn, 10, ...args);

      try {
        sbGget.loadScript('link/shortcode/horsegget.js');
        sbGget.fireDomReady();

        const bJs = sbGget.env.document.getElementById('btn-js');
        const bData = sbGget.env.document.getElementById('btn-data');
        const bOk = sbGget.env.document.getElementById('btn-ok');
        bJs.click();
        bData.click();
        bOk.click();

        await new Promise((r) => setTimeout(r, 60));

        assertSame(bJs.querySelector('a'), null, 'javascript: URL must not create <a>');
        assertSame(bData.querySelector('a'), null, 'data: URL must not create <a>');
        const okLink = bOk.querySelector('a.download-link');
        assertTrue(Boolean(okLink), 'Safe https: URL creates a.download-link');
        assertSame(okLink.getAttribute('href'), 'https://example.test/files/pkg.zip?a=1&b=<b>');
        assertSame(bOk.querySelector('b'), null, 'URL text inserted via textContent, not innerHTML');
      } finally {
        sbGget.cleanup();
      }
    },
  },
];
