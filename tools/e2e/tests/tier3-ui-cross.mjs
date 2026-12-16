import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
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

function resolvePhpBin() {
  const candidates = [
    process.env.HORSETOOLS_PHP_BIN,
    'D:\\xampp\\php\\php.exe',
    'php',
  ].filter(Boolean);
  for (const c of candidates) {
    if (c === 'php' || fs.existsSync(c)) {
      return c;
    }
  }
  return 'php';
}

const screenCache = new Map();

function renderAdminScreen(pageSlug, callbackName) {
  const cacheKey = `${pageSlug}:${callbackName}`;
  if (screenCache.has(cacheKey)) {
    return screenCache.get(cacheKey);
  }
  const phpBin = resolvePhpBin();
  const shimPath = path.join(REPO_ROOT, 'tools', 'e2e', 'lib', 'wp-shim.php').replace(/\\/g, '/');
  const script = `
    require_once ${JSON.stringify(shimPath)};
    ht_e2e_boot_plugin(array(
      'context' => array('is_admin' => true),
      'woocommerce' => true,
      'fire_init' => false,
      'fire_admin' => false,
      'options' => array(
        'horsetools_extend_settings' => array(
          'clean' => 1, 'redirect' => 1, 'index' => 1, 'toc' => 1,
          'shortcode' => 1, 'search' => 1, 'font' => 1, 'notify' => 1,
          'ads' => 1, 'code' => 1, 'debug' => 1, 'export' => 1
        ),
        'horsetools_settings' => array(
          'speed' => 1, 'scuri' => 1, 'post' => 1, 'main' => 1,
          'custom' => 1, 'chat' => 1, 'woo' => 1, 'user' => 1,
          'mail' => 1, 'tool' => 1, 'track-contact1' => 1
        )
      )
    ));
    if (isset($GLOBALS['ht_e2e_state']['post_types']) && is_array($GLOBALS['ht_e2e_state']['post_types'])) {
      foreach ($GLOBALS['ht_e2e_state']['post_types'] as $pt => $obj) {
        if (is_object($obj) && !isset($obj->labels)) {
          $label = isset($obj->label) ? $obj->label : ucfirst((string)$pt);
          $obj->labels = (object) array('name' => $label, 'singular_name' => $label);
        }
      }
    }
    $gmap = array(
      'horsetools_options' => 'horsetools_settings',
      'horsetools_code_options' => 'horsetools_code_settings',
      'horsetools_extend_options' => 'horsetools_extend_settings',
      'horsetools_fontset_options' => 'horsetools_fontset_settings',
      'horsetools_redirects_options' => 'horsetools_redirects_settings',
      'horsetools_gindex_options' => 'horsetools_gindex_settings',
      'horsetools_toc_options' => 'horsetools_toc_settings',
      'horsetools_ads_options' => 'horsetools_ads_settings',
      'horsetools_notify_options' => 'horsetools_notify_settings',
      'horsetools_shortcode_options' => 'horsetools_shortcode_settings',
      'horsetools_search_options' => 'horsetools_search_settings',
      'horsetools_debug_options' => 'horsetools_debug_settings',
      'horsetools_clean_options' => 'horsetools_clean_settings',
      'horsetools_font_options' => 'horsetools_font_settings'
    );
    foreach ($gmap as $gv => $ok) {
      $v = get_option($ok, array());
      $GLOBALS[$gv] = is_array($v) ? $v : array();
    }
    do_action('plugins_loaded');
    do_action('init');
    do_action('admin_menu');
    do_action('admin_init');
    $_GET['page'] = ${JSON.stringify(pageSlug)};
    ob_start();
    call_user_func(${JSON.stringify(callbackName)});
    $screen_html = ob_get_clean();
    ob_start();
    do_action('admin_footer');
    $footer_html = ob_get_clean();
    echo json_encode(array('html' => $screen_html, 'footer' => $footer_html));
  `;
  const raw = execFileSync(phpBin, ['-r', script], {
    cwd: REPO_ROOT,
    encoding: 'utf8',
    maxBuffer: 16 * 1024 * 1024,
  });
  const parsed = JSON.parse(raw);
  screenCache.set(cacheKey, parsed);
  return parsed;
}

export const tests = [
  // =========================================================================
  // F18-T3-JS01: Real PHP Speed screen + htadmin.js registry search, jump & clean modal
  // =========================================================================
  {
    id: 'F18-T3-JS01',
    tier: 3,
    feature: 'F18',
    name: 'Real PHP Speed grouped screen + htadmin.js registry search, #ht-jump, dirty bar, and clean modal',
    fn() {
      const rendered = renderAdminScreen('horsetools-speed-options', 'horsetools_speed_page');
      const fullHtml = `${rendered.html}\n${rendered.footer}`;
      const sb = createSandbox({
        url: 'https://example.test/wp-admin/admin.php?page=horsetools-speed-options#ht-jump=ht-main-media-webp1',
        html: fullHtml,
      });
      try {
        sb.runHtmlScripts();
        sb.loadScript('link/htadmin.js');
        sb.fireDomReady();

        const doc = sb.env.document;
        const reg = sb.env.window.horsetoolsRegistry;
        assertTrue(Boolean(reg && Array.isArray(reg.fields) && reg.fields.length > 20), 'horsetoolsRegistry populated from real PHP render');

        // #ht-jump=ht-main-media-webp1 should reveal sp-tab2 (Images).
        const tab2 = doc.getElementById('sp-tab2');
        assertTrue(Boolean(tab2), 'sp-tab2 exists');
        assertVisible(tab2, '#ht-jump switched active tab to sp-tab2');

        // Sidebar search input finds WebP field.
        const search = doc.querySelector('.ht-side-search');
        assertTrue(Boolean(search), 'Sidebar search input rendered by htadmin.js');
        search.value = 'webp';
        search.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        const hitBtns = doc.querySelectorAll('.ht-sidebar .ht-side-list button');
        assertTrue(hitBtns.length > 0, 'Sidebar search returned matching hits for webp');

        // Clean modal lives outside .htbox tab panes and opens on .ht-clean-btn click.
        const cleanModal = doc.getElementById('ht-clean-confirm');
        assertTrue(Boolean(cleanModal), '#ht-clean-confirm modal exists');
        assertSame(cleanModal.closest('.htbox'), null, '#ht-clean-confirm must sit outside .htbox panes');

        const cleanBtn = doc.querySelector('.ht-clean-btn');
        assertTrue(Boolean(cleanBtn), '.ht-clean-btn exists on Speed screen');
        cleanBtn.disabled = false;
        cleanBtn.click();
        assertVisible(cleanModal, 'Clicking .ht-clean-btn opens #ht-clean-confirm');

        // Zero unclosed tabs; changing checkbox triggers dirty bar.
        assertSame(findUnclosedTabs(doc).length, 0, 'No unclosed .htbox tabs on Speed screen');
        const speedCheck = doc.getElementById('ht-main-speed-lazy1') || doc.querySelector('#sp-tab1 input[type="checkbox"]');
        assertTrue(Boolean(speedCheck), 'Checkbox in sp-tab1 exists');
        speedCheck.checked = !speedCheck.checked;
        speedCheck.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
        assertHasClass(doc.body, 'ht-is-dirty');
      } finally {
        sb.cleanup();
      }
    },
  },

  // =========================================================================
  // F18-T3-JS02: Real PHP Grouped Screens (seo, customers, tools) Audit + Dirty Bar
  // (Strict Contract #4: EXPECTED FAIL until M6/M7 fixes duplicate IDs & untyped buttons)
  // =========================================================================
  {
    id: 'F18-T3-JS02',
    tier: 3,
    feature: 'F18',
    name: 'Real PHP grouped screens (seo, customers, tools) pass DOM integrity (0 duplicate IDs, 0 untyped buttons, dirty bar)',
    fn() {
      const screens = [
        ['horsetools-seo-options', 'horsetools_seo_page'],
        ['horsetools-customers-options', 'horsetools_customers_page'],
        ['horsetools-tools-options', 'horsetools_tools_page'],
      ];

      const dupSummary = [];
      const untypedSummary = [];

      for (const [slug, cb] of screens) {
        const rendered = renderAdminScreen(slug, cb);
        const sb = createSandbox({
          url: `https://example.test/wp-admin/admin.php?page=${slug}`,
          html: `${rendered.html}\n${rendered.footer}`,
        });
        try {
          const origJq = sb.env.window.jQuery;
          if (typeof origJq === 'function') {
            const wrappedJq = function (...args) {
              if (typeof args[0] === 'function') {
                const cbFn = args[0];
                return origJq(() => cbFn(wrappedJq));
              }
              const res = origJq(...args);
              if (res && typeof res.disableSelection !== 'function') {
                res.disableSelection = function () { return res; };
              }
              return res;
            };
            Object.assign(wrappedJq, origJq);
            sb.env.jQuery = wrappedJq;
            sb.env.$ = wrappedJq;
            sb.env.window.jQuery = wrappedJq;
            sb.env.window.$ = wrappedJq;
          }
          sb.runHtmlScripts();
          sb.loadScript('link/htadmin.js');
          sb.fireDomReady();

          const doc = sb.env.document;
          assertSame(findUnclosedTabs(doc).length, 0, `${slug}: no unclosed tabs`);

          // Dirty bar activates on real settings form mutation.
          const firstCb = doc.querySelector('form[action*="admin-post.php"] input[type="checkbox"]');
          assertTrue(Boolean(firstCb), `${slug}: has settings checkbox`);
          firstCb.checked = !firstCb.checked;
          firstCb.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
          assertHasClass(doc.body, 'ht-is-dirty', `${slug}: dirty bar activates`);

          const dups = findDuplicateIds(doc);
          if (dups.length > 0) {
            dupSummary.push(`${slug}: ${dups.map((d) => `${d.id}(${d.count})`).join(', ')}`);
          }
          const untyped = findButtonsWithoutType(doc);
          if (untyped.length > 0) {
            untypedSummary.push(`${slug}: ${untyped.length} untyped button(s)`);
          }
        } finally {
          sb.cleanup();
        }
      }

      assertSame(dupSummary.length, 0, `Duplicate DOM IDs found: ${dupSummary.join(' | ')}`);
      assertSame(untypedSummary.length, 0, `Untyped <button> inside <form> found: ${untypedSummary.join(' | ')}`);
    },
  },

  // =========================================================================
  // F12-T3-JS01: Post Frontend Co-Execution (horsetoc.js + ht-table-fx.js + htsc.js)
  // (Strict: EXPECTED FAIL until M5 fixes ItemList position gaps, innerHTML XSS, CSV formula injection)
  // =========================================================================
  {
    id: 'F12-T3-JS01',
    tier: 3,
    feature: 'F12',
    name: 'Frontend co-execution: horsetoc.js + ht-table-fx.js + htsc.js avoid DOM collisions and enforce ItemList/XSS/CSV contracts',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/article/',
        html: `
          <div class="ht-toc-placeholder" data-h="h2, h3" data-on="on" data-ico="on">
            <div class="ht-toc-main"><div class="ht-toc-tit-hi"></div><span class="ht-toc-close"></span><ol id="ht-toc-list"></ol></div>
          </div>
          <div id="ht-toc">
            <h2>First Heading</h2>
            <h4>Skipped Subheading</h4>
            <h2>Second Heading</h2>
            <div class="ht-tabs">
              <div class="ht-tab-nav">
                <button type="button" class="ht-tab-btn active" data-tab="t1">Tab 1</button>
                <button type="button" class="ht-tab-btn" data-tab="t2">Tab 2</button>
              </div>
              <div id="ht-tab-t1" class="ht-tab-panel active">Panel 1</div>
              <div id="ht-tab-t2" class="ht-tab-panel">Panel 2</div>
            </div>
            <div class="ht-countdown" data-ts="1000" data-done='<img src=x onerror="window.__xss=1">'></div>
            <div class="ht-table" data-ht-sort="1" data-ht-search="1" data-ht-tools="1">
              <table>
                <thead><tr><th>Name</th><th>Formula</th></tr></thead>
                <tbody>
                  <tr><td>Beta</td><td>=cmd|calc</td></tr>
                  <tr><td>Alpha</td><td>Safe</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        `,
      });
      try {
        sb.env.window.navigator.clipboard = {
          writeText() {
            return Promise.resolve();
          },
        };
        const blobs = [];
        sb.env.window.Blob = class MockBlob {
          constructor(parts, opts) {
            this.parts = parts;
            this.type = opts?.type || '';
            blobs.push(parts.join(''));
          }
        };
        sb.env.window.URL.createObjectURL = () => 'blob:mock-csv';

        sb.loadScript('link/toc/horsetoc.js');
        sb.loadScript('link/ht-table-fx.js');
        sb.loadScript('link/shortcode/htsc.js');
        sb.fireDomReady();

        const doc = sb.env.document;
        // 1. htsc.js tab switching works alongside horsetoc & ht-table-fx.
        const tabBtns = doc.querySelectorAll('.ht-tab-btn');
        tabBtns[1].click();
        assertHasClass(tabBtns[1], 'active', 'Second tab button gains .active');
        assertHasClass(doc.getElementById('ht-tab-t2'), 'active', 'Second tab panel gains .active');

        // 2. ht-table-fx search filters rows accurately.
        const searchInput = doc.querySelector('.ht-t-search');
        assertTrue(Boolean(searchInput), '.ht-t-search created by ht-table-fx.js');
        searchInput.value = 'Alpha';
        searchInput.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        const rowsAfterSearch = [...doc.querySelectorAll('.ht-table tbody tr')];
        assertSame(rowsAfterSearch.length, 1, 'Only matching Alpha row remains in tbody');
        assertContains(rowsAfterSearch[0].textContent, 'Alpha');

        // 3. Strict F12-T2-05: ItemList JSON-LD positions must be sequential [1, 2] (not [1, 3] on skipped h4).
        const ldEl = doc.head.querySelector('script[type="application/ld+json"]');
        assertTrue(Boolean(ldEl), 'ItemList JSON-LD emitted');
        const ld = JSON.parse(ldEl.textContent);
        const positions = ld.itemListElement.map((x) => x.position);
        assertSame(JSON.stringify(positions), JSON.stringify([1, 2]), `ItemList positions must be sequential [1,2], got ${JSON.stringify(positions)}`);

        // 4. Strict F13-T2-04: htsc.js [ht-countdown] done label must not inject HTML via innerHTML.
        const cdEl = doc.querySelector('.ht-countdown');
        assertSame(cdEl.querySelectorAll('img').length, 0, 'Countdown done label must not inject <img> XSS node');

        // 5. Strict F13-T2-06: CSV export must neutralize formula injection (=cmd|calc).
        searchInput.value = '';
        searchInput.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        const csvBtn = [...doc.querySelectorAll('.ht-t-tools .ht-t-btn')].find((b) => b.textContent.trim() === 'CSV');
        assertTrue(Boolean(csvBtn), 'CSV export button created by ht-table-fx.js');
        csvBtn.click();
        assertTrue(blobs.length > 0, 'CSV Blob created');
        assertFalse(/(?:^|,)"?=cmd\|calc/m.test(blobs[0]), 'CSV cell starting with = must be formula-neutralized');
      } finally {
        sb.cleanup();
      }
    },
  },

  // =========================================================================
  // F14-T3-JS01: Consent -> Popup Cooldown -> GA4/DataLayer Tracking
  // =========================================================================
  {
    id: 'F14-T3-JS01',
    tier: 3,
    feature: 'F14',
    name: 'horsecookie.js + horsepopup.js + horsetrack.js persist consent/cooldown and fire GA4/dataLayer contact events',
    fn() {
      const html = `
        <div id="ht-cookie"><button type="button" class="ht-cookie-oke">Accept</button></div>
        <div id="ht-popup-root" data-time="24" data-trig="load" data-trigval="0" style="display:none"><button type="button" data-ht-popup-close>Close</button></div>
        <div class="ht-chatbox"><a href="tel:0901234567" class="ht-ctel">Call</a></div>
      `;
      const sb1 = createSandbox({ url: 'https://example.test/landing/', html });
      let savedLs = {};
      let savedCookie = '';
      try {
        const dataLayer = [];
        sb1.env.window.dataLayer = dataLayer;

        sb1.loadScript('link/notify/horsecookie.js');
        sb1.loadScript('link/notify/horsepopup.js');
        sb1.loadScript('link/chat/horsetrack.js');
        sb1.fireDomReady();

        const doc1 = sb1.env.document;
        const cookieBar = doc1.getElementById('ht-cookie');
        const popupRoot = doc1.getElementById('ht-popup-root');
        assertHasClass(cookieBar, 'ht-cookie-show');
        assertHasClass(popupRoot, 'show');

        doc1.querySelector('.ht-cookie-oke').click();
        assertSame(sb1.env.window.localStorage.getItem('htcookie'), 'accepted');
        assertFalse(cookieBar.classList.contains('ht-cookie-show'), 'Cookie bar closed after accept');
        assertContains(doc1.cookie, 'ht_cookie_consent=accepted');

        doc1.querySelector('[data-ht-popup-close]').click();
        assertTrue(Boolean(sb1.env.window.localStorage.getItem('htpopup')), 'htpopup cooldown stored in localStorage');
        assertFalse(popupRoot.classList.contains('show'), 'Popup closed');

        doc1.querySelector('a[href="tel:0901234567"]').click();
        assertTrue(dataLayer.length >= 1, 'dataLayer.push fired on tel: click');
        assertSame(dataLayer[0].contact_channel, 'phone');
        assertSame(dataLayer[0].contact_placement, 'chatbox');

        savedLs = {
          htcookie: sb1.env.window.localStorage.getItem('htcookie'),
          htpopup: sb1.env.window.localStorage.getItem('htpopup'),
        };
        savedCookie = doc1.cookie;
      } finally {
        sb1.cleanup();
      }

      // Second page load sharing storage + cookie keeps cookie banner & popup hidden.
      const sb2 = createSandbox({
        url: 'https://example.test/landing/',
        localStorageData: savedLs,
        html,
      });
      try {
        sb2.env.document.cookie = savedCookie;
        sb2.loadScript('link/notify/horsecookie.js');
        sb2.loadScript('link/notify/horsepopup.js');
        sb2.fireDomReady();

        assertFalse(sb2.env.document.getElementById('ht-cookie').classList.contains('ht-cookie-show'), 'Cookie banner stays hidden on 2nd load');
        assertFalse(sb2.env.document.getElementById('ht-popup-root').classList.contains('show'), 'Popup stays suppressed within 24h cooldown');
      } finally {
        sb2.cleanup();
      }
    },
  },

  // =========================================================================
  // F14-T3-JS02: Privacy-Locked Browser (localStorageThrows) Resilience
  // (Strict: EXPECTED FAIL until M7 wraps localStorage in horsecookie.js / horsepopup.js)
  // =========================================================================
  {
    id: 'F14-T3-JS02',
    tier: 3,
    feature: 'F14',
    name: 'horsecookie.js + horsepopup.js + horsedark2.js tolerate localStorage SecurityError without uncaught exceptions',
    fn() {
      const sb = createSandbox({
        url: 'https://example.test/',
        localStorageThrows: true,
        html: `
          <div id="ht-cookie"><button type="button" class="ht-cookie-oke">Accept</button></div>
          <div id="ht-popup-root" data-time="12" data-trig="load" data-trigval="0"><button type="button" data-ht-popup-close>Close</button></div>
          <button type="button" id="ht-darkmode-toggle"><span id="ht-icon-moon"></span><span id="ht-icon-sun"></span></button>
        `,
      });
      try {
        sb.env.window.DarkReader = {
          _on: false,
          setFetchMethod() {},
          isEnabled() { return this._on; },
          enable() { this._on = true; },
          disable() { this._on = false; },
        };

        sb.loadScript('link/notify/horsecookie.js');
        sb.loadScript('link/notify/horsepopup.js');
        sb.loadScript('link/darkmode/horsedark2.js');
        sb.fireDomReady();

        const doc = sb.env.document;
        doc.querySelector('.ht-cookie-oke').click();
        doc.querySelector('[data-ht-popup-close]').click();
        doc.getElementById('ht-darkmode-toggle').click();
        assertTrue(sb.env.window.DarkReader.isEnabled(), 'DarkReader enabled on click');
      } finally {
        sb.cleanup();
      }
    },
  },

  // =========================================================================
  // F14-T3-JS03: Chat QR Modal + Services Drawer + horsetrack.js Capture Interaction
  // (Strict: check #3 catches capture-vs-bubble delayed navigation race on non-_blank QR links)
  // =========================================================================
  {
    id: 'F14-T3-JS03',
    tier: 3,
    feature: 'F14',
    name: 'horsechat.js + services.js + horsetrack.js handle Services drawer, QR modal, and capture-vs-bubble preventDefault',
    fn: async () => {
      const sb = createSandbox({
        url: 'https://example.test/',
        innerWidth: 1280,
        html: `
          <div class="ht-chatbox">
            <a class="ht-czal" href="https://zalo.me/0901234567" target="_blank">Zalo</a>
            <a class="ht-cwha" href="https://wa.me/84901234567">WhatsApp</a>
          </div>
          <button type="button" class="ht-svc-launch">Services</button>
          <div id="ht-services-panel" data-mode="modal" style="display:none">
            <div class="ht-svc-backdrop"></div>
            <div class="ht-svc-sheet">
              <button type="button" data-svc-close>Close</button>
              <button type="button" class="ht-svc-copy" data-code="COUPON10">Copy</button>
            </div>
          </div>
          <div id="ht-track-dbg"></div>
        `,
      });
      try {
        let copied = '';
        sb.env.window.navigator.clipboard = {
          writeText(v) {
            copied = v;
            return Promise.resolve();
          },
        };
        sb.env.window.htChatCfg = { qr: 1, qrLbl: 'Scan QR' };
        const gtagCalls = [];
        sb.env.window.gtag = (...a) => gtagCalls.push(a);

        sb.loadScript('link/chat/horsechat.js');
        sb.loadScript('link/chat/services.js');
        sb.loadScript('link/chat/horsetrack.js');
        sb.fireDomReady();

        const doc = sb.env.document;
        // 1. Services drawer launch, copy, and close.
        doc.querySelector('.ht-svc-launch').click();
        const svcPanel = doc.getElementById('ht-services-panel');
        assertSame(svcPanel.style.display, 'flex', '#ht-services-panel opened as flex');
        await new Promise((r) => setTimeout(r, 30));
        assertHasClass(svcPanel, 'ht-open', '#ht-services-panel has .ht-open');
        doc.querySelector('.ht-svc-copy').click();
        assertSame(copied, 'COUPON10');
        doc.querySelector('[data-svc-close]').click();
        assertFalse(svcPanel.classList.contains('ht-open'), '#ht-services-panel closed on close click');

        // 2. Clicking _blank .ht-czal opens QR modal and fires conversion tracking.
        doc.querySelector('.ht-czal').click();
        assertTrue(Boolean(doc.getElementById('ht-qr-modal')), 'QR modal opened on desktop Zalo click');
        assertTrue(gtagCalls.length >= 1, 'Zalo click tracked by horsetrack.js');

        // 3. Clicking non-_blank .ht-cwha opens QR modal via horsechat.js and must NOT schedule delayed location redirect.
        const initialHref = sb.env.window.location.href;
        doc.querySelector('.ht-cwha').click();
        await new Promise((r) => setTimeout(r, 500));
        assertSame(sb.env.window.location.href, initialHref, 'QR-intercepted WhatsApp click must not navigate away');
      } finally {
        sb.cleanup();
      }
    },
  },

  // =========================================================================
  // F15-T3-JS01: Darkmode Toggle + Live Ajax Search
  // (Strict: EXPECTED FAIL until M7 fixes horsesearch.js RegExp escaping & XSS)
  // =========================================================================
  {
    id: 'F15-T3-JS01',
    tier: 3,
    feature: 'F15',
    name: 'horsedark3.js + horsesearch.js toggle darkmode safely, escape regex metacharacters, and sanitize search result HTML',
    fn: async () => {
      const payload = [
        { title: 'Alpha Guide', url: 'https://example.test/alpha/', type: 'post', taxonomy: 'Blog', thum: '', price: '' },
        { title: 'Item [a(b* test', url: 'https://example.test/regex-item/', type: 'post', taxonomy: 'Cat', thum: '', price: '' },
        { title: '<img src=x onerror="window.__xss=1">Evil', url: 'javascript:alert(1)', type: 'post', taxonomy: '<script>evil()</script>', thum: '', price: '' },
      ];
      const encodedUrl = Buffer.from('https://example.test/wp-content/uploads/json/data-search.json', 'utf8').toString('base64');
      const sb = createSandbox({
        url: 'https://example.test/',
        html: `
          <input type="checkbox" id="ht-darkmode-switch-1" />
          <button type="button" class="htopensearch">Search</button>
          <input name="s" value="" />
          <div id="ht-sbox" style="display:none">
            <input id="ht-sinput" type="search" />
            <button type="button" id="ht-sclose">Close</button>
            <div id="ht-staxo"></div>
            <ul id="ht-show" data-types="post" data-labels="Posts" data-json="${encodedUrl}" data-full="10" data-none="Không tìm thấy"></ul>
          </div>
        `,
        fetchHandler: async () => ({
          ok: true,
          status: 200,
          json: payload,
        }),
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
        sb.env.window.DarkReader = {
          _on: false,
          setFetchMethod() {},
          enable() { this._on = true; },
          disable() { this._on = false; },
        };

        sb.loadScript('link/darkmode/horsedark3.js');
        sb.loadScript('link/search/horsesearch.js');
        sb.fireDomReady();
        await sb.flushMicrotasks();

        const doc = sb.env.document;
        // Darkmode checkbox works alongside horsesearch.js.
        const dm = doc.getElementById('ht-darkmode-switch-1');
        dm.checked = true;
        dm.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
        assertTrue(sb.env.window.DarkReader._on, 'horsedark3.js enabled DarkReader');

        // Trigger search fetch.
        doc.querySelector('.htopensearch').click();
        await sb.flushMicrotasks();

        const inp = doc.getElementById('ht-sinput');
        const showEl = doc.getElementById('ht-show');
        const failures = [];
        const check = (fn) => {
          try { fn(); } catch (err) { failures.push(err.message); }
        };

        inp.value = 'Alpha';
        inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 150));
        check(() => assertSame(timerErrors.length, 0, `Timer threw on Alpha: ${timerErrors[0]?.message || ''}`));
        check(() => assertContains(showEl.textContent, 'Alpha Guide'));

        // Strict F18-T2-JS03 parity: XSS and regex metacharacters `[a(b*`.
        timerErrors.length = 0;
        inp.value = 'Evil';
        inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 150));
        check(() => assertSame(showEl.querySelectorAll('img[onerror], script').length, 0, 'Search results must not inject raw HTML tags'));
        check(() => {
          const badLinks = [...showEl.querySelectorAll('a')].filter((a) => (a.getAttribute('href') || '').trim().toLowerCase().startsWith('javascript:'));
          assertSame(badLinks.length, 0, 'Search results must reject javascript: href');
        });

        timerErrors.length = 0;
        inp.value = '[a(b*';
        inp.dispatchEvent(new sb.env.window.Event('input', { bubbles: true }));
        await new Promise((r) => setTimeout(r, 150));
        check(() => assertSame(timerErrors.length, 0, `Regex metacharacters threw: ${timerErrors[0]?.message || ''}`));
        check(() => assertContains(showEl.textContent, 'Item [a(b* test'));

        if (failures.length > 0) {
          throw new AssertionError(failures.join(' | '));
        }
      } finally {
        sb.cleanup();
      }
    },
  },

  // =========================================================================
  // F17-T3-JS01: Tools Backup Inline JS + htadmin.js Shell Integration
  // =========================================================================
  {
    id: 'F17-T3-JS01',
    tier: 3,
    feature: 'F17',
    name: 'Real Tools page Backup inline JS (#horsetools-dow-json / #horsetools-upload-json) integrates with htadmin.js tabs',
    fn() {
      const rendered = renderAdminScreen('horsetools-tools-options', 'horsetools_tools_page');
      const sb = createSandbox({
        url: 'https://example.test/wp-admin/admin.php?page=horsetools-tools-options#ht-tab=tl-tab9',
        html: `${rendered.html}\n${rendered.footer}`,
      });
      try {
        let blobCreated = false;
        sb.env.window.URL.createObjectURL = () => {
          blobCreated = true;
          return 'blob:export-json';
        };
        sb.env.window.URL.revokeObjectURL = () => {};

        sb.runHtmlScripts();
        sb.loadScript('link/htadmin.js');
        sb.fireDomReady();

        const doc = sb.env.document;
        // Switch to Backup tab (tl-tab9) and verify code/debug panes hide cleanly.
        const backupBtn = doc.querySelector('[onclick*="tl-tab9"]');
        assertTrue(Boolean(backupBtn), 'Backup tab button exists');
        backupBtn.click();
        assertVisible(doc.getElementById('tl-tab9'), 'tl-tab9 visible after click');
        assertHidden(doc.getElementById('tl-tab1'), 'tl-tab1 hidden when tl-tab9 active');

        // Export button triggers Blob URL download without JS error.
        const dowBtn = doc.getElementById('horsetools-dow-json');
        assertTrue(Boolean(dowBtn), '#horsetools-dow-json exists');
        dowBtn.click();
        assertTrue(blobCreated, '#horsetools-dow-json created download Blob');

        // Upload JSON input populates textarea via FileReader.
        const fileInput = doc.getElementById('horsetools-upload-json');
        const textArea = doc.getElementById('horsetools-import-json');
        assertTrue(Boolean(fileInput) && Boolean(textArea), 'Upload input & import textarea exist');
        sb.env.window.FileReader = class MockFileReader {
          readAsText(file) {
            this.result = file._content;
            if (typeof this.onload === 'function') {
              this.onload({ target: { result: file._content } });
            }
          }
        };
        Object.defineProperty(fileInput, 'files', {
          value: [{ name: 'backup.json', _content: '{"settings":{"horsetools_settings":{"speed":"1"}}}' }],
          configurable: true,
        });
        fileInput.dispatchEvent(new sb.env.window.Event('change', { bubbles: true }));
        assertContains(textArea.value, '"horsetools_settings"');
      } finally {
        sb.cleanup();
      }
    },
  },
];
