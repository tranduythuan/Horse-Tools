import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { execFileSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { createDomEnv } from './dom-shim.mjs';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
export const REPO_ROOT = path.resolve(__dirname, '..', '..', '..');

export function createSandbox(domEnvOptions = {}) {
  const env = createDomEnv(domEnvOptions);
  env.window.window = env.window;
  env.window.self = env.window;
  env.window.globalThis = env.window;
  const context = vm.createContext(env.window);

  env._inlineHandlerRunner = (el, code, ev) => {
    context.__ht_inline_el = el;
    context.__ht_inline_ev = ev;
    try {
      return vm.runInContext('(function(event){' + code + '}).call(__ht_inline_el, __ht_inline_ev)', context);
    } finally {
      delete context.__ht_inline_el;
      delete context.__ht_inline_ev;
    }
  };

  function runInline(code, filename = 'inline.js') {
    const script = new vm.Script(String(code), { filename });
    return script.runInContext(context);
  }

  function loadScript(relPath) {
    const absPath = path.isAbsolute(relPath) ? relPath : path.resolve(REPO_ROOT, relPath);
    const code = fs.readFileSync(absPath, 'utf8');
    const script = new vm.Script(code, { filename: absPath });
    return script.runInContext(context);
  }

  function runHtmlScripts() {
    const scripts = env.document.querySelectorAll('script');
    const ran = [];
    scripts.forEach((sc, idx) => {
      if (sc.hasAttribute('src')) return;
      const code = sc.textContent;
      if (code && code.trim()) {
        runInline(code, `html-inline-${idx}.js`);
        ran.push(idx);
      }
    });
    return ran;
  }

  function fireDomReady() {
    env.document.readyState = 'interactive';
    env.document.dispatchEvent(new env.window.Event('DOMContentLoaded', { bubbles: true }));
    env.document.readyState = 'complete';
    env.window.dispatchEvent(new env.window.Event('load'));
    if (typeof env.window.onload === 'function') {
      env.window.onload();
    }
  }

  async function flushMicrotasks() {
    await Promise.resolve();
    await Promise.resolve();
    env._flushMutations();
  }

  function syntaxCheck(relPath) {
    const absPath = path.isAbsolute(relPath) ? relPath : path.resolve(REPO_ROOT, relPath);
    execFileSync(process.execPath, ['--check', absPath], { stdio: 'pipe' });
    return true;
  }

  function cleanup() {
    env._clearAllTimers();
    for (const obs of [...env._observers]) {
      obs.disconnect();
    }
  }

  return {
    env,
    context,
    loadScript,
    runInline,
    runHtmlScripts,
    fireDomReady,
    flushMicrotasks,
    syntaxCheck,
    cleanup,
  };
}

function normalizeFeatureFilter(featureStr) {
  if (!featureStr || String(featureStr).toLowerCase() === 'all') return null;
  return new Set(
    String(featureStr)
      .split(',')
      .map((s) => s.trim().toUpperCase())
      .filter(Boolean)
  );
}

export async function runSuite(tests, opts = {}) {
  const tierFilter = opts.tier && String(opts.tier).toLowerCase() !== 'all' ? Number(opts.tier) : null;
  const featureSet = normalizeFeatureFilter(opts.feature);
  const idFilter = opts.id ? String(opts.id) : null;

  const selected = tests.filter((t) => {
    if (tierFilter !== null && Number(t.tier) !== tierFilter) return false;
    if (featureSet !== null && !featureSet.has(String(t.feature).toUpperCase())) return false;
    if (idFilter !== null && String(t.id) !== idFilter) return false;
    return true;
  });

  const suiteStart = performance.now();
  const results = [];
  let passed = 0;
  let failed = 0;

  for (const t of selected) {
    const t0 = performance.now();
    try {
      await t.fn();
      const durationMs = Math.round((performance.now() - t0) * 100) / 100;
      passed++;
      results.push({
        id: t.id,
        tier: Number(t.tier),
        feature: String(t.feature).toUpperCase(),
        name: t.name,
        status: 'pass',
        duration_ms: durationMs,
      });
    } catch (err) {
      const durationMs = Math.round((performance.now() - t0) * 100) / 100;
      failed++;
      results.push({
        id: t.id,
        tier: Number(t.tier),
        feature: String(t.feature).toUpperCase(),
        name: t.name,
        status: 'fail',
        duration_ms: durationMs,
        error: err?.message || String(err),
        stack: err?.stack || '',
      });
    }
  }

  return {
    file: opts.file || '',
    total: selected.length,
    passed,
    failed,
    duration_ms: Math.round((performance.now() - suiteStart) * 100) / 100,
    results,
  };
}

function parseCliArgs(argv) {
  const args = {};
  for (const raw of argv) {
    if (raw === '--json') args.json = true;
    else if (raw === '--sentinel') args.sentinel = true;
    else if (raw === '--verbose') args.verbose = true;
    else if (raw.startsWith('--')) {
      const eq = raw.indexOf('=');
      if (eq !== -1) args[raw.slice(2, eq)] = raw.slice(eq + 1);
      else args[raw.slice(2)] = true;
    }
  }
  return args;
}

function emitJsonReport(payload, useSentinel) {
  const json = JSON.stringify(payload);
  if (useSentinel) {
    process.stdout.write(`\n__HT_E2E_JS_RESULT__${json}\n`);
  } else {
    process.stdout.write(json + '\n');
  }
}

async function main() {
  const args = parseCliArgs(process.argv.slice(2));
  if (!args.file) {
    process.stderr.write('Usage: node js-runner.mjs --file=<test.mjs> [--tier=1..4|all] [--feature=F00..F18] [--id=<id>] [--json] [--sentinel]\n');
    process.exit(1);
  }
  const absFile = path.isAbsolute(args.file) ? args.file : path.resolve(REPO_ROOT, args.file);
  const relFile = path.relative(REPO_ROOT, absFile).replace(/\\/g, '/');

  let mod;
  try {
    mod = await import(pathToFileURL(absFile).href);
  } catch (err) {
    const out = {
      file: relFile,
      total: 1,
      passed: 0,
      failed: 1,
      duration_ms: 0,
      results: [{
        id: `${relFile}:LOAD`,
        tier: 1,
        feature: 'F00',
        name: `Load ${relFile}`,
        status: 'fail',
        duration_ms: 0,
        error: err?.message || String(err),
        stack: err?.stack || '',
      }],
    };
    if (args.json) emitJsonReport(out, Boolean(args.sentinel));
    else process.stderr.write(`ERROR loading ${relFile}: ${err?.stack || err}\n`);
    process.exit(1);
  }

  const tests = Array.isArray(mod.tests) ? mod.tests : (Array.isArray(mod.default) ? mod.default : []);
  const report = await runSuite(tests, {
    file: relFile,
    tier: args.tier || 'all',
    feature: args.feature || 'all',
    id: args.id || null,
    verbose: Boolean(args.verbose),
  });

  if (args.json) {
    emitJsonReport(report, Boolean(args.sentinel));
  } else {
    for (const r of report.results) {
      const mark = r.status === 'pass' ? 'PASS' : 'FAIL';
      process.stdout.write(`[${mark}] ${r.id} (${r.feature}/T${r.tier}): ${r.name} (${r.duration_ms} ms)\n`);
      if (r.status !== 'pass') {
        process.stdout.write(`  Error: ${r.error}\n`);
        if (args.verbose && r.stack) process.stdout.write(`  ${r.stack}\n`);
      }
    }
    process.stdout.write(`Summary (${relFile}): ${report.passed}/${report.total} passed, ${report.failed} failed\n`);
  }

  process.exit(report.failed > 0 ? 1 : 0);
}

const isDirectRun = process.argv[1] && path.resolve(process.argv[1]) === path.resolve(__filename);
if (isDirectRun) {
  main();
}
