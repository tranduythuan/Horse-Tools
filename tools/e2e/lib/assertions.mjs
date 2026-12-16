import { isDeepStrictEqual } from 'node:util';

export class AssertionError extends Error {
  constructor(message) {
    super(message);
    this.name = 'AssertionError';
  }
}

function fmt(val) {
  try {
    if (typeof val === 'string') {
      const s = JSON.stringify(val);
      return s.length > 250 ? s.slice(0, 247) + '...' : s;
    }
    if (val && typeof val === 'object') {
      const s = JSON.stringify(val);
      if (s) return s.length > 250 ? s.slice(0, 247) + '...' : s;
    }
    return String(val);
  } catch {
    return String(val);
  }
}

export function assertTrue(cond, msg = '') {
  if (cond !== true) {
    throw new AssertionError(`${msg ? msg + ' — ' : ''}Expected true, got ${fmt(cond)}`);
  }
}

export function assertFalse(cond, msg = '') {
  if (cond !== false) {
    throw new AssertionError(`${msg ? msg + ' — ' : ''}Expected false, got ${fmt(cond)}`);
  }
}

export function assertSame(actual, expected, msg = '') {
  if (!Object.is(actual, expected)) {
    throw new AssertionError(`${msg ? msg + ' — ' : ''}Expected ${fmt(expected)}, got ${fmt(actual)}`);
  }
}

export function assertEqual(actual, expected, msg = '') {
  if (!isDeepStrictEqual(actual, expected)) {
    throw new AssertionError(`${msg ? msg + ' — ' : ''}Expected deep equal ${fmt(expected)}, got ${fmt(actual)}`);
  }
}

export function assertContains(haystack, needle, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  if (typeof haystack === 'string') {
    if (!haystack.includes(String(needle))) {
      throw new AssertionError(`${prefix}Expected string ${fmt(haystack)} to contain ${fmt(needle)}`);
    }
    return;
  }
  if (Array.isArray(haystack)) {
    if (!haystack.includes(needle)) {
      throw new AssertionError(`${prefix}Expected array ${fmt(haystack)} to include ${fmt(needle)}`);
    }
    return;
  }
  throw new AssertionError(`${prefix}assertContains requires string or array, got ${typeof haystack}`);
}

export function assertNotContains(haystack, needle, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  if (typeof haystack === 'string') {
    if (haystack.includes(String(needle))) {
      throw new AssertionError(`${prefix}Expected string ${fmt(haystack)} NOT to contain ${fmt(needle)}`);
    }
    return;
  }
  if (Array.isArray(haystack)) {
    if (haystack.includes(needle)) {
      throw new AssertionError(`${prefix}Expected array ${fmt(haystack)} NOT to include ${fmt(needle)}`);
    }
    return;
  }
  throw new AssertionError(`${prefix}assertNotContains requires string or array, got ${typeof haystack}`);
}

export function assertMatch(str, regex, msg = '') {
  if (typeof str !== 'string' || !regex.test(str)) {
    throw new AssertionError(`${msg ? msg + ' — ' : ''}Expected ${fmt(str)} to match ${String(regex)}`);
  }
}

function checkThrownError(err, expectedMsgOrRegex, msg) {
  const prefix = msg ? msg + ' — ' : '';
  if (expectedMsgOrRegex instanceof RegExp) {
    if (!expectedMsgOrRegex.test(err?.message || String(err))) {
      throw new AssertionError(`${prefix}Expected error matching ${expectedMsgOrRegex}, got ${fmt(err?.message || err)}`);
    }
  } else if (typeof expectedMsgOrRegex === 'string' && expectedMsgOrRegex.length > 0) {
    if (!(err?.message || String(err)).includes(expectedMsgOrRegex)) {
      throw new AssertionError(`${prefix}Expected error containing ${fmt(expectedMsgOrRegex)}, got ${fmt(err?.message || err)}`);
    }
  }
  return err;
}

export function assertThrows(fn, expectedMsgOrRegex = null, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  let threw = false;
  let caught = null;
  try {
    fn();
  } catch (err) {
    threw = true;
    caught = err;
  }
  if (!threw) {
    throw new AssertionError(`${prefix}Expected function to throw, but it returned normally`);
  }
  return checkThrownError(caught, expectedMsgOrRegex, msg);
}

export async function assertRejects(fnOrPromise, expectedMsgOrRegex = null, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  try {
    const p = typeof fnOrPromise === 'function' ? fnOrPromise() : fnOrPromise;
    await p;
  } catch (err) {
    return checkThrownError(err, expectedMsgOrRegex, msg);
  }
  throw new AssertionError(`${prefix}Expected promise to reject, but it resolved`);
}

export function assertHasClass(el, cls, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  if (!el || !el.classList || !el.classList.contains(cls)) {
    const actual = el?.className ?? '(no element)';
    throw new AssertionError(`${prefix}Expected element to have class ${fmt(cls)}, className=${fmt(actual)}`);
  }
}

export function assertVisible(el, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  if (!el) {
    throw new AssertionError(`${prefix}Expected visible element, got null`);
  }
  if (el.hidden || el.style?.display === 'none') {
    throw new AssertionError(`${prefix}Expected element to be visible (hidden=${el.hidden}, display=${el.style?.display})`);
  }
}

export function assertHidden(el, msg = '') {
  const prefix = msg ? msg + ' — ' : '';
  if (!el) {
    throw new AssertionError(`${prefix}Expected hidden element, got null`);
  }
  if (!el.hidden && el.style?.display !== 'none') {
    throw new AssertionError(`${prefix}Expected element to be hidden (hidden=${el.hidden}, display=${el.style?.display})`);
  }
}
